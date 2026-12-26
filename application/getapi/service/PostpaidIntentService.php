<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

namespace app\getapi\service;

use app\getapi\library\PostpaidMoney;
use think\Db;
use think\facade\Log;

/**
 * 后付费调用前意图：结算主体与产品快照的持久化真源。
 *
 * intent 必须在上游调用前提交；getapi_log 可清理或写入失败，不能影响结算主体识别。
 * request_id 全站唯一，重复请求复用原 intent，但 uid/product/jk_mark/price_mode
 * 任一冲突都拒绝，避免把别人的调用挂到同一意图上。
 * prepay_point 记录本次调用预扣点数（冲正算差额的真源，同样不依赖 getapi_log）。
 * prepay_order_no 记录预扣 PP 流水单号（对账资金落点凭据；delta≤0 时账单不写 settle 流水，
 * 靠它把已结算账单关联到预扣流水）。
 * last_error 保留标记 TASK_FAILED_REFUND_MARK 表示异步任务已失败且预扣已全额退还：
 * 迟到账单到达时即使台账行已被 10 天清理，仍按失败全额退还实扣；settle 成功自动清空标记。
 */
class PostpaidIntentService
{
    /** intent.last_error 标记：异步任务失败已全额退款（迟到账单仍按失败全额退；台账清理可放行） */
    const TASK_FAILED_REFUND_MARK = 'async_task_failed_refunded';

    public static function createOrReuse($uid, $productId, $jkMark, $requestId, $priceMode, $prepayPoint = '0.0000', $prepayOrderNo = ''): array
    {
        $uid = (int) $uid;
        $productId = (int) $productId;
        $jkMark = trim((string) $jkMark);
        $requestId = trim((string) $requestId);
        $priceMode = trim((string) $priceMode);
        if ($uid <= 0 || $productId <= 0 || $jkMark === '' || $requestId === '') {
            throw new \InvalidArgumentException('后付费 intent 身份字段不完整', 40001);
        }
        if ($priceMode !== 'per_upstream_cost') {
            throw new \InvalidArgumentException('仅后付费接口可创建 intent', 40001);
        }
        // 预扣金额必须是 4 位定点非负字符串（与 member.point 同口径）
        if (PostpaidMoney::formatDeduct(PostpaidMoney::parseDeduct($prepayPoint)) !== $prepayPoint) {
            throw new \InvalidArgumentException('intent 预扣金额格式无效', 40001);
        }

        $now = time();
        $data = [
            'intent_no' => bin2hex(random_bytes(16)),
            'request_id' => $requestId,
            'uid' => $uid,
            'product_id' => $productId,
            'jk_mark' => $jkMark,
            'price_mode' => $priceMode,
            'status' => 'created',
            'upstream_task_id' => '',
            'bill_no' => '',
            'call_log_id' => 0,
            'prepay_point' => $prepayPoint,
            'prepay_order_no' => substr(trim((string) $prepayOrderNo), 0, 32),
            'last_error' => '',
            'created_at' => $now,
            'updated_at' => $now,
        ];
        try {
            Db::name('getapi_postpaid_intent')->insert($data);
        } catch (\Throwable $e) {
            // 并发同 request_id 只有唯一键胜出；若确实没有原行，保留原始数据库异常。
            $existing = Db::name('getapi_postpaid_intent')
                ->where('request_id', $requestId)->find();
            if (!$existing) {
                throw $e;
            }
        }

        $intent = Db::name('getapi_postpaid_intent')
            ->where('request_id', $requestId)->find();
        if (!$intent) {
            throw new \RuntimeException('后付费 intent 创建后读取失败', 50001);
        }
        self::assertIdentity($intent, $uid, $productId, $jkMark, $priceMode);
        return $intent;
    }

    public static function markStarted(string $intentNo): bool
    {
        return self::transition($intentNo, ['created'], [
            'status' => 'upstream_started',
        ]);
    }

    public static function markFinished(string $intentNo, string $upstreamTaskId): bool
    {
        if ($intentNo === '') {
            return false;
        }
        $upstreamTaskId = substr($upstreamTaskId, 0, 64);
        $changed = self::transition($intentNo, ['upstream_started'], [
            'status' => 'upstream_finished',
            'upstream_task_id' => $upstreamTaskId,
        ]);
        if ($changed) {
            return true;
        }
        // 账单恢复可能先把 started 改为 unknown；相同任务的网关响应可安全完成。
        $intent = Db::name('getapi_postpaid_intent')->where('intent_no', $intentNo)->find();
        if ($intent && (string) $intent['status'] === 'unknown'
            && ((string) $intent['upstream_task_id'] === ''
                || (string) $intent['upstream_task_id'] === $upstreamTaskId)) {
            if (self::transition($intentNo, ['unknown'], [
                'status' => 'upstream_finished', 'upstream_task_id' => $upstreamTaskId,
            ])) {
                return true;
            }
            // 与账单结算竞争时，账单可能已先提交 settled；重新读取后按幂等处理。
            $intent = Db::name('getapi_postpaid_intent')->where('intent_no', $intentNo)->find();
        }
        // settled + bill_no 非空即幂等命中：任务号可能已被账单侧改写，不作否决条件；
        // bill_no 为空的 settled 行属异常数据，不得冒充幂等成功。
        return $intent && (string) $intent['status'] === 'settled'
            && (string) ($intent['bill_no'] ?? '') !== '';
    }

