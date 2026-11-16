<?php

// 列表
if (empty($_G['ymid']) || $_G['ymid']=='list') {
	list($page, $limit, $where) = $this->buildTableParames();
	// 查表
	$_list = Db::name('member_tixian')
		->where($where)
		->page($page, $limit)
		->withAttr('id', function ($value, $data) {return ($value);})
		->order('id','desc')
		->select()
	;
	// 统计条数
	$total  = Db::name('member_tixian')
		->where($where)
		->count()
	;
	// 输出
	$result = array("code" => 0, "count" => $total, "data" => $_list);
	$this->assign([
		'_W' => $_W, //全局变量
		'_G' => $_G, //URL地址中的参数
		'group_arr' => $group_arr, 
	]);
		
	$htmlmbmc = "{$_W['controller']}/{$_W['action']}/list"; //模版目录
}

// 新增/更新
if ($_G['ymid']=='add') {
	// $param = $this->request->param();
	// 查主表
	$dt = Db::name('member_tixian')->where("id", $_G['ids'])->find();
	$tixian_set = Db::name('member_tixian_set')->where('uid',$dt['uid'])->find();
	if ($this->request->isPost()) {
		$post = $this->request->post(''); //获取提交的值
		if($post['delay']) {
			$currentTimestamp = $dt['inputtime'];
			$futureTimestamp = $currentTimestamp + ($post['delay'] * 24 * 3600);
			$post['transfer_time'] = $futureTimestamp; //设置执行时间
		}
		$sqjg_up = Db::name('member_tixian')->where("id", $_G['ids'])->update($post);
		if ($sqjg_up) {
			
			$this->success("提交成功");
		}else{
			$this -> error('提交失败');
		}
	}
	// 模版赋值 category_arr
	$this->assign([
		'_W' => $_W, //全局变量
		'_G' => $_G, //URL地址中的参数
		'dt' => $dt,
		'tixian_set' => $tixian_set,
	]);
	$htmlmbmc = "{$_W['controller']}/{$_W['action']}/add"; //模版目录
}

// API转账（列表页手动触发单条，复用 Balanceb 定时任务的落库范式）
if ($_G['ymid']=='transfer') {
	$ids = $this->request->param('ids/d', 0);
	$dt = Db::name('member_tixian')->where('id', $ids)->find();
	if (!$dt) {
		$this->error('提现记录不存在');
	}
	if ($dt['shenhe'] != 1) {
		$this->error('该记录未通过审核，不允许打款');
	}
	if ($dt['status'] == 1) {
		$this->error('该记录已打款成功，请勿重复操作');
	}
	// 收款账号（提现设置）
	$tixianSet = Db::name('member_tixian_set')->where('uid', $dt['uid'])->find();
	if (empty($tixianSet)) {
		$this->error('收款人未配置提现账号，无法转账');
	}
	$amount    = floatval($dt['amount']);
	$account   = trim((string)($tixianSet['account'] ?? ''));
	$real_name = trim((string)($tixianSet['name'] ?? ''));
	if ($amount <= 0 || $account === '' || $real_name === '') {
		$this->error('缺少必要参数（转账金额/收款人账号/收款人姓名）');
	}
	// 乐观锁占位：防止并发/定时任务重复打款（api_status=2 处理中）
	$lockRows = Db::name('member_tixian')
		->where('id', $ids)
		->where('status', '<>', 1)
		->where(function ($q) {
			$q->whereNull('api_status')->whereOr('api_status', '<>', 2);
		})
		->update(['api_status' => 2, 'api_msg' => '处理中']);
	if ($lockRows <= 0) {
		$this->error('该记录正在转账处理中，请勿重复提交');
	}
	// 幂等单号：优先用申请单号，同一记录重复调用第三方幂等返回，杜绝重复打款
	$out_biz_no = $dt['out_trade_no'] ? $dt['out_trade_no'] : ('TX' . $dt['id']);
	try {
		$result = \app\common\library\TransferService::transfer([
			'type'       => $tixianSet['type'] == 1 ? 'wechat' : 'alipay', //1=微信 其它=支付宝
			'account'    => $account,
			'amount'     => $amount,
			'real_name'  => $real_name,
			'remark'     => '余额提现打款',
			'out_biz_no' => $out_biz_no,
		]);
		if (!empty($result['status']) && $result['status'] == 1) {
			// 成功
			Db::name('member_tixian')->where('id', $ids)->update([
				'status'      => 1,
				'api_status'  => 1,
				'api_msg'     => $result['msg'] ?? '转账成功',
				'api_orderid' => $result['order_id'] ?? '',
				'updatetime'  => time(),
			]);
			$this->success('转账成功' . (!empty($result['order_id']) ? '，平台单号：' . $result['order_id'] : ''));
		} else {
			// 失败：释放占位回到可重试态（api_status=0），定时任务可再次拾起
			Db::name('member_tixian')->where('id', $ids)->update([
				'api_status' => 0,
				'api_msg'    => $result['msg'] ?? '转账失败',
			]);
			$this->error('转账失败：' . ($result['msg'] ?? ''));
		}
	} catch (\think\exception\HttpResponseException $e) {
		// success()/error() 抛出的响应异常须直接透传，不可当业务异常处理（否则成功结果会被覆盖为异常）
		throw $e;
	} catch (\Throwable $e) {
		Db::name('member_tixian')->where('id', $ids)->update([
			'api_status' => 0,
			'api_msg'    => '执行异常：' . mb_substr($e->getMessage(), 0, 200),
		]);
		$this->error('转账异常：' . $e->getMessage());
	}
}

// 单条删除
if ($_G['ymid']=='dele') {
	$ids = $this->request->param('ids/d', 0);
	if (Db::name('member_tixian')->where('id',$ids)->delete()) {
		$this->success("删除成功！");
	} else {
		$this->error("删除失败！");
	}
}

// 批量删除
if ($_G['ymid']=='del') {
	$id = $this->request->param('ids/a', null);
	if (!is_array($id)) {
		$id = array($id);
	}
	foreach ($id as $pid) {
		$sqlczjg = Db::name('member_tixian')->where(array('id' => $pid))->delete();
	}
	if ($sqlczjg) {
		$this->success("删除成功！");
	}else{
		$this -> error('删除失败');
	}
}

// 一键清理（只清已打款成功的历史记录）
if ($_G['ymid']=='truncate') {
	// 只删 status=1（打款成功）：未打款成功的记录一律保留。
	// shenhe=0 待审核是 Tixian 防重复申请的依据；shenhe=2 审核失败时余额已扣
	// 且系统不会自动退款，该记录是「钱已扣未打款」的唯一凭证，删了就无从追溯。
	// 另外永远保留 MAX(id) 那一行：MySQL 5.7 的 InnoDB 自增值不持久化，全表清空后
	// 重启会回退到 1，而 transfer/Balanceb 对 out_trade_no 为空的历史记录用 'TX'.id
	// 作幂等打款单号，ID 回退会让新记录复用旧单号，故留一行钉住计数器。
	$maxId   = (int) Db::name('member_tixian')->max('id');
	$deleted = 0;
	if ($maxId > 0) {
		$deleted = (int) Db::name('member_tixian')
			->where('status', 1)
			->where('id', '<', $maxId)
			->delete();
	}
	$keep = (int) Db::name('member_tixian')->count();
	if ($keep > 0) {
		$this->success('已清理 ' . $deleted . ' 条打款成功记录；保留 ' . $keep
			. ' 条（未完成打款的记录，以及最新一条用于钉住自增ID防止打款单号冲突）');
	}
	$this->success('已清理 ' . $deleted . ' 条提现记录');
}