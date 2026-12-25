<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 接口数据同步服务（从上游 /api-sync 拉取并落库）
// | 【为什么抽出来】后台手动同步（Sync 控制器）与计划任务（WcapiSync 命令）
// |   共用同一套同步逻辑，业务实现只此一份；控制器/命令各自只负责读参数与
// |   组织展示文案，避免第三份拷贝漂移。签名/curl 统一交给 PythonSyncClient。
// | 约定：方法不依赖 request、不返回 HTTP 响应；失败抛 \Exception（消息即原
// |   控制器提示文案），成功返回统计数组，由调用方各自拼 success/error/echo。
// +----------------------------------------------------------------------
namespace app\getapi\service;

use app\getapi\library\PythonSyncClient;
use app\getapi\model\GetapiSetting;
use think\Db;
use think\facade\Log;

class ProductSyncService
{
    /**
     * 全量同步分类：按 code 匹配，有则更新无则新增
     * @return array ['added' => int, 'updated' => int]
     * @throws \Exception 拉取失败或无数据
     */
    public static function syncCategories()
    {
        $result = PythonSyncClient::get('categories');
        if ($result === false) {
            throw new \Exception('调用 网程聚合数据（www.phpwc.cn）同步接口失败');
        }
        $categories = $result['data'] ?? [];
        if (empty($categories)) {
            throw new \Exception('网程聚合数据 侧无分类数据');
        }

        $added = 0;
        $updated = 0;
        $now = time();

        foreach ($categories as $cat) {
            $code = $cat['code'] ?? '';
            if ($code === '') continue;

            $existing = Db::name('getapi_category')->where('code', $code)->find();
            $data = [
                'name'        => $cat['name'] ?? '',
                'code'        => $code,
                'icon'        => $cat['icon'] ?? '',
                'desc'        => $cat['desc'] ?? '',
                'status'      => intval($cat['status'] ?? 1),
                'listorder'   => intval($cat['listorder'] ?? 0),
                'update_time' => $now,
            ];

            if ($existing) {
                Db::name('getapi_category')->where('id', $existing['id'])->update($data);
                $updated++;
            } else {
                $data['create_time'] = $now;
                Db::name('getapi_category')->insert($data);
                $added++;
            }
        }

        return ['added' => $added, 'updated' => $updated];
    }

    /**
     * 全量同步关联接口组：按 name 匹配，有则更新无则新增
     * @return array ['added' => int, 'updated' => int]
     * @throws \Exception
     */
    public static function syncGroups()
    {
        $result = PythonSyncClient::get('product-groups');
        if ($result === false) {
            throw new \Exception('调用 网程聚合数据（www.phpwc.cn）同步接口失败');
        }
        $groups = $result['data'] ?? [];
        if (empty($groups)) {
            throw new \Exception('网程聚合数据 侧无关联组数据');
        }

        $added = 0;
        $updated = 0;
        $now = time();

        foreach ($groups as $grp) {
            $name = $grp['name'] ?? '';
            if ($name === '') continue;

            $existing = Db::name('getapi_product_group')->where('name', $name)->find();
            $data = [
                'name'        => $name,
                'product_ids' => $grp['product_ids'] ?? '',
                'update_time' => $now,
            ];

            if ($existing) {
                Db::name('getapi_product_group')->where('id', $existing['id'])->update($data);
                $updated++;
            } else {
                $data['create_time'] = $now;
                Db::name('getapi_product_group')->insert($data);
                $added++;
            }
        }

        return ['added' => $added, 'updated' => $updated];
    }

