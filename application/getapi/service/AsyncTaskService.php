<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 异步任务台账（提交占坑/幂等 / taskresult 写表 / 失败全额退款 / 过期清理）
// +----------------------------------------------------------------------
namespace app\getapi\service;

use app\getapi\library\AsyncTaskSchema;
use app\getapi\library\PostpaidMoney;
use think\Db;
use think\facade\Log;

/**
 * 任务类接口（notice_api=1）唯一台账服务：
 * ① claimOrHit()   提交前占坑 + 幂等裁决：
 *                   - 新表 yzn_getapi_async_tasks(task_id 非空) 命中 → 本地短路返回原任务；
 *                   - 存量兼容：只读查调用日志 / yzn_getapi_task_idem，命中后补写台账行再短路；
 *                   - 占坑行（task_id=NULL）超时 120s 可被回收，正常由 completeClaim/releaseClaim 收尾。
 *                   - serialnumber 为空时不占坑（仅建台账行），任务仍可通过 taskresult 写表。
 * ② applyResponse() taskresult 响应写表（按 task_id 定位；占坑行认领 / 缺失时按日志补建）；
 *                   状态单调（终态不回退），终态 fail 且 refund_status=0 时触发退款（可重复自愈）。
 * ③ refundForFailedTask() 失败全额退款（资金与台账凭据单事务，锁序 intent → task → member）：
 *                   - 后付费 intent 未闭环且仍有预扣 → 同事务 CAS 预扣置 0 + 退点写收入流水 + 凭据回写；
 *                     intent 打上 TASK_FAILED_REFUND_MARK，迟到账单到达时即使台账行已清理仍按失败全额退；
 *                   - 预扣已为 0 但台账快照有预扣 → 已由并发/72h 安全网退还，补记已退，绝不误标无需退款；
 *                   - 即时扣费 / 后付费已结算实扣 point_cost>0 → 行锁 + refund_status CAS + refundPointInTx；
 *                   - 无费用 → refund_status=2（无需退款）。
 * ④ retryPendingRefunds() 每日计划任务（General）：重试 last 60s 前仍未退成功的失败任务。
 *                   过期台账清理（僵死占坑 + 10 天前终态行）直接写在 General::getapi_async_tasks()。
 *
 * 锁顺序约定（与后付费结算一致）：intent → bill → task → member。
 * 对客文案禁止出现「上游」。
 */
class AsyncTaskService
{
    /** 占坑僵死阈值（秒）：进程崩溃遗留的占坑行超过该时长可被回收 */
    const PENDING_STALE_SECONDS = 120;
    /** 并发等待上限（毫秒） */
    const WAIT_MAX_MS = 3000;
    /** 并发等待轮询间隔（微秒） */
    const POLL_INTERVAL_US = 100000;
    /** task_id 最大长度 */
    const TASK_ID_MAX = 64;
    /** returns_data 落库字节上限（mediumtext 16MB，超过 4MB 放弃存储防放大） */
    const RETURNS_MAX_BYTES = 4194304;

    /** @var bool 本请求内是否已确认表存在 */
    private static $tableEnsured = false;

    /**
     * 幂等建表（Console 读路径等调用前先确保表存在；失败仅告警不抛）
     */
    public static function ensureTable()
    {
        if (self::$tableEnsured) {
            return;
        }
        try {
            AsyncTaskSchema::ensure(config('database.prefix'));
            self::$tableEnsured = true;
        } catch (\Throwable $e) {
            Log::warning('async task ensure table error: ' . $e->getMessage());
        }
    }

