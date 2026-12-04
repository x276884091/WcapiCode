<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | Skill 技能包文件服务
// | 包目录 application/skill/script/{mark}/{版本号}/（非 Web 根，禁止 URL 直达）
// | 每个版本一个子目录（内含 SKILL.md / scripts/ 等），由维护人人工上传；
// | 最新版本即当前包（预览/默认下载均取最新）；超过 6 个版本自动淘汰最旧。
// | 代码只负责：新增时建空目录、删除时清目录、前台读文件预览与打包。
// | mark 改名不联动目录（人工维护）。
// +----------------------------------------------------------------------
namespace app\skill\service;

use util\File;

class Package
{
    /**
     * 包根目录（所有 {mark} 子目录的父级）
     */
    public static function baseDir()
    {
        return APP_PATH . 'skill' . DS . 'script' . DS;
    }

    /**
     * 某个 Skill 的包目录（末尾不带 DS）
     */
    public static function dir($mark)
    {
        return self::baseDir() . $mark;
    }

    /**
     * 创建空包目录（新增记录成功后调用；已存在则跳过）
     * @return bool
     */
    public static function ensureDir($mark)
    {
        $dir = self::dir($mark);
        if (is_dir($dir)) {
            return true;
        }
        return mkdir($dir, 0755, true);
    }

    /**
     * 递归删除包目录（删除 Skill 记录时调用；不存在视为成功）
     * @return bool
     */
    public static function removeDir($mark)
    {
        $dir = self::dir($mark);
        if (!is_dir($dir)) {
            return true;
        }
        return File::del_dir($dir);
    }

    /**
     * 版本目录名白名单（防路径穿越；版本号如 1.0.0 / v2 / 20261118）
     */
    public static function isValidVersion($version)
    {
        return is_string($version) && $version !== '' && preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $version) === 1;
    }

    /**
     * 某个版本的包目录（末尾不带 DS）
     */
    public static function versionDir($mark, $version)
    {
        return self::dir($mark) . DS . $version;
    }

    /**
     * 列出全部版本（新→旧）：扫描 {mark}/ 下含 SKILL.md 的一级子目录
     * 排序：版本号 version_compare 降序，同版本号按目录 mtime 降序
     * @param bool $prune true 时超过 6 个自动删除最旧版本目录
     * @return array [['version'=>名,'mtime'=>时间戳,'size'=>总字节,'current'=>bool], ...]
     */
    public static function listVersions($mark, $prune = false)
    {
        $dir = self::dir($mark);
        if (!is_dir($dir)) {
            return [];
        }
        $vers = [];
        foreach (scandir($dir) as $name) {
            if ($name === '.' || $name === '..' || !self::isValidVersion($name)) {
                continue;
            }
            $sub = $dir . DS . $name;
            if (!is_dir($sub) || !is_file($sub . DS . 'SKILL.md')) {
                continue;
            }
            $size = 0;
            foreach (self::listFiles($mark, $name) as $f) {
                $size += $f['size'];
            }
            $vers[] = ['version' => $name, 'mtime' => filemtime($sub), 'size' => $size];
        }
        usort($vers, function ($a, $b) {
            $cmp = version_compare($b['version'], $a['version']);
            if ($cmp !== 0) {
                return $cmp;
            }
            return $b['mtime'] - $a['mtime'];
        });
        // 超过 6 个：淘汰最旧（目录递归删除）
        if ($prune && count($vers) > 6) {
            foreach (array_slice($vers, 6) as $old) {
                File::del_dir(self::versionDir($mark, $old['version']));
            }
            $vers = array_slice($vers, 0, 6);
        }
        foreach ($vers as $i => &$v) {
            $v['current'] = ($i === 0);
        }
        unset($v);
        return $vers;
    }

    /**
     * 当前版本号（最新）；无版本返回 ''
     */
    public static function currentVersion($mark)
    {
        $vers = self::listVersions($mark);
        return $vers ? $vers[0]['version'] : '';
    }

    /**
     * 读包内文件内容（默认当前版本；相对路径如 SKILL.md / scripts/main.py）
     * 不存在或不可读返回 ''
     * @return string
     */
    public static function readFile($mark, $relative, $version = '')
    {
        if ($version === '') {
            $version = self::currentVersion($mark);
        }
        if ($version === '' || !self::isValidVersion($version)) {
            return '';
        }
        $file = self::versionDir($mark, $version) . DS . str_replace('/', DS, $relative);
        if (!is_file($file) || !is_readable($file)) {
            return '';
        }
        $content = file_get_contents($file);
        return $content === false ? '' : $content;
    }

    /**
     * 递归列出某版本包内全部文件（相对路径/大小/mtime；默认当前版本）
     * @return array
     */
    public static function listFiles($mark, $version = '')
    {
        if ($version === '') {
            $version = self::currentVersion($mark);
        }
        if ($version === '' || !self::isValidVersion($version)) {
            return [];
        }
        $dir = self::versionDir($mark, $version);
        if (!is_dir($dir)) {
            return [];
        }
        $files    = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isFile()) {
                $rel = str_replace(DS, '/', substr($item->getPathname(), strlen($dir) + 1));
                $files[] = [
                    'rel'   => $rel,
                    'size'  => $item->getSize(),
                    'mtime' => $item->getMTime(),
                ];
            }
        }
        return $files;
    }
}