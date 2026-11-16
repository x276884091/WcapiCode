<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 按量后付费结算服务（per_upstream_cost 唯一扣费入口）
// |
// | 【为什么要有这个服务】被动通知（Acceptnotice::cost）与主动查询（cron
// |   postpaid_bill_pull）是两条触发路径，但「扣费」这件事只能有一套实现，
// |   否则两套逻辑迟早漂移，导致多扣/少扣。故把结算核心抽到本服务，两条路径
// |   共用 settle()——这是「不重复造轮子」的关键落点。
// |
// | 【扣费主体】永远是本站 getapi_log.uid（PhpCode 会员），不是 PythonCode
// |   回传的 uid（那是对方站内的会员ID，与本站无关）。调用方负责先用
// |   findCallLog() 按 tracking_id 定位到本站流水与 uid，再传入 settle()。
// |
// | 【防重扣闸口】yzn_getapi_postpaid_bill.uk_bill_no + settle_status 条件更新。
// |   通知重放、通知与主动查询双触发，都靠这道闸口天然幂等。
// +----------------------------------------------------------------------
namespace app\getapi\service;

use app\getapi\model\GetapiSetting;
use think\Db;
use think\facade\Log;

class PostpaidSettleService
{
    /** 结算结果状态 */
    const ST_SETTLED    = 'settled';    // 本次真正扣费成功（含零成本入账）
    const ST_DUPLICATED = 'duplicated'; // 已结算过，幂等直接返回（对调用方等价于成功）
    const ST_FAILED     = 'failed';     // 真错误，调用方应让对方重试

