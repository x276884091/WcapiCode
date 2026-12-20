<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

namespace app\getapi\service;

/**
 * 后付费留存判据的唯一实现：自动清理、手动清空和扣费流水清理共用。
 * 调用失败不等于没有上游成本，因此未结算流水一律保留，不按 code 分流。
 */
class PostpaidRetention
{
    public static function callLogDeletable(array $row): bool
    {
        return !((string) ($row['price_mode'] ?? '') === 'per_upstream_cost'
            && (int) ($row['point_status'] ?? 0) === 0);
    }

    public static function protectCallLogQuery($query)
    {
        $prefix = self::prefix();
        return $query
            ->whereRaw("NOT (`price_mode` = 'per_upstream_cost' AND `point_status` = 0)")
            ->whereRaw("NOT EXISTS (SELECT 1 FROM `{$prefix}getapi_postpaid_intent` `pi` "
                . "WHERE `pi`.`request_id` = `{$prefix}getapi_log`.`request_id` "
                . "AND `pi`.`status` NOT IN ('settled','expired'))");
    }

    public static function protectSpendQuery($query)
    {
        $prefix = self::prefix();
        $notes = "`{$prefix}pay_fund_log`.`notes`";
        $orderNo = "CASE WHEN {$notes} LIKE '%订单号：%' THEN "
            . "TRIM(SUBSTRING_INDEX(SUBSTRING_INDEX({$notes}, '订单号：', -1), '，', 1)) "
            . "ELSE '' END";
        return $query->whereRaw("({$notes} NOT LIKE '后付费补扣:%' OR ({$orderNo} <> '' AND EXISTS ("
            . "SELECT 1 FROM `{$prefix}getapi_postpaid_bill` `pb` "
            . "WHERE `pb`.`spend_order_no` = {$orderNo} "
            . "AND `pb`.`settle_status` = 'settled')))")
            // 未退款成功的预扣 PP 流水同样保留：退款 CAS 成功会把 prepay_point 清零，
            // 故 prepay_point>0 且非 settled 精确等价「预扣尚未退回/尚未结算」。
            // 无订单号的流水不参与 intent 关联，避免异常空单号 intent 锁死全部无单号流水。
            ->whereRaw("({$orderNo} = '' OR NOT EXISTS (SELECT 1 FROM `{$prefix}getapi_postpaid_intent` `pi` "
                . "WHERE `pi`.`prepay_order_no` = {$orderNo} "
                . "AND `pi`.`prepay_point` > 0 AND `pi`.`status` <> 'settled'))");
    }

    public static function protectIntentQuery($query)
    {
        return $query->where('status', 'IN', ['settled', 'expired']);
    }

    // F8：nonce 仅防 ±300s 重放，30 天留存纯审计；过期即可删，无资金关联、无需守卫。
    // 与 上游 cleanup_postpaid_nonce.py 同口径（用户 2026-11-30 批准）。
    public static function nonceCleanupQuery($query)
    {
        return $query->where('created_at', '<', time() - 30 * 86400);
    }

    // 账单只删已结算行；留存必须长于 pay_fund_log（365天）：
    // protectSpendQuery 靠「存在已结算账单」放行后付费补扣流水，账单先删会让流水被永久保护。
    // 400 = 365 + 35 天缓冲，覆盖结算时差与执行顺序边缘；created_at 是 datetime，按字符串比较。
    public static function billCleanupQuery($query)
    {
        return $query->where('settle_status', 'settled')
            ->where('created_at', '<', date('Y-m-d H:i:s', time() - 400 * 86400));
    }

    private static function prefix(): string
    {
        return (string) config('database.prefix');
    }
}
