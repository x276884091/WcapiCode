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
// | 缓存设置
// +----------------------------------------------------------------------

return [
    // 复合缓存类型
    'type'     => 'complex',
    // 默认使用的缓存：本地文件缓存（开箱即用，无需 Redis）
    // 如需 Redis：把下方 default 整段替换为 'redis' 段的配置，并按需修改 select/prefix
    'default'  => [
        'type'   => 'file', // 驱动方式
        'path'   => '', // 缓存保存目录（默认 runtime/cache）
        'prefix' => 'wcapicode_', // 缓存前缀（同一环境部署多站点时务必改成各自唯一值）
        'expire' => 0, // 缓存有效期 0表示永久缓存
    ],
    // 文件缓存
    'file'     => [
        'type'   => 'file',
        'expire' => 0,
        'prefix' => 'wcapicode_',
    ],
    // redis缓存（可选：站长自行启用，多站点共用 Redis 时 select/prefix 务必各自唯一）
    'redis'    => [
        'type'     => 'redis',
        'host'     => '127.0.0.1',
        'port'     => 6379,
        'password' => '',
        'select'   => 0, // Redis 库编号（与 session 库分开，避免缓存清理误删会话）
        'expire'   => 0,
        'prefix'   => 'wcapicode_', // 缓存前缀（同一 Redis 部署多站点时务必改成各自唯一值）
    ],
    //memcache缓存，或memcached更高级
    'memcache' => [
        'type'   => 'memcache',
        'host'   => '127.0.0.1',
        'port'   => 11211,
        'expire' => 0,
        'prefix' => '',
    ],
];
