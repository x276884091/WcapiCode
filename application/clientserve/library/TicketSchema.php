<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------
// | 客户服务工单表结构幂等器（clientserve_custom / clientserve_feedback / clientserve_cooperation）
// | 本地无数据库，线上结构变更靠本类幂等重放，与 install/clientserve.sql 保持同源：
// |   \app\clientserve\library\TicketSchema::ensure('yzn_');
// +----------------------------------------------------------------------
namespace app\clientserve\library;

use think\Db;

class TicketSchema
{
    /**
     * 各表需要补齐的列（列名 => ADD COLUMN 定义）
     * @return array
     */
    public static function columns()
    {
        return [
            // 接口定制：PDF 需求文档（选填，相对 public）
            'clientserve_custom'        => [
                'document' => "varchar(255) NOT NULL DEFAULT '' COMMENT '需求文档(选填，PDF 相对 public 路径)'",
            ],
            // 问题反馈：截图路径 JSON 数组（最多 6 张，相对 public）
            'clientserve_feedback'      => [
                'screenshots' => "text COMMENT '问题截图（JSON 数组，相对 public 路径，最多 6 张）'",
            ],
            // 商务合作：PDF 合作文档（选填，相对 public）
            'clientserve_cooperation'   => [
                'document' => "varchar(255) NOT NULL DEFAULT '' COMMENT '合作文档(选填，PDF 相对 public 路径)'",
            ],
        ];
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
        $changes = [];
        foreach (self::columns() as $suffix => $columns) {
            $table    = $prefix . $suffix;
            $existing = self::columnMap($table);
            foreach ($columns as $name => $definition) {
                if (isset($existing[$name])) {
                    continue;
                }
                Db::execute("ALTER TABLE `{$table}` ADD COLUMN `{$name}` {$definition}");
                $changes[] = 'column:' . $table . '.' . $name;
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
