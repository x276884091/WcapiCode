<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 支付模块模型
// +----------------------------------------------------------------------
namespace app\pay\model;

use app\member\model\Member;
use app\member\service\User as home_user;
use think\Db;
use think\Model;

class Account extends Model {
    protected $name = 'pay_account';
    // 定义时间戳字段名
    protected $autoWriteTimestamp = true;
    protected $createTime = 'addtime';
    protected $updateTime = false;

    public function getStatusAttr($value)
    {
        $status = ['succ' => '交易成功', 'failed' => '交易失败', 'error' => '交易错误', 'progress' => '交易处理中', 'timeout' => '交易超时', 'cancel' => '交易取消', 'waitting' => '等待付款', 'unpay' => '未付款'];
        return $status[$value];
    }

    public function getPayTypeAttr($value)
    {
        $status = ['offline' => '线下支付', 'recharge' => '后台充值', 'selfincome' => '自助获取', 'online' => '在线支付'];
        return $status[$value];
    }

    public function getPaytimeAttr($value)
    {
        if (!empty($value)) {
            return date('Y-m-d H:i:s', $value);
        } else {
            return '';
        }
    }

    /**
     * 发起订单支付
     * @param float  $money
     * @param string $paytype
     */
    public function submitOrder($money, $pay_type = 'wechat') {
        $epay = cache('Pay_Config');
        if ($epay[$pay_type] && $epay[$pay_type]['status']) {
            $uid = home_user::instance()->isLogin() ? home_user::instance()->id : 0;
            $username = home_user::instance()->isLogin() ? home_user::instance()->username : '未知';
            $data = [
                'trade_sn' => date("Ymdhis") . sprintf("%08d", $uid) . mt_rand(1000, 9999),
                'uid' => $uid,
                'username' => $username,
                'type' => 1,
                'money' => $money,
                'payamount' => 0,
                'pay_type' => 'online',
                'payment' => trim($epay[$pay_type]['title']),
                'ip' => request()->ip(),
                'status' => 'unpay',
            ];
            $order = self::create($data);
            $notifyurl = request()->root(true) . '/pay/index/epay/type/notify/pay_type/' . $pay_type;
            $returnurl = request()->root(true) . '/pay/index/epay/type/return/pay_type/' . $pay_type;
            \app\pay\library\Service::submitOrder($money, $order->trade_sn, $pay_type, "充值{$money}元", $notifyurl, $returnurl);
            exit;
        } else {
            throw new \Exception("支付方式不存在");
        }

    }

    /**
     * 添加积分/金钱记录
     * 安全要求：金额必须 > 0（负数会让 setInc 反向变扣款），流水与加款在同一事务
     */
    public function _add($type, $money, $pay_type, $uid, $username, $usernote = '', $adminnote = '', $status = 'succ') {

        $data = array();
        $data['type'] = isset($type) && intval($type) ? intval($type) : 0;
        $data['trade_sn'] = date("Ymdhis") . sprintf("%08d", $uid) . mt_rand(1000, 9999);
        $data['uid'] = isset($uid) && intval($uid) ? intval($uid) : 0;
        $data['username'] = isset($username) ? trim($username) : '';
        $data['money'] = isset($money) && floatval($money) ? floatval($money) : 0;
        $data['paytime'] = time();
        $data['usernote'] = $usernote;
        $data['pay_type'] = isset($pay_type) ? trim($pay_type) : 'selfincome';
        $data['payment'] = '来自后台管理员充值';
        $data['ip'] = request()->ip();
        $data['adminnote'] = isset($adminnote) ? trim($adminnote) : '';
        $data['status'] = isset($status) ? trim($status) : 'succ';

        // 金额合法性：必须 > 0，否则 setInc 负数会变扣款
        if ($data['money'] <= 0) {
            \think\facade\Log::error("Account::_add 金额异常 uid={$data['uid']} type={$data['type']} money={$data['money']}");
            return false;
        }
        if (!in_array($data['type'], [1, 2, 3], true)) {
            \think\facade\Log::error("Account::_add 货币类型错误 uid={$data['uid']} type={$data['type']}");
            return false;
        }

        Db::startTrans();
        try {
            if (!self::create($data)) {
                throw new \Exception("写入账日志失败");
            }
            $where = ['id' => $data['uid'], 'username' => $data['username']];
            if ($data['type'] == 1) {
                //余额
                $r = Db::name('member')->where($where)->setInc('amount', $data['money']);
            } elseif ($data['type'] == 2) {
                //点数
                $r = Db::name('member')->where($where)->setInc('point', $data['money']);
            } else { // type == 3
                //佣金
                $r = Db::name('member')->where($where)->setInc('pointcard', $data['money']);
            }
            if ($r === false) {
                throw new \Exception("增加失败");
            }
            Db::commit();
            return true;
        } catch (\Throwable $e) {
            Db::rollback();
            \think\facade\Log::error("Account::_add uid={$data['uid']} type={$data['type']} money={$data['money']} 错误:" . $e->getMessage());
            return false;
        }
    }

