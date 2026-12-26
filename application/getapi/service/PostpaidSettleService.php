<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 按量后付费 v2 强事务结算服务（通知与主动查账的唯一扣费入口）。
// |
// | 本地扣费主体只来自调用前 intent；通知体 uid 是上游平台 UID，
// | 仅用于留痕。getapi_log 只保存 call_log_id，可写入失败或按留存策略清理，
// | 不能成为结算主体的真源。
// |
// | 冲正语义：转发前已按 intent.prepay_point 原子预扣，账单到达后按
// | delta = 实扣(deduct_amount) − 预扣 多退少补：>0 补扣资金日志(reduce)，
// | <0 返还资金日志(add)（零成本天然全额退），=0 不动；补扣允许透支为负。
// | 历史无预扣行 prepay_point=0 → delta=实扣全额扣，与旧行为一致。
// |
// | nonce、intent、账单、会员、pay_fund_log、调用日志与 intent 终态同事务。
// | 任一步失败整体回滚，绝不留下已扣点/已结算/已消耗 nonce 的假成功。
// +----------------------------------------------------------------------
namespace app\getapi\service;

use app\getapi\library\PostpaidMoney;
use app\pay\library\FundLog;
use think\Db;
use think\facade\Log;
require_once __DIR__ . '/../../pay/library/FundLog.php';

class PostpaidSettleService
{
    const ST_SETTLED    = 'settled';
    const ST_DUPLICATED = 'duplicated';
    const ST_FAILED     = 'failed';

    /**
     * v2 协议入口：通知与主动查账共用同一强事务，并映射为逐项回写状态。
     */
    public static function settleV2(array $ctx): array
    {
        try {
            $result = self::settle($ctx);
        } catch (\InvalidArgumentException $e) {
            return ['status' => 'rejected', 'code' => (int) $e->getCode(), 'message' => $e->getMessage()];
        }
        if ($result['status'] === self::ST_FAILED) {
            return [
                'status' => !empty($result['reject']) ? 'rejected' : 'retryable',
                'code' => (int) ($result['error_code'] ?? 50001),
                'message' => $result['msg'],
                'bill_no' => $result['bill_no'],
                'deduct_amount' => $result['deduct_amount'],
            ];
        }
        return [
            'status' => 'success', 'code' => 0, 'message' => $result['msg'],
            'bill_no' => $result['bill_no'], 'deduct_amount' => $result['deduct_amount'],
            'uid' => $result['uid'], 'charge_amount' => $result['charge_amount'],
            'order_no' => $result['order_no'],
        ];
    }

