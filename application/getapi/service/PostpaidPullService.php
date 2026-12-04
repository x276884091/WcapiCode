<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 后付费 v2 单实例 keyset 查账：持久游标 + 完整失败快照。
// |
// | 游标表示“已经扫描到哪里”，不是“已经成功结算到哪里”。失败账单写入
// | getapi_postpaid_retry 后仍推进游标，避免前 200 笔持续失败饿死后续账单。
// | 每轮先重试到期快照，再继续拉取新页面；断跑多天不会重新从 0 扫描。
// +----------------------------------------------------------------------
namespace app\getapi\service;

use app\getapi\library\PostpaidMoney;
use app\getapi\library\PostpaidProtocol;
use app\getapi\library\PythonSyncClient;
use think\Db;
use think\facade\Log;

class PostpaidPullService
{
    const PAGE_SIZE = 200;
    const RETRY_BATCH = 500;

    /**
     * 执行一轮查账。任何一页结构异常或游标 CAS 失败都抛错，禁止静默跳过。
     *
     * @return array pages/retried/settled/retryable/rejected
     */
    public static function runOnce(int $maxPages = 50): array
    {
        $maxPages = max(1, min(50, $maxPages));
        $now = static::now();
        self::ensureState($now);
        $result = array_fill_keys(['pages', 'retried', 'settled', 'retryable', 'rejected', 'legacy_skipped'], 0);

        $due = Db::name('getapi_postpaid_retry')
            ->where('next_retry_at', '<=', $now)
            ->order('next_retry_at', 'asc')->order('id', 'asc')
            ->limit(self::RETRY_BATCH)->select();
        $retryWrites = [];
        foreach ($due as $retry) {
            $result['retried']++;
            $bill = self::decodeSnapshot($retry);
            if ($bill === null) {
                $retryWrites[] = self::retryWrite($retry, [], 'rejected', '失败快照 JSON 无效', $now);
                $result['rejected']++;
                continue;
            }
            $outcome = self::processBill($bill, $now);
            if ($outcome['status'] === 'success') {
                $retryWrites[] = ['action' => 'delete', 'bill_no' => $bill['bill_no']];
                $result['settled']++;
            } elseif ($outcome['status'] === 'legacy') {
                $retryWrites[] = ['action' => 'delete', 'bill_no' => $bill['bill_no']];
                $result['legacy_skipped']++;
            } else {
                $retryWrites[] = self::retryWrite($retry, $bill, $outcome['status'], $outcome['message'], $now);
                $result[$outcome['status'] === 'rejected' ? 'rejected' : 'retryable']++;
            }
        }
        self::commitRetryWrites($retryWrites);

        $afterId = self::cursor();
        for ($pageNo = 0; $pageNo < $maxPages; $pageNo++) {
            $page = static::fetchPage($afterId, self::PAGE_SIZE);
            if (!is_array($page) || (int) ($page['code'] ?? -1) !== 0
                || !isset($page['bills']) || !is_array($page['bills'])) {
                throw new \RuntimeException('后付费查账响应无效');
            }
            $result['pages']++;
            $bills = $page['bills'];
            $nextAfterId = (int) ($page['next_after_id'] ?? 0);
            $hasMore = (bool) ($page['has_more'] ?? false);
            $pageMaxId = $afterId;
            $writes = [];
            $seen = [];
            foreach ($bills as $bill) {
                if (!is_array($bill) || (int) ($bill['id'] ?? 0) <= $afterId
                    || (int) ($bill['id'] ?? 0) > $nextAfterId) {
                    throw new \RuntimeException('后付费查账返回非单调 keyset 数据');
                }
                $billId = (int) $bill['id'];
                if (isset($seen[$billId])) {
                    throw new \RuntimeException('后付费查账同页出现重复主键');
                }
                $seen[$billId] = true;
                $pageMaxId = max($pageMaxId, $billId);
                $outcome = self::processBill($bill, $now);
                if ($outcome['status'] === 'success') {
                    $result['settled']++;
                } elseif ($outcome['status'] === 'legacy') {
                    $result['legacy_skipped']++;
                } else {
                    $writes[] = self::retryWrite(null, $bill, $outcome['status'], $outcome['message'], $now);
                    $result[$outcome['status'] === 'rejected' ? 'rejected' : 'retryable']++;
                }
            }
            if ($nextAfterId < $pageMaxId || ($bills && $nextAfterId !== $pageMaxId)
                || (!$bills && ($hasMore || $nextAfterId !== $afterId))) {
                throw new \RuntimeException('后付费查账游标与页面内容不一致');
            }
            // 所有失败快照先持久化，再 CAS 推进游标；任一步失败整页回滚，下轮可安全重扫。
            self::commitRetryWrites($writes);
            self::advanceCursor($afterId, $nextAfterId, $now);
            $afterId = $nextAfterId;
            if (!$hasMore) {
                break;
            }
            if ($nextAfterId <= 0 || $pageNo === $maxPages - 1 && count($bills) === self::PAGE_SIZE) {
                throw new \RuntimeException('后付费查账超过本轮页数上限，游标已保留待下轮继续');
            }
        }
        return $result;
    }

