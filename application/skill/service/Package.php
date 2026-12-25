<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | Skill 技能包文件服务
// | 包目录 application/skill/script/{mark}/（扁平单版本，非 Web 根，禁止 URL 直达）
// | SKILL.md / manifest.json / scripts/ 直接位于 {mark}/ 根目录；
// | 版本号真值在 skill_list.version，包内 manifest.json 的 version 与之保持一致
// | （由发布/同步工具写入）。
// | 代码只负责：新增时建空目录、删除时清目录、前台读文件预览与打包、同步原子替换。
// | mark 改名不联动目录（人工维护）。
// +----------------------------------------------------------------------
namespace app\skill\service;

use util\File;

class Package
{
    /** mark 白名单（仅小写字母/数字/连字符且字母开头，兼防路径穿越） */
    const MARK_RE = '/^[a-z][a-z0-9-]*$/';

    /** 版本号白名单（防路径穿越；版本号如 1.0.0 / v2 / 20261118） */
    const VERSION_RE = '/^[A-Za-z0-9][A-Za-z0-9._-]*$/';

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
     * mark 白名单校验（长度 ≤64、小写字母开头、仅小写字母/数字/连字符）
     */
    public static function isValidMark($mark)
    {
        return is_string($mark) && $mark !== '' && strlen($mark) <= 64 && preg_match(self::MARK_RE, $mark) === 1;
    }

    /**
     * 版本号白名单校验（非空、字母/数字开头、仅字母数字与 . _ -）
     */
    public static function isValidVersion($version)
    {
        return is_string($version) && $version !== '' && preg_match(self::VERSION_RE, $version) === 1;
    }

    /**
     * 包是否就绪（SKILL.md 位于 {mark}/ 根目录）
     */
    public static function hasPackage($mark)
    {
        if (!self::isValidMark($mark)) {
            return false;
        }
        return is_file(self::dir($mark) . DS . 'SKILL.md');
    }

    /**
     * 包内 manifest.json 的 version（读取失败/缺失返回 ''）
     */
    public static function manifestVersion($mark)
    {
        $raw = self::readFile($mark, 'manifest.json');
        if ($raw === '') {
            return '';
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || !isset($data['version']) || !is_string($data['version'])) {
            return '';
        }
        return trim($data['version']);
    }

    /**
     * 解析包内相对路径为绝对路径（拒绝空/绝对路径/盘符/.. /./空段/NUL/隐藏段；
     * realpath 必须落在 {mark} 包目录之下且为文件，否则返回 null）
     * @return string|null
     */
    public static function safeFile($mark, $relative)
    {
        if (!self::isValidMark($mark)) {
            return null;
        }
        $rel = str_replace('\\', '/', trim((string) $relative));
        if ($rel === '' || $rel[0] === '/' || preg_match('/^[A-Za-z]:/', $rel) || strpos($rel, "\0") !== false) {
            return null;
        }
        foreach (explode('/', $rel) as $seg) {
            if ($seg === '' || $seg === '.' || $seg === '..' || $seg[0] === '.') {
                return null;
            }
        }
        $dir  = realpath(self::dir($mark));
        $file = realpath(self::dir($mark) . DS . str_replace('/', DS, $rel));
        if ($dir === false || $file === false || !is_file($file)) {
            return null;
        }
        if (strpos($file, $dir . DS) !== 0) {
            return null;
        }
        return $file;
    }

    /**
     * 读包内文件内容（相对路径如 SKILL.md / scripts/main.py）
     * 不存在、路径非法或不可读返回 ''
     * @return string
     */
    public static function readFile($mark, $relative)
    {
        $file = self::safeFile($mark, $relative);
        if ($file === null || !is_readable($file)) {
            return '';
        }
        $content = file_get_contents($file);
        return $content === false ? '' : $content;
    }

    /**
     * 递归列出包内全部文件（相对路径/大小/mtime）
     * @return array
     */
    public static function listFiles($mark)
    {
        if (!self::isValidMark($mark)) {
            return [];
        }
        $dir = self::dir($mark);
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