    /**
     * 结算一笔 v2 后付费账单。
     *
     * 入参金额必须是固定精度字符串：成本/应收 6 位，倍数/实扣 4 位。
     * tracking_id + jk_mark 用于锁定 intent；product_id 仅作可选身份线索，
     * 本地 uid 不接受调用方指定。
     *
     * @return array status/msg/bill_no/uid/charge_amount/deduct_amount/order_no/reject
     */
    public static function settle(array $ctx)
    {
        $billNo       = self::textField($ctx, 'bill_no', 32);
        $jkMark       = self::textField($ctx, 'jk_mark', 64);
        $trackingId   = self::textField($ctx, 'tracking_id', 64);
        $productId    = isset($ctx['product_id']) ? (int) $ctx['product_id'] : 0;
        $platformUid  = isset($ctx['platform_uid']) ? (int) $ctx['platform_uid'] : (int) ($ctx['uid'] ?? 0);
        $upstreamCost = self::fixedField($ctx, 'upstream_cost', 6, 'parseMicros', 'formatMicros');
        $markupRatio  = self::fixedField($ctx, 'markup_ratio', 4, 'parseRatio', 'formatRatio');
        $chargeAmount = self::fixedField($ctx, 'charge_amount', 6, 'parseMicros', 'formatMicros');
        $deductAmount = self::fixedField($ctx, 'deduct_amount', 4, 'parseDeduct', 'formatDeduct');
        $payloadHash  = self::textField($ctx, 'payload_hash', 64);
        $nonce        = self::textField($ctx, 'nonce', 64);
        $purpose      = self::textField($ctx, 'purpose', 24);
        $settleWay    = self::textField($ctx, 'settle_way', 16) ?: 'notice';
        $upstreamTask = self::textField($ctx, 'upstream_task_id', 64);
        $logId        = isset($ctx['log_id']) ? (int) $ctx['log_id'] : 0;
        $productName  = isset($ctx['product_name']) ? (string) $ctx['product_name'] : '';
        $cxCode       = isset($ctx['cx_code']) ? (string) $ctx['cx_code'] : '';
        $usageText    = isset($ctx['usage_text']) ? trim((string) $ctx['usage_text']) : '';
        $settleNote   = isset($ctx['settle_note']) ? trim((string) $ctx['settle_note']) : '';
        $billingItems = isset($ctx['billing_items']) && is_array($ctx['billing_items']) ? $ctx['billing_items'] : [];
        $usageJson    = isset($ctx['usage_json']) && is_array($ctx['usage_json']) ? $ctx['usage_json'] : [];
        $base = [
            'bill_no' => $billNo, 'uid' => 0, 'charge_amount' => $chargeAmount,
            'deduct_amount' => $deductAmount, 'order_no' => '', 'reject' => false,
        ];

        try {
            if ((int) ($ctx['origin_protocol_version'] ?? 2) !== 2) {
                throw new \InvalidArgumentException('历史 v1 账单禁止进入 v2 结算', 40901);
            }
            if ($billNo === '' || $jkMark === '' || $trackingId === '' || $platformUid <= 0) {
                throw new \InvalidArgumentException('v2 账单身份字段不完整', 42201);
            }
            if (!preg_match('/^[0-9a-f]{64}$/D', $payloadHash) || !preg_match('/^[0-9a-f]{32}$/D', $nonce)) {
                throw new \InvalidArgumentException('payload_hash 或 nonce 格式无效', 42201);
            }
            if (!in_array($purpose, ['bill-notice', 'bill-pull'], true)
                || !in_array($settleWay, ['notice', 'pull'], true)
                || ($purpose === 'bill-notice' && $settleWay !== 'notice')
                || ($purpose === 'bill-pull' && $settleWay !== 'pull')) {
                throw new \InvalidArgumentException('结算用途与方式不一致', 42201);
            }
            $costMicros = PostpaidMoney::parseMicros($upstreamCost);
            $ratioScaled = PostpaidMoney::parseRatio($markupRatio);
            $chargeMicros = PostpaidMoney::parseMicros($chargeAmount);
            $deductScaled = PostpaidMoney::parseDeduct($deductAmount);
            if ($chargeMicros !== PostpaidMoney::chargeMicros($costMicros, $ratioScaled)
                || $deductScaled !== PostpaidMoney::deduct1e4($chargeMicros)) {
                throw new \InvalidArgumentException('成本、倍数、应收或实扣金额关系不一致', 42201);
            }
        } catch (\InvalidArgumentException $e) {
            return self::failure($base, $e->getMessage(), true, (int) $e->getCode());
        }

        // ThinkPHP 5.1 的 startTrans() 返回 void；启动异常由连接层抛出，不能把返回值当布尔门。
        Db::startTrans();

        try {
            // 1. nonce 必须与资金操作同事务；重复 nonce 是协议重放，不是账单幂等命中。
            try {
                Db::name('getapi_postpaid_nonce')->insert([
                    'nonce' => $nonce, 'purpose' => $purpose,
                    'platform_uid' => $platformUid, 'created_at' => time(),
                ]);
            } catch (\Throwable $e) {
                if (self::isDuplicateKey($e)) {
                    throw new \InvalidArgumentException('nonce 已使用，拒绝重放', 40901);
                }
                throw $e;
            }

            // 2. 锁定调用前意图；不得回退到 getapi_log 或报文 uid 推断扣费主体。
            $intent = Db::name('getapi_postpaid_intent')
                ->where('request_id', $trackingId)
                ->where('jk_mark', $jkMark)
                ->lock(true)->find();
            if (!$intent) {
                throw new \InvalidArgumentException('找不到匹配的后付费调用意图', 40401);
            }
            if ($productId > 0 && (int) $intent['product_id'] !== $productId) {
                throw new \InvalidArgumentException('产品标识与 intent 快照不一致', 40901);
            }
            if ((string) $intent['price_mode'] !== 'per_upstream_cost') {
                throw new \InvalidArgumentException('intent 计费模式不一致', 40901);
            }
            $intentStatus = (string) $intent['status'];
            $intentTask = (string) $intent['upstream_task_id'];
            // intent 的任务号来自网关提交响应（本站内部 task_id）；账单任务号来自供应商，
            // 部分同步包装接口还天然为空。二者不是同一命名空间，不能做相等校验；
            // 结算身份由 request_id + jk_mark + product_id + platform_uid 唯一锁定。
            $recoveredTask = $intentTask !== '' ? $intentTask : $upstreamTask;
            if (in_array($intentStatus, ['created', 'upstream_started', 'failed'], true)) {
                // 有效账单证明上游调用已经发生；崩溃或失败残留在行锁内恢复为 unknown。
                $changed = Db::name('getapi_postpaid_intent')->where('intent_no', (string) $intent['intent_no'])
                    ->where('status', 'IN', ['created', 'upstream_started', 'failed'])
                    ->update([
                        'status' => 'unknown', 'upstream_task_id' => $recoveredTask,
                        'last_error' => 'billed upstream recovered from unfinished intent', 'updated_at' => time(),
                    ]);
                if ($changed !== 1) {
                    throw new \RuntimeException('intent unknown 状态转换失败', 50001);
                }
                $intentStatus = 'unknown';
            } elseif (!in_array($intentStatus, ['upstream_finished', 'unknown', 'settled'], true)) {
                throw new \InvalidArgumentException('intent 状态不允许直接结算', 40901);
            }

            $uid = (int) $intent['uid'];
            $intentNo = (string) $intent['intent_no'];
            $base['uid'] = $uid;
            $logId = $logId > 0 ? $logId : (int) $intent['call_log_id'];
            if ($uid <= 0) {
                throw new \InvalidArgumentException('intent 本地用户无效', 40901);
            }
            // 预扣真源在 intent（行锁内读）；交付失败/安全网已退的行此处为 0，按全额结算
            $prepayStr = (string) ($intent['prepay_point'] ?? '0.0000');
            $prepayScaled = PostpaidMoney::parseDeduct($prepayStr);
            $deltaScaled = $deductScaled - $prepayScaled;
            // v2 通知/拉取 ctx 不带产品名，按 intent.product_id 反查兜底，保证冲正流水文案完整（仅展示，不影响账务）。
            if ($productName === '') {
                $productName = (string) Db::name('getapi_product')->where('id', (int) $intent['product_id'])->value('name');
            }

            // 3. 锁定或创建账单，并逐字段拒绝同 bill_no 下的身份/金额冲突。
            $bill = Db::name('getapi_postpaid_bill')->where('bill_no', $billNo)->lock(true)->find();
            if (!$bill) {
                Db::name('getapi_postpaid_bill')->strict(false)->insert([
                    'bill_no' => $billNo, 'jk_mark' => $jkMark, 'uid' => $uid,
                    'platform_uid' => $platformUid, 'cx_code' => mb_substr($cxCode, 0, 64),
                    'tracking_id' => $trackingId, 'intent_no' => $intentNo,
                    'usage_text' => mb_substr($usageText, 0, 255),
                    'billing_items' => $billingItems ? json_encode($billingItems, JSON_UNESCAPED_UNICODE) : null,
                    'usage_json' => $usageJson ? json_encode($usageJson, JSON_UNESCAPED_UNICODE) : null,
                    'upstream_cost' => $upstreamCost, 'markup_ratio' => $markupRatio,
                    'charge_amount' => $chargeAmount, 'deduct_amount' => $deductAmount,
                    'payload_hash' => $payloadHash, 'protocol_version' => 2,
                    'settle_status' => 'unsettled', 'settle_way' => $settleWay,
                    'spend_order_no' => '', 'created_at' => date('Y-m-d H:i:s'),
                ]);
                $bill = Db::name('getapi_postpaid_bill')->where('bill_no', $billNo)->lock(true)->find();
            }
            if (!$bill) {
                throw new \RuntimeException('账单写入后读取失败', 50001);
            }
            self::assertBillIdentity($bill, $base + [
                'jk_mark' => $jkMark, 'platform_uid' => $platformUid, 'tracking_id' => $trackingId,
                'intent_no' => $intentNo, 'upstream_cost' => $upstreamCost, 'markup_ratio' => $markupRatio,
                'payload_hash' => $payloadHash,
            ]);

            if ((string) $bill['settle_status'] === self::ST_SETTLED) {
                if ((string) $intent['status'] !== 'settled' || (string) $intent['bill_no'] !== $billNo) {
                    throw new \RuntimeException('账单与 intent 结算状态不一致', 50001);
                }
                $base['order_no'] = (string) $bill['spend_order_no'];
                Db::commit();
                return $base + ['status' => self::ST_DUPLICATED, 'msg' => 'already settled'];
            }
            if ((string) $intent['status'] === 'settled') {
                throw new \RuntimeException('intent 已结算但账单未结算', 50001);
            }
            if (!in_array($intentStatus, ['upstream_finished', 'unknown'], true)) {
                throw new \InvalidArgumentException('intent 尚未完成上游调用，禁止结算', 40901);
            }

            // 3.5 任务台账行（任务类接口）：按 tracking_id + jk_mark 加行锁读取（Task → Member 锁序）。
            // taskFailed=任务终态为失败：账单结算按「收后退」全额退还本次实扣，并同事务回写退款凭据。
            // 台账行已过 10 天清理时，以 intent 上的失败退款保留标记为接替依据（否则迟到账单会把失败任务错扣为成功）。
            $taskRow = AsyncTaskService::lockByTracking($trackingId, $jkMark);
            $taskFailed = ($taskRow && (string) $taskRow['status'] === 'fail')
                || ((string) ($intent['last_error'] ?? '') === PostpaidIntentService::TASK_FAILED_REFUND_MARK);
            $prevRefundStatus = $taskRow ? (int) $taskRow['refund_status'] : 0;

            // 4. 条件抢占账单；影响 0 行一律回滚，不能继续扣点。
            $orderNo = BillingService::makeOrderNo('PB');
            $claimed = Db::name('getapi_postpaid_bill')
                ->where('bill_no', $billNo)
                ->where('settle_status', 'IN', ['unsettled', 'failed'])
                ->update([
                    'settle_status' => self::ST_SETTLED, 'settled_at' => date('Y-m-d H:i:s'),
                    'spend_order_no' => ($deductScaled > 0 || $prepayScaled > 0) ? $orderNo : '',
                ]);
            if ($claimed !== 1) {
                throw new \RuntimeException('账单结算条件更新失败', 50001);
            }
            $base['order_no'] = ($deductScaled > 0 || $prepayScaled > 0) ? $orderNo : '';

            // 5. 锁定并校验会员；按 delta 冲正（多退少补），补扣余额不足按既有契约透支为负。
            $member = Db::name('member')->where('id', $uid)->lock(true)->find();
            if (!$member) {
                throw new \InvalidArgumentException('扣费会员不存在', 40402);
            }
            if ((int) ($member['status'] ?? 0) !== 1) {
                throw new \InvalidArgumentException('扣费会员已禁用', 40302);
            }
            $memberPointStr = (string) $member['point'];
            $pointNow = PostpaidMoney::parsePoint($memberPointStr);
            if ($deltaScaled !== 0) {
                $newPoint = $pointNow - $deltaScaled;
                $updated = Db::name('member')->where('id', $uid)->where('point', (string) $member['point'])
                    ->update(['point' => PostpaidMoney::formatPoint($newPoint)]);
                if ($updated !== 1) {
                    throw new \RuntimeException('会员点数条件更新失败', 50001);
                }
                $memberPointStr = PostpaidMoney::formatPoint($newPoint);
                $pointNow = $newPoint;
                if ($deltaScaled > 0) {
                    // 补扣：实际 > 预扣（含无预扣的历史/已退行全额扣），支出流水记 delta
                    $deltaAmount = PostpaidMoney::formatDeduct($deltaScaled);
                    $arrears = $newPoint < 0 ? -$newPoint : 0;
                    $remark = $arrears > 0
                        ? sprintf('（点数不足，应付 %s 元，已透支，扣后余额 %s 元，尚欠 %s 元）',
                            $deltaAmount, PostpaidMoney::formatPoint($newPoint), PostpaidMoney::formatPoint($arrears))
                        : '';
                    if ($settleNote !== '') {
                        $remark = $remark === '' ? $settleNote : $remark . ' ' . $settleNote;
                    }
                    $msgOverride = $prepayScaled > 0
                        ? '补扣：调用 ' . $productName . '，接口标识：' . $jkMark
                            . '，实际消费 ' . $deductAmount . ' 元，已预扣 ' . $prepayStr . ' 元，补扣 ' . $deltaAmount . ' 元'
                        : null;
                    self::writeSpendLog($uid, $deltaAmount, $productName, $jkMark, $orderNo, $settleWay, $remark, $msgOverride);
                    self::auditBalance($uid, $billNo, $newPoint);
                } else {
                    // 返还：实际 < 预扣（含零成本全额退），收入流水记 |delta|，usernote 带原因
                    $refundAmount = PostpaidMoney::formatDeduct(-$deltaScaled);
                    $reason = $deductScaled > 0
                        ? '返还：调用 ' . $productName . '，接口标识：' . $jkMark
                            . '，实际消费 ' . $deductAmount . ' 元，已预扣 ' . $prepayStr . ' 元，多退 ' . $refundAmount . ' 元'
                        : '返还：调用 ' . $productName . '，接口标识：' . $jkMark
                            . '，本次服务无成本消耗，全额退还预扣 ' . $prepayStr . ' 元';
                    BillingService::writeIncomeRecord($uid, $refundAmount, $orderNo, $reason, '后付费返还');
                }
            }

            // 5.5 任务失败收后退：账单已到达并实际扣费（含补扣）时全额退还本次实扣。
            // 退点 + 收入流水与任务行退款凭据同事务（步骤 8 回写），行锁 + 凭据防双退。
            $taskRefundPoint = '0.0000';
            $taskRefundOrderNo = '';
            if ($taskFailed && $deductScaled > 0) {
                $pointNow += $deductScaled;
                $updated = Db::name('member')->where('id', $uid)->where('point', $memberPointStr)
                    ->update(['point' => PostpaidMoney::formatPoint($pointNow)]);
                if ($updated !== 1) {
                    throw new \RuntimeException('任务失败退还点数条件更新失败', 50001);
                }
                $memberPointStr = PostpaidMoney::formatPoint($pointNow);
                $taskRefundPoint = PostpaidMoney::formatDeduct($deductScaled);
                $taskRefundOrderNo = BillingService::makeOrderNo('PR');
                $reason = '返还：调用 ' . $productName . '，接口标识：' . $jkMark
                    . '，任务执行失败，全额退还本次扣费 ' . $deductAmount . ' 元';
                BillingService::writeIncomeRecord($uid, $taskRefundPoint, $taskRefundOrderNo, $reason, '后付费返还');
            }

            // 6. 日志是展示附属数据，但一旦 intent 绑定了 log_id，更新 0 行必须回滚。
            if ($logId > 0) {
                $logUpdate = [
                    'upstream_cost' => $upstreamCost, 'point_status' => 1, 'point_cost' => $deductAmount,
                ];
                if ($usageText !== '') {
                    $logUpdate['upstream_dosage'] = $usageText;
                }
                $updated = Db::name('getapi_log')->where('id', $logId)->where('uid', $uid)
                    ->where('point_status', 0)->update($logUpdate);
                if ($updated !== 1) {
                    throw new \RuntimeException('调用日志结算条件更新失败', 50001);
                }
            }

            // 7. intent 终态最后写入；CAS 失败同样回滚全部资金与 nonce。
            $updated = Db::name('getapi_postpaid_intent')->where('intent_no', $intentNo)
                ->where('status', 'IN', ['upstream_finished', 'unknown'])
                ->update([
                    'status' => 'settled', 'bill_no' => $billNo, 'upstream_task_id' => $recoveredTask,
                    'last_error' => '', 'updated_at' => time(),
                ]);
            if ($updated !== 1) {
                throw new \RuntimeException('intent 结算条件更新失败', 50001);
            }

            // 8. 任务台账回写（仅任务类调用）：记实扣/账单/流水，任务失败时同事务写退款凭据。
            // 任务行已在步骤 3.5 加行锁（intent → bill → task → member 锁序），此处直接更新。
            if ($taskRow) {
                $now = date('Y-m-d H:i:s');
                $taskUpdate = [
                    'point_cost'      => $deductAmount,
                    'bill_no'         => $billNo,
                    'settle_order_no' => (string) $base['order_no'],
                    'updated_at'      => $now,
                ];
                if ($taskFailed) {
                    // 已有退款凭据（预扣已由失败退款 / 72h 安全网退还）：保留原凭据不覆盖，
                    // 本次实扣（若有）已在步骤 5.5 同事务退还，退款单号见资金流水。
                    if ($prevRefundStatus !== 1) {
                        if ($deductScaled > 0) {
                            // 实扣已由步骤 5.5 全额退还（PR 流水）；实扣小于预扣时步骤 5 已退差额，
                            // 退款额按本次流程总退额 max(预扣, 实扣) 记（净账为 0）
                            $taskUpdate['refund_status']   = 1;
                            $taskUpdate['point_refunded']  = 1;
                            $taskUpdate['refund_point']    = PostpaidMoney::formatDeduct(max($prepayScaled, $deductScaled));
                            $taskUpdate['refund_order_no'] = $taskRefundOrderNo;
                            $taskUpdate['refund_msg']      = '';
                            $taskUpdate['refund_time']     = $now;
                        } elseif ($prepayScaled > 0) {
                            // 零成本账单：delta 已全额退还预扣（PB 单号），无额外退款流水
                            $taskUpdate['refund_status']   = 1;
                            $taskUpdate['refund_point']    = $prepayStr;
                            $taskUpdate['refund_order_no'] = (string) $base['order_no'];
                            $taskUpdate['refund_msg']      = '';
                            $taskUpdate['refund_time']     = $now;
                        } elseif ($prevRefundStatus === 0) {
                            $taskUpdate['refund_status'] = 2;
                        }
                    }
                } else {
                    // 任务未失败：已完成或无实扣 → 无需退款；仍在处理中且已实扣 → 保留 0 待定，
                    // 后续 taskresult 终态为 fail 时由 refundForFailedTask 按实扣全额退还
                    $taskUpdate['refund_status'] = ($deductScaled > 0 && (string) $taskRow['status'] !== 'finish') ? 0 : 2;
                }
                Db::name('getapi_async_tasks')->where('id', (int) $taskRow['id'])->update($taskUpdate);
            }

            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            $reject = $e instanceof \InvalidArgumentException;
            $code = $reject ? (int) $e->getCode() : 50001;
            Log::error('postpaid/settle: 强事务结算已回滚, bill_no=' . $billNo
                . ', tracking_id=' . $trackingId . ', error=' . $e->getMessage());
            return self::failure($base, $e->getMessage(), $reject, $code);
        }

        Log::info('postpaid/settle: billing success, bill_no=' . $billNo . ', uid=' . $base['uid']
            . ', upstream_cost=' . $upstreamCost . ', markup=' . $markupRatio
            . ', charged=' . $deductAmount . ', way=' . $settleWay);
        return $base + ['status' => self::ST_SETTLED, 'msg' => $deductScaled > 0 ? 'ok' : 'zero cost'];
    }

