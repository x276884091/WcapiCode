<?php
namespace app\pay\handler;

use think\Db;
use app\common\library\PayHandler;
use app\pay\library\PayConfig;

/**
 * 点数充值业务处理器
 * 支付成功后增加用户点数并写入账记录
 */
class AddmoneyHandler implements PayHandler
{
    public function onPaid(array $order): bool
    {
        $outTradeNo = $order['out_trade_no'];
        $uid = $order['uid'];

        // 幂等检查：防止重复处理
        $exists = Db::name('pay_account')->where('trade_sn', $outTradeNo)->value('id');
        if ($exists) {
            return true;
        }

        // 充值金额即点数（1元=1点，保留3位小数）
        $czQuantity = number_format((float) $order['amount'], 3, '.', '');
        if ((float) $czQuantity <= 0) {
            \think\facade\Log::error("AddmoneyHandler 点数异常 uid={$uid} order={$outTradeNo} amount={$order['amount']}");
            return false;
        }

        // 事务包裹：写流水 -> 加点数 -> 完成订单（任一失败回滚）
        Db::startTrans();
        try {
            $payAccount = [
                'trade_sn'   => $outTradeNo,
                // 订单号取本笔 PT 单号：yzn_xt_order 没有 orderid_id 列，原来读 $order['orderid_id'] ?? ''
                // 恒为空串，导致收入记录里的订单号为空、按订单号筛选查不到充值流水。
                'orderid_id' => $outTradeNo,
                'uid'        => $uid,
                'username'   => $order['username'],
                'money'      => $czQuantity,
                'type'       => '2', // 积分类型：2=点数
                'usernote'   => '点数充值',
                'addtime'    => time(),
                'paytime'    => time(),
                'status'     => 'succ',
            ];
            Db::name('pay_account')->strict(false)->insertGetId($payAccount);

            $r = Db::name('member')->where('id', $uid)->setInc('point', $czQuantity);
            if ($r === false) {
                throw new \Exception("增加点数失败");
            }

            // 充值返佣：给上级返佣（开关开启且存在有效上级时）
            $this->giveRebateToInviter($uid, $outTradeNo, $czQuantity);

            Db::name('xt_order')->where('out_trade_no', $outTradeNo)->update(['status' => 1]);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            \think\facade\Log::error("AddmoneyHandler::onPaid uid={$uid} order={$outTradeNo} 错误:" . $e->getMessage());
            return false;
        }

        // 重置点数不足通知（事务外，失败不影响主流程）
        $noticeId = Db::name('xt_notice')->where('uid', $uid)->where('event', 'dianshu')->value('id');
        if ($noticeId) {
            Db::name('xt_notice')->where('uid', $uid)->where('event', 'dianshu')->update(['cishu' => 0]);
        }
        return true;
    }

    /**
     * 充值返佣给上级
     * @param int    $uid          充值用户UID
     * @param string $outTradeNo   本次充值订单号
     * @param float  $czQuantity   充值点数
     */
    protected function giveRebateToInviter(int $uid, string $outTradeNo, float $czQuantity): void
    {
        // 1) 读取 pay 模块配置（开关、返佣比例，存于 PAY模块-参数设置-基础设置）
        if (!PayConfig::get('cz_proportion')) {
            return;
        }

        $rate = floatval(PayConfig::get('sy_proportion'));
        if ($rate <= 0) {
            return;
        }

        // 2) 读取充值用户，必须有有效上级
        $member = Db::name('member')->where('id', $uid)->field('sj_uid,username')->find();
        if (!$member || empty($member['sj_uid']) || $member['sj_uid'] <= 1) {
            return;
        }

        $inviterUid = (int) $member['sj_uid'];
        if ($inviterUid === $uid) {
            return;
        }

        // 3) 读取上级信息
        $inviter = Db::name('member')->where('id', $inviterUid)->field('id,username')->find();
        if (!$inviter) {
            return;
        }

        // 4) 计算返佣金额： recharge * rate / 100（比例为百分比 %）
        $commission = round($czQuantity * $rate / 100, 4);
        if ($commission <= 0) {
            return;
        }

        // 5) 给上级加佣金（返佣记入 amount 余额/佣金，可提现，不参与点数消耗）
        $r = Db::name('member')->where('id', $inviterUid)->setInc('amount', $commission);
        if ($r === false) {
            throw new \Exception("返佣增加佣金失败");
        }

        // 6) 写入返佣流水（type=1 余额/佣金）
        Db::name('pay_account')->strict(false)->insertGetId([
            'trade_sn'   => 'R' . $outTradeNo,
            'orderid_id' => $outTradeNo,
            'uid'        => $inviterUid,
            'username'   => $inviter['username'],
            'money'      => $commission,
            'type'       => '1',
            'usernote'   => "下级充值返佣(uid:{$uid})",
            'addtime'    => time(),
            'paytime'    => time(),
            'status'     => 'succ',
        ]);

        // 7) 写入返佣订单（实时结算，status=1 已结算）
        Db::name('pay_rebate')->strict(false)->insertGetId([
            'uid'             => $uid,
            'sj_uid'          => $inviterUid,
            'order_no'        => $outTradeNo,
            'recharge_amount' => $czQuantity,
            'rebate_amount'   => $commission,
            'status'          => 1,
            'create_time'     => time(),
            'update_time'     => time(),
        ]);
    }

    /**
     * 退款时撤销已结算的返佣（防套利：只要发生退款即全额撤销该订单返佣）
     * 从上级 amount 扣回佣金，并写支出记录；上级余额不足时最多扣到 0 并记日志。
     * @param string $orderNo 充值订单号（out_trade_no）
     */
    public static function revokeRebate(string $orderNo): void
    {
        $rebate = Db::name('pay_rebate')->where('order_no', $orderNo)->find();
        // 无返佣订单或已撤销，无需处理（普通订单退款不受影响）
        if (!$rebate || $rebate['status'] != 1) {
            return;
        }

        $commission = (float) $rebate['rebate_amount'];
        $sjUid      = (int) $rebate['sj_uid'];

        // 上级当前余额，不足时最多扣到 0（避免负数）
        $balance = (float) Db::name('member')->where('id', $sjUid)->value('amount');
        $decAmount = min($commission, $balance);

        Db::startTrans();
        try {
            // 返佣订单标记已撤销（乐观锁防并发重复撤销）
            $aff = Db::name('pay_rebate')
                ->where('id', $rebate['id'])
                ->where('status', 1)
                ->update(['status' => 2, 'update_time' => time()]);
            if (!$aff) {
                Db::rollback();
                return;
            }
            if ($decAmount > 0) {
                Db::name('member')->where('id', $sjUid)->setDec('amount', $decAmount);
                // 支出记录（余额扣减）
                Db::name('pay_spend')->strict(false)->insert([
                    'creat_at' => 'CX' . time() . mt_rand(100, 999),
                    'uid'      => $sjUid,
                    'type'     => 1,
                    'money'    => $decAmount,
                    'msg'      => "返佣撤销(订单:{$orderNo})",
                    'event'    => 'pay/AddmoneyHandler/revokeRebate',
                    'addtime'  => time(),
                ]);
            }
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            \think\facade\Log::error("revokeRebate 撤销返佣失败 order={$orderNo} msg=" . $e->getMessage());
            throw $e;
        }

        if ($decAmount < $commission) {
            \think\facade\Log::error("revokeRebate 上级余额不足无法全额扣回 order={$orderNo} sj_uid={$sjUid} 应扣={$commission} 实扣={$decAmount}");
        }
    }
}
