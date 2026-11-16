<?php

/*
本模块版权所有：@网程科技（http://www.phpwc.com），QQ：276884091，微信：16638312565
*/

namespace app\pay\controller;
use app\common\library\PayService;
use app\pay\library\PayConfig;
use think\Db;

class Addmoney extends Cmsbase {
	
	//初始化
	protected $noNeedLogin = ['*']; //无需登陆
	protected $noNeedRight = []; //无需鉴权
	
	// 充值点数
	// https://pay.phpwc.com//pay/addmoney/pay?uid=1
	public function pay() {
		$_G = input(); 
		$_P = $this->request->post(); //获取表单参数
		$_W = basics_overall(); // 引入全局变量
		$cookei_uid = $this->auth->id;
		if ($_G['uid']) {
			$uid = $_G['uid'];
		}elseif ($cookei_uid) {
			$uid = $cookei_uid;
		}else{
			header("Location: /member/index/login");
			exit;
		}
		$member = Db::name('member')->where('id',$uid)->find();
		// 如果支付回来了
		if ($_G['out_trade_no']) {
			$out_trade_no = $_G['out_trade_no'];
			$xt_order = Db::name('xt_order')->where("out_trade_no",$out_trade_no)->find();
			if($xt_order['status']==1){
				// 充值成功后跳回个人中心
				$this->success("点数充值成功", url('member/index/index'));
			}else{
				$this->error('点数充值失败，请尽快联系平台客服！', url('member/index/index'));
			}
		}
		if ($this->request->isPost()) {
			// 检查金额
			$cz_money = number_format($_P['money'],2, '.', '');
			if($cz_money < 1){
				$this->error("最小充值金额：1元");
			}
			// pay模块"支持支付方式"配置校验
			$supportPayStr = PayConfig::get('support_paytypes', '');
			$supportPay = $supportPayStr ? array_flip(array_map('trim', explode(',', $supportPayStr))) : [];
			if (!empty($supportPay) && !isset($supportPay[$_P['pay_type'] ?? ''])) {
				$this->error('该支付方式暂不可用，请更换其他支付方式');
			}
			// 通过统一收款服务发起支付
			PayService::create([
				'uid'         => $uid,
				'username'    => $member['username'],
				'amount'      => $cz_money,
				'event'       => 'addmoney_pay',
				'description' => "点数充值(uid:{$uid})",
				'pay_type'    => $_P['pay_type'],
				'return_url'  => url("pay/addmoney/pay", ['uid' => $uid], true, true),
			]);
			exit;
		}
		// 模版赋值
		$seo = [
			'title' => "在线充值点数 - ", //SEO标题
			'keyword' => "", //SEO关键词
			'description' => "", //SEO描述
		];
		$this->assign([
			'_G' => $_G, //URL地址中的参数
			'_W' => $_W, //URL地址中的参数
			'SEO' => $seo, //SEO标题
			'member' => $member,
			'uid' => $uid,
		]);
		$module = $this->request->module();
		$this->view->config('view_path', TEMPLATE_PATH . $Theme . DIRECTORY_SEPARATOR . 'default/pc/' .$module. DIRECTORY_SEPARATOR);
		return $this->fetch(); //模版文件
	}
	
	// 卡密充值（充值卡兑换点数，不参与邀请返佣）
	public function paycard() {
		$_G = input(); 
		$_P = $this->request->post(); //获取表单参数
		$_W = basics_overall(); // 引入全局变量
		$cookei_uid = $this->auth->id;
		if ($_G['uid']) {
			$uid = $_G['uid'];
		}elseif ($cookei_uid) {
			$uid = $cookei_uid;
		}else{
			header("Location: /member/index/login");
			exit;
		}
		$member = Db::name('member')->where('id',$uid)->find();
		if ($this->request->isPost()) {
			$cardNo = trim((string)($_P['card_no'] ?? ''));
			if (empty($cardNo)) {
				$this->error('请输入充值卡号');
			}
			$card = Db::name('pay_card')->where('card_no', $cardNo)->find();
			if (!$card) {
				$this->error('充值卡号不存在');
			}
			if ($card['status'] == 1) {
				$this->error('该充值卡已被使用');
			}
			if ($card['expire_time'] < time()) {
				$this->error('该充值卡已过期');
			}
			// 1元=1点，按面值兑换点数（1:1）
			$points = (float)$card['face_value'];
			// 事务：乐观锁标记已使用 + 加点数 + 写流水（卡密兑换不走支付回调，不触发邀请返佣）
			Db::startTrans();
			try {
				$now = time();
				$update = Db::name('pay_card')->where('id', $card['id'])->where('status', 0)->update([
					'status' => 1,
					'used_uid' => $uid,
					'username' => $member['username'],
					'used_time' => $now,
				]);
				if (!$update) {
					throw new \Exception('该充值卡已被使用');
				}
				$r = Db::name('member')->where('id', $uid)->setInc('point', $points);
				if ($r === false) {
					throw new \Exception('增加点数失败');
				}
				Db::name('pay_account')->strict(false)->insertGetId([
					'trade_sn' => 'PC' . $cardNo,
					'orderid_id' => (string)$card['id'],
					'uid' => $uid,
					'username' => $member['username'],
					'money' => $points,
					'type' => '2',
					'usernote' => "卡密充值(卡号:{$cardNo})",
					'addtime' => $now,
					'paytime' => $now,
					'status' => 'succ',
				]);
				Db::commit();
			} catch (\Exception $e) {
				Db::rollback();
				$this->error('兑换失败：' . $e->getMessage());
			}
			$this->success("成功兑换 {$points} 点数");
		}
		// 模版赋值
		$seo = [
			'title' => "卡密充值 - ", //SEO标题
			'keyword' => "", //SEO关键词
			'description' => "", //SEO描述
		];
		$this->assign([
			'_G' => $_G, //URL地址中的参数
			'_W' => $_W, //URL地址中的参数
			'SEO' => $seo, //SEO标题
			'member' => $member,
			'uid' => $uid,
		]);
		$module = $this->request->module();
		$this->view->config('view_path', TEMPLATE_PATH . $Theme . DIRECTORY_SEPARATOR . 'default/pc/' .$module. DIRECTORY_SEPARATOR);
		return $this->fetch(); //模版文件
	}
}