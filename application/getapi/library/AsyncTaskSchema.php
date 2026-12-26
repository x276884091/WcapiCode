<?php

namespace app\getapi\library;

use think\Db;

/**
 * 异步任务台账表 DDL 定义与幂等执行器。
 *
 * 用途：任务类接口（notice_api=1）的提交幂等占坑 / 任务台账 / 失败退款凭据。
 * 生命周期：
 *   - 调用前 claimOrHit() 插入占坑行（task_id=NULL）；
 *   - 提交成功回填 task_id / task_msg（未拿到 task_id 的异常退出由 doHandle 释放占坑）；
 *   - 用户调用 taskresult 查询时 applyResponse() 按 task_id 写回状态 / 失败原因 / 结果数据；
 *   - 终态为 fail 且已扣费时 refundForFailedTask() 全额退款（行锁 + refund_status CAS 防双退）；
 *   - 终态记录留存 10 天，每日由 General 计划任务清理（General::getapi_async_tasks），
 *     未闭环后付费 intent 对应的任务行由清理 SQL 保护不被误删。
 * 与 install/getapi.sql 第 18 节同源。
 */
class AsyncTaskSchema
{
    public static function tableDdl($prefix = '')
    {
        self::assertPrefix($prefix);
        $templates = [
            'getapi_async_tasks' => "
                CREATE TABLE IF NOT EXISTS `{$prefix}getapi_async_tasks` (
                  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '用户ID（member.id）',
                  `product_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '接口ID（getapi_product.id）',
                  `log_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '调用日志ID（getapi_log.id）',
                  `task_id` varchar(64) NULL DEFAULT NULL COMMENT '任务ID（NULL=提交占坑中）',
                  `serialnumber` varchar(64) NULL DEFAULT NULL COMMENT '调用方幂等序列号（空串归一NULL）',
                  `jk_mark` varchar(100) NOT NULL DEFAULT '' COMMENT '接口标识',
                  `client_ip` varchar(64) NOT NULL DEFAULT '' COMMENT '调用方IP',
                  `tracking_id` varchar(64) NOT NULL DEFAULT '' COMMENT '请求追踪ID（=网关 request_id）',
                  `returns_data` mediumtext NULL COMMENT '任务结果数据（taskresult信封 returns_data，JSON）',
                  `status` varchar(12) NOT NULL DEFAULT 'not' COMMENT '任务状态: not未开始 processing处理中 finish已完成 fail失败',
                  `status_msg` varchar(500) NOT NULL DEFAULT '' COMMENT '状态描述/失败原因',
                  `task_msg` varchar(255) NOT NULL DEFAULT '' COMMENT '提交响应提示文案',
                  `start_time` datetime NOT NULL COMMENT '任务创建时间',
                  `end_time` datetime NULL DEFAULT NULL COMMENT '终态时间',
                  `price_mode` varchar(20) NOT NULL DEFAULT '' COMMENT '计费模式快照',
                  `prepay_point` decimal(10,4) NOT NULL DEFAULT '0.0000' COMMENT '预扣点数（按量后付费）',
                  `intent_no` varchar(32) NOT NULL DEFAULT '' COMMENT '后付费 intent_no',
                  `point_cost` decimal(10,4) NOT NULL DEFAULT '0.0000' COMMENT '实扣点数（元）',
                  `settle_order_no` varchar(32) NOT NULL DEFAULT '' COMMENT '扣费流水单号（GC/PB）',
                  `bill_no` varchar(32) NOT NULL DEFAULT '' COMMENT '后付费账单号',
                  `point_refunded` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '实扣退款凭据 0/1',
                  `refund_status` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '退款状态:0待定1已退2无需退款',
                  `refund_point` decimal(10,4) NOT NULL DEFAULT '0.0000' COMMENT '已退点数（元）',
                  `refund_order_no` varchar(64) NOT NULL DEFAULT '' COMMENT '退款流水单号（PR）',
                  `refund_msg` varchar(255) NOT NULL DEFAULT '' COMMENT '退款说明/失败原因',
                  `refund_time` datetime NULL DEFAULT NULL COMMENT '退款完成时间',
                  `created_at` datetime NOT NULL COMMENT '创建时间',
                  `updated_at` datetime NOT NULL COMMENT '更新时间',
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_task_id` (`task_id`),
                  UNIQUE KEY `uk_uid_mark_sn` (`uid`,`jk_mark`,`serialnumber`),
                  KEY `idx_uid_id` (`uid`,`id`),
                  KEY `idx_status_updated` (`status`,`updated_at`),
                  KEY `idx_tracking` (`tracking_id`,`jk_mark`),
                  KEY `idx_uid_serial` (`uid`,`serialnumber`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='异步任务台账';
            ",
        ];
        return array_map('trim', $templates);
    }

    /**
     * 幂等建表；可重复运行，返回本次变更列表（create:表名）。
     */
    public static function ensure($prefix = '')
    {
        $changes = [];
        self::assertPrefix($prefix);
        foreach (self::tableDdl($prefix) as $name => $ddl) {
            $table = $prefix . $name;
            $exists = Db::query("SHOW TABLES LIKE '{$table}'");
            if (empty($exists)) {
                Db::execute($ddl);
                $changes[] = 'create:' . $table;
            }
        }
        return $changes;
    }

    private static function assertPrefix($prefix)
    {
        if (!is_string($prefix) || !preg_match('/^[A-Za-z0-9_]*$/', $prefix)) {
            throw new \InvalidArgumentException('invalid table prefix');
        }
    }
}
