<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 支付模块管理
// +----------------------------------------------------------------------
namespace app\pay\controller;

use app\common\controller\Adminbase;
use app\getapi\service\PostpaidRetention;
use app\pay\model\Account as AccountModel;
use app\pay\model\Payment as PaymentModel;
use app\pay\model\Spend as SpendModel;
use think\Db;

class Payment extends Adminbase
{
    protected function initialize()
    {
        parent::initialize();
        $this->PaymentModel = new PaymentModel;
        $this->modelClass   = new AccountModel;
        $this->SpendModel   = new SpendModel;

    }

    /**
     * 流水日志列表（原入账记录/消费记录合并，可按 category 筛选）
     */
    public function fundlog()
    {
        if ($this->request->isAjax()) {
            if ($this->request->request('keyField')) {
                return $this->selectpage();
            }
            list($page, $limit, $where) = $this->buildTableParames();
            $order = $this->request->param('order/s', 'DESC');
            $sort  = $this->request->param('sort', $this->modelClass->getPk() ?: 'id');

            $count = $this->modelClass->where($where)->order($sort, $order)->count();
            $data  = $this->modelClass->where($where)->order($sort, $order)->page($page, $limit)->select();
            return json(['code' => 0, 'count' => $count, 'data' => $data]);
        }
        return $this->fetch();
    }

    /**
     * 删除流水（不限收支方向）
     */
    public function del()
    {
        $ids = $this->request->param('ids/a', null);
        if (empty($ids)) {
            $this->error('参数错误！');
        }
        if (!is_array($ids)) {
            $ids = [$ids];
        }
        $count = Db::name('pay_fund_log')
            ->where('id', 'in', $ids)
            ->delete();
        if ($count) {
            $this->success('操作成功！');
        } else {
            $this->error('没有数据删除！');
        }
    }

    public function modify_deposit(){
		$userid = $this->request->param('uid/d', 0);
		$userinfo = Db::name('member')->where('id', $userid)->find();
        if ($this->request->isAjax()) {
            $data   = $this->request->post();
            $result = $this->validate($data, 'Account');
            if (true !== $result) {
                return $this->error($result);
            }
            if ($userinfo) {
                $usernote = isset($data['usernote']) ? $data['usernote'] : '';
                $ok = true;
                $errMsg = '';
                if (!empty($data['pay_unit'])) {
                    //增加
                    $ok = $this->modelClass->_add($data['pay_type'], floatval($data['unit']), 'recharge', $userinfo['id'], $userinfo['username'], $usernote, $this->auth->username);
                    if (!$ok) {
                        $errMsg = '操作失败，请检查金额与用户状态';
                    }
                } else {
                    //减少
                    try {
                        $this->SpendModel->_spend($data['pay_type'], floatval($data['unit']), $userinfo['id'], $userinfo['username'], '后台操作', $usernote);
                    } catch (\Throwable $e) {
                        $ok = false;
                        $errMsg = $e->getMessage();
                    }
                }
                if (!$ok) {
                    $this->error($errMsg);
                }
				// 重置通知：点数充值重置 dianshu，保证金充值重置 baozhengj
				if($data['pay_type']=='2'){
					$xt_notice_id = Db::name('xt_notice')->where('uid',$userinfo['id'])->where('event','dianshu')->value('id');
					if($xt_notice_id) {
						Db::name('xt_notice')->where('uid',$userinfo['id'])->where('event','dianshu')->update(['cishu'=>0]);
					}
				}
                $this->success("操作成功！");
            } else {
                $this->error('用户不存在！');
            }

        } else {
			$this->assign('info', $userinfo);
            return $this->fetch();
        }
    }

    /**
     * 一键清理超过 365 天的资金日志
     *
     * yzn_pay_fund_log 统一记录收入/支出，属财务凭证，仅清理超过 365 天的历史流水；
     * 未结算后付费相关流水由 PostpaidRetention 守卫自动保留。
     * 清理后用户中心「收支记录」同步减少，会员余额/点数/积分不受影响。
     */
    public function truncate()
    {
        $cutoff = strtotime('-365 day', time());
        // protectSpendQuery 返回的是「允许删除」的过滤结果，保留数需用过期总数减去实际删除数
        $total = (int) Db::name('pay_fund_log')->where('inputtime', '<', $cutoff)->count();
        $deleted = (int) PostpaidRetention::protectSpendQuery(
            Db::name('pay_fund_log')->where('inputtime', '<', $cutoff)
        )->delete();
        $protected = max(0, $total - $deleted);
        $msg = '已清理 ' . $deleted . ' 条超过 365 天的资金日志';
        if ($protected > 0) {
            $msg .= '；另有 ' . $protected . ' 条未结算后付费相关流水已自动保留';
        }
        $this->success($msg);
    }

    //支付模块列表
    public function pay_list()
    {
        if ($this->request->isAjax()) {
            $data = $this->PaymentModel->select();
            return json(["code" => 0, "data" => $data]);
        } else {
            return $this->fetch();
        }
    }

    //支付模块配置
    public function edit()
    {
        if ($this->request->isPost()) {
            $data           = [];
            $id             = $this->request->param('id/d', 0);
            $config         = $this->request->param('config/a');
            $data['status'] = $this->request->param('status/d', 0);
            $data['config'] = serialize($config);
            if ($this->PaymentModel->allowField(true)->save($data, ['id' => $id])) {
                cache('Pay_Config', null);
                $this->success("更新成功！", url('pay_list'));
            } else {
                $this->success("更新失败！");
            }
        } else {
            $id   = $this->request->param('id/d', 0);
            $info = $this->PaymentModel->where('id', $id)->find();
            $this->assign('info', $info);
            return $this->fetch($info['name']);
        }
    }
}
