<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 接口同步（后台） — 从上游侧拉取数据同步到本站侧
// | 纯同步逻辑已下沉到 ProductSyncService（与计划任务 WcapiSync 共用同一实现），
// | 本控制器只负责：读 request 参数分组 + 组织展示文案 + HTTP 响应。
// +----------------------------------------------------------------------
namespace app\getapi\controller;

use app\common\controller\Adminbase;
use app\getapi\model\GetapiSetting;
use app\getapi\service\MediaLocalizer;
use app\getapi\service\ProductSyncService;
use app\getapi\service\SyncRewriter;
use app\skill\service\SkillSyncService;

class Sync extends Adminbase
{
    /**
     * 同步页面
     */
    public function index()
    {
        return $this->fetch();
    }

    // ===================== 同步 Action =====================

    /**
     * 全量同步分类
     */
    public function syncCategory()
    {
        try {
            $r = ProductSyncService::syncCategories();
        } catch (\Exception $e) {
            return $this->error($e->getMessage());
        }
        return $this->success("分类同步完成：新增 {$r['added']} 条，更新 {$r['updated']} 条");
    }

    /**
     * 增量同步接口（新增本地缺失的，并更新上游 update_time 晚于本地的变更项）
     */
    public function syncProductIncremental()
    {
        $groups = $this->parseSyncGroups();
        try {
            $r = ProductSyncService::syncProductsIncremental($groups);
        } catch (\Exception $e) {
            return $this->error($e->getMessage());
        }
        $groupLabel = $this->groupsLabel($groups);
        $pending = (int) ($r['pending_localize'] ?? 0);
        $tip = $pending > 0 ? "，待本地化 {$pending} 条" : '';
        $exTip = !empty($r['excluded']) ? "，排除 {$r['excluded']} 条" : '';
        // 接口同步不再触发表字段改写（2026-11-21 定稿：只改技能包 manifest.json）；本地化仍按 pending_localize 启轮询
        $data = [
            'pending_localize' => $pending,
        ];
        return $this->success("接口增量同步完成：新增 {$r['added']} 条，更新 {$r['updated']} 条，跳过 {$r['skipped']} 条{$exTip}（{$groupLabel}）{$tip}", null, $data);
    }

    /**
     * 全量同步接口（本站有则更新，无则新增，上游无则停用/删除）
     * 手动场景不加删除护栏（guardDelete=false），计划任务才加。
     */
    public function syncProductFull()
    {
        $groups = $this->parseSyncGroups();
        try {
            $r = ProductSyncService::syncProductsFull($groups, false);
        } catch (\Exception $e) {
            return $this->error($e->getMessage());
        }
        $groupLabel = $this->groupsLabel($groups);
        $pending = (int) ($r['pending_localize'] ?? 0);
        $tip = $pending > 0 ? "，待本地化 {$pending} 条" : '';
        $exTip = !empty($r['excluded']) ? "，排除 {$r['excluded']} 条" : '';
        $data = [
            'pending_localize' => $pending,
        ];
        return $this->success("接口全量同步完成：新增 {$r['added']} 条，更新 {$r['updated']} 条，删除 {$r['deleted']} 条{$exTip}（{$groupLabel}）{$tip}", null, $data);
    }

    /**
     * 全量同步关联接口组
     */
    public function syncProductGroup()
    {
        try {
            $r = ProductSyncService::syncGroups();
        } catch (\Exception $e) {
            return $this->error($e->getMessage());
        }
        return $this->success("关联组同步完成：新增 {$r['added']} 条，更新 {$r['updated']} 条");
    }

