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
// 框架实况（think\Cache::init()，TP 5.1）：
//   type=complex 时 default.type 仅用于选择子节（redis/file/...），真正生效的是该子节整段
//   （如 cache.redis）；default 里的 prefix/select/expire/path 一律不生效。
//   故本文件 default 只保留 type 选择器，redis 段是 Redis 缓存的唯一真源；
//   运行时读取统一走 app\common\library\CacheConfig，禁止再手写 config('cache.default.*')。
//
// 安全提示：ThinkPHP Redis 驱动的 Cache::clear() 等价 flushDB()，不看 prefix！
//   若启用 Redis 缓存，必须同时满足「独立 DB + 非空前缀」：
//   1) cache 使用独立 Redis 库（须非 0，且不要与 token/session/队列同库）；
//   2) redis.prefix 保持非空且全站唯一（多站点共用 Redis 时务必各自不同）；
//   3) 把 cache 实际使用的库号填入 flush_allowed_select 白名单：后台清缓存会按白名单校验，
//      未命中（或 prefix 为空、select 为 0）将拒绝执行 flushDB，避免误清整库；
//   4) 同步核对 config/token.php、config/session.php、config/queue.php 与
//      addons/queue/install/queue.php（queue 插件安装会用模板覆盖 config/queue.php）。
//   禁止使用 Cache::tag()/getTagKey（Redis 驱动标签键不带 prefix，且全仓未使用）。

return [
    // 复合缓存类型
    'type'     => 'complex',
    // 默认使用的缓存：本地文件缓存（开箱即用，无需 Redis）
    // 如需 Redis：把 default.type 改为 'redis'（实际生效配置见下方 redis 段）
    'default'  => [
        'type'   => 'file', // 驱动方式
        'path'   => '', // 缓存保存目录（默认 runtime/cache）
        'prefix' => 'wcapicode_', // 缓存前缀（同一环境部署多站点时务必改成各自唯一值）
        'expire' => 0, // 缓存有效期 0表示永久缓存
    ],
    // 清缓存（flushDB）白名单：仅允许命中以下 Redis 库号（仅 Redis 缓存模式生效，由 CacheConfig 校验）
    // 启用 Redis 时请把 redis.select 设为独立非 0 库号，并同步填到这里
    'flush_allowed_select' => [2],
    // 文件缓存
    'file'     => [
        'type'   => 'file',
        'expire' => 0,
        'prefix' => 'wcapicode_',
    ],
    // redis缓存（可选：站长自行启用，多站点共用 Redis 时 select/prefix 务必各自唯一）
    'redis'    => [
        'type'       => 'redis',
        'host'       => '127.0.0.1',
        'port'       => 6379,
        'password'   => '',
        'select'     => 2, // Redis 库编号（须非 0，且与 token/session/队列库分开）
        'expire'     => 0, // 缓存有效期 0 表示永久
        'prefix'     => 'wcapicode_', // 缓存前缀（全站唯一且不可为空，清缓存安全校验依赖它）
        'timeout'    => 0,
        'persistent' => false,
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