    /**
     * 结算一笔后付费账单（通知路径与主动查询路径共用）
     *
     * @param array $ctx 结算上下文，调用方解析后传入：
     *   - bill_no       string  必填，PythonCode 侧账单号（幂等键）
     *   - jk_mark       string  必填，接口标识
     *   - tracking_id   string  必填，= 本站 getapi_log.request_id
     *   - uid           int     必填，本站扣费主体（getapi_log.uid）
     *   - log_id        int     选填，getapi_log.id（用于同步 point_status/point_cost）
     *   - upstream_cost float   上游实际成本（元）
     *   - markup_ratio  float   加价倍数
     *   - charge_amount float   选填，应付金额；缺省时按 upstream_cost*markup_ratio 计算
     *   - billing_items array   选填，档位明细（落库供前台展示）
     *   - usage_text    string  选填，用量文案
     *   - product_name  string  选填，产品名（写消费流水备注）
     *   - cx_code       string  选填，渠道码
     *   - settle_way    string  选填，notice / pull，默认 notice
     *   - settle_note   string  选填，写进消费流水备注的结算留痕（如网关超时照扣）
     * @return array ['status'=>self::ST_*, 'msg'=>string, 'charge_amount'=>float,
     *                'bill_no'=>string, 'order_no'=>string, 'uid'=>int]
     */
    public static function settle(array $ctx)
    {
        $billNo       = isset($ctx['bill_no']) ? trim((string) $ctx['bill_no']) : '';
        $jkMark       = isset($ctx['jk_mark']) ? trim((string) $ctx['jk_mark']) : '';
        $trackingId   = isset($ctx['tracking_id']) ? trim((string) $ctx['tracking_id']) : '';
        $uid          = isset($ctx['uid']) ? (int) $ctx['uid'] : 0;
        $logId        = isset($ctx['log_id']) ? (int) $ctx['log_id'] : 0;
        $upstreamCost = isset($ctx['upstream_cost']) ? (float) $ctx['upstream_cost'] : 0.0;
        $markupRatio  = isset($ctx['markup_ratio']) ? (float) $ctx['markup_ratio'] : 1.0;
        $billingItems = (isset($ctx['billing_items']) && is_array($ctx['billing_items'])) ? $ctx['billing_items'] : [];
        // 上游原始计量用量：仅供「上游通道-百炼账单明细」页逐字展示，不参与扣费金额。
        $usageJson    = (isset($ctx['usage_json']) && is_array($ctx['usage_json'])) ? $ctx['usage_json'] : [];
        $usageText    = isset($ctx['usage_text']) ? trim((string) $ctx['usage_text']) : '';
        $productName  = isset($ctx['product_name']) ? (string) $ctx['product_name'] : '';
        $cxCode       = isset($ctx['cx_code']) ? (string) $ctx['cx_code'] : '';
        $settleWay    = isset($ctx['settle_way']) ? (string) $ctx['settle_way'] : 'notice';
        // 结算备注（典型场景：本站流水 code!=0 的网关超时）。金额照扣，但必须在
        // 消费流水里留一行痕，否则客服面对「用户那一次报错却被扣了钱」无从解释。
        $settleNote   = isset($ctx['settle_note']) ? trim((string) $ctx['settle_note']) : '';

        // 应付金额：以 PythonCode 传来的 charge_amount 为准，不重算（对方已按其 markup 计算）；
        // 缺省（如老通知未带该字段）才用 upstream_cost*markup_ratio 兜底。
        $chargeAmount = isset($ctx['charge_amount']) && $ctx['charge_amount'] !== null && $ctx['charge_amount'] !== ''
            ? round((float) $ctx['charge_amount'], 4)
            : round($upstreamCost * $markupRatio, 4);

        $base = ['bill_no' => $billNo, 'uid' => $uid, 'charge_amount' => $chargeAmount, 'order_no' => ''];

        if ($billNo === '' || $uid <= 0) {
            return $base + ['status' => self::ST_FAILED, 'msg' => 'missing bill_no or uid'];
        }

        // ── 1. bill_no 查重：已结算 → 幂等返回 duplicated ──
        $exists = Db::name('getapi_postpaid_bill')->where('bill_no', $billNo)->find();
        if ($exists && $exists['settle_status'] === self::ST_SETTLED) {
            Log::info('postpaid/settle: [duplicated] 账单已结算, bill_no=' . $billNo . ', tracking_id=' . $trackingId);
            return $base + ['status' => self::ST_DUPLICATED, 'msg' => 'already settled',
                'order_no' => (string) $exists['spend_order_no']];
        }

        // ── 2. 落 yzn_getapi_postpaid_bill（settle_status=unsettled）──
        if (!$exists) {
            try {
                Db::name('getapi_postpaid_bill')->strict(false)->insert([
                    'bill_no'       => $billNo,
                    'jk_mark'       => $jkMark,
                    'uid'           => $uid,
                    'cx_code'       => $cxCode,
                    'tracking_id'   => $trackingId,
                    'usage_text'    => mb_substr($usageText, 0, 255),
                    'billing_items' => $billingItems ? json_encode($billingItems, JSON_UNESCAPED_UNICODE) : null,
                    'usage_json'    => $usageJson ? json_encode($usageJson, JSON_UNESCAPED_UNICODE) : null,
                    'upstream_cost' => $upstreamCost,
                    'markup_ratio'  => $markupRatio,
                    'charge_amount' => $chargeAmount,
                    'settle_status' => 'unsettled',
                    'settle_way'    => $settleWay,
                    'spend_order_no'=> '',
                ]);
            } catch (\Exception $e) {
                // uk_bill_no 冲突 = 并发下另一请求已抢先落库，重新读取继续走结算闸口
                $exists = Db::name('getapi_postpaid_bill')->where('bill_no', $billNo)->find();
                if (!$exists) {
                    Log::error('postpaid/settle: 落账单失败, bill_no=' . $billNo . ', error=' . $e->getMessage());
                    return $base + ['status' => self::ST_FAILED, 'msg' => 'insert bill failed: ' . $e->getMessage()];
                }
                if ($exists['settle_status'] === self::ST_SETTLED) {
                    return $base + ['status' => self::ST_DUPLICATED, 'msg' => 'already settled',
                        'order_no' => (string) $exists['spend_order_no']];
                }
            }
        }

        $orderNo = BillingService::makeOrderNo('PB');

        // ── 零成本（上游成本 0 / 任务失败零用量）：入账标记为已结算但不扣任何点数 ──
        if ($chargeAmount <= 0) {
            Db::name('getapi_postpaid_bill')->where('bill_no', $billNo)
                ->where('settle_status', '<>', self::ST_SETTLED)
                ->update(['settle_status' => self::ST_SETTLED, 'settled_at' => date('Y-m-d H:i:s'),
                    'charge_amount' => 0, 'spend_order_no' => '']);
            if ($logId > 0) {
                $zeroLogUpdate = ['point_cost' => 0, 'upstream_cost' => $upstreamCost, 'point_status' => 1];
                if ($usageText !== '') {
                    $zeroLogUpdate['upstream_dosage'] = $usageText;
                }
                Db::name('getapi_log')->where('id', $logId)->where('point_status', 0)->update($zeroLogUpdate);
            }
            Log::info('postpaid/settle: [zero-cost] 上游成本为 0，不扣费, bill_no=' . $billNo
                . ', tracking_id=' . $trackingId);
            return $base + ['status' => self::ST_SETTLED, 'msg' => 'zero cost', 'order_no' => ''];
        }

        // ── postpaid_min_point 审计（仅告警，绝不阻断扣费）──
        // 门槛是「调用前」的准入闸（GatewayService 已校验）；结算时若因扣费跌破门槛，
        // 只记日志供追缴，若在此阻断就会造成「少扣」，违背总目标。
        $minPoint = (float) GetapiSetting::get('postpaid_min_point', 0);

        // ── 3~8. 事务扣费：抢账单锁 → 行锁扣点数（可透支）→ 写消费流水 → 同步调用流水 ──
        Db::startTrans();
        try {
            // 抢锁：账单从未结算改为已结算。抢不到 = 已被并发请求结算过。
            $claimed = Db::name('getapi_postpaid_bill')
                ->where('bill_no', $billNo)
                ->where('settle_status', '<>', self::ST_SETTLED)
                ->update([
                    'settle_status'  => self::ST_SETTLED,
                    'settled_at'     => date('Y-m-d H:i:s'),
                    'spend_order_no' => $orderNo,
                    'charge_amount'  => $chargeAmount,
                ]);
            if (!$claimed) {
                Db::commit();
                Log::info('postpaid/settle: [duplicated] 并发重复通知，已由其他请求结算, bill_no=' . $billNo);
                return $base + ['status' => self::ST_DUPLICATED, 'msg' => 'already settled (concurrent)'];
            }

            // 行锁读取点数，全额扣费；余额不足则透支为负（欠费体现为 member.point 负余额，可追缴）
            $member   = Db::name('member')->where('id', $uid)->lock(true)->find();
            $point    = $member ? (float) $member['point'] : 0.0;
            $newPoint = round($point - $chargeAmount, 4);
            $arrears  = $newPoint < 0 ? round(-$newPoint, 4) : 0.0;

            Db::name('member')->where('id', $uid)->update(['point' => $newPoint]);

            if ($arrears > 0) {
                Log::warning('postpaid/settle: [arrears] 点数不足已透支, uid=' . $uid . ', bill_no=' . $billNo
                    . ', 应付=' . $chargeAmount . ', 扣后余额=' . $newPoint . ', 欠费=' . $arrears);
            }
            if ($minPoint > 0 && $newPoint < $minPoint) {
                Log::warning('postpaid/settle: [below-min] 扣费后点数低于后付费门槛, uid=' . $uid
                    . ', 余额=' . $newPoint . ', 门槛=' . $minPoint . ', bill_no=' . $billNo);
            }

            // 消费流水（全额入账，欠费在备注标注）
            $remark = $arrears > 0
                ? sprintf('（点数不足，应付 %s 元，已透支，扣后余额 %s 元，尚欠 %s 元）', $chargeAmount, $newPoint, $arrears)
                : '';
            if ($settleNote !== '') {
                $remark = $remark === '' ? $settleNote : $remark . ' ' . $settleNote;
            }
            self::writeSpendLog($uid, $chargeAmount, $productName, $jkMark, $orderNo, $settleWay, $remark);

            // 同步调用流水（best-effort，供账单明细页展示；抢不到锁说明已被处理）
            // usage_text 为空（如 cron 主动查询路径不带用量文案）时不覆写已有 upstream_dosage
            if ($logId > 0) {
                $logUpdate = [
                    'upstream_cost' => $upstreamCost,
                    'point_status'  => 1,
                    'point_cost'    => $chargeAmount,
                ];
                if ($usageText !== '') {
                    $logUpdate['upstream_dosage'] = $usageText;
                }
                Db::name('getapi_log')->where('id', $logId)->where('point_status', 0)->update($logUpdate);
            }

            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            // 结算失败留痕，主动查询（cron）可捞起 failed 账单重试
            Db::name('getapi_postpaid_bill')->where('bill_no', $billNo)
                ->where('settle_status', '<>', self::ST_SETTLED)
                ->update(['settle_status' => 'failed']);
            Log::error('postpaid/settle: 扣费异常已回滚, bill_no=' . $billNo . ', tracking_id=' . $trackingId
                . ', error=' . $e->getMessage());
            return $base + ['status' => self::ST_FAILED, 'msg' => 'billing failed: ' . $e->getMessage()];
        }

        Log::info('postpaid/settle: billing success, bill_no=' . $billNo . ', uid=' . $uid
            . ', upstream_cost=' . $upstreamCost . ', markup=' . $markupRatio
            . ', charged=' . $chargeAmount . ', way=' . $settleWay);

        return $base + ['status' => self::ST_SETTLED, 'msg' => 'ok', 'order_no' => $orderNo];
    }