    /**
     * 提交前幂等裁决 + 占坑
     * @param int    $uid
     * @param int    $productId
     * @param string $jkMark
     * @param array  $bizParams
     * @param string $clientIp
     * @param string $trackingId 网关 request_id
     * @return array ['state'=>'claimed','id'=>int] 或 ['state'=>'hit','desc'=>string,'data'=>array]
     * @throws \Exception 42902=并发等待超时；其它异常为 DB 故障（调用方 fail-open）
     */
    public static function claimOrHit($uid, $productId, $jkMark, $bizParams, $clientIp, $trackingId)
    {
        $uid = (int) $uid;
        $productId = (int) $productId;
        $jkMark = mb_substr(trim((string) $jkMark), 0, 100);
        $clientIp = mb_substr(trim((string) $clientIp), 0, 64);
        $trackingId = mb_substr(trim((string) $trackingId), 0, 64);
        $serial = TaskIdemService::normalizeSerial($bizParams);
        $now = date('Y-m-d H:i:s');

        if ($serial === '') {
            // 无序列号：不参与幂等占坑，仅建台账行待 taskresult 写表
            $id = self::insertRow([
                'uid'          => $uid,
                'product_id'   => $productId,
                'jk_mark'      => $jkMark,
                'serialnumber' => null,
                'client_ip'    => $clientIp,
                'tracking_id'  => $trackingId,
                'status'       => 'not',
                'task_msg'     => '',
                'start_time'   => $now,
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);
            return ['state' => 'claimed', 'id' => (int) $id];
        }

        $deadline = microtime(true) + self::WAIT_MAX_MS / 1000;
        $attempted = false;
        while (true) {
            if ($attempted && microtime(true) >= $deadline) {
                throw new \Exception('相同 serialnumber 的任务正在创建中，请稍后重试', 42902);
            }
            $attempted = true;

            // 1) 新台账表按 (uid, jk_mark, serialnumber) 查
            $row = self::findBySerial($uid, $jkMark, $serial);
            if ($row) {
                $taskId = isset($row['task_id']) ? (string) $row['task_id'] : '';
                if ($taskId !== '') {
                    return [
                        'state' => 'hit',
                        'desc'  => '任务已存在（幂等返回）',
                        'data'  => [
                            'task_id'      => $taskId,
                            'serialnumber' => $serial,
                            'task_msg'     => isset($row['task_msg']) ? (string) $row['task_msg'] : '',
                        ],
                    ];
                }
                // 占坑中：僵死回收，否则等待首个请求落定
                $updatedAt = isset($row['updated_at']) ? (string) $row['updated_at'] : '';
                if ($updatedAt !== '' && strtotime($updatedAt) <= time() - self::PENDING_STALE_SECONDS) {
                    try {
                        Db::name('getapi_async_tasks')->where('id', (int) $row['id'])
                            ->whereNull('task_id')->where('updated_at', $updatedAt)->delete();
                    } catch (\Throwable $e) {
                        // 回收竞争失败忽略，下轮重查
                    }
                    continue;
                }
                usleep(self::POLL_INTERVAL_US);
                continue;
            }

            // 2) 存量兼容：调用日志 / yzn_getapi_task_idem 同号已创建任务
            $legacy = self::legacyHit($uid, $jkMark, $serial, $productId, $clientIp, $trackingId);
            if ($legacy) {
                return $legacy;
            }

            // 3) 插入占坑行
            try {
                $id = self::insertRow([
                    'uid'          => $uid,
                    'product_id'   => $productId,
                    'jk_mark'      => $jkMark,
                    'serialnumber' => $serial,
                    'client_ip'    => $clientIp,
                    'tracking_id'  => $trackingId,
                    'status'       => 'not',
                    'task_msg'     => '',
                    'start_time'   => $now,
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ]);
                return ['state' => 'claimed', 'id' => (int) $id];
            } catch (\Throwable $e) {
                if (!self::isDuplicateKey($e)) {
                    throw $e;
                }
            }
            usleep(self::POLL_INTERVAL_US);
        }
    }

    /**
     * 提交成功后回填 task_id / task_msg（仅占坑行可落定）
     * @return bool 是否成功落定
     */
    public static function completeClaim($rowId, $taskId, $taskMsg)
    {
        $rowId = (int) $rowId;
        $taskId = mb_substr(trim((string) $taskId), 0, self::TASK_ID_MAX);
        if ($rowId <= 0 || $taskId === '') {
            return false;
        }
        $affected = Db::name('getapi_async_tasks')
            ->where('id', $rowId)
            ->whereNull('task_id')
            ->update([
                'task_id'    => $taskId,
                'task_msg'   => mb_substr((string) $taskMsg, 0, 255),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        return (int) $affected === 1;
    }

    /**
     * 释放占坑（仅删除仍是占坑中的行，已落定行永不误删）
     * @return int 删除行数
     */
    public static function releaseClaim($rowId)
    {
        $rowId = (int) $rowId;
        if ($rowId <= 0) {
            return 0;
        }
        return (int) Db::name('getapi_async_tasks')
            ->where('id', $rowId)
            ->whereNull('task_id')
            ->delete();
    }

    /**
     * 绑定调用日志 ID（finalize 写日志成功后调用；异常由调用方兜底）
     */
    public static function attachLogId($rowId, $logId)
    {
        $rowId = (int) $rowId;
        $logId = (int) $logId;
        if ($rowId <= 0 || $logId <= 0) {
            return;
        }
        Db::name('getapi_async_tasks')->where('id', $rowId)->update([
            'log_id'     => $logId,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * 绑定计费/财务快照（GatewayService 结算后调用）。
     * 已退（refund_status=1）的行不覆盖；其余允许重算（早到 fail 置 2 后补绑实扣回写 0，由退款链路补退）。
     */
    public static function bindFinancials($rowId, $priceMode, $prepayPoint, $intentNo, $pointCost, $settleOrderNo)
    {
        $rowId = (int) $rowId;
        if ($rowId <= 0) {
            return;
        }
        $priceMode = mb_substr(trim((string) $priceMode), 0, 20);
        $pointCost = self::normalizeDecimal($pointCost);
        Db::name('getapi_async_tasks')
            ->where('id', $rowId)
            ->where('refund_status', '<>', 1)
            ->update([
                'price_mode'      => $priceMode,
                'prepay_point'    => self::normalizeDecimal($prepayPoint),
                'intent_no'       => mb_substr(trim((string) $intentNo), 0, 32),
                'point_cost'      => $pointCost,
                'settle_order_no' => mb_substr(trim((string) $settleOrderNo), 0, 32),
                'refund_status'   => self::initialRefundStatus($priceMode, $pointCost),
                'updated_at'      => date('Y-m-d H:i:s'),
            ]);
    }

    /**
     * 写回任务查询结果（taskresult 响应 data 信封）
     * 状态单调（终态不回退）；终态 fail 且 refund_status=0 时触发退款（重复查询可自愈补退）。
     * @param int   $uid
     * @param array $data taskresult 响应 data
     * @return bool 是否写表成功
     */
    public static function applyResponse($uid, array $data)
    {
        $uid = (int) $uid;
        if ($uid <= 0) {
            return false;
        }
        $taskId = isset($data['task_id']) && is_scalar($data['task_id']) ? trim((string) $data['task_id']) : '';
        $taskId = mb_substr($taskId, 0, self::TASK_ID_MAX);
        if ($taskId === '') {
            return false;
        }
        $statusMsg = isset($data['status_msg']) && is_scalar($data['status_msg']) ? trim((string) $data['status_msg']) : '';
        // 「任务记录丢失」为查询接口对不存在任务的占位返回，不用于覆盖台账（尤其不得把已终态改为失败）
        if ($statusMsg !== '' && mb_strpos($statusMsg, '记录丢失') !== false) {
            return false;
        }
        $rawStatus = isset($data['status']) && is_scalar($data['status']) ? strtolower(trim((string) $data['status'])) : '';
        $jkMark = isset($data['jk_mark']) && is_scalar($data['jk_mark']) ? mb_substr(trim((string) $data['jk_mark']), 0, 100) : '';
        $serial = isset($data['serialnumber']) && is_scalar($data['serialnumber']) ? mb_substr(trim((string) $data['serialnumber']), 0, 64) : '';
        $trackingId = isset($data['tracking_id']) && is_scalar($data['tracking_id']) ? mb_substr(trim((string) $data['tracking_id']), 0, 64) : '';

        try {
            $row = Db::name('getapi_async_tasks')->where('task_id', $taskId)->find();
            if ($row && (int) $row['uid'] !== $uid) {
                // 越权防护：任务归属他人不写
                return false;
            }
            if (!$row && $jkMark !== '' && $jkMark !== 'taskresult') {
                // 尝试认领同维度的占坑行（提交响应已成功但回填失败 / 并发窗口）
                $claim = null;
                if ($trackingId !== '') {
                    $claim = Db::name('getapi_async_tasks')->where('uid', $uid)
                        ->where('jk_mark', $jkMark)->where('tracking_id', $trackingId)
                        ->whereNull('task_id')->order('id', 'desc')->find();
                }
                if (!$claim && $serial !== '') {
                    $claim = Db::name('getapi_async_tasks')->where('uid', $uid)
                        ->where('jk_mark', $jkMark)->where('serialnumber', $serial)
                        ->whereNull('task_id')->order('id', 'desc')->find();
                }
                if ($claim) {
                    try {
                        Db::name('getapi_async_tasks')->where('id', (int) $claim['id'])->whereNull('task_id')
                            ->update(['task_id' => $taskId, 'updated_at' => date('Y-m-d H:i:s')]);
                    } catch (\Throwable $e) {
                        if (!self::isDuplicateKey($e)) {
                            throw $e;
                        }
                    }
                    $row = Db::name('getapi_async_tasks')->where('task_id', $taskId)->find();
                    if ($row && (int) $row['uid'] !== $uid) {
                        return false;
                    }
                }
            }
            if (!$row) {
                $row = self::backfillFromResponse($uid, $taskId, $jkMark, $serial, $trackingId, $data, $statusMsg);
                if (!$row) {
                    return false;
                }
            }

            $rowId = (int) $row['id'];
            $current = (string) $row['status'];
            $newStatus = self::normalizeStatus($rawStatus);
            if ($newStatus === 'finish') {
                $msg = $statusMsg !== '' ? $statusMsg : '处理完成';
            } elseif ($newStatus === 'fail') {
                $msg = $statusMsg !== '' ? $statusMsg : ($rawStatus === 'timeout' ? '任务处理超时' : '任务处理失败');
            } elseif ($newStatus === 'not') {
                $msg = $statusMsg !== '' ? $statusMsg : '任务等待处理';
            } else {
                $msg = $statusMsg !== '' ? $statusMsg : '任务处理中，请稍后查询';
            }
            $msg = mb_substr($msg, 0, 500);
            $now = date('Y-m-d H:i:s');
            $isTerminalNew = ($newStatus === 'finish' || $newStatus === 'fail');
            $isTerminalCurrent = ($current === 'finish' || $current === 'fail');

            if (!$isTerminalCurrent) {
                if ($isTerminalNew) {
                    $endTime = isset($data['end_time']) && is_scalar($data['end_time']) ? self::parseTime($data['end_time']) : null;
                    $update = [
                        'status'     => $newStatus,
                        'status_msg' => $msg,
                        'end_time'   => $endTime ?: $now,
                        'updated_at' => $now,
                    ];
                    if ($newStatus === 'finish') {
                        $returns = self::encodeReturns(isset($data['returns_data']) ? $data['returns_data'] : null);
                        $update['returns_data'] = $returns !== '' ? $returns : '{}';
                        // 任务已完成：无退款事项（若账单未到，后续 settle 按任务行状态回写）
                        $update['refund_status'] = 2;
                    }
                    Db::name('getapi_async_tasks')->where('id', $rowId)
                        ->where('status', 'IN', ['not', 'processing'])
                        ->update($update);
                } else {
                    // 非终态：不把 processing 降级为 not；状态或文案有变化才更新
                    $allow = ($newStatus === 'processing' || $current === 'not');
                    if ($allow && ($current !== $newStatus || (string) $row['status_msg'] !== $msg)) {
                        Db::name('getapi_async_tasks')->where('id', $rowId)
                            ->where('status', 'IN', ['not', 'processing'])
                            ->update([
                                'status'     => $newStatus,
                                'status_msg' => $msg,
                                'updated_at' => $now,
                            ]);
                    }
                }
            }

            // 终态失败且尚未退款：尝试退款（即使本次因终态未更新跳过，也兜底自愈）
            $fresh = Db::name('getapi_async_tasks')->where('id', $rowId)->find();
            if ($fresh && (string) $fresh['status'] === 'fail' && (int) $fresh['refund_status'] === 0) {
                self::refundForFailedTask($rowId);
            }
            return true;
        } catch (\Throwable $e) {
            if (self::isMissingTable($e)) {
                return false;
            }
            throw $e;
        }
    }

    /**
     * 任务失败全额退款（可重入；资金退点与台账退款凭据同一事务）
     * 锁序与 PostpaidSettleService 一致：intent → task → member，防并发双退/覆盖凭据。
     * @return bool 是否确认已退款（false=无需退款/待重试）
     */
    public static function refundForFailedTask($rowId)
    {
        $rowId = (int) $rowId;
        if ($rowId <= 0) {
            return false;
        }
        $row = Db::name('getapi_async_tasks')->where('id', $rowId)->find();
        if (!$row || (string) $row['status'] !== 'fail') {
            return false;
        }
        $refundStatus = (int) $row['refund_status'];
        if ($refundStatus === 1 || $refundStatus === 2) {
            return $refundStatus === 1;
        }

        $priceMode = (string) $row['price_mode'];
        $intentNo = (string) ($row['intent_no'] ?? '');
        $trackingId = (string) ($row['tracking_id'] ?? '');
        $jkMark = (string) $row['jk_mark'];
        // 存量兼容：后付费台账行可能未绑定 intent_no，按网关追踪号补定位（仍受行锁 + CAS 防双退）
        if ($priceMode === 'per_upstream_cost' && $intentNo === '' && $trackingId !== '' && $jkMark !== '') {
            try {
                $found = Db::name('getapi_postpaid_intent')
                    ->where('request_id', $trackingId)->where('jk_mark', $jkMark)
                    ->order('created_at', 'desc')->value('intent_no');
                if (is_string($found) && $found !== '') {
                    $intentNo = $found;
                }
            } catch (\Throwable $e) {
                // 查询异常交由后续日志与每日重试兜底
            }
        }

        try {
            Db::startTrans();
            // 1) 锁序第一步：后付费先锁 intent（与结算事务一致，防死锁与并发送/退竞争）；
            //    锁失败直接上抛回滚（fail-closed，交每日重试），绝不带着存疑状态继续退或误标。
            $intent = null;
            if ($priceMode === 'per_upstream_cost' && $intentNo !== '') {
                $intent = Db::name('getapi_postpaid_intent')
                    ->where('intent_no', $intentNo)->lock(true)->find();
            }
            // 2) 锁序第二步：锁台账行并重校验状态（并发退款/账单结算以此串行化）
            $locked = Db::name('getapi_async_tasks')->where('id', $rowId)->lock(true)->find();
            if (!$locked || (string) $locked['status'] !== 'fail') {
                Db::commit();
                return false;
            }
            $lockedRefund = (int) $locked['refund_status'];
            if ($lockedRefund === 1 || $lockedRefund === 2) {
                Db::commit();
                return $lockedRefund === 1;
            }
            $uid = (int) $locked['uid'];
            $taskId = isset($locked['task_id']) ? (string) $locked['task_id'] : '';
            $lockedMark = (string) $locked['jk_mark'];
            $now = date('Y-m-d H:i:s');
            if ($intentNo !== '' && (string) ($locked['intent_no'] ?? '') === '') {
                Db::name('getapi_async_tasks')->where('id', $rowId)->update(['intent_no' => $intentNo]);
            }

            // ① 后付费 intent 未闭环：
            //    - 仍有预扣 → 同事务 CAS 置 0 + 退点写流水 + 凭据回写；
            //    - 预扣已为 0 但台账快照有预扣 → 已由并发/72h 安全网退还，补记已退，绝不误标「无需退款」。
            if ($priceMode === 'per_upstream_cost' && $intent) {
                $intentStatus = (string) $intent['status'];
                $closed = in_array($intentStatus, ['settled', 'expired'], true);
                if (!$closed) {
                    $prepayStr = self::normalizeDecimal($intent['prepay_point'] ?? 0);
                    $prepayScaled = PostpaidMoney::parseDeduct($prepayStr);
                    if ($prepayScaled > 0) {
                        $orderNo = BillingService::makeOrderNo('PR');
                        $reason = '返还：异步任务执行失败，全额退还预扣 ' . $prepayStr . ' 元，接口标识：' . $lockedMark
                            . ($taskId !== '' ? '，任务ID：' . $taskId : '');
                        $cleared = Db::name('getapi_postpaid_intent')->where('intent_no', $intentNo)
                            ->where('status', 'IN', ['created', 'upstream_started', 'upstream_finished', 'unknown', 'failed'])
                            ->where('prepay_point', $prepayStr)
                            ->update([
                                'prepay_point' => '0.0000', 'last_error' => PostpaidIntentService::TASK_FAILED_REFUND_MARK,
                                'updated_at' => time(),
                            ]);
                        if ($cleared !== 1) {
                            throw new \RuntimeException('退预扣 intent 条件更新失败（状态已变化）', 50001);
                        }
                        BillingService::refundPointInTx($uid, $prepayStr, $orderNo, $reason, '后付费返还');
                        $affected = Db::name('getapi_async_tasks')->where('id', $rowId)->where('refund_status', 0)
                            ->update([
                                'refund_status'   => 1,
                                'refund_point'    => $prepayStr,
                                'refund_order_no' => $orderNo,
                                'refund_msg'      => '',
                                'refund_time'     => $now,
                                'updated_at'      => $now,
                            ]);
                        if ((int) $affected !== 1) {
                            throw new \RuntimeException('任务退款凭据条件更新失败', 50001);
                        }
                        Db::commit();
                        return true;
                    }
                    $rowPrepayStr = self::normalizeDecimal($locked['prepay_point'] ?? 0);
                    if (PostpaidMoney::parseDeduct($rowPrepayStr) > 0) {
                        Db::name('getapi_postpaid_intent')->where('intent_no', $intentNo)
                            ->where('status', 'NOT IN', ['settled', 'expired'])
                            ->update(['last_error' => PostpaidIntentService::TASK_FAILED_REFUND_MARK, 'updated_at' => time()]);
                        $affected = Db::name('getapi_async_tasks')->where('id', $rowId)->where('refund_status', 0)
                            ->update([
                                'refund_status'   => 1,
                                'refund_point'    => $rowPrepayStr,
                                'refund_order_no' => '',
                                'refund_msg'      => '预扣已由系统安全网退还',
                                'refund_time'     => $now,
                                'updated_at'      => $now,
                            ]);
                        if ((int) $affected !== 1) {
                            throw new \RuntimeException('任务退款凭据条件更新失败', 50001);
                        }
                        Db::commit();
                        return true;
                    }
                }
            }

            // ② 即时扣费 / 后付费已结算实扣：台账 point_cost 即最终实扣额
            $costStr = self::normalizeDecimal($locked['point_cost'] ?? 0);
            if (PostpaidMoney::parseDeduct($costStr) <= 0) {
                // 后付费台账快照有预扣但找不到 intent：保留待定，绝不误标「无需退款」
                if ($priceMode === 'per_upstream_cost'
                    && PostpaidMoney::parseDeduct(self::normalizeDecimal($locked['prepay_point'] ?? 0)) > 0) {
                    Db::name('getapi_async_tasks')->where('id', $rowId)->where('refund_status', 0)
                        ->update(['refund_msg' => '后付费单据待核对，待重试', 'updated_at' => $now]);
                    Db::commit();
                    return false;
                }
                // 后付费未闭环 intent 无预扣可退：标记任务失败已全额处理，迟到账单仍按失败全额退
                if ($priceMode === 'per_upstream_cost' && $intentNo !== '') {
                    Db::name('getapi_postpaid_intent')->where('intent_no', $intentNo)
                        ->where('status', 'NOT IN', ['settled', 'expired'])
                        ->update(['last_error' => PostpaidIntentService::TASK_FAILED_REFUND_MARK, 'updated_at' => time()]);
                }
                Db::name('getapi_async_tasks')->where('id', $rowId)->where('refund_status', 0)
                    ->update(['refund_status' => 2, 'updated_at' => $now]);
                Db::commit();
                return false;
            }

            $orderNo = BillingService::makeOrderNo('PR');
            $reason = '返还：异步任务执行失败，全额退还本次扣费 ' . $costStr . ' 元，接口标识：' . $lockedMark
                . ($taskId !== '' ? '，任务ID：' . $taskId : '');
            BillingService::refundPointInTx($uid, $costStr, $orderNo, $reason, '任务退款');
            $affected = Db::name('getapi_async_tasks')->where('id', $rowId)->where('refund_status', 0)
                ->update([
                    'refund_status'   => 1,
                    'point_refunded'  => 1,
                    'refund_point'    => $costStr,
                    'refund_order_no' => $orderNo,
                    'refund_msg'      => '',
                    'refund_time'     => $now,
                    'updated_at'      => $now,
                ]);
            if ((int) $affected !== 1) {
                throw new \RuntimeException('任务退款凭据条件更新失败', 50001);
            }
            Db::commit();
            return true;
        } catch (\Throwable $e) {
            try {
                Db::rollback();
            } catch (\Throwable $ignored) {
            }
            Log::error('async task refund error: row_id=' . $rowId . ', ' . $e->getMessage());
            try {
                Db::name('getapi_async_tasks')->where('id', $rowId)->where('refund_status', 0)
                    ->where('status', 'fail')
                    ->update([
                        'refund_msg' => mb_substr('退款未完成，待重试：' . $e->getMessage(), 0, 120),
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
            } catch (\Throwable $ignored) {
            }
            return false;
        }
    }

    /**
     * 按 tracking_id + jk_mark 锁定任务行（后付费结算事务内调用，锁序 intent→bill→task→member）
     * @return array|null
     */
    public static function lockByTracking($trackingId, $jkMark)
    {
        $trackingId = trim((string) $trackingId);
        $jkMark = trim((string) $jkMark);
        if ($trackingId === '' || $jkMark === '') {
            return null;
        }
        try {
            return Db::name('getapi_async_tasks')
                ->where('tracking_id', $trackingId)
                ->where('jk_mark', $jkMark)
                ->order('id', 'desc')
                ->lock(true)
                ->find();
        } catch (\Throwable $e) {
            if (self::isMissingTable($e)) {
                return null;
            }
            throw $e;
        }
    }

    /**
     * 失败任务退款重试（每日计划任务；只扫 updated_at 早于 60 秒前的行避免与请求路径抢锁）
     * @param int $limit
     * @return array ['scanned'=>int,'refunded'=>int]
     */
    public static function retryPendingRefunds($limit = 100)
    {
        $cutoff = date('Y-m-d H:i:s', time() - 60);
        try {
            $ids = Db::name('getapi_async_tasks')
                ->where('status', 'fail')
                ->where('refund_status', 0)
                ->where('updated_at', '<', $cutoff)
                ->order('id', 'asc')
                ->limit((int) $limit)
                ->column('id');
        } catch (\Throwable $e) {
            if (self::isMissingTable($e)) {
                return ['scanned' => 0, 'refunded' => 0];
            }
            throw $e;
        }
        $refunded = 0;
        foreach ($ids as $id) {
            try {
                if (self::refundForFailedTask((int) $id)) {
                    $refunded++;
                }
            } catch (\Throwable $e) {
                Log::warning('async task refund retry error: row_id=' . (int) $id . ' ' . $e->getMessage());
            }
        }
        return ['scanned' => count($ids), 'refunded' => $refunded];
    }

    // ==================== 存量兼容 & 补写 ====================

    /**
     * 存量兼容命中（只读查调用日志 / yzn_getapi_task_idem），命中后补写台账行
     * @return array|null ['state'=>'hit','desc'=>string,'data'=>array]
     */
    private static function legacyHit($uid, $jkMark, $serial, $productId, $clientIp, $trackingId)
    {
        // a) 调用日志同号成功行（旧主路径）
        $hitLog = null;
        try {
            $hitLog = TaskIdemService::lookupLog($uid, $jkMark, $serial, 1);
        } catch (\Throwable $e) {
            $hitLog = null;
        }
        if ($hitLog) {
            $hit = TaskIdemService::buildHitResponse($hitLog);
            $seed = self::logSeed($uid, $jkMark, $serial);
            $taskId = isset($hitLog['task_id']) ? (string) $hitLog['task_id'] : '';
            if ($taskId === '' && is_array($hit['data']) && isset($hit['data']['task_id']) && is_scalar($hit['data']['task_id'])) {
                $taskId = (string) $hit['data']['task_id'];
            }
            $taskMsg = isset($hitLog['task_msg']) ? (string) $hitLog['task_msg'] : '';
            if (self::backfillFromLegacy($uid, $jkMark, $serial, $taskId, $taskMsg, $productId, $seed, $clientIp, $trackingId)) {
                return [
                    'state' => 'hit',
                    'desc'  => $hit['desc'],
                    'data'  => is_array($hit['data']) ? $hit['data'] : [],
                ];
            }
            // task_id 为空的残缺日志不短路，继续正常流程
        }

        // b) 只读查 yzn_getapi_task_idem（老表兼容；表缺失/缺列忽略）
        $idem = null;
        try {
            $cutoff = time() - TaskIdemService::TTL_SECONDS;
            $idem = Db::name('getapi_task_idem')
                ->where('uid', $uid)
                ->where('jk_mark', $jkMark)
                ->where('serialnumber', $serial)
                ->where('status', 1)
                ->where('created_at', '>=', $cutoff)
                ->order('id', 'desc')
                ->find();
        } catch (\Throwable $e) {
            $idem = null;
        }
        if (!$idem) {
            return null;
        }
        $taskId = isset($idem['task_id']) ? (string) $idem['task_id'] : '';
        $taskMsg = isset($idem['task_msg']) ? (string) $idem['task_msg'] : '';
        $resultJson = isset($idem['result_json']) ? (string) $idem['result_json'] : '';
        $data = null;
        $desc = '任务已存在（幂等返回）';
        if ($resultJson !== '') {
            $decoded = json_decode($resultJson, true);
            if (is_array($decoded)) {
                $data = $decoded;
                $desc = $taskId === '' ? '成功' : '任务已存在（幂等返回）';
            }
        }
        if ($data === null) {
            if ($taskId === '') {
                return null;
            }
            $data = ['task_id' => $taskId, 'serialnumber' => $serial, 'task_msg' => $taskMsg];
        }
        $seed = self::logSeed($uid, $jkMark, $serial);
        if ((int) ($idem['product_id'] ?? 0) > 0) {
            $seed['product_id'] = (int) $idem['product_id'];
        }
        if (!self::backfillFromLegacy($uid, $jkMark, $serial, $taskId, $taskMsg, $productId, $seed, $clientIp, $trackingId)) {
            return null;
        }
        return ['state' => 'hit', 'desc' => $desc, 'data' => $data];
    }

    /**
     * 调用日志财务种子（取用户最近一条同号成功调用日志）
     */
    private static function logSeed($uid, $jkMark, $serial)
    {
        $seed = [
            'product_id'   => 0,
            'request_id'   => '',
            'price_mode'   => '',
            'point_cost'   => '0.0000',
            'prepay_point' => '0.0000',
            'client_ip'    => '',
        ];
        try {
            $log = Db::name('getapi_log')
                ->field('product_id,request_id,price_mode,point_cost,prepay_point,ip')
                ->where('uid', $uid)
                ->where('jk_mark', $jkMark)
                ->where('serialnumber', $serial)
                ->where('code', 0)
                ->order('id', 'desc')
                ->find();
        } catch (\Throwable $e) {
            $log = null;
        }
        if ($log) {
            $seed['product_id'] = (int) ($log['product_id'] ?? 0);
            $seed['request_id'] = (string) ($log['request_id'] ?? '');
            $seed['price_mode'] = (string) ($log['price_mode'] ?? '');
            $seed['point_cost'] = self::normalizeDecimal($log['point_cost'] ?? 0);
            $seed['prepay_point'] = self::normalizeDecimal($log['prepay_point'] ?? 0);
            $seed['client_ip'] = (string) ($log['ip'] ?? '');
        }
        return $seed;
    }

    /**
     * 存量命中后补写台账行（task_id 非空才补）
     */
    private static function backfillFromLegacy($uid, $jkMark, $serial, $taskId, $taskMsg, $productId, array $seed, $clientIp, $trackingId)
    {
        $taskId = mb_substr(trim((string) $taskId), 0, self::TASK_ID_MAX);
        if ($taskId === '') {
            return false;
        }
        $now = date('Y-m-d H:i:s');
        $row = [
            'uid'            => $uid,
            'product_id'     => $seed['product_id'] > 0 ? $seed['product_id'] : (int) $productId,
            'task_id'        => $taskId,
            'serialnumber'   => $serial,
            'jk_mark'        => $jkMark,
            'client_ip'      => $seed['client_ip'] !== '' ? mb_substr($seed['client_ip'], 0, 64) : $clientIp,
            'tracking_id'    => mb_substr($seed['request_id'] !== '' ? $seed['request_id'] : $trackingId, 0, 64),
            'status'         => 'not',
            'task_msg'       => mb_substr((string) $taskMsg, 0, 255),
            'start_time'     => $now,
            'price_mode'     => mb_substr($seed['price_mode'], 0, 20),
            'prepay_point'   => self::normalizeDecimal($seed['prepay_point']),
            'point_cost'     => self::normalizeDecimal($seed['point_cost']),
            'refund_status'  => self::initialRefundStatus($seed['price_mode'], $seed['point_cost']),
            'created_at'     => $now,
            'updated_at'     => $now,
        ];
        try {
            self::insertRow($row);
        } catch (\Throwable $e) {
            if (!self::isDuplicateKey($e)) {
                throw $e;
            }
        }
        return true;
    }

    /**
     * taskresult 返回了台账中不存在的任务（极老任务/台账缺失）：按提交日志补建台账行
     * @return array|null
     */
    private static function backfillFromResponse($uid, $taskId, $jkMark, $serial, $trackingId, array $data, $statusMsg)
    {
        $jkMark = mb_substr(trim((string) $jkMark), 0, 100);
        if ($jkMark === '' || $jkMark === 'taskresult') {
            return null;
        }
        $log = null;
        try {
            if ($trackingId !== '') {
                $log = Db::name('getapi_log')->where('uid', $uid)->where('request_id', $trackingId)
                    ->where('jk_mark', $jkMark)->where('code', 0)->order('id', 'desc')->find();
            }
            if (!$log && $serial !== '') {
                $log = Db::name('getapi_log')->where('uid', $uid)->where('jk_mark', $jkMark)
                    ->where('serialnumber', $serial)->where('code', 0)->order('id', 'desc')->find();
            }
        } catch (\Throwable $e) {
            $log = null;
        }
        $productId = $log ? (int) ($log['product_id'] ?? 0) : 0;
        if ($productId <= 0) {
            try {
                $productId = (int) Db::name('getapi_product')->where('jk_mark', $jkMark)->value('id');
            } catch (\Throwable $e) {
                $productId = 0;
            }
        }
        $priceMode = $log ? (string) ($log['price_mode'] ?? '') : '';
        $pointCost = self::normalizeDecimal($log['point_cost'] ?? 0);
        $prepayPoint = self::normalizeDecimal($log['prepay_point'] ?? 0);
        $requestId = $trackingId !== '' ? $trackingId : ($log ? (string) ($log['request_id'] ?? '') : '');
        $intentNo = '';
        $billNo = '';
        $settleOrderNo = '';
        if ($priceMode === 'per_upstream_cost' && $requestId !== '') {
            $intent = null;
            try {
                $intent = Db::name('getapi_postpaid_intent')->where('request_id', $requestId)
                    ->where('jk_mark', $jkMark)->find();
            } catch (\Throwable $e) {
                $intent = null;
            }
            if ($intent) {
                $intentNo = (string) ($intent['intent_no'] ?? '');
                if (PostpaidMoney::parseDeduct($prepayPoint) <= 0) {
                    $prepayPoint = self::normalizeDecimal($intent['prepay_point'] ?? 0);
                }
                $billNo = (string) ($intent['bill_no'] ?? '');
                if ($billNo !== '') {
                    $bill = null;
                    try {
                        $bill = Db::name('getapi_postpaid_bill')->where('bill_no', $billNo)->find();
                    } catch (\Throwable $e) {
                        $bill = null;
                    }
                    if ($bill) {
                        $settleOrderNo = (string) ($bill['spend_order_no'] ?? '');
                        if ((string) ($intent['status'] ?? '') === 'settled'
                            && PostpaidMoney::parseDeduct($pointCost) <= 0) {
                            $pointCost = self::normalizeDecimal($bill['deduct_amount'] ?? 0);
                        }
                    }
                }
            }
        }
        $clientIp = $log ? mb_substr((string) ($log['ip'] ?? ''), 0, 64) : '';
        $now = date('Y-m-d H:i:s');
        $startTime = isset($data['start_time']) && is_scalar($data['start_time']) ? self::parseTime($data['start_time']) : null;
        if (!$startTime && $log && !empty($log['create_time'])) {
            $startTime = is_numeric($log['create_time'])
                ? date('Y-m-d H:i:s', (int) $log['create_time'])
                : self::parseTime($log['create_time']);
        }
        if (!$startTime) {
            $startTime = $now;
        }
        $newStatus = self::normalizeStatus(isset($data['status']) ? (string) $data['status'] : '');
        $isTerminal = ($newStatus === 'finish' || $newStatus === 'fail');
        if ($statusMsg !== '') {
            $msg = $statusMsg;
        } elseif ($newStatus === 'finish') {
            $msg = '处理完成';
        } elseif ($newStatus === 'fail') {
            $msg = '任务处理失败';
        } elseif ($newStatus === 'not') {
            $msg = '任务等待处理';
        } else {
            $msg = '任务处理中，请稍后查询';
        }
        $returns = $newStatus === 'finish'
            ? self::encodeReturns(isset($data['returns_data']) ? $data['returns_data'] : null) : '';
        $row = [
            'uid'             => $uid,
            'product_id'      => $productId,
            'log_id'          => $log ? (int) $log['id'] : 0,
            'task_id'         => $taskId,
            'serialnumber'    => $serial !== '' ? $serial : null,
            'jk_mark'         => $jkMark,
            'client_ip'       => $clientIp,
            'tracking_id'     => mb_substr($requestId, 0, 64),
            'returns_data'    => $returns !== '' ? $returns : ($newStatus === 'finish' ? '{}' : null),
            'status'          => $newStatus,
            'status_msg'      => mb_substr($msg, 0, 500),
            'task_msg'        => '',
            'start_time'      => $startTime,
            'end_time'        => $isTerminal ? $now : null,
            'price_mode'      => mb_substr($priceMode, 0, 20),
            'prepay_point'    => $prepayPoint,
            'intent_no'       => mb_substr($intentNo, 0, 32),
            'point_cost'      => $pointCost,
            'settle_order_no' => mb_substr($settleOrderNo, 0, 32),
            'bill_no'         => mb_substr($billNo, 0, 32),
            'refund_status'   => self::initialRefundStatus($priceMode, $pointCost),
            'created_at'      => $now,
            'updated_at'      => $now,
        ];
        try {
            $id = self::insertRow($row);
            return Db::name('getapi_async_tasks')->where('id', (int) $id)->find();
        } catch (\Throwable $e) {
            if (self::isDuplicateKey($e)) {
                return Db::name('getapi_async_tasks')->where('task_id', $taskId)->find();
            }
            throw $e;
        }
    }

    // ==================== 内部工具 ====================

    /**
     * 初始退款状态：已产生费用或后付费待出账 → 0（待定）；否则 2（无需退款）
     */
    private static function initialRefundStatus($priceMode, $pointCost)
    {
        if ((float) $pointCost > 0 || (string) $priceMode === 'per_upstream_cost') {
            return 0;
        }
        return 2;
    }

    private static function findBySerial($uid, $jkMark, $serial)
    {
        $query = function () use ($uid, $jkMark, $serial) {
            return Db::name('getapi_async_tasks')
                ->where('uid', $uid)
                ->where('jk_mark', $jkMark)
                ->where('serialnumber', $serial)
                ->order('id', 'desc')
                ->find();
        };
        try {
            return $query();
        } catch (\Throwable $e) {
            if (!self::isMissingTable($e)) {
                throw $e;
            }
            AsyncTaskSchema::ensure(config('database.prefix'));
            self::$tableEnsured = true;
            return $query();
        }
    }

    /**
     * 插入台账行（strict(false) 保留 null 为 SQL NULL；表缺失自动 ensure 后重试一次）
     */
    private static function insertRow(array $row)
    {
        $query = function () use ($row) {
            return Db::name('getapi_async_tasks')->strict(false)->insertGetId($row);
        };
        try {
            return $query();
        } catch (\Throwable $e) {
            if (self::isMissingTable($e)) {
                AsyncTaskSchema::ensure(config('database.prefix'));
                self::$tableEnsured = true;
                return $query();
            }
            throw $e;
        }
    }

    /**
     * 任务状态归一：finish/fail/not/processing（未知一律按 processing，终态不回退）
     */
    private static function normalizeStatus($raw)
    {
        $s = strtolower(trim((string) $raw));
        if (in_array($s, ['finish', 'finished', 'success', 'done', 'completed'], true)) {
            return 'finish';
        }
        if (in_array($s, ['fail', 'failed', 'error', 'timeout'], true)) {
            return 'fail';
        }
        if ($s === 'not') {
            return 'not';
        }
        return 'processing';
    }

    /**
     * 解析时间（时间戳 / 日期字符串）→ 'Y-m-d H:i:s'，非法返回 null
     */
    private static function parseTime($value)
    {
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            $ts = (int) $value;
            return $ts > 0 ? date('Y-m-d H:i:s', $ts) : null;
        }
        if (is_string($value)) {
            $value = trim($value);
            if ($value === '') {
                return null;
            }
            $ts = strtotime($value);
            return ($ts !== false && $ts > 0) ? date('Y-m-d H:i:s', $ts) : null;
        }
        return null;
    }

    /**
     * returns_data 归一为存储字符串（数组 json_encode；超上限放弃存储）
     */
    private static function encodeReturns($value)
    {
        if ($value === null) {
            return '';
        }
        if (is_array($value) || is_object($value)) {
            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($encoded)) {
                return '';
            }
            return strlen($encoded) > self::RETURNS_MAX_BYTES ? '' : $encoded;
        }
        if (is_scalar($value)) {
            $str = (string) $value;
            if (trim($str) === '') {
                return '';
            }
            return strlen($str) > self::RETURNS_MAX_BYTES ? '' : $str;
        }
        return '';
    }

    /**
     * 定点小数字符串归一（4 位小数；非法值回落 0.0000）
     */
    private static function normalizeDecimal($value)
    {
        if (is_string($value) && preg_match('/^\d+(?:\.\d{1,4})?$/D', trim($value))) {
            return number_format((float) trim($value), 4, '.', '');
        }
        if (is_numeric($value)) {
            $num = (float) $value;
            return $num > 0 ? number_format($num, 4, '.', '') : '0.0000';
        }
        return '0.0000';
    }

    private static function isDuplicateKey(\Throwable $e)
    {
        return (int) $e->getCode() === 23000 || strpos($e->getMessage(), 'Duplicate entry') !== false;
    }

    private static function isMissingTable(\Throwable $e)
    {
        $msg = $e->getMessage();
        return strpos($msg, '42S02') !== false
            || stripos($msg, "doesn't exist") !== false
            || stripos($msg, 'Base table or view not found') !== false;
    }
}
