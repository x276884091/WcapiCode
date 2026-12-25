<?php
// 全局中间件定义文件
return [
    // 黑名单 IP 全站拦截（GET/POST 均拦截，后台与已登录管理员豁免）
    \app\common\middleware\BlacklistIp::class,
];
