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
    'prefix'         => 'wcapicode_',
    // 驱动方式：留空使用 PHP 原生文件会话（开箱即用，无需 Redis）
    // 如需 Redis 会话：type 改 'redis' 并配置下方 host/port/select（select 须非 0 且与 cache 库不同，
    // 否则清缓存 flushDB 可能误删会话）
    'type'           => '',
    // Redis 连接配置（仅 type=redis 时生效）
    'host'           => '127.0.0.1',
    'port'           => 6379,
    'password'       => '',
    'select'         => 1, // Redis 库编号（与 cache 库分开，避免缓存清理 flushDB 误删会话）
    'expire'         => 259200, // 72小时
    'timeout'        => 0,
    'persistent'     => true,
    'session_name'   => '', // session key前缀
    // 是否自动开启 SESSION
    'auto_start'     => true,
];


