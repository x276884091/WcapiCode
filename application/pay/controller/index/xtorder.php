<?php
// 列表
if (empty($_G['ymid'])||$_G['ymid']=='list') {
	$limit = $this->request->param('limit/d', 10);
    $page  = $this->request->param('page/d', 1);
	/***********搜索***********/	
	// 事件
	if ($_G['event']){
		$event = ["event" => $_G['event']];
	}
	// 状态
	if ($_G['cx_status']){
		$cx_status = ["status" => $_G['cx_status']];
	}
	// 订单号
	if ($_G['cx_order_id']){
		$cx_order_id = ["order_id" => $_G['cx_order_id']];
	}
	/***********搜索***********/
		
	// 查表
	$_list = Db::name('xt_order')
		->where('uid',$this->auth->id)
		->where($event)
		->where($cx_status)
		->where($cx_order_id)
		->page($page, $limit)
		->order('id','desc')
	->select();
	// 统计条数
	$total  = Db::name('xt_order')
		->where('uid',$this->auth->id)
		->where($event)
		->where($cx_status)
		->where($cx_order_id)
	->count();
	// 输出
	$result = array("code" => 0, "count" => $total, "data" => $_list);
	// 模版赋值
	$seo = [
		'title' => "商品订单 - ", //SEO标题
		'keyword' => "", //SEO关键词
		'description' => "", //SEO描述
	];
	$this->assign([
		'_W' => $_W, //全局变量
		'_G' => $_G, //URL地址中的参数
		'SEO' => $seo, //SEO标题
	]);
	$htmlmbmc = "/{$_W['action']}/list"; //模版目录
}
// 查看/修改
if ($_G['ymid']=='add') {
	if ($_G['id']){
		$data = Db::name('xt_order')->where('id',$_G['id'])->find();
		$this->assign('data', $data);
	}else{
		$this -> error('非法访问！');
	}
	$htmlmbmc = "{$_W['action']}/add"; //模版目录
}

// 单条删除
if ($_G['ymid']=='dele') {
	$id = $this->request->param('id/d', 0);
	if (Db::name('xt_order')->where(["id" => $id])->delete()) {
		$this->success("删除成功！");
	} else {
		$this->error("非法操作");
	}
}