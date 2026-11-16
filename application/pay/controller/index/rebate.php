<?php

// 返佣订单列表（用户中心：展示当前用户作为上级收到的返佣）
if (empty($_G['ymid']) || $_G['ymid']=='list') {
	$uid = $this->auth->id;

	// 查表（我收到的返佣：sj_uid = 当前用户）
	$limit = $this->request->param('limit/d', 10);
	$page  = $this->request->param('page/d', 1);
	$_list = Db::name('pay_rebate')
		->where('sj_uid', $uid)
		->page($page, $limit)
		->order('id','desc')
		->select()
	;
	// 统计条数
	$total  = Db::name('pay_rebate')
		->where('sj_uid', $uid)
		->count()
	;
	// 输出
	$result = array("code" => 0, "count" => $total, "data" => $_list);

	// pay 模块配置：返佣开关/比例（百分比 %，存于 PAY模块-参数设置-基础设置）
	$rebate_on   = !empty(\app\pay\library\PayConfig::get('cz_proportion'));
	$rebate_rate = floatval(\app\pay\library\PayConfig::get('sy_proportion'));

	// 累计已返佣（已结算订单合计）
	$total_rebate = Db::name('pay_rebate')
		->where('sj_uid', $uid)
		->where('status', 1)
		->sum('rebate_amount')
	;

	// 模版赋值
	$seo = [
		'title' => "返佣订单 - ", //SEO标题
		'keyword' => "", //SEO关键词
		'description' => "", //SEO描述
	];
	$this->assign([
		'_W' => $_W, //全局变量
		'_G' => $_G, //URL地址中的参数
		'SEO' => $seo, //SEO标题
		'rebate_on' => $rebate_on, //返佣开关（1=开启时显示比例设置项）
		'rebate_rate' => $rebate_rate, //返佣比例（%）
		'total_rebate' => number_format((float)$total_rebate, 3, '.', ''), //累计已返佣
		'invite_url' => '/member/index/register?sj_uid=' . $uid, //邀请URL
	]);
	$htmlmbmc = "{$_W['action']}/list"; //模版目录
}