    /**
     * 订单结算（老支付链路 /pay/index/epay/type/notify 专用）
     *
     * 2026-11-26 原子化改造，替掉原先的「读-判断-改写」三段式。旧写法的问题：
     * 1) 先 get 订单看 status，再 save() 改成 succ —— 支付平台会并发重推同一笔通知，
     *    两个请求可能同时通过 status 判断，同一笔订单重复入账（资损）；
     * 2) $user->save(['amount' => $after]) 是绝对覆盖写，会把并发期间余额的其他
     *    变动（消费/返佣）一起抹掉；
     * 3) 状态更新与加钱不在同一事务，中途失败会留下「订单已 succ 但钱没到账」。
     * 现改为：条件更新抢单保证只结算一次，setInc 相对增量保证并发安全，整体包事务。
     *
     * @param string $orderid   商户订单号 trade_sn（pay_account 主键）
     * @param mixed  $payamount 回调返回的实付金额（元），仅用于比对，不回写订单
     * @param string $memo      备注
     * @return bool  false 时调用方必须让上游重试；已结算过返回 true（幂等）
     */
    public function settle($orderid, $payamount = null, $memo = '')
    {
        $order = Db::name('pay_account')->where('trade_sn', $orderid)->find();
        if (!$order) {
            \think\facade\Log::error("Account::settle 订单不存在 trade_sn={$orderid}");
            return false;
        }
        // 终态直接幂等返回，重复回调不再产生第二次入账
        if ($order['status'] === 'succ') {
            return true;
        }
        // 注意：pay_account.money 是 DECIMAL(11,4)，支持小数元（不是点数，点数/佣金靠 type 区分字段）
        $money = floatval($order['money']);
        if ($money <= 0) {
            \think\facade\Log::error("Account::settle 订单金额异常 trade_sn={$orderid} money={$order['money']}");
            return false;
        }
        // 金额只比对不覆盖：旧写法用回调值改写订单金额，等于让回调方决定给我们加多少钱。
        // money 列已升级 DECIMAL(11,4) 不再截断小数；>1 元差额告警保留作 sanity check，
        // 只告警不拒付——拒付会造成「已付款未到账」，比金额失真更严重。
        if ($payamount !== null && $payamount !== '' && abs(floatval($payamount) - $money) > 1) {
            \think\facade\Log::error("Account::settle 回调金额与订单不符 trade_sn={$orderid} 订单={$money} 回调={$payamount} uid={$order['uid']}");
        }

        Db::startTrans();
        try {
            // 条件更新抢单：只有把非 succ 改成 succ 的那个请求 affected=1，
            // 并发重推的另一个请求 affected=0，直接退出，不会第二次加钱
            $affected = Db::name('pay_account')
                ->where('trade_sn', $orderid)
                ->where('status', '<>', 'succ')
                ->update(['status' => 'succ', 'paytime' => time()]);
            if ($affected !== 1) {
                Db::rollback();
                return true;
            }
            // 按订单 type 加到对应字段，语义与 _add() 保持一致（1余额 2点数 3佣金）
            $field = $order['type'] == 2 ? 'point' : ($order['type'] == 3 ? 'pointcard' : 'amount');
            $r = Db::name('member')->where('id', $order['uid'])->setInc($field, $money);
            if (!$r) {
                throw new \Exception("增加{$field}失败 uid={$order['uid']} money={$money}");
            }
            Db::commit();
            return true;
        } catch (\Throwable $e) {
            Db::rollback();
            \think\facade\Log::error("Account::settle trade_sn={$orderid} 错误:" . $e->getMessage());
            return false;
        }
    }

}
