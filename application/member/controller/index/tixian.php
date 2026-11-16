<?php
// 提现设置
$biao = Db::name('member_tixian_set')->where('uid', $this->auth->id)->find();
$mcsm = Db::name('member_realname')->where('uid', $this->auth->id)->find();

if ($this->request->isPost()) {
	$data = $this->request->post();
	// 已审核通过(status==9)不允许修改姓名/账号，跳过校验；其余场景必填
	if (empty($biao) || $biao['status'] != 9) {
		$data['name']    = trim($data['name'] ?? '');
		$data['account'] = trim($data['account'] ?? '');
		if ($data['name'] === '') {
			$this->error('请填写真实姓名');
		}
		if ($data['account'] === '') {
			$this->error('请填写收款账号');
		}
	} else {
		// 已锁定时禁止前端篡改姓名/账号
		unset($data['name'], $data['account']);
	}
	$data['uid'] = $this->auth->id;
	$data['username'] = $this->auth->username;
	if ($biao['id']){
		$sql_tj = Db::name('member_tixian_set')->where('uid', $this->auth->id)->update($data);
	} else {
		$data['inputtime'] = time();
		$sql_tj = Db::name('member_tixian_set')->insertGetId($data);
	}

	if ($sql_tj) {
		$this->success("提交成功");
	} else {
		$this->error('提交失败');
	}
}

$seo = [
	'title' => "提现设置 - ",
	'keyword' => "",
	'description' => "",
];
$this->assign([
	'_W' => $_W,
	'_G' => $_G,
	'SEO' => $seo,
	'dt' => $biao,
	'mcsm' => $mcsm,
]);
