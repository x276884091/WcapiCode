<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 消费模块模型
// +----------------------------------------------------------------------
namespace app\pay\model;

use think\Db;
use \think\Model;

class Spend extends Model
{
    protected $name = 'pay_spend';
    // 定义时间戳字段名
    protected $autoWriteTimestamp = true;
    protected $createTime         = 'addtime';
    protected $updateTime         = false;

    /**
     * 按用户名、时间、标识查询是否有消费记录
     * @param integer $userid      用户名
     * @param integer $time        时间。  从指定时间到现在的时间范围内。
     * @param string $flag   标识
     */
    public static function spend_time($userid, $time, $flag)
    {
        return self::where(array('uid' => $userid, 'remarks' => $flag))->order('id DESC')->find();
        //return self::where(array('uid' => $userid, 'remarks' => $flag))->whereTime('addtime', '-' . $time . ' hours')->order('id DESC')->find();
    }

    /**
     * 消费积分/金钱记录
     * 项目策略：允许超扣（余额可为负），不调用 _check_user 做前置校验
     * 但要求：金额 > 0、type 合法、流水与扣款在同一事务
     */
    public function _spend($type, $money, $uid = '', $username = '', $msg = '', $remarks = '') {
        $data             = array();
        $data['type']     = isset($type) && intval($type) ? intval($type) : 0;
        $data['creat_at'] = date('YmdHis') . mt_rand(1000, 9999);
        $data['money']    = isset($money) && floatval($money) ? floatval($money) : 0;
        $data['uid']      = isset($uid) && intval($uid) ? intval($uid) : 0;
        $data['username'] = isset($username) ? trim($username) : '';
        $data['msg']      = isset($msg) ? trim($msg) : '';
        $data['remarks']  = isset($remarks) ? trim($remarks) : '';
        $data['ip']       = request()->ip();
        //判断用户的金钱或积分是否足够。
        // self::_check_user($data['uid'], $data['type'], $data['money']);

        // 金额合法性校验（业务允许负余额，但消费金额本身必须 > 0）
        if ($data['money'] <= 0) {
            throw new \Exception("消费金额必须大于0！");
        }
        if (!in_array($data['type'], [1, 2, 3], true)) {
            throw new \Exception("货币类型错误");
        }

        Db::startTrans();
        try {
            if (!self::create($data)) {
                throw new \Exception("写消费日志失败！");
            }
            $where = ['id' => $data['uid'], 'username' => $data['username']];
            if ($data['type'] == 1) {
                //金钱方式消费
                $r = Db::name('member')->where($where)->setDec('amount', $data['money']);
            } elseif ($data['type'] == 2) {
                //积分方式消费
                $r = Db::name('member')->where($where)->setDec('point', $data['money']);
            } else { // type == 3
                //佣金方式消费
                $r = Db::name('member')->where($where)->setDec('pointcard', $data['money']);
            }
            if ($r === false) {
                throw new \Exception("扣减失败");
            }
            Db::commit();
            return true;
        } catch (\Throwable $e) {
            Db::rollback();
            \think\facade\Log::error("Spend::_spend uid={$data['uid']} type={$data['type']} money={$data['money']} 错误:" . $e->getMessage());
            throw $e;
        }
    }

/**
 * 判断用户的金钱、积分是否足够
 * @param integer $userid    用户ID
 * @param integer $type      判断（1：金钱，2：积分）
 * @param integer $value     数量
 * @param $db                数据库连接
 */
    private static function _check_user($uid, $type, $value)
    {
        if ($user = Db::name('member')->where('id', $uid)->find()) {
            if ($type == 1) {
                //金钱消费
                if ($user['amount'] < $value) {
                    throw new \Exception("余额不足，请先充值！");
                } else {
                    return true;
                }
            } elseif ($type == 2) {
                //积分
                if ($user['point'] < $value) {
                    throw new \Exception("点数不足，请先充值！");
                } else {
                    return true;
                }
			} elseif ($type == 3) {
                //积分
                if ($user['pointcard'] < $value) {
                    throw new \Exception("佣金不足，请先充值！");
                } else {
                    return true;
                }
            } else {
                throw new \Exception("充值异常！");
            }
        } else {
            throw new \Exception("此用户不存在！");
        }
    }

}
