<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 用户黑名单表 additive schema（可重放）
// +----------------------------------------------------------------------
namespace app\member\library;

class BlacklistSchema
{
    const TABLE = 'blacklist_sh';

    /**
     * 新增列定义（key=列名，value=完整列定义，含 COMMENT）
     * @return array
     */
    public static function columns()
    {
        return [
            'email' => "varchar(255) NOT NULL DEFAULT '' COMMENT '邮箱'",
            'ip'    => "varchar(255) NOT NULL DEFAULT '' COMMENT 'IP地址'",
        ];
    }

    /**
     * 执行黑名单表 additive schema；可重复运行，返回变更项
     * @param \PDO|object $db
     * @param string      $prefix
     * @return array
     */
    public static function ensure($db, $prefix = '')
    {
        self::assertPrefix($prefix);
        $table   = $prefix . self::TABLE;
        $columns = self::columnMap($db, $table);
        $changes = [];
        foreach (self::columns() as $name => $definition) {
            if (!isset($columns[$name])) {
                $db->exec("ALTER TABLE `{$table}` ADD COLUMN `{$name}` {$definition}");
                $changes[] = 'column:' . $table . '.' . $name;
            }
        }
        return $changes;
    }

    /**
     * 只读预检：不执行任何 DDL/DML
     * @param \PDO|object $db
     * @param string      $prefix
     * @return array
     */
    public static function precheck($db, $prefix = '')
    {
        self::assertPrefix($prefix);
        $table   = $prefix . self::TABLE;
        $columns = self::columnMap($db, $table);
        $missing = [];
        foreach (array_keys(self::columns()) as $name) {
            if (!isset($columns[$name])) {
                $missing[] = $name;
            }
        }
        return [
            'table'           => $table,
            'missing_columns' => $missing,
            'ready'           => empty($missing),
        ];
    }

    private static function assertPrefix($prefix)
    {
        if (!is_string($prefix) || !preg_match('/^[A-Za-z0-9_]*$/', $prefix)) {
            throw new \InvalidArgumentException('invalid table prefix');
        }
    }

    private static function columnMap($db, $table)
    {
        $map = [];
        $statement = $db->query("SHOW COLUMNS FROM `{$table}`");
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $map[$row['Field']] = $row;
        }
        return $map;
    }
}
