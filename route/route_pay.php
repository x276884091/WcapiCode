<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 支付模块路由
// +----------------------------------------------------------------------
use think\facade\Route;

// 点数充值填单页短路由：https://{web_site_xtym}/paypoint
// 免登录深链：https://{web_site_xtym}/paypoint?uid={用户id}
// 绑定到新 action pay/Addmoney/paypoint（仅填 UID+金额，不做后端校验）；
// 真正的下单确认页为 /pay/addmoney/pay（pay() action，长链接未绑定路由故仍可用）。
// 注意：定义本路由后，长链接 /pay/addmoney/paypoint 会被 TP5.1 防重复机制判为 404，须一律走 /paypoint。
Route::rule('paypoint', 'pay/Addmoney/paypoint');
