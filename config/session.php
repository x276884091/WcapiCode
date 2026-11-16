<?php
// +----------------------------------------------------------------------
// | ThinkPHP [ WE CAN DO IT JUST THINK ]
// +----------------------------------------------------------------------
// | Copyright (c) 2006~2018 http://thinkphp.cn All rights reserved.
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: liu21st <liu21st@gmail.com>
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 会话设置
// +----------------------------------------------------------------------

return [
    'id'             => '',
    // SESSION_ID的提交变量,解决flash上传跨域
    'var_session_id' => '',
    // SESSION 前缀
    'prefix'         => 'think_',
    // 驱动方式 支持redis memcache memcached
    'type'           => 'redis',
    // Redis 连接配置
    'host'           => '127.0.0.1',
    'port'           => 6379,
    'password'       => '',
    'select'         => 3, // db3，与 cache(db2) 隔离，避免 Cache::clear() flushDB 清空 session
    'expire'         => 259200, // 72小时
    'timeout'        => 0,
    'persistent'     => true,
    'session_name'   => '', // session key前缀
    // 是否自动开启 SESSION
    'auto_start'     => true,
];