    /** 拉取一页；测试可通过覆写此接缝注入断网与失败账单。 */
    protected static function fetchPage($afterId, $limit)
    {
        return PythonSyncClient::getPostpaid(['after_id' => $afterId, 'limit' => $limit]);
    }

    /** 结算一笔；通知与查账必须共用 PostpaidSettleService 的强事务。 */
    protected static function settleBill(array $bill)
    {
        $ctx = [
            'origin_protocol_version' => (int) ($bill['origin_protocol_version'] ?? 2),
            'bill_no' => (string) $bill['bill_no'], 'jk_mark' => (string) $bill['jk_mark'],
            'tracking_id' => (string) $bill['tracking_id'],
            'product_id' => isset($bill['product_id']) ? (int) $bill['product_id'] : 0,
            'uid' => (int) $bill['platform_uid'], 'platform_uid' => (int) $bill['platform_uid'],
            'payer_kind' => (string) $bill['payer_kind'],
            'upstream_task_id' => (string) ($bill['upstream_task_id'] ?? ''),
            'upstream_cost' => (string) $bill['upstream_cost'],
            'markup_ratio' => (string) $bill['markup_ratio'],
            'charge_amount' => (string) $bill['charge_amount'],
            'deduct_amount' => (string) $bill['deduct_amount'],
            'payload_hash' => (string) $bill['payload_hash'],
            'usage_json' => is_array($bill['usage_json'] ?? null) ? $bill['usage_json'] : [],
            'billing_items' => is_array($bill['billing_items'] ?? null) ? $bill['billing_items'] : [],
            'product_name' => (string) ($bill['product_name'] ?? $bill['model_name'] ?? ''),
            'nonce' => bin2hex(random_bytes(16)), 'purpose' => 'bill-pull', 'settle_way' => 'pull',
        ];
        return PostpaidSettleService::settleV2($ctx);
    }

    /** 逐项回写；整批失败或单项 retryable 都不能删除重试快照。 */
    protected static function writeAck(array $acks)
    {
        return PythonSyncClient::postPostpaid(['acks' => $acks]);
    }

    protected static function now()
    {
        return time();
    }

    private static function processBill(array $bill, int $now): array
    {
        if ((int) ($bill['protocol_version'] ?? 0) === 1
            || (int) ($bill['origin_protocol_version'] ?? 0) === 1) {
            return ['status' => 'legacy', 'message' => '历史 v1 账单禁止进入 v2 结算'];
        }
        try {
            foreach (['bill_no', 'jk_mark', 'tracking_id', 'platform_uid', 'payer_kind',
                'upstream_cost', 'markup_ratio', 'charge_amount', 'deduct_amount', 'payload_hash'] as $field) {
                if (!isset($bill[$field]) || $bill[$field] === '') {
                    throw new \InvalidArgumentException('账单缺少字段：' . $field, 42201);
                }
            }
            if ((string) $bill['payer_kind'] !== 'gateway'
                || (int) $bill['platform_uid'] <= 0 || !preg_match('/^[0-9a-f]{64}$/D', (string) $bill['payload_hash'])) {
                throw new \InvalidArgumentException('账单归属字段无效', 42201);
            }
            $cost = PostpaidMoney::parseMicros((string) $bill['upstream_cost']);
            $ratio = PostpaidMoney::parseRatio((string) $bill['markup_ratio']);
            $charge = PostpaidMoney::parseMicros((string) $bill['charge_amount']);
            $deduct = PostpaidMoney::parseDeduct((string) $bill['deduct_amount']);
            if ($charge !== PostpaidMoney::chargeMicros($cost, $ratio)
                || $deduct !== PostpaidMoney::deduct1e4($charge)) {
                throw new \InvalidArgumentException('账单金额关系无效', 42201);
            }
        } catch (\InvalidArgumentException $e) {
            return ['status' => 'rejected', 'message' => $e->getMessage()];
        }

        $settle = static::settleBill($bill);
        $status = (string) ($settle['status'] ?? '');
        if (!in_array($status, ['success', 'retryable', 'rejected'], true)) {
            return ['status' => 'retryable', 'message' => '结算响应状态无效'];
        }
        if ($status !== 'success') {
            return ['status' => $status, 'message' => (string) ($settle['message'] ?? 'settlement failed')];
        }
        $ack = self::ackForBill($bill);
        $response = static::writeAck([$ack]);
        if (!is_array($response) || (int) ($response['code'] ?? -1) !== 0
            || !isset($response['results']) || !is_array($response['results'])) {
            return ['status' => 'retryable', 'message' => 'bill-ack 响应无效或请求失败'];
        }
        $item = $response['results'][0] ?? null;
        if (!is_array($item) || ($item['bill_no'] ?? '') !== $bill['bill_no']) {
            return ['status' => 'retryable', 'message' => 'bill-ack 缺少对应账单结果'];
        }
        if (($item['status'] ?? '') === 'success') {
            return ['status' => 'success', 'message' => 'ok'];
        }
        $ackStatus = ($item['status'] ?? '') === 'rejected' ? 'rejected' : 'retryable';
        return ['status' => $ackStatus, 'message' => (string) ($item['message'] ?? 'bill-ack failed')];
    }

