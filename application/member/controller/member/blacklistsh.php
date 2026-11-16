<?php

// 列表
if (empty($_G['ymid'])||$_G['ymid']=='list') {
	list($page, $limit, $where) = $this->buildTableParames();
	
	if ($_G['status']) {
		$where_lb['status']  = $_G['status'];
	}
	// 查表
	$_list = Db::name('blacklist_sh')
		->where($where_lb)
		->where($where)
		->page($page, $limit)
		->withAttr('id', function ($value, $data) {return ($value);})
		->order('id','desc')
		->select();
	// 统计条数
	$total  = Db::name('blacklist_sh')->where($where_lb)->where($where)->count();
	// 输出
	$result = array("code" => 0, "count" => $total, "data" => $_list);
	// 模版赋值 category_arr
	$this->assign([
		'_W' => $_W, //全局变量
		'_G' => $_G, //URL地址中的参数
	]);
	$htmlmbmc = "{$_W['controller']}/{$_W['action']}/list"; //模版目录
}

// 新增
if ($_G['ymid']=='add') {
	
	if ($_G['id']){
		$info = Db::name('blacklist_sh')->where(["id" => $_G['id']])->find();
		$this->assign('data', $info);
	}

	if ($this->request->isPost()) {
		$data = $this->request->post(''); //获取提交的值
		if (empty($_G['id'])){
			$sqjg_add = Db::name('blacklist_sh')->strict(false)->insertGetId($data);
		}else{
			$sqjg_add = Db::name('blacklist_sh')->where("id",$_G['id'])->update($data);
		}
		
		if ($sqjg_add) {
			$this->success("提交成功");
		}else{
			$this -> error('提交失败');
		}
	}

	$htmlmbmc = "{$_W['controller']}/{$_W['action']}/add"; //模版目录
}

// 单条删除
if ($_G['ymid']=='dele') {
	$id = $this->request->param('id/d', 0);
	if (Db::name('blacklist_sh')->where(["id" => $id])->delete()) {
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
		$sqlczjg = Db::name('blacklist_sh')->where(array('id' => $pid))->delete();
	}
	
	if ($sqlczjg) {
		$this->success("删除成功！");
	}else{
		$this -> error('删除失败');
	}
}