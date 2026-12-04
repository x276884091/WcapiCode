<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 前台模板安装与卸载（单一 Tabler 主题）
// +----------------------------------------------------------------------

namespace sys;

use app\common\library\ThemeResolver;
use util\File;

class ThemeTemplateService
{
    /**
     * 将安装包中的 Tabler 模板镜像复制到前台模板根目录。
     * 安装包只认 install/tabler 镜像；旧包的 install/template（layui 版）不再复制，
     * 避免把旧主题模板塞进 Tabler 目录导致页面错版。
     *
     * @param string $installDir   安装目录
     * @param string $templateRoot 前台模板根目录
     * @return boolean
     * @throws \InvalidArgumentException
     * @throws \RuntimeException
     */
    public static function install($installDir, $templateRoot)
    {
        $installDir   = self::rootPath($installDir, '安装目录');
        $templateRoot = self::rootPath($templateRoot, '模板根目录');
        $source       = $installDir . ThemeResolver::THEME . DS;
        if (!is_dir($source)) {
            return true;
        }
        if (!File::copy_dir($source, $templateRoot . ThemeResolver::THEME . DS)) {
            throw new \RuntimeException('主题模板复制失败：' . ThemeResolver::THEME);
        }

        return true;
    }

    /**
     * 清理 Tabler 主题下属于模块或插件的模板目录。
     * 路径统一使用相对形式，验证完成后再执行任何删除。
     *
     * @param string $templateRoot 前台模板根目录
     * @param array  $paths       主题内的相对目录
     * @return boolean
     * @throws \InvalidArgumentException
     * @throws \RuntimeException
     */
    public static function uninstall($templateRoot, array $paths)
    {
        $templateRoot  = self::rootPath($templateRoot, '模板根目录');
        $relativePaths = [];

        foreach ($paths as $path) {
            $relativePaths[] = self::relativePath($path);
        }

        foreach ($relativePaths as $relativePath) {
            $target = $templateRoot . ThemeResolver::THEME . DS . $relativePath;
            if (is_link($target)) {
                if (!unlink($target)) {
                    throw new \RuntimeException('主题模板链接删除失败：' . $target);
                }
                continue;
            }
            if (is_dir($target) && !File::del_dir($target)) {
                throw new \RuntimeException('主题模板删除失败：' . $target);
            }
        }

        return true;
    }

    /**
     * 归一化根目录，拒绝空路径与 NUL 字符。
     */
    private static function rootPath($path, $label)
    {
        if (!is_string($path) || strpos($path, "\0") !== false) {
            throw new \InvalidArgumentException('无效的' . $label);
        }
        $path = rtrim($path, '/\\');
        if ($path === '') {
            throw new \InvalidArgumentException('无效的' . $label);
        }
        return $path . DS;
    }

    /**
     * 将主题内路径归一化为安全的相对目录。
     */
    private static function relativePath($path)
    {
        if (!is_string($path) || $path === '' || strpos($path, "\0") !== false) {
            throw new \InvalidArgumentException('无效的模板相对路径');
        }
        $path = str_replace('\\', '/', $path);
        if ($path[0] === '/' || preg_match('/^[a-z]:/i', $path)) {
            throw new \InvalidArgumentException('模板相对路径不能使用绝对路径');
        }

        $segments = explode('/', $path);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new \InvalidArgumentException('模板相对路径不能包含空段、当前目录或上级目录');
            }
        }

        return implode(DS, $segments);
    }
}
