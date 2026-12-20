<?php

// 列表
if (empty($_G['ymid'])||$_G['ymid']=='list') {
	$limit = $this->request->param('limit/d', 10);
    $page  = $this->request->param('page/d', 1);
	
	// 排序规则
	$order_sz1 = 'id';
	$order_sz2 = 'desc'; //最新的靠前
	
	/***********搜索***********/
	// 收支方向（add=增加 reduce=减少，留空=全部）
	$cx_category = isset($_G['cx_category']) && in_array($_G['cx_category'], ['add', 'reduce'], true) ? $_G['cx_category'] : '';
	// 选择货币类型
	$cx_money_type = isset($_G['cx_money_type']) && $_G['cx_money_type'] !== '' ? trim((string) $_G['cx_money_type']) : '';
	// 备注/说明关键字（含订单号）
	$cx_notes = isset($_G['cx_notes']) && trim((string) $_G['cx_notes']) !== '' ? trim((string) $_G['cx_notes']) : '';
	/***********搜索***********/

	$buildQuery = function () use ($cx_category, $cx_money_type, $cx_notes) {
		$query = Db::name('pay_fund_log')
			->where('uid', $this->auth->id);
		if ($cx_category !== '') {
			$query->where('category', $cx_category);
		}
		if ($cx_money_type !== '') {
			$query->where('money_type', $cx_money_type);
		}
		if ($cx_notes !== '') {
			$query->where('notes', 'like', '%' . addcslashes($cx_notes, '%_\\') . '%');
		}
		return $query;
	};
	
	// 查表
	$_list = $buildQuery()
		->page($page, $limit)
		->order($order_sz1,$order_sz2)
		->select()
	;
		
	// 统计条数
	$total  = $buildQuery()->count();
	
	// 输出
	$result = array("code" => 0, "count" => $total, "data" => $_list);
	
	// 模版赋值
	$seo = [
		'title' => "收支记录 - ", //SEO标题
		'keyword' => "", //SEO关键词
		'description' => "", //SEO描述
	];
	$this->assign([
		'_W' => $_W, //全局变量
		'_G' => $_G, //URL地址中的参数
		'SEO' => $seo, //SEO标题
	]);
	$htmlmbmc = "{$_W['action']}/list"; //模版目录
}

// 详情
if ($_G['ymid']=='add') {
	$dt = [];
	if (!empty($_G['id'])){
		// 查主表（仅本人流水）
		$dt = Db::name('pay_fund_log')
			->where('id', (int) $_G['id'])
			->where('uid', $this->auth->id)
			->find();
	}
	
	// 模版赋值
	$this->assign([
		'_W' => $_W, //全局变量
		'_G' => $_G, //URL地址中的参数
		'dt' => $dt,
	]);

	$htmlmbmc = "/{$_W['action']}/add"; //模版目录
}

// 单条删除
if ($_G['ymid']=='dele') {
	$id = $this->request->param('id/d', 0);
	if (Db::name('pay_fund_log')->where(['id' => $id, 'uid' => $this->auth->id])->delete()) {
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
	$sqlczjg = 0;
	foreach ($id as $pid) {
		$sqlczjg += (int) Db::name('pay_fund_log')->where(['id' => $pid, 'uid' => $this->auth->id])->delete();
	}
	
	if ($sqlczjg > 0) {
		$this->success("删除成功！");
	}else{
		$this -> error('删除失败');
	}
}