    /**
     * 查找本次通知/账单对应的本站调用流水（通知路径与主动查询路径共用）
     *
     * 匹配优先级：
     *   1. request_id = tracking_id 且 product_id 匹配（最可靠、有索引）
     *   2. upstream_request_id = 上游任务号 且 product_id 匹配（仅部分接口回传）
     *   3. request_id = tracking_id（去掉 product_id）—— 兜住产品被重建导致 product_id 漂移
     *
     * @param int    $productId          产品ID（0 表示不带 product_id 约束）
     * @param string $trackingId         本站 request_id
     * @param string $upstreamTrackingId 上游任务号（可空）
     * @return array|null
     */
    public static function findCallLog($productId, $trackingId, $upstreamTrackingId = '')
    {
        if ($trackingId === '') {
            return null;
        }
        if ($productId > 0) {
            $log = Db::name('getapi_log')->where('request_id', $trackingId)
                ->where('product_id', $productId)->find();
            if ($log) {
                return $log;
            }
            if ($upstreamTrackingId !== '') {
                $log = Db::name('getapi_log')->where('upstream_request_id', $upstreamTrackingId)
                    ->where('product_id', $productId)->find();
                if ($log) {
                    return $log;
                }
            }
        }
        // 兜底：request_id 是 32 位随机 hex，全站唯一，去掉 product_id 再找一次
        $log = Db::name('getapi_log')->where('request_id', $trackingId)->find();
        if ($log && $productId > 0 && (int) $log['product_id'] !== $productId) {
            Log::warning('postpaid/settle: product_id 漂移, tracking_id=' . $trackingId
                . ', 期望=' . $productId . ', 实际=' . $log['product_id'] . ' —— 请核对产品是否被重建');
        }
        return $log;
    }

