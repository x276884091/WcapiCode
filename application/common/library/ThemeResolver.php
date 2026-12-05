<?php
// +----------------------------------------------------------------------
// | 网程CMS [ 网程科技（http://www.phpwc.cn） ]
// +----------------------------------------------------------------------
// | Copyright (c) 2018 http://phpwc.cn All rights reserved.
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

namespace app\common\library;

/**
 * 前台主题与模板路径解析。
 *
 * 前台只保留 Tabler 一套主题：不再读取配置里的 theme，也不提供主题切换。
 * 其它主题名一律视为非法（保留 validate 以便参数误传时立即暴露），模板缺失时直接报错。
 */
class ThemeResolver
{
    const THEME = 'tabler';

    const VERSION = '20261204.35';

    public static function themes()
    {
        return [self::THEME];
    }

    public static function current()
    {
        return self::THEME;
    }

    public static function validate($theme)
    {
        if (!in_array($theme, self::themes(), true)) {
            throw new \InvalidArgumentException('不支持的前台主题：' . $theme);
        }
        return true;
    }

    /**
     * 返回当前主题下指定模块的视图根目录。
     * CMS 保留独立 WAP 信息架构，其余模块统一响应式 PC 模板。
     */
    public static function viewPath($module, $device = 'pc', $theme = null)
    {
        $theme = $theme === null ? self::current() : $theme;
        self::validate($theme);
        $module = strtolower(trim((string) $module));
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $module)) {
            throw new \InvalidArgumentException('无效的模板模块名');
        }
        $device = $device === 'wap' ? 'wap' : 'pc';
        return TEMPLATE_PATH . $theme . DIRECTORY_SEPARATOR . $device . DIRECTORY_SEPARATOR . $module . DIRECTORY_SEPARATOR;
    }

    /**
     * 解析 {template} 标签使用的主题内相对路径。
     */
    public static function templatePath($file, $theme = null)
    {
        $theme = $theme === null ? self::current() : $theme;
        self::validate($theme);
        $file = str_replace('\\', '/', trim((string) $file));
        $file = ltrim($file, '/');
        if ($file === '' || strpos($file, '..') !== false || strpos($file, "\0") !== false) {
            throw new \InvalidArgumentException('无效的模板路径');
        }
        $suffix = config('template.view_suffix');
        if (substr($file, -strlen($suffix)) !== $suffix) {
            $file .= $suffix;
        }
        return TEMPLATE_PATH . $theme . '/' . $file;
    }

    public static function assetUrl($file)
    {
        $file = str_replace('\\', '/', ltrim((string) $file, '/'));
        if ($file === '' || strpos($file, '..') !== false || strpos($file, "\0") !== false) {
            throw new \InvalidArgumentException('无效的主题资源路径');
        }
        return '/static/themes/tabler/' . $file . '?v=' . self::VERSION;
    }
}