    /** 消费流水必须与账单/扣点同事务，insert 失败不得吞掉。$msgOverride 承载预扣冲正「补扣」文案。 */
    protected static function writeSpendLog($uid, $money, $productName, $jkMark, $orderNo, $settleWay, $remark = '', $msgOverride = null)
    {
        $wayText = $settleWay === 'pull' ? '主动查询补扣' : '异步回调';
        $msg = $msgOverride !== null
            ? $msgOverride . '（' . $wayText . '）' . $remark
            : '调用：' . $productName . '，接口标识：' . $jkMark
                . ' 产生的扣费（' . $wayText . '）' . $remark;
        FundLog::write($uid, FundLog::TYPE_POINT, $money, FundLog::CATEGORY_REDUCE, '后付费补扣', '订单号：' . $orderNo . '，' . $msg);
    }

    private static function assertBillIdentity(array $bill, array $ctx)
    {
        $expected = [
            'jk_mark' => $ctx['jk_mark'], 'uid' => $ctx['uid'], 'platform_uid' => $ctx['platform_uid'],
            'tracking_id' => $ctx['tracking_id'], 'intent_no' => $ctx['intent_no'],
            'upstream_cost' => $ctx['upstream_cost'], 'markup_ratio' => $ctx['markup_ratio'],
            'charge_amount' => $ctx['charge_amount'], 'deduct_amount' => $ctx['deduct_amount'],
            'payload_hash' => $ctx['payload_hash'], 'protocol_version' => 2,
        ];
        foreach ($expected as $field => $value) {
            if ((string) ($bill[$field] ?? '') !== (string) $value) {
                throw new \InvalidArgumentException('账单字段冲突：' . $field, 40901);
            }
        }
    }

