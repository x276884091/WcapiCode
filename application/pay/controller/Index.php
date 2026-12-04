<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 会员支付前台
// +----------------------------------------------------------------------
namespace app\pay\controller;

use app\member\controller\MemberBase;
use app\pay\model\Account as Account_Model;
use app\pay\model\Payment as Payment_Model;
use app\pay\model\Spend as Spend_Model;
use think\Db; //如果有操作表要引入

class Index extends MemberBase 
{
    protected $noNeedLogin = ['epay'];
    protected $Payment_Model;
    protected $Account_Model;
    protected $Spend_Model;
    //初始化
    protected function initialize()
    {
        parent::initialize();
        $this->Payment_Model = new Payment_Model;
        $this->Account_Model = new Account_Model;
        $this->Spend_Model   = new Spend_Model;
    }

    //充值
    public function pay()
    {
        if ($this->request->isPost()) {
			$param = $this->request->param();
			$order_id = $this->request->param('order_id'); //传入的订单号
            $money    = $this->request->request('money/f'); //金额
            $pay_type = $this->request->request('pay_type/s'); //支付方式（微信/支付宝）
            if (!$money || $money < 0) {
                $this->error("支付金额必须大于0");
            }
            if (!$pay_type || !in_array($pay_type, ['alipay', 'wechat'])) {
                $this->error("支付类型不能为空");
            }
            try {
                $this->Account_Model->submitOrder($money, $pay_type ? $pay_type : 'wechat');
            } catch (\Throwable $e) {
                $this->error($e->getMessage());
            }

        } else {
            $paytypeList = $this->Payment_Model->where('status', 1)->order('id','asc')->select();
            $this->assign('paytypeList', $paytypeList);
			$seo = [
				'title' => "余额充值 - ", //SEO标题
				'keyword' => "", //SEO关键词
				'description' => "", //SEO描述
			];
			$this->assign([
				'_W' => $_W, //全局变量
				'_G' => $_G, //URL地址中的参数
				'SEO' => $seo, //SEO标题
			]);
            return $this->fetch('/pay');
        }
    }
	
	//企业支付通知和回调
    public function epay() {
        $type     = $this->request->param('type'); 
        $pay_type = $this->request->param('pay_type');
        if ($type == 'notify') {
            $pay = \app\pay\library\Service::checkNotify($pay_type);
            if (!$pay) {
                echo '签名错误';
                return;
            }
            // 结算结果必须显式回给上游：Account::settle() 返回 false 时输出 fail，
            // 微信/支付宝收到非 success 会按策略重推回调。
            // 旧写法无论结算成没成功都 return $pay->success()，等于告诉上游「别重推了」，
            // 一次入账异常就永久丢单（用户已付款但余额没加）。
            $settled = false;
            try {
                $data      = $pay->verify();
                $payamount = $pay_type == 'alipay' ? $data['total_amount'] : $data['total_fee'] / 100;
                $settled   = $this->Account_Model->settle($data['out_trade_no'], $payamount);
            } catch (\Throwable $e) {
                // 这里必须接 \Throwable：本命名空间下并不存在 app\pay\controller\Exception，
                // 旧的 catch (Exception $e) 永远匹配不到，异常会直接冒泡成 500
                \think\facade\Log::error("pay/Index::epay 回调处理异常 pay_type={$pay_type} msg=" . $e->getMessage());
                $settled = false;
            }
            if (!$settled) {
                echo 'fail';
                return;
            }
            return $pay->success()->send();
        } else {
            $pay = \app\pay\library\Service::checkReturn($pay_type);
            if (!$pay) {
                $this->error('签名错误');
            }
            //你可以在这里定义你的提示信息,但切记不可在此编写逻辑
			$this->success("恭喜你！充值成功!", url("member/index/index"));
        }
        return;
    }

    //入账记录
    public function pay_list()
    {
        if ($this->request->isAjax()) {
            $limit = $this->request->param('limit/d', 10);
            $page  = $this->request->param('page/d', 1);

            $_list  = $this->Account_Model->where('uid', $this->auth->id)->page($page, $limit)->order('id DESC')->select();
            $total  = $this->Account_Model->where('uid', $this->auth->id)->count();
            $result = array("code" => 0, "count" => $total, "data" => $_list);
            return json($result);

        } else {
            return $this->fetch('/pay_list');
        }
    }

    //入账记录
    public function spend_list()
    {
        if ($this->request->isAjax()) {
            $limit = $this->request->param('limit/d', 10);
            $page  = $this->request->param('page/d', 1);

            $_list  = $this->Spend_Model->where('uid', $this->auth->id)->page($page, $limit)->order('id DESC')->select();
            $total  = $this->Spend_Model->where('uid', $this->auth->id)->count();
            $result = array("code" => 0, "count" => $total, "data" => $_list);
            return json($result);

        } else {
            return $this->fetch('/spend_list');
        }
    }

    //余额转换（余额 amount 1:1 转点数 point）
    public function change_credit()
    {
        if ($this->request->isPost()) {
            $money = round(floatval($this->request->param('money', 0)), 4);
            if ($money <= 0) {
                $this->error("转换金额必须大于0");
            }
            $point = $money; // 1元=1点（1:1）

            try {
                //扣除余额（amount）
                $this->Spend_Model->_spend(1, floatval($money), $this->auth->id, $this->auth->username, '余额转换');
                //增加点数（point）
                \think\Db::name('member')->where(['id' => $this->auth->id, 'username' => $this->auth->username])->setInc('point', $point);
            } catch (\Exception $ex) {
                $this->error($ex->getMessage());
            }
            $this->success("转换成功！");
        } else {
			$seo = [
				'title' => "余额转换 - ", //SEO标题
				'keyword' => "", //SEO关键词
				'description' => "", //SEO描述
			];
			$this->assign([
				'_W' => $_W, //全局变量
				'_G' => $_G, //URL地址中的参数
				'SEO' => $seo, //SEO标题
			]);
            return $this->fetch('/change_credit');
        }
    }

	// 系统订单
    public function xtorder() {
		$_W = $this->_W;
		$_G = $this->request->param(); 
		include_once ROOT_PATH."application/{$_W['module']}/controller/{$_W['controller']}/{$_W['action']}.php";
		// ajax请求
		if ($this->request->isAjax()) {
			return json($result); //输出数据
		}
		return $this->fetch("{$htmlmbmc}"); //模版文件
    }
	
	//入账记录
    public function income() {
		$_W = $this->_W;
		$_G = $this->request->param(); 
		include_once ROOT_PATH."application/{$_W['module']}/controller/{$_W['controller']}/{$_W['action']}.php";
		// ajax请求
		if ($this->request->isAjax()) {
			return json($result); //输出数据
		}
        return $this->fetch("{$htmlmbmc}"); //模版文件
    }
	
	// 返佣订单
    public function rebate() {
		$_W = $this->_W;
		$_G = $this->request->param(); 
		include_once ROOT_PATH."application/{$_W['module']}/controller/{$_W['controller']}/{$_W['action']}.php";
		// ajax请求
		if ($this->request->isAjax()) {
			return json($result); //输出数据
		}
        return $this->fetch("{$htmlmbmc}"); //模版文件
    }
	
	// 我的消费记录
    public function expenditure() {
		$_W = $this->_W;
		$_G = $this->request->param(); 
		include_once ROOT_PATH."application/{$_W['module']}/controller/{$_W['controller']}/{$_W['action']}.php";
		// ajax请求
		if ($this->request->isAjax()) {
			return json($result); //输出数据
		}
		return $this->fetch("{$htmlmbmc}"); //模版文件
    }
}
