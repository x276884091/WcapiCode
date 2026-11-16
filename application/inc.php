<?php
// 站点
$_W = basics_overall(); // 引入全局变量
$_G = request()->param(); // URL/请求参数（原由各控制器自行赋值，统一在此集中定义，避免未定义变量报错）
$user = \app\member\service\User::instance()->getUserinfo(); //获取已登录用户信息

if (isset($this->auth) && is_object($this->auth)) {
    $_W['mc_uid'] = $this->auth->id ?? 0;
    $_W['mc_use'] = $this->auth->username ?? '';
    $_W['mc_nic'] = $this->auth->nickname ?? '';
    $_W['mc_moe'] = $this->auth->mobile ?? '';
    $_W['mc_avr'] = $this->auth->avatar ?? '';
    $_W['mc_ema'] = $this->auth->email ?? '';
    $_W['mc_gid'] = $this->auth->groupid ?? 0;
    $_W['mc_pot'] = $this->auth->point ?? 0;
    $_W['mc_amt'] = $this->auth->amount ?? '0.00';
} else {
    $_W['mc_uid'] = 0;
    $_W['mc_use'] = '';
    $_W['mc_nic'] = '';
    $_W['mc_moe'] = '';
    $_W['mc_avr'] = '';
    $_W['mc_ema'] = '';
    $_W['mc_gid'] = 0;
    $_W['mc_pot'] = 0;
    $_W['mc_amt'] = '0.00';
} 

// 模块/控制器名称
/* $request = request();
$_W['module'] = request()->module(); //当前模块标识
$_W['controller'] = $request->controller(); //当前控制器名称
$_W['action'] =  $request->action(); //当前方法（页面）名称 */
//$_W['url_mca'] =  "{$module}/{$controller}/{$action}", //当前方法（页面）名称
//$m_set = $_W['m_set']; //获取模块参数。