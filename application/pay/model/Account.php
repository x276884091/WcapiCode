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

use app\pay\library\FundLog;
use think\Db;
use think\Model;

class Account extends Model {
    protected $name = 'pay_fund_log';
    protected $autoWriteTimestamp = false;

    /**
     * 发起订单支付
     * @param float  $money
     * @param string $paytype
     */
    public function submitOrder($money, $pay_type = 'wechat') {
        throw new \Exception('旧充值入口已停用，请前往充值中心 /paypoint 充值');
    }

    /**
     * 添加积分/金钱记录
     * 安全要求：金额必须 > 0（负数会让 setInc 反向变扣款），流水与加款在同一事务
     */
    public function _add($type, $money, $pay_type, $uid, $username, $usernote = '', $adminnote = '', $status = 'succ') {

        $data = array();
        $data['type'] = isset($type) && intval($type) ? intval($type) : 0;
        $data['uid'] = isset($uid) && intval($uid) ? intval($uid) : 0;
        $data['username'] = isset($username) ? trim((string) $username) : '';
        $data['money'] = isset($money) && floatval($money) ? floatval($money) : 0;
        $data['paytime'] = time();
        $data['usernote'] = isset($usernote) ? trim((string) $usernote) : '';
        $data['pay_type'] = isset($pay_type) ? trim((string) $pay_type) : 'selfincome';
        $data['adminnote'] = isset($adminnote) ? trim((string) $adminnote) : '';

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
            // 资金日志：事件优先取业务传入说明，后台充值固定为“后台充值”
            if ($data['pay_type'] === 'recharge') {
                $event = '后台充值';
            } elseif ($data['usernote'] !== '') {
                $event = $data['usernote'];
            } else {
                $event = '自助获取';
            }
            $extraParts = [];
            if ($data['adminnote'] !== '') {
                $extraParts[] = '操作人：' . $data['adminnote'];
            }
            if ($data['pay_type'] === 'recharge' && $data['usernote'] !== '' && $data['usernote'] !== $event) {
                $extraParts[] = '说明：' . $data['usernote'];
            }
            FundLog::write($data['uid'], FundLog::typeFromLegacy($data['type']), $data['money'], FundLog::CATEGORY_ADD, $event, implode('，', $extraParts), $data['paytime']);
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
            if ($r === false || (int) $r === 0) {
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
     * 订单结算（已停用：yzn_pay_account 废弃，旧支付回调不再落账）
     *
     * 仅记录告警并返回 true，避免上游持续重推；新充值统一走 /paypoint 充值中心。
     *
     * @param string $orderid   商户订单号 trade_sn
     * @param mixed  $payamount 回调返回的实付金额（元）
     * @param string $memo      备注
     * @return bool
     */
    public function settle($orderid, $payamount = null, $memo = '')
    {
        \think\facade\Log::warning("Account::settle 旧支付通道已停用，忽略回调 trade_sn={$orderid} payamount={$payamount} memo={$memo}");
        return true;
    }

}
