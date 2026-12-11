<?php

namespace app\getapi\library;

use think\Db;

/**
 * 接口统计报表（日/月）的唯一 DDL 定义与幂等执行器。
 *
 * 两张报表均由 CountReportService 按归属期「DELETE + INSERT...SELECT」重建，
 * 天然幂等；本类只负责建表，可重复运行。与 install/getapi.sql 第 15/16 节同源。
 */
class CountReportSchema
{
    public static function tableDdl($prefix = '')
    {
        self::assertPrefix($prefix);
        $templates = [
            'getapi_user_daycount_log' => "
                CREATE TABLE IF NOT EXISTS `{$prefix}getapi_user_daycount_log` (
                  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '用户ID（member.id）',
                  `jk_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '接口ID（getapi_product.id）',
                  `jk_mark` varchar(100) NOT NULL DEFAULT '' COMMENT '接口标识（快照）',
                  `jk_name` varchar(100) NOT NULL DEFAULT '' COMMENT '接口名称（快照）',
                  `count_success` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '调用成功次数（code=0）',
                  `count_fail` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '调用失败次数（code<>0）',
                  `count_total` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '总调用次数（成功+失败）',
                  `use_points` decimal(12,4) NOT NULL DEFAULT '0.0000' COMMENT '支出点数（仅已结算 point_status=1）',
                  `average_time` decimal(10,3) NOT NULL DEFAULT '0.000' COMMENT '平均调用耗时(秒，成功且latency_ms>0的调用)',
                  `count_year` smallint(5) unsigned NOT NULL DEFAULT '0' COMMENT '归属年（如2026）',
                  `count_month` tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT '归属月（1-12）',
                  `count_day` tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT '归属日（1-31）',
                  `created_at` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '报表生成时间',
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_uid_jk_day` (`uid`,`jk_id`,`count_year`,`count_month`,`count_day`),
                  KEY `idx_day` (`count_year`,`count_month`,`count_day`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户API日调用统计报表';
            ",
            'getapi_user_monthcount_log' => "
                CREATE TABLE IF NOT EXISTS `{$prefix}getapi_user_monthcount_log` (
                  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '用户ID（member.id）',
                  `jk_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '接口ID（getapi_product.id）',
                  `jk_mark` varchar(100) NOT NULL DEFAULT '' COMMENT '接口标识（快照）',
                  `jk_name` varchar(100) NOT NULL DEFAULT '' COMMENT '接口名称（快照）',
                  `count_success` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '调用成功次数（code=0）',
                  `count_fail` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '调用失败次数（code<>0）',
                  `count_total` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '总调用次数（成功+失败）',
                  `use_points` decimal(12,4) NOT NULL DEFAULT '0.0000' COMMENT '支出点数（仅已结算 point_status=1）',
                  `average_time` decimal(10,3) NOT NULL DEFAULT '0.000' COMMENT '平均调用耗时(秒，按日成功次数加权)',
                  `count_year` smallint(5) unsigned NOT NULL DEFAULT '0' COMMENT '归属年（如2026）',
                  `count_month` tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT '归属月（1-12）',
                  `created_at` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '报表生成时间',
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_uid_jk_month` (`uid`,`jk_id`,`count_year`,`count_month`),
                  KEY `idx_month` (`count_year`,`count_month`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户API月调用统计报表';
            ",
        ];
        return array_map('trim', $templates);
    }

    /**
     * 幂等建表；可重复运行，返回本次新建的表名列表。
     */
    public static function ensure($prefix = '')
    {
        $changes = [];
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