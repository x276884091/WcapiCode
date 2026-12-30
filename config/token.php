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
// | 会员模块token设置
// +----------------------------------------------------------------------

return [
    // 复合缓存类型
    'type'     => 'complex',
    'key'   => 'CHANGE_ME_token_key', // Token加密key（安装器自动替换为随机值）
    'hashalgo' => 'ripemd160', // 加密方式
    'expire'   => 0,
    // 默认使用的驱动：本地文件（开箱即用，无需 Redis）
    // 如需 Redis：把 default.type 改为 'redis'（select 须非 0 且与 cache/session 库分开）
    'default'  => [
        'type'   => 'file', // 驱动方式
    ],
    // 文件驱动（默认）
    'file'     => [
        'type'   => 'file',
        'path'   => '', // 存储目录（默认 runtime/token）
        'expire' => 0,
    ],
    // redis驱动（可选：站长自行启用，多站点共用 Redis 时 select 务必各自唯一）
    'redis'    => [
        'type'     => 'redis',
        'host'     => '127.0.0.1',
        'port'     => 6379,
        'password' => '',
        'select'      => 3, // Redis 库编号（与 cache/session 库分开）
        'expire'   => 0,
    ],
];
