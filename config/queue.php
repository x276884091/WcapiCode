<?php
// +----------------------------------------------------------------------
// | ThinkPHP [ WE CAN DO IT JUST THINK IT ]
// +----------------------------------------------------------------------
// | Copyright (c) 2006-2016 http://thinkphp.cn All rights reserved.
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: yunwuxin <448901948@qq.com>
// +----------------------------------------------------------------------

return [
    'connector'  => 'Sync', // 默认同步执行（开箱即用，无需 Redis 与队列守护进程）
    'expire'     => null, // 任务的过期时间，默认为60秒; 若要禁用，则设置为 null
    'default'    => 'default', // 默认的队列名称
    'host'       => '127.0.0.1', // redis 主机ip（仅 Redis 驱动生效）
    'port'       => 6379, // redis 端口（仅 Redis 驱动生效）
    'password'   => '', // redis 密码（仅 Redis 驱动生效）
    'select'     => 0, // 使用哪一个 db（多站点共用 Redis 时务必各自唯一）
    'timeout'    => 0, // redis连接的超时时间
    'persistent' => false, // 是否是长连接

    // 如需异步队列：connector 改 'Redis'（需 Redis 与 php think queue:work 守护进程），
    // 或用下方 Database 驱动（需 jobs 表）
    /*'connector' => 'Database', // 数据库驱动
    'expire'    => 60, // 任务的过期时间，默认为60秒; 若要禁用，则设置为 null
    'default'   => 'default', // 默认的队列名称
    'table'     => 'jobs', // 存储消息的表名，不带前缀
    'dsn'       => [],*/
];