    /**
     * 增量同步接口：新增本站侧不存在的 jk_mark；已有行按 update_time 比对，
     * 仅当上游 update_time 晚于本地 update_time 才更新（口径同 SkillSyncService：
     * 本地 update_time 记的是「同步时刻」，比较语义 = 「远端是否在我上次同步之后又改过」；
     * 任一侧 update_time 缺失/为 0 时退回更新，宁多改不漏改）；unchanged 跳过；不删除本地行。
     * @param array $groups 要同步的字段分组，如 ['basic','seo','price','other']
     * @return array ['added' => int, 'updated' => int, 'skipped' => int, 'excluded' => int, 'pending_localize' => int]
     * @throws \Exception
     */
    public static function syncProductsIncremental(array $groups)
    {
        $result = PythonSyncClient::get('products');
        if ($result === false) {
            throw new \Exception('调用 网程聚合数据（www.phpwc.cn）同步接口失败');
        }
        $products = $result['data'] ?? [];
        if (empty($products)) {
            throw new \Exception('网程聚合数据 侧无接口数据');
        }

        $codeToId = Db::name('getapi_category')->column('id', 'code');
        // 取 update_time 与计费/媒体字段：update_time 用于跳过未变更行，其余供 applyExistingUpdate 复用
        $existingMap = [];
        foreach (Db::name('getapi_product')->field('id, jk_mark, update_time, price_mode, markup_ratio, prepay_point, media_localized, sync_media_hash')->select() as $r) {
            $existingMap[$r['jk_mark']] = $r;
        }
        // 同步排除（后台「同步排除」配置）：命中的接口一律不落库
        $excludeMap = array_flip(GetapiSetting::getCommaList('sync_exclude_apis'));

        $added = 0;
        $updated = 0;
        $skipped = 0;
        $excluded = 0;
        $now = time();

        foreach ($products as $prod) {
            $jkMark = $prod['jk_mark'] ?? '';
            if ($jkMark === '') continue;
            if (isset($excludeMap[$jkMark])) { $excluded++; continue; }

            $syncFields = self::buildSyncFields($prod, $codeToId, $groups);

            if (isset($existingMap[$jkMark])) {
                $old = $existingMap[$jkMark];
                if (self::skipUnchanged($old, $prod)) {
                    $skipped++;
                    continue;
                }
                self::applyExistingUpdate($old, $syncFields, $groups, $jkMark, $now);
                $updated++;
                continue;
            }

            $syncFields['jk_mark']     = $jkMark;
            $syncFields['create_time'] = $now;
            $syncFields['update_time'] = $now;

            Db::name('getapi_product')->insert($syncFields);
            // 清掉可能存在的「不存在(false)」哨兵，新接口落库后立即可调用
            GatewayService::invalidateProduct($jkMark);
            $added++;
        }

        // 待本地化条数：供 Web 决定是否启动轮询、cron 决定是否循环消费队列
        $pendingLocalize = (int) Db::name('getapi_product')->where('media_localized', 0)->count();
        return ['added' => $added, 'updated' => $updated, 'skipped' => $skipped, 'excluded' => $excluded, 'pending_localize' => $pendingLocalize];
    }

