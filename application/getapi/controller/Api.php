<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 前台API详情页（文档 + 在线测试）
// +----------------------------------------------------------------------
namespace app\getapi\controller;

use app\common\controller\Homebase;
use app\getapi\model\GetapiAppProduct;
use app\getapi\model\GetapiProduct;
use app\getapi\model\GetapiProductGroup;
use app\getapi\service\DocService;
use app\getapi\service\GatewayService;
use app\member\service\User;
use think\Db;

class Api extends Homebase
{
    /**
     * 接口详情 /docs/api/{jk_mark}
     */
    public function detail()
    {
        $jkMark = $this->request->param('jk_mark', '');
        $product = GetapiProduct::where('jk_mark', $jkMark)->where('status', 1)->find();
        if (!$product) {
            $this->error404('接口不存在或已下架');
        }

        // 解析 api_field JSON
        $doc = [];
        if ($product['api_field']) {
            $doc = json_decode($product['api_field'], true);
            if (!is_array($doc)) $doc = [];
        }

        // 过滤隐藏字段：隐藏字段不在文档和在线测试中显示
        if (isset($doc['params']) && is_array($doc['params'])) {
            $doc['params'] = array_values(array_filter($doc['params'], function ($p) {
                return empty($p['hidden']);
            }));
        }
        if (isset($doc['returns']) && is_array($doc['returns'])) {
            $doc['returns'] = array_values(array_filter($doc['returns'], function ($r) {
                return empty($r['hidden']);
            }));
        }

        // 任务类判定（2026-11-19 异步响应改造）：notice_api=1 即任务类，
        // 提交响应固定 3 字段，returns 声明的是 taskresult 信封中 returns_data 的业务字段
        $isAsync = (int) ($product['notice_api'] ?? 0) === 1;

        // 价格显示：按计费模式格式化（4位小数去尾零）
        $priceMode = isset($product['price_mode']) ? $product['price_mode'] : 'per_call';
        if ($priceMode === 'per_upstream_cost') {
            // 按量后付费：价格区域固定显示「按量付费」，不再读 price_des。
            // 后付费的对客价随上游真实用量浮动，任何写死的单价文案都必然与实扣不符；
            // 具体档位单价改由下方「计费规则」表（price_rules，源自 billing.py）呈现。
            $priceText = '按量付费';
        } else {
            $priceVal = (float) ($product['price'] ?? 0);
            $priceFormatted = rtrim(rtrim(number_format($priceVal, 4, '.', ''), '0'), '.');
            $unitMap = [
                'per_call'        => '元/每次',
                'per_input_chars' => '元/百字符',
                'per_image'       => '元/张',
                'per_page'        => '元/页',
                'per_second'      => '元/秒',
                'per_size'        => '元/100kb',
            ];
            $unit = isset($unitMap[$priceMode]) ? $unitMap[$priceMode] : '元/每次';
            $priceText = $priceFormatted . ' ' . $unit;
        }
        $priceYuan = $priceText;

        // 详情页「计费规则」档位表：同步自上游 billing.py 派生的 price_rules。
        // 解析失败/未同步时为 []，模板据此整块不渲染，不会给用户对出一张空表或假价。
        $priceRules = json_decode((string) ($product['price_rules'] ?? ''), true);
        if (!is_array($priceRules)) {
            $priceRules = [];
        }

        // 按量付费预付点数：接口级配置 yzn_getapi_product.prepay_point，口径与 GatewayService 转发前原子预扣一致（0=未配置，该接口禁调，前台不展示预扣提示）。
        $prepayPoint = (float) ($product['prepay_point'] ?? 0);

        // FAQ 问答对：faq_json 存 JSON 字符串（问题 q / 回答 a 的对象数组），解码口径与 CMS 文章详情页保持一致；
        // 解析失败或为空时给空数组，模板据此整块不渲染。
        $faqList = [];
        if (!empty($product['faq_json'])) {
            $faqRaw = json_decode((string) $product['faq_json'], true);
            if (is_array($faqRaw)) {
                foreach ($faqRaw as $faqItem) {
                    if (!is_array($faqItem)) {
                        continue;
                    }
                    $faqQ = !empty($faqItem['q']) ? $faqItem['q'] : (!empty($faqItem['question']) ? $faqItem['question'] : '');
                    $faqA = !empty($faqItem['a']) ? $faqItem['a'] : (!empty($faqItem['answer']) ? $faqItem['answer'] : '');
                    if ($faqQ === '' && $faqA === '') {
                        continue;
                    }
                    $faqList[] = ['q' => $faqQ, 'a' => $faqA];
                }
            }
        }

        // 标签：tags 存英文逗号分隔的关键词串（由 ProductSyncService 从上游同步），拆成列表供模板渲染成可点标签。
        $tagList = [];
        foreach (explode(',', (string) ($product['tags'] ?? '')) as $tagItem) {
            $tagItem = trim($tagItem);
            if ($tagItem !== '') {
                $tagList[] = $tagItem;
            }
        }

        // 生成调用示例（登录态用真实域名；凭证一律用占位符，不把真实 key 写进 HTML）
        $params  = isset($doc['params']) ? $doc['params'] : [];
        $domain  = config('web_site_apiym');

        // 登录态判断（在线测试需要）
        $auth    = User::instance();
        $token   = $this->request->server('HTTP_TOKEN', $this->request->request('token', \think\facade\Cookie::get('token')));
        if ($token) {
            $auth->init($token);
        }
        $isLogin = $auth->isLogin();
        $uid     = $isLogin ? (int) $auth->id : 0;

        $phpCode  = DocService::phpExample($product['jk_mark'], $params, $domain);
        $curlCode = DocService::curlExample($product['jk_mark'], $params, $domain);
        $pyCode   = DocService::pythonExample($product['jk_mark'], $params, $domain);

        // 生成 JSON 请求示例（MINOR-1: 使用 json_encode 防止特殊字符破坏 JSON）
        // 只放业务参数：凭证走 Header，不支持把 appkey 塞进 JSON body（两侧同口径），
        // 旧的 pid/sign 两个鉴权字段已随静态签名下线删除。
        $reqObj = [];
        foreach ($params as $p) {
            $name = isset($p['name']) ? $p['name'] : 'param';
            $desc = isset($p['desc']) ? $p['desc'] : '';
            $reqObj[$name] = $desc;
        }
        $reqJson = json_encode($reqObj, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        // 生成 JSON 响应示例：调用成功统一为固定骨架（data 内字段已在上方表格列出，
        // 示例不再展开，避免与表格重复；同步/异步提交/taskresult 三处同口径，2026-11-19）
        $successJson = "{\n  \"code\": 0,\n  \"desc\": \"success\",\n  \"data\": { ... },\n  \"request_id\": \"abc123...\"\n}";

        // taskresult 响应示例：任务类接口（notice_api=1）同样用固定骨架，
        // 信封 9 字段与 returns_data 业务字段已在「业务响应字段-异步」表格列出
        $asyncExampleJson = $isAsync ? $successJson : '';

        // 登录态附加信息：本接口订阅状态（uid 维度）、收藏状态
        $isSubscribed  = 0;
        $isFavorited   = 0;
        if ($isLogin) {
            $isSubscribed = GetapiAppProduct::where('uid', $uid)
                ->where('product_id', $product['id'])
                ->where('audit_status', 1)
                ->find() ? 1 : 0;
            $isFavorited = Db::name('favorite')->where('tid', 'getapi-' . $product['id'])->where('uid', $uid)->find() ? 1 : 0;
        }

        // 查询该接口所属的接口组（product_ids 存储 jk_mark，用 FIND_IN_SET 匹配）
        $jkMark = $product['jk_mark'];
        $groups = GetapiProductGroup::whereRaw("FIND_IN_SET('" . addslashes($jkMark) . "', product_ids)")->select();
        $groupProducts = [];
        if ($groups) {
            $allMarks = [];
            foreach ($groups as $g) {
                $marks = array_filter(explode(',', $g['product_ids']), 'strlen');
                foreach ($marks as $m) {
                    if ($m !== $jkMark) {
                        $allMarks[] = $m;
                    }
                }
            }
            $allMarks = array_unique($allMarks);
            if (!empty($allMarks)) {
                $groupProducts = GetapiProduct::where('jk_mark', 'in', $allMarks)
                    ->where('status', 1)
                    ->field('id,name,jk_mark,description,icon')
                    ->select();
            }
        }

        // SEO：优先使用数据库 SEO 字段，回退到自动拼接
        $seoTitle = !empty($product['seo_title'])
            ? $product['seo_title']
            : $product['name'] . ' - API文档';
        $seoKeyword = !empty($product['seo_keywords'])
            ? $product['seo_keywords']
            : $product['name'] . ',API接口';
        $seoDesc = !empty($product['seo_description'])
            ? $product['seo_description']
            : mb_substr(strip_tags($product['description']), 0, 150);

        // 结构化数据：接口实体（SoftwareApplication）+ FAQPage，供搜索结果富摘要使用
        $productUrl = 'https://' . config('web_site_xtym') . '/docs/api/' . $product['jk_mark'];
        $schemaGraph = [[
            '@type'               => 'SoftwareApplication',
            'name'                => $product['name'],
            'description'         => $seoDesc,
            'url'                 => $productUrl,
            'applicationCategory' => 'DeveloperApplication',
            'operatingSystem'     => 'All',
        ]];
        // 按量后付费不写死单价（对客价随上游用量浮动）
        if ($priceMode !== 'per_upstream_cost') {
            $schemaGraph[0]['offers'] = [
                '@type'         => 'Offer',
                'price'         => rtrim(rtrim(number_format((float) ($product['price'] ?? 0), 4, '.', ''), '0'), '.'),
                'priceCurrency' => 'CNY',
            ];
        }
        if (!empty($faqList)) {
            $faqEntities = [];
            foreach ($faqList as $faq) {
                if ($faq['q'] === '' || $faq['a'] === '') {
                    continue;
                }
                $faqEntities[] = [
                    '@type'          => 'Question',
                    'name'           => $faq['q'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['a']],
                ];
            }
            if (!empty($faqEntities)) {
                $schemaGraph[] = ['@type' => 'FAQPage', 'mainEntity' => $faqEntities];
            }
        }

        $seo = [
            'title'         => $seoTitle,
            'keyword'       => $seoKeyword,
            'description'   => $seoDesc,
            'canonical_url' => $productUrl,
            // 不设 og_image：product.icon 存的是 FontAwesome 图标类名（fa-xxx）而非图片路径，
            // 直接拼接会产出 https://域名fa-xxx 这种无效 URL，交由 header_common 回退站点 logo
            'schema_json'   => json_encode(['@context' => 'https://schema.org', '@graph' => $schemaGraph], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'breadcrumb'    => [
                ['name' => '首页', 'url' => '/'],
                ['name' => 'API市场', 'url' => '/docs'],
                ['name' => $product['name'], 'url' => '/docs/api/' . $product['jk_mark']],
            ],
        ];
        include_once ROOT_PATH . "application/inc.php";
        $this->assign([
            '_W'      => $_W,
            '_G'      => $_G,
            'SEO'     => $seo,
            'product' => $product,
            'doc'     => $doc,
            'phpCode' => $phpCode,
            'curlCode' => $curlCode,
            'pyCode'  => $pyCode,
            'isLogin' => $isLogin,
            'isSubscribed'     => $isSubscribed,
            'isFavorited'      => $isFavorited,
            'domain'           => $domain,
            'reqJson'          => $reqJson,
            'successJson'      => $successJson,
            'asyncExampleJson' => $asyncExampleJson,
            'isAsync'          => $isAsync,
            'priceYuan'        => $priceYuan,
            'priceRules'       => $priceRules,
            'prepayPoint'      => $prepayPoint,
            'faq_list'         => $faqList,
            'tag_list'         => $tagList,
            'groupProducts'    => $groupProducts,
        ]);
        return $this->fetch('api/detail');
    }

    /**
     * 收藏/取消收藏接口（POST /docs/api/favorite）
     * 复用收藏插件 yzn_favorite 表，tid 格式 getapi-{接口ID}
     */
    public function favorite()
    {
        $auth  = User::instance();
        $token = $this->request->server('HTTP_TOKEN', $this->request->request('token', \think\facade\Cookie::get('token')));
        if (!$token || !$auth->init($token) || !$auth->isLogin()) {
            $this->error('请先登录！');
        }
        // CSRF 防护：校验 Referer 是否来自同域
        $referer = $this->request->header('referer', '');
        if ($referer) {
            $host = $this->request->host();
            $parsed = parse_url($referer);
            $refHost = isset($parsed['host']) ? $parsed['host'] : '';
            if (strcasecmp($host, $refHost) !== 0) {
                $this->error('非法请求来源');
            }
        }
        $productId = $this->request->param('product_id/d', 0);
        $product   = GetapiProduct::where('id', $productId)->where('status', 1)->find();
        if (!$product) {
            $this->error('接口不存在或已下架');
        }
        $tid    = 'getapi-' . $productId;
        $uid    = (int) $auth->id;
        $exists = Db::name('favorite')->where('tid', $tid)->where('uid', $uid)->find();
        if ($exists) {
            Db::name('favorite')->where('id', $exists['id'])->delete();
            $this->success('已取消收藏', null, ['favorited' => 0]);
        }
        Db::name('favorite')->insert([
            'tid'         => $tid,
            'uid'         => $uid,
            'title'       => $product['name'],
            'create_time' => time(),
        ]);
        $this->success('收藏成功', null, ['favorited' => 1]);
    }

    /**
     * 在线测试代理（POST /docs/api/test?jk_mark=xxx）
     * 登录用户免手写凭证：服务端确认其已生成主key 后走受信通道（真实扣点）
     */
    public function test()
    {
        $json = function ($code, $desc, $data = null) {
            return json(['code' => $code, 'desc' => $desc, 'data' => $data]);
        };

        // 登录校验
        $auth  = User::instance();
        $token = $this->request->server('HTTP_TOKEN', $this->request->request('token', \think\facade\Cookie::get('token')));
        if (!$token || !$auth->init($token) || !$auth->isLogin()) {
            return $json(40106, '请先登录后再使用在线测试');
        }
        $uid = (int) $auth->id;

        // 用户级主key（从 member_api 表查询）
        $apiRecord = Db::name('member_api')->where('uid', $uid)->find();
        if (empty($apiRecord['appkey'])) {
            return $json(40101, '尚未生成主key，请先前往用户中心「API设置 - 主key」生成');
        }

        $jkMark = trim($this->request->param('jk_mark', ''));
        $product = GetapiProduct::where('jk_mark', $jkMark)->where('status', 1)->find();
        if (!$product) {
            return $json(40302, '接口不存在或已下架');
        }

        // 订阅检查已移除：交由 GatewayService::process() 统一处理（含 adj_api_open 自动添加）

        // 业务参数：前端发送 Content-Type: application/json + JSON.stringify(params)
        // ThinkPHP 的 post() 仅解析 form-urlencoded / multipart，不解析 JSON body
        // 因此需从原始请求体手动解析，否则所有业务参数会丢失
        $contentType = $this->request->contentType() ?: '';
        if (stripos($contentType, 'application/json') !== false) {
            $rawBody = $this->request->getContent();
            $bizParams = json_decode($rawBody, true);
            if (!is_array($bizParams)) {
                $bizParams = [];
            }
        } else {
            $bizParams = $this->request->post();
            if (!is_array($bizParams)) {
                $bizParams = [];
            }
        }
        // 剔除凭证字段防止伪造（pid/sign 已不是鉴权字段，仍剔除以防混进上游入参）
        foreach (['pid', 'sign', 'appkey', 'dep_key', 'token'] as $k) {
            unset($bizParams[$k]);
        }

        // 【2026-11-27 移除 URL→裸base64 自动转换层】
        // 旧便利层把非 *url 参数里的 http(s) 值下载后替换为「无前缀裸 base64」，
        // 但上游统一文件契约（resolve_file_param）只认三形态：
        //   公网URL / data URI base64（data: 开头）/ file_id（fileid_ 开头）
        // 裸 base64 不在其列 → pdfcompare 等所有文件类接口在线测试填 URL 一律 40002
        // 「file 参数格式无法识别」（事故 request_id=5d1731fa85b58be6098b15a75081a412）。
        // 现一律原样透传：上游自己下载 URL（带 SSRF 防护），在线测试与真实 API
        // 走完全相同的参数契约；faceidcompare 等旧接口上游也原生支持 URL 分支。

        // 在线测试走受信通道：已登录校验在上游完成，跳过凭证鉴权与IP白名单
        // （IP白名单用于限制开发者服务器调用，不应拦截网站自身的在线测试）
        $result = GatewayService::handleTrusted($uid, $jkMark, $bizParams, 'test');
        return json($result);
    }
}
