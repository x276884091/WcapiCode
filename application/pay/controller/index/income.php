<?php

// 列表
if (empty($_G['ymid'])||$_G['ymid']=='list') {
	$limit = $this->request->param('limit/d', 10);
    $page  = $this->request->param('page/d', 1);
	
	// 排序规则
	$order_sz1 = 'id';
	$order_sz2 = 'desc'; //最小的靠前
	
	/***********搜索***********/
	// 选择货币
	if ($_G['cx_type']){
		$cx_type = ["type" => $_G['cx_type']];
	}
		
	// 订单号
	if ($_G['cx_creat_at']){
		$cx_creat_at = ["orderid_id" => $_G['cx_creat_at']];
	}
	/***********搜索***********/
	
	// 查表
	$_list = Db::name('pay_account')
		->where(["uid" => $this->auth->id])
		->where($cx_type)
		->where($cx_creat_at)
		->page($page, $limit)
		->order($order_sz1,$order_sz2)
		->select()
	;
		
	// 统计条数
	$total  = Db::name('pay_account')
		->where(["uid" => $this->auth->id])
		->where($cx_type)
		->where($cx_creat_at)
		->count()
	;
	
	// 输出
	$result = array("code" => 0, "count" => $total, "data" => $_list);
	
	// 模版赋值
	$seo = [
		'title' => "我的收入记录 - ", //SEO标题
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

// 新增/更新
if ($_G['ymid']=='add') {
	
	if ($_G['id']){
		// 查主表
		$dt = Db::name('pay_account')->where(["id" => $_G['id']])->find();
	}
	
	// 模版赋值 category_arr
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
	if (Db::name('pay_account')->where(["id" => $id,'uid' => $this->auth->id])->delete()) {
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
		$sqlczjg = Db::name('pay_account')->where(array('id' => $pid,'uid' => $this->auth->id))->delete();
	}
	
	if ($sqlczjg) {
		$this->success("删除成功！");
	}else{
		$this -> error('删除失败');
	}
}