    /**
     * 全量同步接口：有则更新、无则新增、本地多余则删除
     * @param array $groups     要同步的字段分组
     * @param bool  $guardDelete 计划任务场景启用删除护栏（防止上游偶发返回不全导致误删）
     * @return array ['added' => int, 'updated' => int, 'deleted' => int, 'delete_guarded' => bool]
     * @throws \Exception
     */
    public static function syncProductsFull(array $groups, $guardDelete = false)
    {
        $result = PythonSyncClient::get('products');
        if ($result === false) {
            throw new \Exception('调用 网程聚合数据（www.phpwc.cn）同步接口失败');
        }
        $products = $result['data'] ?? [];
        if (empty($products)) {
            throw new \Exception('网程聚合数据 侧无接口数据');
        }

        $codeToId = Db::name('getapi_category')->column('id', 'code');
        // 查出现有产品的计费口径（price_mode/markup_ratio）与媒体指纹，用于同步时检测漂移（F1）与跳过重复本地化
        $existingProducts = [];
        foreach (Db::name('getapi_product')->field('id, jk_mark, price_mode, markup_ratio, prepay_point, media_localized, sync_media_hash')->select() as $r) {
            $existingProducts[$r['jk_mark']] = $r;
        }
        $pyMarks = [];
        // 同步排除（后台「同步排除」配置）：命中的接口不新增/不更新，且本地已有记录不参与删除
        $excludeMap = array_flip(GetapiSetting::getCommaList('sync_exclude_apis'));
        $now = time();

        $added = 0;
        $updated = 0;
        $excluded = 0;

        foreach ($products as $prod) {
            $jkMark = $prod['jk_mark'] ?? '';
            if ($jkMark === '') continue;
            if (isset($excludeMap[$jkMark])) { $excluded++; continue; }
            $pyMarks[] = $jkMark;

            $syncFields = self::buildSyncFields($prod, $codeToId, $groups);

            if (isset($existingProducts[$jkMark])) {
                self::applyExistingUpdate($existingProducts[$jkMark], $syncFields, $groups, $jkMark, $now);
                $updated++;
            } else {
                $syncFields['jk_mark'] = $jkMark;
                $syncFields['create_time'] = $now;
                $syncFields['update_time'] = $now;
                Db::name('getapi_product')->insert($syncFields);
                GatewayService::invalidateProduct($jkMark);
                $added++;
            }
        }

        // 本站有但上游无 → 删除（排除名单内的接口剔除，排除即“不托管”，不应被删）
        $deleted = 0;
        $deleteGuarded = false;
        $keepMarks = array_merge($pyMarks, array_keys($excludeMap));
        if (!empty($keepMarks)) {
            // 取 id => jk_mark 映射：删除后需按标识失效网关缓存
            $toDeleteRows = Db::name('getapi_product')
                ->whereNotIn('jk_mark', $keepMarks)
                ->column('jk_mark', 'id');
            $toDelete = array_keys($toDeleteRows);
            $toDeleteCount = count($toDelete);
            $localTotal = count($existingProducts);

            // 计划任务护栏：本地产品较多时，一次性删除占比过高视为上游返回异常，跳过删除只告警
            if ($guardDelete && $toDeleteCount > 0 && $localTotal > 20) {
                $safeRatio = (float) GetapiSetting::get('sync_full_delete_safe_ratio', 0.3);
                if ($safeRatio <= 0 || $safeRatio > 1) { $safeRatio = 0.3; }
                if ($toDeleteCount / $localTotal > $safeRatio) {
                    $deleteGuarded = true;
                    Log::warning("WcapiSync 全量删除护栏触发：本地 {$localTotal} 条，待删 {$toDeleteCount} 条，超过安全比例 {$safeRatio}，本次跳过删除");
                    $toDeleteCount = 0;
                }
            }

            if ($toDeleteCount > 0) {
                $deleted = Db::name('getapi_product')->where('id', 'in', $toDelete)->delete();
                // 被删接口若仍留在缓存里，最长 5 分钟内还可被调用扣费，必须同步失效
                foreach ($toDeleteRows as $delMark) {
                    GatewayService::invalidateProduct($delMark);
                }
            }
        }

        // 待本地化条数：供 Web 决定是否启动轮询、cron 决定是否循环消费队列
        $pendingLocalize = (int) Db::name('getapi_product')->where('media_localized', 0)->count();
        return ['added' => $added, 'updated' => $updated, 'deleted' => $deleted, 'excluded' => $excluded, 'delete_guarded' => $deleteGuarded, 'pending_localize' => $pendingLocalize];
    }

    // ==================== 私有：字段构建 ====================

    /**
     * 增量跳过判定（与 SkillSyncService::skipUnchanged 同口径）：
     * 上游 update_time 未晚于本地 update_time → 本行未变更，不更新。
     * 任一侧 update_time 缺失/为 0（历史数据或 payload 未带该列）→ 不跳过，宁多改不漏改。
     * 注意：本地 update_time 只由本服务同步时写入（MediaLocalizer 等不碰它），
     * 故比较语义是「远端是否在我上次同步之后又改过」。
     * @param array $existing 本地行
     * @param array $prod     上游行
     * @return bool
     */
    private static function skipUnchanged($existing, $prod)
    {
        if (!$existing) {
            return false;
        }
        $remote = intval($prod['update_time'] ?? 0);
        $local  = intval($existing['update_time'] ?? 0);
        if ($remote <= 0 || $local <= 0) {
            return false;
        }
        return $remote <= $local;
    }

