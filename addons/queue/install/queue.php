<?php
// +----------------------------------------------------------------------
// | ThinkPHP [ WE CAN DO IT JUST THINK IT ]
// +----------------------------------------------------------------------
// | Copyright (c) 2006-2016 http://thinkphp.cn All rights reserved.
// +----------------------------------------------------------------------
// | Author: yunwuxin <448901948@qq.com>
// +----------------------------------------------------------------------

// 安装模板：install() 会用本文件覆盖 config/queue.php，修改 select 时两处必须同步。
// 队列请使用独立 Redis 库，严禁与 cache 同库（清缓存 flushDB 会整库清空）。
return [
    'connector'  => 'Redis', // Redis 驱动(推荐)
    'expire'     => null, // 任务的过期时间，默认为60秒; 若要禁用，则设置为 null
    'default'    => 'default', // 默认的队列名称
    'host'       => '127.0.0.1', // redis 主机ip
    'port'       => 6379, // redis 端口
    'password'   => '', // redis 密码
    'select'     => 4, // 使用哪一个 db（建议独立 Redis 库，勿与 cache/token/session 同库）
    'timeout'    => 0, // redis连接的超时时间
    'persistent' => false, // 是否是长连接

    /*'connector' => 'Database', // 数据库驱动
    'expire'    => 60, // 任务的过期时间，默认为60秒; 若要禁用，则设置为 null
    'default'   => 'default', // 默认的队列名称
    'table'     => 'jobs', // 存储消息的表名，不带前缀
    'dsn'       => [],*/

    /*'connector'   => 'Topthink',   // ThinkPHP内部的队列通知服务平台
    'token'       => '',
    'project_id'  => '',
    'protocol'    => 'https',
    'host'        => 'qns.topthink.com',
    'port'        => 443,
    'api_version' => 1,
    'max_retries' => 3,
    'default'     => 'default',*/

    //'connector'   => 'Sync',       // Sync 驱动，该驱动的实际作用是取消消息队列，还原为同步执行
];