    /**
     * 媒体本地化批次（前端轮询消费 media_localized=0 队列）
     * 每批处理 N 条（GetapiSetting sync_localize_batch_size，?limit= 可覆盖，钳制 1~50）。
     * 同步只写库不下载，本地化拆成独立批次：避免单请求下载大量媒体超时。
     * 用 raw json 返回（不走 success），避免轮询频繁写 Adminlog。
     */
    public function localizeMedia()
    {
        $limit = (int) GetapiSetting::get('sync_localize_batch_size', 10);
        $override = $this->request->param('limit/d', 0);
        if ($override > 0) {
            $limit = $override;
        }
        if ($limit < 1) { $limit = 1; }
        if ($limit > 50) { $limit = 50; }
        try {
            $r = MediaLocalizer::localizeBatch($limit);
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '本地化失败：' . $e->getMessage(), 'data' => null]);
        }
        $msg = "本批处理 {$r['processed']} 条，新转存 {$r['files']} 个文件"
            . (($r['reused'] ?? 0) > 0 ? "，复用已有 {$r['reused']} 个" : '')
            . ($r['failed'] > 0 ? "，失败 {$r['failed']}" : '')
            . "，剩余 {$r['remaining']} 条";
        return json(['code' => 1, 'msg' => $msg, 'data' => $r]);
    }

    /**
     * Skill 同步（独立卡片入口，两张卡片共用）：
     * ?mode=full（默认）全量：表全部 upsert + 删除上游不再下发（below_sync=1 或已删除）的行
     *     并清理技能包目录 + 一切有包的 mark 重下（兼作刷正历史数据、重试失败入口）；
     * ?mode=incr 增量：表按 update_time 跳过未变更行，包仅在本地缺包或版本不一致时重下，不删除本地行。
     * 分类+表同步在本请求完成（快），包下载由 syncSkillPackages 分批轮询消费。
     * 删除口径与接口全量同步一致（ProductSyncService）：同步排除名单视为不托管不删；
     * 手动入口不加删除护栏，护栏只在计划任务全量生效。
     */
    public function syncSkill()
    {
        $incremental = $this->request->param('mode', 'full') === 'incr';
        $sk = $this->doSkillSync($incremental);
        if (!$sk['ok']) {
            return $this->error($sk['msg']);
        }
        return $this->success(($incremental ? 'Skill 增量' : 'Skill 全量') . '同步完成：' . $sk['msg'], null, $sk['data']);
    }

    /**
     * Skill 技能包批次（前端轮询消费 skill_sync_pending 队列，每批默认 3 个 mark）
     * 只做下载 zip → 安全解压并整目录替换（改写已移至 syncRewrite 异步消费）。
     * 用 raw json 返回（不走 success），避免轮询频繁写 Adminlog（同 localizeMedia）。
     */
    public function syncSkillPackages()
    {
        $limit = $this->request->param('limit/d', 3);
        if ($limit < 1) { $limit = 1; }
        if ($limit > 10) { $limit = 10; }
        try {
            $r = SkillSyncService::syncPackagesBatch($limit);
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => 'Skill 包同步失败：' . $e->getMessage(), 'data' => null]);
        }
        $msg = "本批处理 {$r['processed']} 个包"
            . ($r['failed'] > 0 ? "，失败 {$r['failed']} 个" : '')
            . "，剩余 {$r['remaining']} 个";
        if (($r['rewrite_warning'] ?? '') !== '') {
            $msg .= '；' . $r['rewrite_warning'];
        }
        return json(['code' => 1, 'msg' => $msg, 'data' => $r]);
    }

    /**
     * 同步后改写批次（前端轮询；与 WcapiSync::runRewrite 共用同一消费函数）
     * 2026-11-21 定稿：只改写技能包内的 manifest.json（数据表字段与其余包文件不参与），
     * 选取条件就一个：「文件内仍含上游源串」，改完自动不再命中 → 幂等、可断点续跑、顺带刷正历史数据。
     * 开关（rewrite_open）关闭时空转返回 code=1（属运营意愿，不当错误），不依赖前端传参。
     * 用 raw json 返回（同 localizeMedia / syncSkillPackages）避免轮询刷 Adminlog。
     */
    public function syncRewrite()
    {
        $limit = SyncRewriter::clampBatch($this->request->param('limit/d', SyncRewriter::DEFAULT_BATCH));
        if (!SyncRewriter::enabled()) {
            return json([
                'code' => 1,
                'msg'  => '同步后改写开关已关闭，本轮不改写',
                'data' => ['processed' => 0, 'remaining' => 0, 'warning' => ''],
            ]);
        }
        try {
            $files = SyncRewriter::runPackageFileBatch($limit);
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '同步改写失败：' . $e->getMessage(), 'data' => null]);
        }
        $processed = (int) $files['processed'];
        $remaining = (int) $files['remaining'];
        $warning   = (string) ($files['warning'] ?? '');
        $msg = "本批改写包内 manifest.json {$processed} 个"
            . ($processed > 0 ? '' : '（无可改内容）')
            . "，剩余约 {$remaining} 个";
        if ($warning !== '') {
            $msg .= '；' . $warning;
        }
        return json([
            'code' => 1,
            'msg'  => $msg,
            'data' => [
                'processed' => $processed,
                'remaining' => $remaining,
                'warning'   => $warning,
            ],
        ]);
    }

    // ===================== 私有：请求参数与文案 =====================

    /**
     * Skill 分类+表同步（全量/增量两张卡片共用）
     * @param bool $incremental 增量语义见 SkillSyncService 类注释
     * @return array ['ok' => bool, 'msg' => string, 'data' => array]
     */
    private function doSkillSync($incremental = false)
    {
        try {
            $c = SkillSyncService::syncClassifies($incremental);
            // 手动同步不加删除护栏（同 syncProductFull 的 false 口径），护栏只在计划任务全量生效
            $s = SkillSyncService::syncSkills($incremental, false);
        } catch (\Exception $e) {
            return ['ok' => false, 'msg' => 'Skill 同步失败：' . $e->getMessage(), 'data' => []];
        }
        return [
            'ok'   => true,
            'msg'  => "Skill 分类新增 {$c['added']} 条、更新 {$c['updated']} 条、跳过 {$c['skipped']} 条；"
                . "Skill 新增 {$s['added']} 条、更新 {$s['updated']} 条、跳过 {$s['skipped']} 条"
                . ($incremental ? '' : "、删除 {$s['deleted']} 条")
                . (!empty($s['excluded']) ? "、排除 {$s['excluded']} 条" : '')
                . "，待下载包 {$s['pending_packages']} 个",
            'data' => [
                'skill_added'       => $s['added'],
                'skill_updated'     => $s['updated'],
                'skill_skipped'     => $s['skipped'],
                'skill_deleted'     => $s['deleted'],
                'pending_packages'  => $s['pending_packages'],
            ],
        ];
    }

    /**
     * 从请求中解析同步字段分组选择
     * 返回选中的分组数组，如 ['basic','seo','price','other']
     * 未传参时默认全选
     */
    private function parseSyncGroups()
    {
        $raw = $this->request->param('groups', '');
        if (is_string($raw)) {
            $raw = $raw !== '' ? explode(',', $raw) : [];
        }
        $allowed = ['basic', 'seo', 'price', 'other'];
        $groups = [];
        foreach ($allowed as $g) {
            if (empty($raw) || in_array($g, $raw)) {
                $groups[] = $g;
            }
        }
        return $groups;
    }

    /**
     * 生成分组中文标签（用于同步结果提示）
     */
    private function groupsLabel($groups)
    {
        $map = ['basic' => '基本信息', 'seo' => 'SEO', 'price' => '价格', 'other' => '其他'];
        $labels = [];
        foreach ($groups as $g) {
            if (isset($map[$g])) $labels[] = $map[$g];
        }
        return implode('+', $labels) ?: '仅状态';
    }
}
