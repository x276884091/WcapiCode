<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 支付模块管理
// +----------------------------------------------------------------------
namespace app\pay\controller;

use app\common\controller\Adminbase;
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
                if ($data['pay_unit']) {
                    //增加
                    $this->modelClass->_add($data['pay_type'], floatval($data['unit']), 'recharge', $userinfo['id'], $userinfo['username'], $data['usernote'], $this->auth->username);
                } else {
                    //减少
                    $this->SpendModel->_spend($data['pay_type'], floatval($data['unit']), $userinfo['id'], $userinfo['username'], '后台操作', $data['usernote']);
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
     * 一键清理入账记录
     *
     * 只清理 status=succ（交易成功）的历史流水：资金已入账，属终态。
     * 其余状态（unpay/waitting/progress/failed/error/timeout/cancel）一律保留：
     * 旧版回调 Index::epay() 没有独立幂等守卫，全靠 Account::settle() 按 trade_sn
     * 查到记录才落账，删掉未终态记录会让迟到的支付回调无法入账。
     * 清理后用户中心「入账记录」同步减少，会员余额/点数/佣金不受影响。
     */
    public function truncate()
    {
        $keep    = AccountModel::where('status', '<>', 'succ')->count();
        $deleted = (int) AccountModel::where('status', 'succ')->delete();
        if ($keep > 0) {
            $this->success('已清理 ' . $deleted . ' 条交易成功记录；另有 ' . $keep
                . ' 条未完成或未成功的交易已自动保留，避免影响支付回调入账');
        }
        $this->success('已清理 ' . $deleted . ' 条入账记录');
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
                $this->success("更新成功！", url('index'));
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