    private static function ackForBill(array $bill): array
    {
        return [
            'bill_no' => (string) $bill['bill_no'], 'platform_uid' => (int) $bill['platform_uid'],
            'payer_kind' => (string) $bill['payer_kind'], 'payload_hash' => (string) $bill['payload_hash'],
            'status' => 'success', 'charge_amount' => (string) $bill['charge_amount'],
            'deduct_amount' => (string) $bill['deduct_amount'], 'settle_way' => 'pull',
        ];
    }

    private static function decodeSnapshot(array $retry)
    {
        $raw = $retry['payload_json'] ?? null;
        if (is_array($raw)) {
            return $raw;
        }
        $bill = json_decode((string) $raw, true);
        return is_array($bill) ? $bill : null;
    }

    private static function retryWrite($retry, array $bill, string $status, string $message, int $now): array
    {
        $billNo = (string) ($bill['bill_no'] ?? ($retry['bill_no'] ?? ''));
        if ($billNo === '') {
            throw new \RuntimeException('重试记录缺少 bill_no，拒绝丢失失败账单');
        }
        $attempts = (int) ($retry['attempts'] ?? 0) + 1;
        $delay = $status === 'rejected' ? 86400 : self::backoff($attempts);
        return [
            'action' => 'upsert', 'bill_no' => $billNo, 'data' => [
                'bill_no' => $billNo,
                'platform_uid' => (int) ($bill['platform_uid'] ?? ($retry['platform_uid'] ?? 0)),
                'payload_hash' => (string) ($bill['payload_hash'] ?? ($retry['payload_hash'] ?? '')),
                'payload_json' => $bill ? PostpaidProtocol::canonicalJson($bill) : ($retry['payload_json'] ?? null),
                'attempts' => $attempts, 'next_retry_at' => $now + $delay,
                'last_error' => mb_substr($status . ': ' . $message, 0, 255),
                'created_at' => (int) ($retry['created_at'] ?? $now), 'updated_at' => $now,
            ],
        ];
    }

    private static function backoff(int $attempts): int
    {
        return min(86400, 60 * (2 ** max(0, min(10, $attempts - 1))));
    }

    private static function commitRetryWrites(array $writes)
    {
        if (!$writes) {
            return;
        }
        Db::startTrans();
        try {
            foreach ($writes as $write) {
                if ($write['action'] === 'delete') {
                    Db::name('getapi_postpaid_retry')->where('bill_no', $write['bill_no'])->delete();
                    continue;
                }
                $data = $write['data'];
                $exists = Db::name('getapi_postpaid_retry')->where('bill_no', $write['bill_no'])->find();
                if ($exists) {
                    Db::name('getapi_postpaid_retry')->where('bill_no', $write['bill_no'])->update($data);
                } else {
                    Db::name('getapi_postpaid_retry')->strict(false)->insert($data);
                }
            }
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
    }

    private static function ensureState(int $now)
    {
        if (Db::name('getapi_postpaid_sync_state')->where('id', 1)->find()) {
            return;
        }
        Db::startTrans();
        try {
            Db::name('getapi_postpaid_sync_state')->strict(false)->insert([
                'id' => 1, 'last_bill_id' => 0, 'updated_at' => $now,
            ]);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
    }

    private static function cursor(): int
    {
        $state = Db::name('getapi_postpaid_sync_state')->where('id', 1)->find();
        if (!$state) {
            throw new \RuntimeException('后付费持久游标缺失');
        }
        return (int) $state['last_bill_id'];
    }

    private static function advanceCursor(int $expected, int $next, int $now)
    {
        // 空页不会改变扫描位置；MySQL 对“值完全相同”的 UPDATE 返回 0，不能误判为并发 CAS 失败。
        if ($expected === $next) {
            return;
        }
        Db::startTrans();
        try {
            $changed = Db::name('getapi_postpaid_sync_state')->where('id', 1)
                ->where('last_bill_id', $expected)
                ->update(['last_bill_id' => $next, 'updated_at' => $now]);
            if ($changed !== 1) {
                throw new \RuntimeException('后付费游标 CAS 失败，可能有第二个拉取实例: expected=' . $expected . ', next=' . $next);
            }
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
    }
}
