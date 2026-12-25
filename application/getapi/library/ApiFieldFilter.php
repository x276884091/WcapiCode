<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | api_field 字段文档过滤（/tool/apiquery 与 /authtool/apiquery 共用）
// |
// | 与上游 app/tool/router.py::_filter_hidden 同构：
// |  - 递归剔除 hidden 字段（含 children），输出不带 hidden 键；
// |  - required 递归归一为整数三态（0 选填 / 1 必填 / 2 条件必填）：
// |    true/"true"/"1"→1、false/"false"/0、"2"→2、其余/无法识别→0；
// |  - $fillRequired=true（api_params）时缺失补 0；api_returns 不强制补齐；
// |  - array_values 重建索引，保证 json_encode 输出数组而非对象。
// | 2026-12-22 从 Tool.php 提取供 Tool/Authtool 共用，不得再复制第二份。
// +----------------------------------------------------------------------
namespace app\getapi\library;

class ApiFieldFilter
{
    /**
     * required 归一为整数三态（0/1/2）。映射与上游 _norm_required 逐字一致：
     * true/"true"/"1"→1；false/"false"→0；"2"→2；其余/无法识别→0。
     * 2=条件必填被运行时真实消费，不得压成 0/1 两态。
     */
    public static function normRequired($value)
    {
        if ($value === true) {
            return 1;
        }
        if ($value === false) {
            return 0;
        }
        if (is_int($value) && in_array($value, [0, 1, 2], true)) {
            return $value;
        }
        if (is_string($value)) {
            if ($value === 'true' || $value === '1') {
                return 1;
            }
            if ($value === '2') {
                return 2;
            }
            if ($value === 'false') {
                return 0;
            }
        }
        return 0;
    }

    /**
     * 递归剔除 hidden 字段（含 children），去掉输出中的 hidden 键；
     * required 一律归一为整数三态；$fillRequired=true（api_params）时缺失补 0；
     * array_values 重建索引，保证 json_encode 输出数组而非对象
     */
    public static function filterHidden($fields, $fillRequired = false)
    {
        if (!is_array($fields)) {
            return [];
        }
        $out = [];
        foreach ($fields as $f) {
            if (!is_array($f) || !empty($f['hidden'])) {
                continue;
            }
            unset($f['hidden']);
            if (array_key_exists('required', $f)) {
                $f['required'] = self::normRequired($f['required']);
            } elseif ($fillRequired) {
                $f['required'] = 0;
            }
            if (isset($f['children']) && is_array($f['children'])) {
                $f['children'] = self::filterHidden($f['children'], $fillRequired);
            }
            $out[] = $f;
        }
        return $out;
    }
}
