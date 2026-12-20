<?php

// 列表
if (empty($_G['ymid'])||$_G['ymid']=='list') {
	list($page, $limit, $where) = $this->buildTableParames();
	
	// 排序规则
	$xt_order_sz1 = 'id';
	$xt_order_sz2 = 'desc'; //最小的靠前	
	// 查表
	$_list = Db::name('xt_order')
		->order($xt_order_sz1,$xt_order_sz2)
		->where($where)
		->page($page, $limit)
		->withAttr('id', function ($value, $data) {return ($value);})
		->select()
	;
	// 统计条数
	$total = Db::name('xt_order')
		->order($xt_order_sz1,$xt_order_sz2)
		->where($where)
		->count()
	;
	
	// 输出
	$result = array("code" => 0, "count" => $total, "data" => $_list);
	// 模版赋值 category_arr
	$this->assign([
		'_W' => $_W, //全局变量
		'_G' => $_G, //URL地址中的参数
	]);
	$htmlmbmc = "{$_W['controller']}/{$_W['action']}/list"; //模版目录
}

// 新增/更新
if ($_G['ymid']=='add') {
	
	// 查主表
	if ($_G['id']){
		$dt = Db::name('xt_order')->where(["id" => $_G['id']])->find();
	}
	
	if ($_G['deliver']){
		$deliver = $_G['deliver'];
	}else{
		$deliver = $dt['deliver'];
	}
	
	if ($this->request->isPost()) {
		$updata = [
			'addition' => $_G['addition'], //订单备注
			'status' => $_G['status'], //支付状态
			'deliver' => $deliver, //发货状态
		];
		$sqjg_up = Db::name('xt_order')->where(["id" => $_G['id']])->update($updata);
		if ($sqjg_up) {
			$this->success("提交成功","/pay/admin/xtorder?ymid=list");
		}else{
			$this -> error('提交失败');
		}
	}
	
	// 模版赋值
	$this->assign([
		'_W' => $_W, //全局变量
		'_G' => $_G, //URL地址中的参数
		'data' => $dt,
	]);

	$htmlmbmc = "{$_W['controller']}/{$_W['action']}/add"; //模版目录
}

// 手动录入订单（对公转账等线下收款场景，便于用户申请发票与对账）
if ($_G['ymid']=='create') {
	if ($this->request->isPost()) {
		$uid = $this->request->post('uid/d', 0);
		$amountInput = trim((string)$this->request->post('amount/s', ''));
		$rechargePoint = ($this->request->post('recharge_point/d', 0) === 1) ? 1 : 0;
		$description = trim((string)$this->request->post('description/s', ''));
		$orderidWxAl = trim((string)$this->request->post('orderid_wx_al/s', ''));
		$tradeNo = trim((string)$this->request->post('trade_no/s', ''));

		if ($uid <= 0) {
			$this->error('请输入正确的用户UID');
		}
		if (!is_numeric($amountInput) || (float)$amountInput < 0.01) {
			$this->error('请输入正确的金额（至少 0.01 元）');
		}
		$amount = number_format((float)$amountInput, 2, '.', '');
		if ((float)$amount > 99999999.99) {
			$this->error('金额超出上限（最大 99999999.99 元）');
		}
		if ($description === '') {
			$this->error('请输入订单描述');
		}
		if (mb_strlen($description, 'UTF-8') > 255) {
			$this->error('描述不能超过 255 字');
		}
		if (mb_strlen($orderidWxAl, 'UTF-8') > 255) {
			$this->error('交易流水号不能超过 255 字');
		}
		if (mb_strlen($tradeNo, 'UTF-8') > 255) {
			$this->error('易支付单号不能超过 255 字');
		}
		$member = Db::name('member')->where('id', $uid)->field('id,username')->find();
		if (!$member) {
			$this->error('UID 对应的用户不存在');
		}
		// 本站单号自动生成（与在线订单同一规则，唯一索引兜底）
		$outTradeNo = '';
		for ($i = 0; $i < 5; $i++) {
			$candidate = \util\OrderNo::generate('PT', $uid);
			if (!Db::name('xt_order')->where('out_trade_no', $candidate)->count()) {
				$outTradeNo = $candidate;
				break;
			}
		}
		if ($outTradeNo === '') {
			$this->error('本站单号生成失败，请重试');
		}
		$now = time();
		$orderData = [
			'uid'           => (int)$member['id'],
			'username'      => mb_substr((string)$member['username'], 0, 20, 'UTF-8'),
			'inputtime'     => $now,
			'updatetime'    => $now,
			'status'        => 1, //订单状态：已完成
			'trade_no'      => $tradeNo,
			'amount'        => $amount,
			'event'         => 'addmoney_pay', //订单类型：点数充值（纳入可开票订单范围）
			'description'   => $description,
			'orderid_wx_al' => $orderidWxAl,
			'pay_type'      => 'backend', //支付类型：后台创建
			'pay_status'    => 1, //支付状态：已支付
			'out_trade_no'  => $outTradeNo,
			'pid'           => 1,
			'invoice'       => 0,
		];
		Db::startTrans();
		try {
			$orderId = Db::name('xt_order')->insertGetId($orderData);
			if (!$orderId) {
				throw new \Exception('订单写入失败');
			}
			if ($rechargePoint === 1) {
				// 1 元 = 1 点，与在线充值同一口径；资金流水写入 yzn_pay_fund_log
				$points = number_format((float)$amount, 3, '.', '');
				$r = Db::name('member')->where('id', (int)$member['id'])->setInc('point', $points);
				if ($r === false || (int)$r === 0) {
					throw new \Exception('增加点数失败');
				}
				\app\pay\library\FundLog::write(
					$member['id'],
					\app\pay\library\FundLog::TYPE_POINT,
					$points,
					\app\pay\library\FundLog::CATEGORY_ADD,
					'后台充值',
					'订单号：' . $outTradeNo . '，说明：' . $description,
					$now
				);
			}
			Db::commit();
		} catch (\Throwable $e) {
			Db::rollback();
			$this->error('录入失败：' . $e->getMessage());
		}
		$this->success('订单录入成功');
	}
	// 模版赋值
	$this->assign([
		'_W' => $_W, //全局变量
		'_G' => $_G, //URL地址中的参数
	]);
	$htmlmbmc = "{$_W['controller']}/{$_W['action']}/create"; //模版目录
}

