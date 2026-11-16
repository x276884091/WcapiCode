<?php

// 列表
if (empty($_G['ymid']) || $_G['ymid']=='list') {
	list($page, $limit, $where) = $this->buildTableParames();
	// 查表
	$_list = Db::name('pay_card')
		->where($where)
		->page($page, $limit)
		->order('id','desc')
		->select()
	;
	// 卡号状态三态：待使用/已使用/已过期
	$now = time();
	foreach ($_list as &$_item) {
		if ($_item['status'] == 1) {
			$_item['card_status'] = 'used';
		} elseif ($_item['expire_time'] < $now) {
			$_item['card_status'] = 'expired';
		} else {
			$_item['card_status'] = 'unused';
		}
	}
	unset($_item);
	// 统计条数
	$total  = Db::name('pay_card')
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

// 批量生成充值卡
if ($_G['ymid']=='add') {
	if ($this->request->isPost()) {
		$face = $this->request->post('face_value/d', 0);
		$num = $this->request->post('num/d', 0);
		$days = $this->request->post('valid_days/d', 0);
		$remark = trim((string)$this->request->post('remark/s', ''));
		$faces = array(10, 50, 100, 500, 1000, 2000, 5000);
		if (!in_array($face, $faces)) {
			$this->error('请选择有效的充值卡面值');
		}
		if ($num < 1 || $num > 2000) {
			$this->error('每次生成数量限 1~2000 张');
		}
		if ($days < 1) {
			$this->error('有效天数至少为 1 天');
		}
		// 卡号生成：25位大小写字母+数字，批内去重 + 表唯一索引双保险
		$charset = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
		$batchNo = date('YmdHis') . mt_rand(100, 999);
		$now = time();
		$expire = $now + $days * 86400;
		$set = array();
		$maxTry = $num * 20;
		$try = 0;
		while (count($set) < $num && $try < $maxTry) {
			$try++;
			$no = '';
			for ($i = 0; $i < 25; $i++) {
				$no .= $charset[random_int(0, 61)];
			}
			$set[$no] = true;
		}
		if (count($set) < $num) {
			$this->error('卡号生成失败，请重试');
		}
		$cards = array();
		foreach ($set as $no => $_v) {
			$cards[] = array(
				'card_no' => $no,
				'face_value' => $face,
				'batch_no' => $batchNo,
				'remark' => $remark,
				'status' => 0,
				'expire_time' => $expire,
				'create_time' => $now,
			);
		}
		// 分块批量插入
		Db::startTrans();
		try {
			foreach (array_chunk($cards, 500) as $chunk) {
				Db::name('pay_card')->insertAll($chunk);
			}
			Db::commit();
		} catch (\Exception $e) {
			Db::rollback();
			$this->error('生成失败：' . $e->getMessage());
		}
		$this->success("成功生成 {$num} 张充值卡");
	}
	// 模版赋值
	$this->assign([
		'_W' => $_W, //全局变量
		'_G' => $_G, //URL地址中的参数
	]);
	$htmlmbmc = "{$_W['controller']}/{$_W['action']}/add"; //模版目录
}

// 详情
if ($_G['ymid']=='detail') {
	$dt = Db::name('pay_card')->where('id', $_G['ids'])->find();
	if (!$dt) {
		$this->error('充值卡不存在');
	}
	// 卡号状态三态
	$now = time();
	if ($dt['status'] == 1) {
		$card_status = 'used';
	} elseif ($dt['expire_time'] < $now) {
		$card_status = 'expired';
	} else {
		$card_status = 'unused';
	}
	// 模版赋值
	$this->assign([
		'_W' => $_W, //全局变量
		'_G' => $_G, //URL地址中的参数
		'dt' => $dt,
		'card_status' => $card_status,
	]);
	$htmlmbmc = "{$_W['controller']}/{$_W['action']}/detail"; //模版目录
}

// 单条删除
if ($_G['ymid']=='dele') {
	$ids = $this->request->param('ids/d', 0);
	if (Db::name('pay_card')->where('id',$ids)->delete()) {
		$this->success("删除成功！");
	} else {
		$this->error("删除失败！");
	}
}
