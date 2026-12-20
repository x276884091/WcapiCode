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
use app\pay\library\FundLog;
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
            return redirect(url('/paypoint'));
        }
    }
	
	//企业支付通知和回调（旧支付通道已停用，仅保留签名校验与告警）
    public function epay() {
        $type     = $this->request->param('type'); 
        $pay_type = $this->request->param('pay_type');
        if ($type == 'notify') {
            $pay = \app\pay\library\Service::checkNotify($pay_type);
            if (!$pay) {
                echo '签名错误';
                return;
            }
            // 旧支付通道已停用（yzn_pay_account 废弃）：验签后只记告警并返回 success，
            // 避免上游持续重推；新充值统一走 /paypoint 充值中心。
            try {
                $data      = $pay->verify();
                $payamount = $pay_type == 'alipay' ? $data['total_amount'] : $data['total_fee'] / 100;
                \think\facade\Log::warning("pay/Index::epay 旧支付通道已停用，忽略回调 pay_type={$pay_type} trade_sn={$data['out_trade_no']} payamount={$payamount}");
            } catch (\Throwable $e) {
                // 这里必须接 \Throwable：本命名空间下并不存在 app\pay\controller\Exception，
                // 旧的 catch (Exception $e) 永远匹配不到，异常会直接冒泡成 500
                \think\facade\Log::error("pay/Index::epay 回调处理异常 pay_type={$pay_type} msg=" . $e->getMessage());
                echo 'fail';
                return;
            }
            return $pay->success()->send();
        } else {
            $pay = \app\pay\library\Service::checkReturn($pay_type);
            if (!$pay) {
                $this->error('签名错误');
            }
            $this->success("旧充值通道已停用，请前往充值中心充值", url('/paypoint'));
        }
        return;
    }

    //入账记录（旧接口，数据源已切换为资金日志表）
    public function pay_list()
    {
        if ($this->request->isAjax()) {
            $limit = $this->request->param('limit/d', 10);
            $page  = $this->request->param('page/d', 1);

            $_list  = Db::name('pay_fund_log')->where('uid', $this->auth->id)->where('category', FundLog::CATEGORY_ADD)->page($page, $limit)->order('id DESC')->select();
            $total  = Db::name('pay_fund_log')->where('uid', $this->auth->id)->where('category', FundLog::CATEGORY_ADD)->count();
            $result = array("code" => 0, "count" => $total, "data" => $_list);
            return json($result);

        } else {
            return redirect(url('pay/index/fundlog', ['ymid' => 'list', 'cx_category' => 'add']));
        }
    }

    //消费记录（旧接口，数据源已切换为资金日志表）
    public function spend_list()
    {
        if ($this->request->isAjax()) {
            $limit = $this->request->param('limit/d', 10);
            $page  = $this->request->param('page/d', 1);

            $_list  = Db::name('pay_fund_log')->where('uid', $this->auth->id)->where('category', FundLog::CATEGORY_REDUCE)->page($page, $limit)->order('id DESC')->select();
            $total  = Db::name('pay_fund_log')->where('uid', $this->auth->id)->where('category', FundLog::CATEGORY_REDUCE)->count();
            $result = array("code" => 0, "count" => $total, "data" => $_list);
            return json($result);

        } else {
            return redirect(url('pay/index/fundlog', ['ymid' => 'list', 'cx_category' => 'reduce']));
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

            $uid      = (int) $this->auth->id;
            $username = $this->auth->username;
            $where    = ['id' => $uid, 'username' => $username];
            Db::startTrans();
            try {
                // 扣除余额（amount）+ 写资金日志
                $r = Db::name('member')->where($where)->setDec('amount', floatval($money));
                if ($r === false || (int) $r === 0) {
                    throw new \Exception('扣除余额失败');
                }
                FundLog::write($uid, FundLog::TYPE_AMOUNT, $money, FundLog::CATEGORY_REDUCE, '余额转换', '转换点数：' . FundLog::normalizeNumber($point));
                // 增加点数（point）+ 写资金日志
                $r2 = Db::name('member')->where($where)->setInc('point', $point);
                if ($r2 === false || (int) $r2 === 0) {
                    throw new \Exception('增加点数失败');
                }
                FundLog::write($uid, FundLog::TYPE_POINT, $point, FundLog::CATEGORY_ADD, '余额转换', '来源：余额');
                Db::commit();
            } catch (\Throwable $ex) {
                Db::rollback();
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
	
	// 收支记录（原入账记录/消费记录合并，按 category 筛选）
    public function fundlog() {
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
}