// 退款
if ($_G['ymid']=='refund') {
	$id = $this->request->param('id/d', 0);
	$order = Db::name('xt_order')->where('id', $id)->find();
	if (!$order) {
		$this->error('订单不存在');
	}
	// 计算可退余额
	$refunded = floatval($order['refund_amount'] ?: 0);
	$remaining = number_format($order['amount'] - $refunded, 2, '.', '');
	if ($this->request->isPost()) {
		$refundAmount = number_format($this->request->post('amount/f', 0), 2, '.', '');
		if ($refundAmount <= 0) {
			$this->error('退款金额必须大于0');
		}
		if ($refundAmount > $remaining) {
			$this->error('退款金额不能超过可退余额（'.$remaining.'元）');
		}
		// 获取收款商户密钥（原 apay_member_sh 表已随 apay 模块卸载，改从 pay 模块参数设置读取）
		$pid = !empty($order['pid']) ? $order['pid'] : '1';
		$secretkey = \app\pay\library\PayConfig::get('epay_key');
		if (!$secretkey) {
			$this->error('商户密钥不存在，无法发起退款');
		}
		// 构建退款请求参数（type=2 使用商户订单号）
		$post_data = [
			'pid'      => $pid,
			'type'     => 2,
			'order_no' => $order['out_trade_no'],
			'money'    => $refundAmount,
		];
		$post_data['sign'] = makePlatformSign($post_data, $secretkey);
		if($this->request->post('beizhu')){
			$post_data['beizhu'] = $this->request->post('beizhu');
		}else{
			$post_data['beizhu'] = '同意本次退款';
		}
		$post_url = url('payplug/Refund/refund', '', true, true);
		$result = httpPost($post_url, $post_data);
		$result_json = json_decode($result, true);
		if (!empty($result_json['code']) && $result_json['code'] == 1) {
			// 累加退款金额
			$newRefunded = number_format($refunded + $refundAmount, 2, '.', '');
			$updateData = [
				'refund'         => 1,
				'refund_amount'  => $newRefunded,
				'updatetime'     => time(),
			];
			// 全额退完才标记 status=2
			if ($newRefunded >= $order['amount']) {
				$updateData['status'] = 2;
			}
			Db::name('xt_order')->where('id', $id)->update($updateData);
			// 退款撤销返佣（若该订单有返佣记录则同步撤销，无则无影响）
			\app\pay\handler\AddmoneyHandler::revokeRebate($order['out_trade_no']);
			$this->success('退款成功，本次退款：'.$refundAmount.'元，累计已退：'.$newRefunded.'元');
		} else {
			$msg = $result_json['msg'] ?? ($result ?: '退款失败');
			$this->error($msg);
		}
	} else {
		// 显示退款表单
		$this->assign([
			'_W' => $_W,
			'_G' => $_G,
			'order' => $order,
			'refunded' => $refunded,
			'remaining' => $remaining,
		]);
		$htmlmbmc = "{$_W['controller']}/{$_W['action']}/refund";
	}
}

// 单条删除
if ($_G['ymid']=='dele') {
	$id = $this->request->param('id/d', 0);
	if (Db::name('xt_order')->where(["id" => $id])->delete()) {
		$this->success("删除成功！");
	} else {
		$this->error("删除失败！");
	}
}
	
// 批量删除
/* if ($_G['ymid']=='del') {
	$id = $this->request->param('ids/a', null);
	if (!is_array($id)) {
		$id = array($id);
	}
	
	foreach ($id as $pid) {
		$sqlczjg = Db::name('xt_order')->where(array('id' => $pid))->delete();
	}
	
	if ($sqlczjg) {
		$this->success("删除成功！");
	}else{
		$this -> error('删除失败');
	}
} */