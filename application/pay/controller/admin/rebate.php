<?php

// 列表
if (empty($_G['ymid']) || $_G['ymid']=='list') {
	list($page, $limit, $where) = $this->buildTableParames();
	// 订单号搜索（精确/模糊均可，取 LIKE）
	if (!empty($_G['cx_order_no'])) {
		$where[] = ['order_no', 'like', '%'.trim($_G['cx_order_no']).'%'];
	}
	// 查表
	$_list = Db::name('pay_rebate')
		->where($where)
		->page($page, $limit)
		->order('id','desc')
		->select()
	;
	// 统计条数
	$total  = Db::name('pay_rebate')
		->where($where)
		->count()
	;
	// 输出
	$result = array("code" => 0, "count" => $total, "data" => $_list);
	$this->assign([
		'_W' => $_W, //全局变量
		'_G' => $_G, //URL地址中的参数
	]);
		
	$htmlmbmc = "{$_W['controller']}/{$_W['action']}/list"; //模版目录
}

// 一键清理（只清已终态、不会再触发退款撤销的返佣订单）
if ($_G['ymid']=='truncate') {
	// 退款时 AddmoneyHandler::revokeRebate() 靠 status=1 的返佣记录扣回上级佣金，
	// 而 admin/xtorder.php 的退款没有时间窗口：只要订单还能退款，就必须保留其返佣记录，
	// 否则清掉已结算返佣等于打开「充值拿返佣 → 退款不扣回」的套利漏洞。
	// status=0 待结算属未完成资金记录，同样一律保留。
	$prefix     = config('database.prefix');
	$refundable = "SELECT 1 FROM `{$prefix}xt_order` o WHERE o.`out_trade_no` = `{$prefix}pay_rebate`.`order_no` AND o.`status` <> 2";
	// ① status=2 已撤销：佣金已扣回，属终态
	$delRevoked = (int) Db::name('pay_rebate')->where('status', 2)->delete();
	// ② status=1 已结算，但对应订单已全额退款(status=2)或已被删除：不可能再触发撤销
	$delSettled = (int) Db::name('pay_rebate')->where('status', 1)->whereNotExists($refundable)->delete();
	$deleted = $delRevoked + $delSettled;
	$keep    = (int) Db::name('pay_rebate')->count();
	if ($keep > 0) {
		$this->success('已清理 ' . $deleted . ' 条返佣订单；保留 ' . $keep
			. ' 条（待结算，以及对应订单仍可退款的已结算返佣，退款时需据此扣回佣金）');
	}
	$this->success('已清理 ' . $deleted . ' 条返佣订单');
}
