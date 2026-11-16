<?php

$dt = Db::name('member')->where(["id" => $this->auth->id])->find();
$member_group = Db::name('member_group')->where(["id" => $this->auth->groupid])->find();
$seo = [
	'title' => "我的信息 - ", //SEO标题
	'keyword' => "", //SEO关键词
	'description' => "", //SEO描述
];

// 模版赋值
$this->assign([
	'_W' => $_W, //全局变量
	'_G' => $_G, //URL地址中的参数
	'SEO' => $seo, //SEO标题
	'dt' => $dt,
	'member_group' => $member_group,
]);