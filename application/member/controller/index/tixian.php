<?php
// 提现设置
$biao = Db::name('member_tixian_set')->where('uid', $this->auth->id)->find();
$mcsm = Db::name('member_realname')->where('uid', $this->auth->id)->find();

if ($this->request->isPost()) {
	$post = $this->request->post();
	// 白名单接收：表单实际只有 type/name/account 三项，杜绝 status(9=后台审核锁定标记)、
	// id、uid、username、inputtime 被前端整包带进来伪造（原写法 $data = post() 可自填 status=9 绕过锁定）
	$row = [];
	foreach (['type', 'name', 'account'] as $field) {
		if (array_key_exists($field, $post)) {
			$row[$field] = trim((string) $post[$field]);
		}
	}
	$row['type'] = isset($row['type']) ? (int) $row['type'] : 0;

	// 已审核通过(status==9)不允许修改姓名/账号，跳过校验；其余场景必填
	if (empty($biao) || $biao['status'] != 9) {
		$row['name']    = isset($row['name']) ? $row['name'] : '';
		$row['account'] = isset($row['account']) ? $row['account'] : '';
		if ($row['name'] === '') {
			$this->error('请填写真实姓名');
		}
		if ($row['account'] === '') {
			$this->error('请填写收款账号');
		}
		// 长度兜底，防整段乱填（姓名放宽到 30 以容纳外籍长姓名）
		if (mb_strlen($row['name'], 'UTF-8') > 30) {
			$this->error('真实姓名过长，请填写证件上的真实姓名');
		}
		// 收款账号兼容银行卡号、手机号、支付宝/微信账号（含邮箱形式）
		if (!preg_match('/^[0-9A-Za-z@._\- ]{4,64}$/', $row['account'])) {
			$this->error('收款账号格式不正确，请填写 4~64 位的银行卡号、手机号或账号');
		}
	} else {
		// 已锁定时禁止前端篡改姓名/账号，仅允许调整收款方式 type
		unset($row['name'], $row['account']);
	}

	// 服务端字段一律代码里写，不从 POST 取
	$row['uid'] = $this->auth->id;
	$row['username'] = $this->auth->username;
	if (!empty($biao['id'])){
		$sql_tj = Db::name('member_tixian_set')->where('uid', $this->auth->id)->update($row);
	} else {
		$row['inputtime'] = time();
		$sql_tj = Db::name('member_tixian_set')->insertGetId($row);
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
