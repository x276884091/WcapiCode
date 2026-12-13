<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 模板变量替换器
// | 负责将 task_prompt 中的 {{变量}} 占位符替换为实际值
// |
// | 内置变量:
// |   {{date}} {{datetime}} {{site_domain}} {{web_site_jc}}
// |   {{random_product}}   - 随机一个产品(name+intro)
// |   {{product_list}}     - 全部产品清单(name+intro)
// |   {{recent_titles}}    - 最近50篇已发布文章标题（去重用）
// |   {{target_product}}   - 目标产品完整信息（轮询或指定）
// | 动态变量: {{handler_name:var}} 格式，由对应回调 Handler 的 resolveVar() 提供
// | API 文档: {{api_doc:jk_mark}} 从数据库 api_field 字段加载
// | 自定义变量: 从 task.variables JSON 读取
// +----------------------------------------------------------------------
namespace app\aimodule\service;

use think\Db;

class VariableResolver
{
    /**
     * 执行变量替换
     *
     * @param string     $prompt      含占位符的原始 prompt
     * @param array      $customVars  自定义变量（来自 task.variables JSON）
     * @param array|null $task        任务记录（用于回调参数上下文和轮询指针回写）
     * @param object|null $handlerResolver Handler 解析回调（TaskExecutor::resolveHandler）
     * @return string 替换后的 prompt
     */
    public function resolve($prompt, array $customVars = [], $task = null, $handlerResolver = null)
    {
        // 1. 内置变量
        $builtIn = [
            '{{date}}'        => date('Y-m-d'),
            '{{datetime}}'    => date('Y-m-d H:i:s'),
            '{{site_domain}}' => $this->getSiteDomain(),
            '{{web_site_jc}}' => $this->getSiteJc(),
        ];

        // 随机产品信息（含 id+内链URL，供 AI 生成正确的关联推荐链接）
        if (strpos($prompt, '{{random_product}}') !== false) {
            $builtIn['{{random_product}}'] = $this->resolveRandomProduct();
        }

        // 全部产品列表（含 id+内链URL，AI 生成内链时直接使用）
        if (strpos($prompt, '{{product_list}}') !== false) {
            $builtIn['{{product_list}}'] = $this->resolveProductList();
        }

        // 最近已发布文章标题（去重用）
        if (strpos($prompt, '{{recent_titles}}') !== false) {
            $builtIn['{{recent_titles}}'] = $this->resolveRecentTitles($task);
        }

        // 目标产品完整信息（轮询或指定）
        if (strpos($prompt, '{{target_product}}') !== false) {
            $builtIn['{{target_product}}'] = $this->resolveTargetProduct($prompt, $customVars, $task);
            // 轮询模式下写回指针（在下方统一处理）
        }

        $prompt = str_replace(array_keys($builtIn), array_values($builtIn), $prompt);

        // 2. 动态变量: {{handler_name:var_name}}（排除 api_doc 前缀）
        if (preg_match_all('/\{\{(?!api_doc:)([a-z][a-z_]*):([a-z_]+)\}\}/', $prompt, $dynMatches, PREG_SET_ORDER)) {
            foreach ($dynMatches as $dyn) {
                $value = '';
                if ($handlerResolver) {
                    $handler = call_user_func($handlerResolver, $dyn[1]);
                    if ($handler && method_exists($handler, 'resolveVar')) {
                        $value = $handler->resolveVar($dyn[2], $task);
                    }
                }
                $prompt = str_replace($dyn[0], $value, $prompt);
            }
        }

        // 3. API 文档按需加载：{{api_doc:jk_mark}}
        if (preg_match_all('/\{\{api_doc:(\w+)\}\}/', $prompt, $matches)) {
            foreach ($matches[1] as $jkMark) {
                $docContent = $this->loadApiDoc($jkMark);
                $prompt = str_replace('{{api_doc:' . $jkMark . '}}', $docContent, $prompt);
            }
        }

        // 4. 自定义变量
        if (!empty($customVars)) {
            foreach ($customVars as $key => $val) {
                $prompt = str_replace('{{' . $key . '}}', $val, $prompt);
            }
        }

        return $prompt;
    }

    // ==================== 内置变量解析 ====================