    private static function auditBalance($uid, $billNo, $newPoint)
    {
        if ($newPoint < 0) {
            Log::warning('postpaid/settle: [arrears] 点数不足已透支, uid=' . $uid
                . ', bill_no=' . $billNo . ', 扣后余额=' . PostpaidMoney::formatPoint($newPoint));
        }
        // 旧 postpaid_min_point 审计已废弃：准入门槛改由转发前原子预扣（prepay_point）承担
    }

    private static function fixedField(array $ctx, $key, $places, $parser, $formatter)
    {
        $value = $ctx[$key] ?? '';
        if (!is_string($value) || strlen($value) > 32) {
            throw new \InvalidArgumentException($key . ' 必须是定点字符串', 42201);
        }
        $parsed = PostpaidMoney::$parser($value);
        if (PostpaidMoney::$formatter($parsed) !== $value) {
            throw new \InvalidArgumentException($key . ' 必须固定 ' . $places . ' 位', 42201);
        }
        return $value;
    }

    private static function textField(array $ctx, $key, $maximum)
    {
        $value = isset($ctx[$key]) && is_scalar($ctx[$key]) ? trim((string) $ctx[$key]) : '';
        if (strlen($value) > $maximum) {
            throw new \InvalidArgumentException($key . ' 超长', 42201);
        }
        return $value;
    }

    private static function failure(array $base, $message, $reject, $code)
    {
        $base['reject'] = $reject;
        $base['error_code'] = $code;
        return $base + ['status' => self::ST_FAILED, 'msg' => $message];
    }

    private static function isDuplicateKey(\Throwable $e)
    {
        return (int) $e->getCode() === 23000 || strpos($e->getMessage(), 'Duplicate entry') !== false;
    }
}
