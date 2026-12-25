<?php

namespace app\getapi\library;

use think\Db;

/**
 * 幂等记录表与日志幂等列的 DDL 定义与幂等执行器。
 *
 * 用途：以 (uid, jk_mark, serialnumber) 唯一键占坑，保证任务类接口（notice_api=1）
 * 同号重复提交只创建一次任务、只扣一次费。记录生命周期：claim 插入占坑（status=0）
 * → 上游创建成功后回填 task_id/task_msg（status=1）；失败/异常由 GatewayService 删除占坑。
 * 有效期与上游侧任务清理口径（7 天，每日 cron 实删最晚 <8 天）对齐，取 8 天。
 * 与 install/getapi.sql 第 17 节同源。
 *
 * 方案 B 扩展：getapi_log 补 serialnumber 列 + idx_uid_mark_sn 索引（幂等自判定真源，
 * 与 install/getapi.sql 第 7 节同源）；ensure() 幂等补列，老站首次调用自动升级。
 */
class TaskIdemSchema
{
    public static function tableDdl($prefix = '')
    {
        self::assertPrefix($prefix);
        $templates = [
            'getapi_task_idem' => "
                CREATE TABLE IF NOT EXISTS `{$prefix}getapi_task_idem` (
                  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '用户ID（member.id）',
                  `product_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '接口ID（getapi_product.id）',
                  `jk_mark` varchar(100) NOT NULL DEFAULT '' COMMENT '接口标识',
                  `serialnumber` varchar(64) NOT NULL DEFAULT '' COMMENT '调用方幂等序列号',
                  `status` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '状态:0占坑中1已创建',
                  `task_id` varchar(64) NOT NULL DEFAULT '' COMMENT '原任务ID',
                  `task_msg` varchar(255) NOT NULL DEFAULT '' COMMENT '原任务提示文案（幂等命中时原样返回）',
                  `result_json` text NULL COMMENT '原同步业务响应 data（JSON；同步类幂等如 fileupload，无 task_id）',
                  `created_at` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '占坑时间',
                  `updated_at` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_uid_mark_sn` (`uid`,`jk_mark`,`serialnumber`),
                  KEY `idx_created_at` (`created_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='异步任务提交幂等记录';
            ",
        ];
        return array_map('trim', $templates);
    }

    /**
     * 幂等建表/补列；可重复运行，返回本次变更列表（create:表名 / alter:表名 / index:表名）。
     * 老站已有表但缺 result_json 列时自动 ALTER 补列（并发幂等：捕获异常后复查列已存在视为成功）。
     * 方案 B：getapi_log 缺 serialnumber 列 / idx_uid_mark_sn 索引时同口径自动补。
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
                continue;
            }
            if (!self::hasColumn($table, 'result_json')) {
                try {
                    Db::execute("ALTER TABLE `{$table}` ADD COLUMN `result_json` text NULL COMMENT '原同步业务响应 data（JSON；同步类幂等如 fileupload，无 task_id）' AFTER `task_msg`");
                    $changes[] = 'alter:' . $table;
                } catch (\Throwable $e) {
                    // 并发 ALTER 报 Duplicate column 等：复查列已存在即视为成功
                    if (!self::hasColumn($table, 'result_json')) {
                        throw $e;
                    }
                }
            }
        }
        self::ensureLogSerialColumn($prefix, $changes);
        return $changes;
    }

    /**
     * 方案 B：getapi_log 的 serialnumber 列与 (uid, jk_mark, serialnumber) 索引幂等保障。
     * 列缺失时 ADD COLUMN（并发幂等：捕获异常后复查已存在视为成功）；索引同口径。
     * @param string $prefix
     * @param array  $changes 变更列表引用（追加本次变更）
     */
    private static function ensureLogSerialColumn($prefix, array &$changes)
    {
        $table = $prefix . 'getapi_log';
        if (!self::hasColumn($table, 'serialnumber')) {
            try {
                Db::execute("ALTER TABLE `{$table}` ADD COLUMN `serialnumber` varchar(64) NOT NULL DEFAULT '' COMMENT '调用方幂等序列号' AFTER `upstream_request_id`");
                $changes[] = 'alter:' . $table;
            } catch (\Throwable $e) {
                if (!self::hasColumn($table, 'serialnumber')) {
                    throw $e;
                }
            }
        }
        if (!self::hasIndex($table, 'idx_uid_mark_sn')) {
            try {
                Db::execute("ALTER TABLE `{$table}` ADD KEY `idx_uid_mark_sn` (`uid`,`jk_mark`,`serialnumber`)");
                $changes[] = 'index:' . $table;
            } catch (\Throwable $e) {
                if (!self::hasIndex($table, 'idx_uid_mark_sn')) {
                    throw $e;
                }
            }
        }
    }

    /**
     * 表列是否存在
     */
    public static function hasColumn($table, $column)
    {
        $rows = Db::query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
        return !empty($rows);
    }

    /**
     * 表索引是否存在
     */
    public static function hasIndex($table, $index)
    {
        $rows = Db::query("SHOW INDEX FROM `{$table}` WHERE Key_name = '{$index}'");
        return !empty($rows);
    }

    private static function assertPrefix($prefix)
    {
        if (!is_string($prefix) || !preg_match('/^[A-Za-z0-9_]*$/', $prefix)) {
            throw new \InvalidArgumentException('invalid table prefix');
        }
    }
}