    /**
     * 随机一个启用产品（含 id+内链URL）
     */
    protected function resolveRandomProduct()
    {
        $product = Db::name('getapi_product')->where('status', 1)->orderRaw('RAND()')->find();
        if (!$product) {
            return '暂无产品';
        }
        return json_encode([
            'name'         => $product['name'],
            'description'  => $product['description'] ?? '',
            'id'           => intval($product['id']),
            'internal_url' => $this->getSiteDomain() . '/docs/api/' . $product['jk_mark'],
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * 全部启用产品列表（含 id+内链URL）
     */
    protected function resolveProductList()
    {
        $products = Db::name('getapi_product')->where('status', 1)
            ->field('id,name,category_id,description,jk_mark')
            ->order('listorder desc, id desc')
            ->select();
        $domain = $this->getSiteDomain();
        $list = [];
        foreach ($products as $p) {
            $item = [
                'name'        => $p['name'],
                'description' => $p['description'] ?? '',
                'id'          => intval($p['id']),
            ];
            // jk_mark 是接口详情页唯一标识；缺失时不输出链接，避免产出 /docs/api/ 空尾死链
            $mark = trim((string) ($p['jk_mark'] ?? ''));
            if ($mark !== '') {
                $item['internal_url'] = $domain . '/docs/api/' . rawurlencode($mark);
            }
            $list[] = $item;
        }
        return json_encode($list, JSON_UNESCAPED_UNICODE);
    }

    /**
     * 最近50篇已发布文章标题（按回调目标栏目过滤）
     */
    protected function resolveRecentTitles($task)
    {
        $catid = 0;
        if ($task && !empty($task['callback_params'])) {
            $cbParams = json_decode($task['callback_params'], true) ?: [];
            $catid = intval($cbParams['catid'] ?? 0);
        }
        $query = Db::name('article')->where('status', 1);
        if ($catid > 0) {
            $query->where('catid', $catid);
        } else {
            $query->where('sysadd', 1);
        }
        $titles = $query->order('id desc')->limit(50)->column('title');
        return $titles ? implode('、', $titles) : '暂无已发布文章';
    }

    /**
     * 目标产品完整信息（轮询或手动指定）
     * 轮询指针持久化在 task.variables，跨触发方式持续有效
     *
     * @return string JSON 字符串
     */
    protected function resolveTargetProduct($prompt, array &$customVars, $task)
    {
        $product = null;
        $rotated = false;

        // 优先自定义变量 target_product_id 指定
        $productId = intval($customVars['target_product_id'] ?? 0);
        if ($productId > 0) {
            $product = Db::name('getapi_product')->where('id', $productId)->find();
        }

        // 未指定或不存在 → 轮询选取
        if (!$product) {
            $lastId = intval($customVars['rotate_product_id'] ?? 0);
            if ($lastId <= 0 && $task && !empty($task['id'])) {
                $lastId = $this->rebuildRotatePointer(intval($task['id']));
            }
            $product = $this->pickRotateProduct($lastId);
            $rotated = !empty($product);
        }

        if (!$product) {
            return '暂无产品';
        }

        $catName = Db::name('getapi_category')->where('id', $product['category_id'])->value('name') ?: '';
        $domain  = $this->getSiteDomain();
        $mark    = trim((string) ($product['jk_mark'] ?? ''));
        $productInfo = [
            'id'       => $product['id'],
            'name'     => $product['name'],
            'jk_mark'  => $mark,
            'category' => $catName,
            'description' => $product['description'] ?? '',
        ];
        if ($mark !== '') {
            $productInfo['internal_url'] = $domain . '/docs/api/' . rawurlencode($mark);
        }

        // 计费口径取自产品表真值，避免 AI 凭印象编价格与计费模式
        $productInfo['price']      = (float) ($product['price'] ?? 0);
        $productInfo['price_mode'] = (string) ($product['price_mode'] ?? '');
        if (!empty($product['price_des'])) {
            $productInfo['price_des'] = $product['price_des'];
        }
        if (!empty($product['price_rules'])) {
            $priceRules = json_decode($product['price_rules'], true);
            if (is_array($priceRules)) {
                $productInfo['price_rules'] = $priceRules;
            }
        }

        // 接口介绍正文（markdown），先去 HTML 噪音再截 3000 字控制上下文体积
        // 用标签白名单而非 strip_tags：避免正文里的比较符（如 <100）被误当作标签吞掉
        if (!empty($product['content'])) {
            $plain = preg_replace(
                '#</?(?:p|div|br|hr|span|strong|b|em|i|u|ul|ol|li|h[1-6]|table|thead|tbody|tr|td|th|a|img|section|article|blockquote|pre|code)\b[^>]*>#i',
                '',
                (string) $product['content']
            );
            $plain = trim(html_entity_decode((string) $plain, ENT_QUOTES, 'UTF-8'));
            if ($plain !== '') {
                $productInfo['content'] = mb_substr($plain, 0, 3000);
            }
        }

        // 已沉淀的摘要/关键词/标签/FAQ，供 AI 复用事实并避开重复表达
        foreach (['ai_summary', 'seo_keywords', 'tags'] as $metaField) {
            if (!empty($product[$metaField])) {
                $productInfo[$metaField] = $product[$metaField];
            }
        }
        if (!empty($product['faq_json'])) {
            $productFaq = json_decode($product['faq_json'], true);
            if (is_array($productFaq)) {
                $productInfo['faq_json'] = $productFaq;
            }
        }

        // 附加接口文档（请求参数+响应参数）
        if (!empty($product['api_field'])) {
            $docData = json_decode($product['api_field'], true);
            if ($docData) {
                $productInfo['api_field'] = $docData;
            }
        }

        // 轮询模式下写回指针（手动指定不动指针），同时清理失效的 target_product_id
        if ($rotated && $task && !empty($task['id'])) {
            $vars = $customVars;
            if ($productId > 0) {
                unset($vars['target_product_id']);
            }
            $vars['rotate_product_id'] = intval($product['id']);
            Db::name('aimodule_task')->where('id', $task['id'])
                ->update(['variables' => json_encode($vars, JSON_UNESCAPED_UNICODE)]);
            $customVars = $vars;
        }

        return json_encode($productInfo, JSON_UNESCAPED_UNICODE);
    }

    // ==================== 轮询辅助 ====================

    /**
     * 轮询指针二级恢复：变量被清理后，从最近成功日志的 input_data 中
     * 反推上次使用的产品ID。日志也不存在时返回 0（退化为从头开始）。
     */
    protected function rebuildRotatePointer($taskId)
    {
        $logs = Db::name('aimodule_task_log')
            ->where('task_id', $taskId)
            ->where('status', 1)
            ->order('id desc')
            ->limit(10)
            ->column('input_data');
        foreach ($logs as $input) {
            // input_data 为二次 json_encode，内层引号被转义为 \"，先还原再匹配
            $clean = str_replace('\\"', '"', (string) $input);
            if (preg_match('/"id":\s*(\d+)\s*,\s*"name"\s*:[^}]*?"category"\s*:[^}]*?"intro"\s*:/', $clean, $m)) {
                return intval($m[1]);
            }
        }
        foreach ($logs as $input) {
            $clean = str_replace('\\"', '"', (string) $input);
            if (preg_match('/"id":\s*(\d+)\s*,\s*"name"\s*:/', $clean, $m)) {
                return intval($m[1]);
            }
        }
        return 0;
    }

    /**
     * 轮询选取产品：在启用产品中按固定顺序取上次指针的下一个产品
     * 到尾自动回绕；指针失效（产品删除/下线）自动从头开始
     */
    protected function pickRotateProduct($lastId)
    {
        $products = Db::name('getapi_product')
            ->where('status', 1)
            ->order('listorder desc, id desc')
            ->select();
        if (empty($products)) {
            return null;
        }
        $index = -1;
        if ($lastId > 0) {
            foreach ($products as $i => $p) {
                if (intval($p['id']) === $lastId) {
                    $index = $i;
                    break;
                }
            }
        }
        return $products[($index + 1) % count($products)];
    }

    // ==================== API 文档加载 ====================

    /**
     * 加载指定 API 的文档（从 getapi_product.api_field 字段读取）
     * 格式化为可读文本供 AI 参考
     */
    protected function loadApiDoc($jkMark)
    {
        $product = Db::name('getapi_product')
            ->where('jk_mark', $jkMark)
            ->where('status', 1)
            ->find();

        if (!$product || empty($product['api_field'])) {
            return '【文档未配置：' . $jkMark . '，请在后台产品管理中编辑 api_field 字段】';
        }

        $doc = json_decode($product['api_field'], true);
        if (!$doc) {
            return '【文档解析失败：' . $jkMark . '】';
        }

        $lines = [];
        $lines[] = '## API: ' . $jkMark;
        $lines[] = '功能: ' . ($doc['desc'] ?? '');

        if (!empty($doc['params'])) {
            $lines[] = "\n请求参数:";
            foreach ($doc['params'] as $p) {
                $req = ($p['required'] ?? false) ? '(必填)' : '(可选)';
                $lines[] = '- ' . $p['name'] . ' [' . ($p['type'] ?? 'string') . '] ' . $req . ': ' . ($p['desc'] ?? '');
            }
        }

        if (!empty($doc['returns'])) {
            $lines[] = "\n响应字段:";
            foreach ($doc['returns'] as $r) {
                $lines[] = '- ' . $r['name'] . ' [' . ($r['type'] ?? 'string') . ']: ' . ($r['desc'] ?? '');
            }
        }

        if (!empty($doc['req_example'])) {
            $lines[] = "\n请求示例: " . $doc['req_example'];
        }
        if (!empty($doc['resp_example'])) {
            $lines[] = "\n响应示例: " . $doc['resp_example'];
        }

        return implode("\n", $lines);
    }

    /**
     * 获取站点域名（含协议）
     * CLI/计划任务场景 request()->domain() 为空，回退读配置/缓存/数据库
     */
    protected function getSiteDomain(): string
    {
        $domain = (string) config('web_site_xtym');
        if ($domain === '') {
            if (class_exists('libs\Cache_factory')) {
                $cfg = cache('Config');
                $domain = is_array($cfg) ? ($cfg['web_site_xtym'] ?? '') : '';
            }
        }
        if ($domain === '') {
            $domain = (string) Db::name('config')->where('name', 'web_site_xtym')->value('value');
        }
        return $domain ? 'https://' . $domain : 'https://www.phpwc.com';
    }

    /**
     * 获取站点简称 web_site_jc
     * CLI/计划任务场景无 Config 行为，回退读缓存/数据库兼容
     */
    protected function getSiteJc(): string
    {
        $jc = (string) config('web_site_jc');
        if ($jc === '') {
            if (class_exists('libs\Cache_factory')) {
                $cfg = cache('Config');
                $jc = is_array($cfg) ? ($cfg['web_site_jc'] ?? '') : '';
            }
        }
        if ($jc === '') {
            $jc = (string) Db::name('config')->where('name', 'web_site_jc')->value('value');
        }
        return $jc ?: '网程聚合API';
    }
}
