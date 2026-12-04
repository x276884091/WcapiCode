<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | Skill 下载/复制上报/文件预览轻量频率限制（IP + mark 缓存计数）
// | 阈值本次硬编码，未来移入「Skill 配置」页
// +----------------------------------------------------------------------
namespace app\skill\service;

use think\facade\Cache;

class RateLimit
{
    // 计数窗口（秒）
    const WINDOW = 60;

    // 各动作窗口内上限（下载、复制与文件预览共用同一套机制，独立计数；
    // file=60 因点选多个文件属正常浏览，与 PythonCode 侧 skill_file 同口径）
    public static $limits = [
        'download' => 10,
        'copy'     => 30,
        'file'     => 60,
    ];

    /**
     * 检查并累加一次计数；超限返回 false
     * @param string $action download|copy|file
     * @param string $mark   Skill 标识
     * @return bool
     */
    public static function check($action, $mark)
    {
        $limit = isset(self::$limits[$action]) ? self::$limits[$action] : 10;
        $ip    = request()->ip();
        $key   = 'skill:rl:' . $action . ':' . md5($ip . '|' . $mark);
        $count = (int) Cache::get($key, 0);
        if ($count >= $limit) {
            return false;
        }
        Cache::set($key, $count + 1, self::WINDOW);
        return true;
    }
}