    /**
     * 对已存在的本地接口行应用同步字段（全量/增量共用）：
     * F1 计费漂移留痕 → 媒体指纹未变时跳过重复本地化 → 落库 → 网关缓存失效。
     * 调用方负责计数（updated++）。
     * @param array  $old        本地行（id/jk_mark/price_mode/markup_ratio/prepay_point/media_localized/sync_media_hash）
     * @param array  $syncFields buildSyncFields 产物
     * @param array  $groups     选中分组
     * @param string $jkMark     接口标识
     * @param int    $now        本次同步时刻（写入 update_time）
     */
    private static function applyExistingUpdate($old, $syncFields, $groups, $jkMark, $now)
    {
        $syncFields['update_time'] = $now;
        // F1：price 组同步时检测计费口径漂移（本站后台被手动改过 / 上游侧变更），
        // 留痕便于排查「两侧 price_mode 不一致导致的静默漏账」；最终以上游 below_set 为准覆盖
        if (in_array('price', $groups, true)) {
            if (isset($syncFields['price_mode']) && (string) $old['price_mode'] !== (string) $syncFields['price_mode']) {
                Log::warning("sync drift: {$jkMark} price_mode {$old['price_mode']} -> {$syncFields['price_mode']}");
            }
            if (isset($syncFields['markup_ratio']) && abs((float) $old['markup_ratio'] - (float) $syncFields['markup_ratio']) > 0.0001) {
                Log::warning("sync drift: {$jkMark} markup_ratio {$old['markup_ratio']} -> {$syncFields['markup_ratio']}");
            }
            if (isset($syncFields['prepay_point']) && abs((float) $old['prepay_point'] - (float) $syncFields['prepay_point']) > 0.0001) {
                Log::warning("sync drift: {$jkMark} prepay_point {$old['prepay_point']} -> {$syncFields['prepay_point']}");
            }
        }
        // 正文/封面自上次同步以来未变且已本地化 → 不动 content/cover/标记，
        // 避免把已本地化路径覆盖回远程 URL 再重下一遍（防盗链窗口 + 无谓流量）
        if (in_array('basic', $groups, true)
            && isset($syncFields['sync_media_hash'])
            && (int) $old['media_localized'] === 1
            && (string) ($old['sync_media_hash'] ?? '') === (string) $syncFields['sync_media_hash']) {
            unset($syncFields['content'], $syncFields['cover_image'],
                  $syncFields['media_localized'], $syncFields['sync_media_hash']);
        }
        Db::name('getapi_product')->where('id', $old['id'])->update($syncFields);
        // 同步可能改写价格/计费模式/预扣额/上下架状态，落库即失效网关缓存，
        // 否则最长 5 分钟仍按旧价扣费（无条件失效：逐字段比对得不偿失，
        // 代价仅是该接口下一次调用多一次索引查询）
        GatewayService::invalidateProduct($jkMark);
    }

