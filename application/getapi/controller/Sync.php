<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 接口同步（后台） — 从 PythonCode 侧拉取数据同步到 PhpCode 侧
// | 纯同步逻辑已下沉到 ProductSyncService（与计划任务 WcapiSync 共用同一实现），
// | 本控制器只负责：读 request 参数分组 + 组织展示文案 + HTTP 响应。
// +----------------------------------------------------------------------
namespace app\getapi\controller;

use app\common\controller\Adminbase;
use app\getapi\model\GetapiSetting;
use app\getapi\service\MediaLocalizer;
use app\getapi\service\ProductSyncService;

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
     * 增量同步接口（仅新增 PhpCode 侧不存在的）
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
        return $this->success("接口增量同步完成：新增 {$r['added']} 条，跳过 {$r['skipped']} 条（{$groupLabel}）{$tip}", null, ['pending_localize' => $pending]);
    }

    /**
     * 全量同步接口（PhpCode 有则更新，无则新增，PythonCode 无则停用/删除）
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
        return $this->success("接口全量同步完成：新增 {$r['added']} 条，更新 {$r['updated']} 条，删除 {$r['deleted']} 条（{$groupLabel}）{$tip}", null, ['pending_localize' => $pending]);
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

    // ===================== 私有：请求参数与文案 =====================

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