    /**
     * 写入消费记录（在 settle 的事务内调用）
     *
     * 【不再在本方法内 try/catch】旧写法把 insert 异常吞成一行 error 日志，事务照样 commit，
     * 结果是「点数已扣、账单已标 settled、消费流水缺失」——三本账对不上且无法回溯。
     * 现在让异常冒到 settle() 的事务 catch：整体回滚 + 账单置 failed + 返回失败，
     * 对端按退避重投、cron 主动查询也能捞起 failed 账单重试（bill_no 幂等，重试安全）。
     * 宁可少扣可重试，不可扣了无账。
     *
     * @param int    $uid         用户ID
     * @param float  $money       实际扣费金额（元）
     * @param string $productName 产品名
     * @param string $jkMark      接口标识
     * @param string $orderNo     订单号（PB 前缀）
     * @param string $settleWay   notice / pull
     * @param string $remark      追加备注（如欠费说明）
     */
    protected static function writeSpendLog($uid, $money, $productName, $jkMark, $orderNo, $settleWay, $remark = '')
    {
        $wayText = $settleWay === 'pull' ? '主动查询补扣' : '异步回调';
        // IP：通知路径有真实请求 IP；cron CLI 主动查询路径无请求上下文，降级为空串
        $ip = '';
        try {
            $ip = request()->ip();
        } catch (\Exception $e) {
            $ip = '';
        }
        $msg = '调用：' . $productName . '，接口标识：' . $jkMark
            . ' 产生的扣费（' . $wayText . '）' . $remark;
        $entry = [
            'creat_at'   => $orderNo,
            'orderid_id' => $orderNo,
            'uid'        => $uid,
            'money'      => $money,
            'type'       => 2,
            // pay_spend.msg 为 varchar(255)，超长会被 MySQL 非严格模式静默截断，这里显式裁剪
            'msg'        => mb_substr($msg, 0, 255),
            'event'      => 'getapi/PostpaidSettle/settle',
            'addtime'    => time(),
            'ip'         => $ip,
        ];
        Db::name('pay_spend')->strict(false)->insert($entry);
    }
}
