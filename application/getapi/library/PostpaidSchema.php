<?php

namespace app\getapi\library;

/**
 * 后付费 v2 additive schema 的唯一 DDL 定义与幂等执行器。
 */
class PostpaidSchema
{
    public static function tableDdl($prefix = '')
    {
        self::assertPrefix($prefix);
        $templates = [
            'getapi_postpaid_intent' => "
                CREATE TABLE IF NOT EXISTS `{$prefix}getapi_postpaid_intent` (
                  `intent_no` varchar(32) NOT NULL,
                  `request_id` varchar(64) NOT NULL,
                  `uid` int(10) unsigned NOT NULL,
                  `product_id` int(10) unsigned NOT NULL,
                  `jk_mark` varchar(64) NOT NULL,
                  `price_mode` varchar(20) NOT NULL,
                  `status` varchar(24) NOT NULL DEFAULT 'created',
                  `upstream_task_id` varchar(64) NOT NULL DEFAULT '',
                  `bill_no` varchar(32) NOT NULL DEFAULT '',
                  `call_log_id` bigint(20) unsigned NOT NULL DEFAULT '0',
                  `prepay_point` decimal(11,4) NOT NULL DEFAULT '0.0000' COMMENT '本次调用预扣点数(元)，冲正算差额用',
                  `prepay_order_no` varchar(32) NOT NULL DEFAULT '' COMMENT '预扣PP流水单号，对账资金落点凭据',
                  `last_error` varchar(255) NOT NULL DEFAULT '',
                  `created_at` int(10) unsigned NOT NULL,
                  `updated_at` int(10) unsigned NOT NULL,
                  PRIMARY KEY (`intent_no`),
                  UNIQUE KEY `uk_request` (`request_id`),
                  KEY `idx_tracking` (`jk_mark`,`request_id`),
                  KEY `idx_status` (`status`,`updated_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='后付费调用前意图';
            ",
            'getapi_postpaid_sync_state' => "
                CREATE TABLE IF NOT EXISTS `{$prefix}getapi_postpaid_sync_state` (
                  `id` tinyint(3) unsigned NOT NULL,
                  `last_bill_id` bigint(20) unsigned NOT NULL DEFAULT '0',
                  `updated_at` int(10) unsigned NOT NULL DEFAULT '0',
                  PRIMARY KEY (`id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='后付费单实例查账游标';
            ",
            'getapi_postpaid_retry' => "
                CREATE TABLE IF NOT EXISTS `{$prefix}getapi_postpaid_retry` (
                  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                  `bill_no` varchar(32) NOT NULL,
                  `platform_uid` int(10) unsigned NOT NULL,
                  `payload_hash` char(64) NOT NULL,
                  `payload_json` json DEFAULT NULL COMMENT '失败时原始账单快照，供游标越过后的重试使用',
                  `attempts` int(10) unsigned NOT NULL DEFAULT '0',
                  `next_retry_at` int(10) unsigned NOT NULL DEFAULT '0',
                  `last_error` varchar(255) NOT NULL DEFAULT '',
                  `created_at` int(10) unsigned NOT NULL,
                  `updated_at` int(10) unsigned NOT NULL,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_bill` (`bill_no`),
                  KEY `idx_due` (`next_retry_at`,`id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='后付费查账失败重试';
            ",
            'getapi_postpaid_migration_state' => "
                CREATE TABLE IF NOT EXISTS `{$prefix}getapi_postpaid_migration_state` (
                  `id` tinyint(3) unsigned NOT NULL,
                  `history_max_id` bigint(20) unsigned NOT NULL,
                  `audited_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='后付费历史协议审计水位';
            ",
            'getapi_postpaid_nonce' => "
                CREATE TABLE IF NOT EXISTS `{$prefix}getapi_postpaid_nonce` (
                  `nonce` char(64) NOT NULL,
                  `purpose` varchar(24) NOT NULL,
                  `platform_uid` int(10) unsigned NOT NULL DEFAULT '0',
                  `created_at` int(10) unsigned NOT NULL,
                  PRIMARY KEY (`nonce`),
                  KEY `idx_created` (`created_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='后付费 v2 nonce 防重放';
            ",
        ];
        return array_map('trim', $templates);
    }

    public static function billColumns()
    {
        return [
            'platform_uid' => "INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'PythonCode 平台 UID'",
            'intent_no' => "VARCHAR(32) NOT NULL DEFAULT '' COMMENT '调用前 intent 编号'",
            'deduct_amount' => "DECIMAL(14,4) NULL COMMENT '4位实扣点数'",
            'payload_hash' => "CHAR(64) NOT NULL DEFAULT '' COMMENT 'v2报文哈希'",
            'protocol_version' => "TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '1=历史v1,2=v2'",
            'settled_at' => "DATETIME NULL COMMENT '结算时间'",
        ];
    }

    public static function billIndexes()
    {
        return [
            'idx_platform_bill' => '(`platform_uid`,`bill_no`)',
            'idx_intent' => '(`intent_no`)',
        ];
    }

    public static function intentColumns()
    {
        return [
            'prepay_point' => "DECIMAL(11,4) NOT NULL DEFAULT 0.0000 COMMENT '本次调用预扣点数(元)，冲正算差额用'",
            'prepay_order_no' => "VARCHAR(32) NOT NULL DEFAULT '' COMMENT '预扣PP流水单号，对账资金落点凭据'",
        ];
    }

    /**
     * 执行 PhpCode 后付费 additive schema；可重复运行，返回变更项。
     */
    public static function ensure($db, $prefix = '')
    {
        self::assertPrefix($prefix);
        $changes = [];
        foreach (self::tableDdl($prefix) as $name => $ddl) {
            $table = $prefix . $name;
            if (!self::tableExists($db, $table)) {
                $db->exec($ddl);
                $changes[] = 'create:' . $table;
            }
        }

        $bill = $prefix . 'getapi_postpaid_bill';
        $columns = self::columnMap($db, $bill);
        foreach (self::billColumns() as $name => $definition) {
            if (!isset($columns[$name])) {
                $db->exec("ALTER TABLE `{$bill}` ADD COLUMN `{$name}` {$definition}");
                $changes[] = 'column:' . $bill . '.' . $name;
                if ($name === 'protocol_version') {
                    $db->exec("ALTER TABLE `{$bill}` ALTER COLUMN `{$name}` SET DEFAULT 2");
                }
                continue;
            }
            if ($name === 'protocol_version' && (string) ($columns[$name]['Default'] ?? '') !== '2') {
                $db->exec("ALTER TABLE `{$bill}` ALTER COLUMN `{$name}` SET DEFAULT 2");
                $changes[] = 'default:' . $bill . '.' . $name;
            }
        }

        $retry = $prefix . 'getapi_postpaid_retry';
        $retryColumns = self::columnMap($db, $retry);
        if (!isset($retryColumns['payload_json'])) {
            $db->exec("ALTER TABLE `{$retry}` ADD COLUMN `payload_json` JSON DEFAULT NULL "
                . "COMMENT '失败时原始账单快照，供游标越过后的重试使用' AFTER `payload_hash`");
            $changes[] = 'column:' . $retry . '.payload_json';
        }

        $indexes = self::indexNames($db, $bill);
        foreach (self::billIndexes() as $name => $columnsSql) {
            if (!in_array($name, $indexes, true)) {
                $db->exec("ALTER TABLE `{$bill}` ADD KEY `{$name}` {$columnsSql}");
                $changes[] = 'index:' . $bill . '.' . $name;
            }
        }

        $intent = $prefix . 'getapi_postpaid_intent';
        $intentColumns = self::columnMap($db, $intent);
        foreach (self::intentColumns() as $name => $definition) {
            if (!isset($intentColumns[$name])) {
                $db->exec("ALTER TABLE `{$intent}` ADD COLUMN `{$name}` {$definition}");
                $changes[] = 'column:' . $intent . '.' . $name;
            }
        }
        return $changes;
    }

    /**
     * 读取首次迁移锁定的历史账单水位；未完成审计时返回 null。
     */
    public static function recordedHistoryMaxId($db, $prefix = '')
    {
        self::assertPrefix($prefix);
        $table = $prefix . 'getapi_postpaid_migration_state';
        if (!self::tableExists($db, $table)) {
            return null;
        }
        $row = $db->query("SELECT history_max_id FROM `{$table}` WHERE id = 1")
            ->fetch(\PDO::FETCH_ASSOC);
        return $row ? (int) $row['history_max_id'] : null;
    }

    /**
     * 持久化历史审计水位；重复执行不得推进边界或吞掉新 v2 行。
     */
    public static function recordHistoryAuditBoundary($db, $historyMaxId, $prefix = '')
    {
        self::assertPrefix($prefix);
        $table = $prefix . 'getapi_postpaid_migration_state';
        $db->exec("INSERT INTO `{$table}` (id, history_max_id) VALUES (1, "
            . (int) $historyMaxId . ") ON DUPLICATE KEY UPDATE id = id");
    }

    /**
     * 只读预检：不执行任何 DDL/DML。
     */
    public static function precheck($db, $prefix = '')
    {
        self::assertPrefix($prefix);
        $missingTables = [];
        foreach (array_keys(self::tableDdl($prefix)) as $name) {
            $table = $prefix . $name;
            if (!self::tableExists($db, $table)) {
                $missingTables[] = $table;
            }
        }

        $bill = $prefix . 'getapi_postpaid_bill';
        $columns = self::columnMap($db, $bill);
        $indexes = self::indexNames($db, $bill);
        $missingColumns = array_values(array_diff(array_keys(self::billColumns()), array_keys($columns)));
        $missingIndexes = array_values(array_diff(array_keys(self::billIndexes()), $indexes));
        $retry = $prefix . 'getapi_postpaid_retry';
        $retryColumns = in_array($retry, $missingTables, true)
            ? []
            : self::columnMap($db, $retry);
        $missingRetryColumns = isset($retryColumns['payload_json']) ? [] : ['payload_json'];
        $intent = $prefix . 'getapi_postpaid_intent';
        $intentColumns = in_array($intent, $missingTables, true)
            ? []
            : self::columnMap($db, $intent);
        $missingIntentColumns = array_values(array_diff(array_keys(self::intentColumns()), array_keys($intentColumns)));
        $historicalRows = (int) self::scalar($db, "SELECT COUNT(*) AS cnt FROM `{$bill}`");
        $protocolDefault = isset($columns['protocol_version'])
            ? ($columns['protocol_version']['Default'] ?? null)
            : null;
        $historyMaxId = self::recordedHistoryMaxId($db, $prefix);

        return [
            'historical_bill_rows' => $historicalRows,
            // 现有账单表只新增非唯一索引；唯一键冲突恒为 0，保留显式判据供迁移门禁消费。
            'unique_key_conflicts' => 0,
            'missing_tables' => $missingTables,
            'missing_bill_columns' => $missingColumns,
            'missing_bill_indexes' => $missingIndexes,
            'missing_retry_columns' => $missingRetryColumns,
            'missing_intent_columns' => $missingIntentColumns,
            'protocol_version_default' => $protocolDefault,
            'history_protocol_max_id' => $historyMaxId,
            'requires_history_protocol_check' => $historyMaxId === null,
            'ready' => !$missingTables && !$missingColumns && !$missingIndexes && !$missingRetryColumns
                && !$missingIntentColumns && (string) $protocolDefault === '2',
        ];
    }

    private static function assertPrefix($prefix)
    {
        if (!is_string($prefix) || !preg_match('/^[A-Za-z0-9_]*$/', $prefix)) {
            throw new \InvalidArgumentException('invalid table prefix');
        }
    }

    private static function tableExists($db, $table)
    {
        foreach (self::rows($db, 'SHOW TABLES') as $row) {
            if ((string) reset($row) === $table) {
                return true;
            }
        }
        return false;
    }

    private static function columnMap($db, $table)
    {
        $map = [];
        foreach (self::rows($db, "SHOW COLUMNS FROM `{$table}`") as $row) {
            $map[$row['Field']] = $row;
        }
        return $map;
    }

    private static function indexNames($db, $table)
    {
        $names = [];
        foreach (self::rows($db, "SHOW INDEX FROM `{$table}`") as $row) {
            $names[] = $row['Key_name'];
        }
        return array_values(array_unique($names));
    }

    private static function rows($db, $sql)
    {
        $statement = $db->query($sql);
        return $statement->fetchAll(\PDO::FETCH_ASSOC);
    }

    private static function scalar($db, $sql)
    {
        $statement = $db->query($sql);
        $row = $statement->fetch(\PDO::FETCH_ASSOC);
        return $row ? reset($row) : false;
    }
}
