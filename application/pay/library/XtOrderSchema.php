<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------
// | 系统订单表（yzn_xt_order）结构幂等器
// | 本地无数据库，线上结构变更靠本类幂等重放：
// |   \app\pay\library\XtOrderSchema::ensure('yzn_');
// +----------------------------------------------------------------------
namespace app\pay\library;

use think\Db;

class XtOrderSchema
{
    /**
     * invoice 字段定义：发票申请状态（0=未开发票，1=已开发票）
     * @return string
     */
    public static function invoiceColumnDefinition()
    {
        return "tinyint(1) NOT NULL DEFAULT '0' COMMENT '发票申请状态：0=未开发票，1=已开发票'";
    }

    /**
     * 已废弃字段：历史遗留、全仓零引用且线上无数据
     * @return array
     */
    public static function deprecatedColumns()
    {
        return ['orderno', 'notify_url'];
    }

    /**
     * 执行结构变更；可重复运行，返回本次变更项
     * @param  string $prefix 表前缀
     * @return array
     */
    public static function ensure($prefix = '')
    {
        if (!is_string($prefix) || !preg_match('/^[A-Za-z0-9_]*$/', $prefix)) {
            throw new \InvalidArgumentException('invalid table prefix');
        }
        $table   = $prefix . 'xt_order';
        $columns = self::columnMap($table);
        $changes = [];

        if (!isset($columns['invoice'])) {
            Db::execute("ALTER TABLE `{$table}` ADD COLUMN `invoice` " . self::invoiceColumnDefinition());
            $changes[] = 'column:' . $table . '.invoice';
        }

        foreach (self::deprecatedColumns() as $name) {
            if (isset($columns[$name])) {
                Db::execute("ALTER TABLE `{$table}` DROP COLUMN `{$name}`");
                $changes[] = 'drop:' . $table . '.' . $name;
            }
        }

        return $changes;
    }

    private static function columnMap($table)
    {
        $map = [];
        foreach (Db::query("SHOW COLUMNS FROM `{$table}`") as $row) {
            $map[$row['Field']] = $row;
        }
        return $map;
    }
}
