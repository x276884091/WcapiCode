<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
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
            throw new Exception("支付方式不存在");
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
     * 订单结算
     * @param int    $orderid
     * @param string $payamount
     * @param string $memo
     * @return bool
     */
    public function settle($orderid, $payamount = null, $memo = '')
    {
        $order = self::getByTradeSn($orderid);
        if (!$order) {
            return false;
        }
        if ($order->getData('status') != 'succ') {
            $order->money = $payamount ? $payamount : $order->money;
            $order->paytime = time();
            $order->status = 'succ';
            $order->save();
            // 更新会员余额
            $user = Member::get($order->uid);
            if ($user) {
                $before = $user->amount;
                $after = $user->amount + $order->money;
                //更新会员信息
                $user->save(['amount' => $after]);
                //写入日志
                //MoneyLog::create(['user_id' => $order->user_id, 'money' => $order->amount, 'before' => $before, 'after' => $after, 'memo' => '充值']);
            }
        }
        return true;
    }

}