    public static function markFailed(string $intentNo, string $error): bool
    {
        return self::transition($intentNo, ['created', 'upstream_started', 'upstream_finished'], [
            'status' => 'failed',
            'last_error' => mb_substr($error, 0, 255, 'UTF-8'),
        ]);
    }

    public static function attachCallLog(string $intentNo, int $callLogId): bool
    {
        if ($intentNo === '' || $callLogId <= 0) {
            return false;
        }
        $started = false;
        try {
            Db::startTrans();
            $started = true;
            $intent = Db::name('getapi_postpaid_intent')
                ->where('intent_no', $intentNo)->lock(true)->find();
            if (!$intent) {
                Db::rollback();
                return false;
            }
            $boundLogId = (int) ($intent['call_log_id'] ?? 0);
            if ($boundLogId > 0 && $boundLogId !== $callLogId) {
                Db::rollback();
                return false;
            }

            // 若结算先于 finalize，日志结算状态必须与 intent 回填同事务补齐。
            if ((string) $intent['status'] === 'settled') {
                $log = Db::name('getapi_log')->where('id', $callLogId)->lock(true)->find();
                if (!$log || (int) ($log['uid'] ?? 0) !== (int) $intent['uid']
                    || (!empty($log['product_id']) && (int) $log['product_id'] !== (int) $intent['product_id'])
                    || (!empty($log['request_id']) && (string) $log['request_id'] !== (string) $intent['request_id'])) {
                    Db::rollback();
                    return false;
                }
                if ((int) ($log['point_status'] ?? 0) === 0) {
                    $updated = Db::name('getapi_log')->where('id', $callLogId)
                        ->where('point_status', 0)->update(['point_status' => 1]);
                    if ($updated !== 1) {
                        throw new \RuntimeException('迟到调用日志结算状态更新失败', 50001);
                    }
                }
            }
            $updated = Db::name('getapi_postpaid_intent')->where('intent_no', $intentNo)
                ->where('call_log_id', $boundLogId)->update([
                    'call_log_id' => $callLogId,
                    'updated_at' => time(),
                ]);
            if ($updated !== 1) {
                throw new \RuntimeException('调用日志绑定条件更新失败', 50001);
            }
            Db::commit();
            return true;
        } catch (\Throwable $e) {
            if ($started) {
                try {
                    Db::rollback();
                } catch (\Throwable $ignored) {
                }
            }
            return false;
        }
    }

    /**
     * 预扣安全网：账单超 72h 未到达的未闭环 intent，退还预扣并 CAS 置 0。
     * 只退预扣、不改 intent 状态：若极晚账单后续到达，settle 按 delta=实扣−0 全额结算，
     * 净账仍正确（不会双退）；72h 远大于通知重试与查账窗口，误退概率极低。
     * 并发安全：refund 内部 CAS（status+prepay_point 原值）与 settle 行锁互斥，两序净账均正确。
     * @return array ['scanned' => int, 'refunded' => int]
     */
    public static function prepayRefundSweep(int $maxRows = 200): array
    {
        $cutoff = time() - 72 * 3600;
        $rows = Db::name('getapi_postpaid_intent')
            ->where('status', 'NOT IN', ['settled', 'expired'])
            ->where('prepay_point', '>', 0)
            ->where('updated_at', '<', $cutoff)
            ->limit($maxRows)->select();
        $refunded = 0;
        foreach ($rows as $row) {
            $intentNo = (string) $row['intent_no'];
            $amount = (string) $row['prepay_point'];
            $productName = (string) Db::name('getapi_product')->where('id', (int) $row['product_id'])->value('name');
            $reason = '返还：调用 ' . $productName . '，接口标识：' . $row['jk_mark']
                . '，账单超 72 小时未到达，全额退还预扣 ' . $amount . ' 元（若账单后续到达将按实际消费全额结算）';
            try {
                BillingService::refund((int) $row['uid'], $amount, BillingService::makeOrderNo('PR'),
                    $reason, $intentNo, ['created', 'upstream_started', 'upstream_finished', 'unknown', 'failed'], '后付费返还');
                $refunded++;
            } catch (\Throwable $e) {
                // 单行失败不阻断其余；CAS 未命中（期间已结算/已退）属正常竞争，下轮重扫
                Log::warning('prepay sweep refund skipped: intent_no=' . $intentNo . ', ' . $e->getMessage());
            }
        }
        return ['scanned' => count($rows), 'refunded' => $refunded];
    }

    private static function transition(string $intentNo, array $from, array $data): bool
    {
        if ($intentNo === '') {
            return false;
        }
        $data['updated_at'] = time();
        return Db::name('getapi_postpaid_intent')
            ->where('intent_no', $intentNo)
            ->where('status', 'IN', $from)
            ->update($data) === 1;
    }

    private static function assertIdentity(array $intent, $uid, $productId, $jkMark, $priceMode): void
    {
        if ((int) $intent['uid'] !== (int) $uid
            || (int) $intent['product_id'] !== (int) $productId
            || (string) $intent['jk_mark'] !== (string) $jkMark
            || (string) $intent['price_mode'] !== (string) $priceMode) {
            throw new \InvalidArgumentException('request_id 已绑定不同的后付费调用', 40901);
        }
    }
}
