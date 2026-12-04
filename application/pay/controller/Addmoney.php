<?php

/*
版权所有：网程科技（http://www.phpwc.com/）
*/

namespace app\pay\controller;
use app\common\library\PayService;
use app\pay\library\PayConfig;
use think\Db;

class Addmoney extends Cmsbase {
	
	//初始化
	protected $noNeedLogin = ['*']; //无需登陆
	protected $noNeedRight = []; //无需鉴权
	
	// 点数充值·填单页（短路由：/paypoint，见 route/route_pay.php）
	// 不做任何后端校验，仅收集 UID + 金额，提交后跳转到确认下单页 /pay/addmoney/pay
	// 免登录深链：https://www.phpwc.com/paypoint?uid={用户id}&money={金额}（两者均可选，money 用于预填充值金额）
	public function paypoint() {
		$_G = input();
		$_W = basics_overall(); // 引入全局变量
		// UID 预填：已登录则锁定为本人 UID 且不可改；未登录时回填 URL uid（可编辑）
		$loginUid = $this->auth->id;
		if ($loginUid) {
			$uid    = intval($loginUid);
			$locked = 1;
		} else {
			$uid    = !empty($_G['uid']) ? intval($_G['uid']) : '';
			$locked = 0;
		}
		// 金额预填：URL 带 money 时回填（floatval 净化，非法值视为未填）
		$money = isset($_G['money']) ? floatval($_G['money']) : '';
		// 模版赋值
		$seo = [
			'title' => "点数充值 - ", //SEO标题
			'keyword' => "", //SEO关键词
			'description' => "", //SEO描述
		];
		$this->assign([
			'_G' => $_G, //URL地址中的参数
			'_W' => $_W, //全局变量
			'SEO' => $seo, //SEO标题
			'uid' => $uid, //预填账号ID
			'uid_locked' => $locked, //已登录时 UID 锁定不可改
			'money' => $money, //预填充值金额
		]);
		return $this->fetch(); //模版：pay/addmoney/paypoint.html
	}

	// 点数充值·确认下单页：由填单页 /paypoint 携带 uid+money 跳转而来
	// 长链接 /pay/addmoney/pay（未绑定短路由，可直接访问，但缺 uid/money 会被 301 回 /paypoint）
	public function pay() {
		$_G = input(); 
		$_P = $this->request->post(); //获取表单参数
		$_W = basics_overall(); // 引入全局变量
		// 1) 支付结果回跳（网关同步跳转由 PayNotify::callback 追加 out_trade_no）
		if (!empty($_G['out_trade_no'])) {
			$xt_order = Db::name('xt_order')->where('out_trade_no', $_G['out_trade_no'])->find();
			if ($xt_order && $xt_order['status'] == 1) {
				$this->success("点数充值成功", url('member/index/index'));
			} else {
				$this->error('点数充值失败，请尽快联系平台客服！', url('member/index/index'));
			}
			exit;
		}
		// 2) 防绕过：必须经填单页携带 uid + money 进入，裸访问 301 回 /paypoint
		if (empty($_G['uid']) || !isset($_G['money']) || $_G['money'] === '') {
			$redirect = url('/paypoint', !empty($_G['uid']) ? ['uid' => intval($_G['uid'])] : [], true, true);
			header('Location: ' . $redirect, true, 301);
			exit;
		}
		$uid_input = intval($_G['uid']);
		$money     = $_G['money'];
		// 3) 校验 UID 是否存在（含未登录场景：查不到账号一律弹层提示后跳登录）
		$member = Db::name('member')->where('id', $uid_input)->find();
		if (!$member) {
			$this->assign([
				'_G' => $_G,
				'_W' => $_W,
				'SEO' => ['title' => "点数充值 - ", 'keyword' => "", 'description' => ""],
				'uid_invalid' => 1, //模板据此弹出「UID不存在」层
				'uid_input' => $uid_input,
			]);
			return $this->fetch(); //复用 pay.html 弹层分支
		}
		// 4) 最终拉起支付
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
				'uid'         => $member['id'],
				'username'    => $member['username'],
				'amount'      => $cz_money,
				'event'       => 'addmoney_pay',
				'description' => "点数充值(uid:{$member['id']})",
				'pay_type'    => $_P['pay_type'],
				'return_url'  => url('/pay/addmoney/pay', ['uid' => $member['id']], true, true),
			]);
			exit;
		}
		// 5) 渲染确认下单页（UID、账号、剩余点数、金额只读 + 支付方式）
		$seo = [
			'title' => "确认充值点数 - ", //SEO标题
			'keyword' => "", //SEO关键词
			'description' => "", //SEO描述
		];
		$this->assign([
			'_G' => $_G, //URL地址中的参数
			'_W' => $_W, //URL地址中的参数
			'SEO' => $seo, //SEO标题
			'member' => $member,
			'uid' => $member['id'],
			'money' => number_format((float)$money, 2, '.', ''), //本次充值金额（只读展示）
		]);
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
		return $this->fetch();
	}
}