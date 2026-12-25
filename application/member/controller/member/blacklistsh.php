<?php

// 列表
if (empty($_G['ymid'])||$_G['ymid']=='list') {
	list($page, $limit, $where) = $this->buildTableParames();
	
	$where_lb = [];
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
		// 文本字段去首尾空白，邮箱统一小写
		foreach (['legal_name', 'legal_mobile_no', 'legal_cert_no', 'license_code', 'reg_name', 'beizhu', 'ip'] as $field) {
			if (isset($data[$field])) {
				$data[$field] = trim((string) $data[$field]);
			}
		}
		if (isset($data['email'])) {
			$data['email'] = strtolower(trim((string) $data['email']));
		}
		$now = time();
		if (empty($_G['id'])){
			if (empty($data['inputtime'])) {
				$data['inputtime'] = $now;
			}
			$data['updatetime'] = $now;
			$sqjg_add = Db::name('blacklist_sh')->strict(false)->insertGetId($data);
		}else{
			$data['updatetime'] = $now;
			$sqjg_add = Db::name('blacklist_sh')->where("id",$_G['id'])->update($data);
		}
		
		if ($sqjg_add !== false) {
			\app\member\service\Blacklist::clearCache();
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
		\app\member\service\Blacklist::clearCache();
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
	
	$sqlczjg = false;
	foreach ($id as $pid) {
		$sqlczjg = Db::name('blacklist_sh')->where(array('id' => $pid))->delete();
	}
	
	if ($sqlczjg) {
		\app\member\service\Blacklist::clearCache();
		$this->success("删除成功！");
	}else{
		$this -> error('删除失败');
	}
}