    /**
     * 根据选中的分组构建同步字段数组
     * @param array $prod      上游产品原始数据
     * @param array $codeToId  分类 code→本地 id 映射
     * @param array $groups    选中分组 ['basic','seo','price','other']
     * @return array
     */
    private static function buildSyncFields($prod, $codeToId, $groups)
    {
        $categoryCode = $prod['category_code'] ?? '';
        $categoryId = isset($codeToId[$categoryCode]) ? intval($codeToId[$categoryCode]) : 0;

        $fields = [
            'category_id' => $categoryId,
            'status'      => self::mapStatus($prod['status'] ?? 1),
            'mcp_enabled' => intval($prod['mcp_enabled'] ?? 1),
        ];

        // 基本信息
        if (in_array('basic', $groups)) {
            $fields['name']         = $prod['name'] ?? '';
            $fields['api_field']    = $prod['api_field'] ?? '';
            $fields['description']  = $prod['description'] ?? '';
            $fields['content']      = $prod['content'] ?? '';   // 原样保留远程 URL（不下载，避免同步超时）
            // 文档补充说明（上游后台专用，本站后台不可编辑/不可见），随 basic 组同步
            $fields['doc_describe'] = (string) ($prod['doc_describe'] ?? '');
            $fields['icon']         = $prod['icon'] ?? '';
            // 封面图：同步不做兜底（为空保持空，兜底只在上游/本站编辑保存时发生）
            $fields['cover_image']     = $prod['cover_image'] ?? '';
            // 写了正文/封面 → 重新进入本地化队列，由 Web 轮询 / cron 分批转存为本地文件
            $fields['media_localized'] = 0;
            // Python 侧正文+封面指纹：本地已本地化且本指纹未变时，调用方会跳过正文覆盖与重新入队
            // （否则每次全量同步都会把已本地化路径刷回远程 URL 并重新下载一遍）
            $fields['sync_media_hash'] = md5($fields['content'] . '|' . $fields['cover_image']);
            $fields['notice_api']   = intval($prod['notice_api'] ?? 0);
            $fields['log_disabled'] = intval($prod['log_disabled'] ?? 0);
            $fields['subsidiary']   = intval($prod['subsidiary'] ?? 0);
        }

        // SEO信息
        if (in_array('seo', $groups)) {
            $fields['seo_title']       = $prod['seo_title'] ?? '';
            $fields['seo_keywords']    = $prod['seo_keywords'] ?? '';
            $fields['seo_description'] = $prod['seo_description'] ?? '';
            $fields['ai_summary']      = $prod['ai_summary'] ?? '';
            $fields['faq_json']        = $prod['faq_json'] ?? '';
            $fields['tags']            = $prod['tags'] ?? '';
        }

        // 价格信息（来自上游 below_set 展开字段，禁止同步 call_price）
        if (in_array('price', $groups)) {
            $fields['price_mode'] = $prod['price_mode'] ?? 'per_call';
            $fields['price'] = floatval($prod['price_yuan'] ?? 0);
            $mr = floatval($prod['markup_ratio'] ?? 1);
            $fields['markup_ratio'] = $mr > 0 ? $mr : 1.0;   // ≤0 守卫，与 Product.php 后台一致，防静默免费
            // 预扣点数金额（per_upstream_cost 专用，源自 below_set.prepay_point）：0 也照写，
            // 以下发为准；未配置的按量接口会被网关拒调（需到 网程聚合数据 后台或本后台补配）。
            $pp = floatval($prod['prepay_point'] ?? 0);
            $fields['prepay_point'] = sprintf('%.4f', $pp > 0 ? $pp : 0);
            $fields['price_des'] = $prod['price_des'] ?? '';
            // 后付费档位展示（源自上游 billing.py 派生）：前台详情页「计费规则」表读它。
            // 上游下发已是 JSON 串，原样存；空值也照写，否则档位被删后本地会残留旧价。
            $fields['price_rules'] = (string) ($prod['price_rules'] ?? '');
        }

        // 其他信息
        if (in_array('other', $groups)) {
            $fields['is_hot'] = intval($prod['is_hot'] ?? 0);
        }

        return $fields;
    }

    /**
     * 将上游侧 status 值映射为本站侧整数状态
     * apicontrol_list.status 为 VARCHAR('enabled'/'disabled')，getapi_product.status 为 TINYINT(1/0)
     * 兼容两种格式：字符串 'enabled'/'disabled' 或整数 1/0
     */
    private static function mapStatus($raw)
    {
        if ($raw === 'enabled' || $raw === 1 || $raw === '1') return 1;
        return 0;
    }
}
