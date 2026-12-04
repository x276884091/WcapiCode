<?php
// 资料设置（联系人/地区等，存储于 yzn_member_ext）
$uid = $this->auth->id;
$extData = Db::name('member_ext')->where('uid', $uid)->find();

if ($this->request->isPost()) {
	$data = $this->request->post();
	// 仅允许保存 ext 表字段
	$allowFields = ['sex','birthday','lx_people','lx_mobile','lx_email','lx_wx','lx_qq','lx_url','reg_prov_id','reg_area_id','reg_district_id','lx_address'];
	$save = [];
	foreach ($allowFields as $f) {
		if (array_key_exists($f, $data)) {
			$save[$f] = trim($data[$f]);
		}
	}
	if (!empty($save['birthday'])) {
		$save['birthday'] = strtotime($save['birthday']);
	} else {
		$save['birthday'] = 0;
	}
	// reg_*_id 是 int 列，线上 MySQL 非严格模式（sql_mode 只有 NO_ENGINE_SUBSTITUTION）会把空串
	// 静默存成 0；前端拿到 0 匹配不到任何 option，下拉框会显示成空白而不是「请选择省」。
	// 空值统一存 NULL，避免继续产生 0 脏数据。
	foreach (['reg_prov_id', 'reg_area_id', 'reg_district_id'] as $f) {
		if (array_key_exists($f, $save) && ($save[$f] === '' || (int) $save[$f] === 0)) {
			$save[$f] = null;
		}
	}
	if ($extData) {
		Db::name('member_ext')->where('uid', $uid)->update($save);
	} else {
		$save['uid'] = $uid;
		Db::name('member_ext')->insert($save);
	}
	$this->success('保存成功！');
}

// 格式化生日
if (!empty($extData['birthday'])) {
	$extData['birthday_str'] = date('Y-m-d', $extData['birthday']);
} else {
	$extData['birthday_str'] = '';
}

$seo = [
	'title' => "资料设置 - ",
	'keyword' => "",
	'description' => "",
];
$this->assign([
	'_W' => $_W,
	'_G' => $_G,
	'SEO' => $seo,
	'ext' => $extData,
]);
