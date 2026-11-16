<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 后台登录失败计数与 IP 锁定（Cache 实现，按 IP 单维度）
// |  - 3 次失败：封禁 5 分钟
// |  - 5 次失败：封禁 48 小时
// |  - 登录成功立即清除该 IP 的失败计数与锁定状态
// +----------------------------------------------------------------------
namespace app\admin\library;

use think\facade\Cache;

class LoginLockHelper
{
    // 失败计数 key 前缀（按 IP 单维度）
    const FAIL_KEY_PREFIX = 'admin_login_fail_';
    // 锁定 key 前缀
    const LOCK_KEY_PREFIX = 'admin_login_lock_';
    // 失败计数过期时间（1 小时内不再失败则清零）
    const FAIL_TTL = 3600;
    // 一级封禁阈值与时长（3 次失败 → 5 分钟）
    const LEVEL1_THRESHOLD = 3;
    const LEVEL1_DURATION  = 300; // 5 分钟
    // 二级封禁阈值与时长（5 次失败 → 48 小时）
    const LEVEL2_THRESHOLD = 5;
    const LEVEL2_DURATION  = 172800; // 48 小时

    /**
     * 当前 IP 是否已被锁定
     * @param string $ip
     * @return array ['locked'=>bool, 'until'=>int, 'level'=>int, 'remain'=>int]
     */
    public static function isLocked($ip)
    {
        $info = Cache::get(self::LOCK_KEY_PREFIX . $ip);
        if (!$info || empty($info['until'])) {
            return ['locked' => false, 'until' => 0, 'level' => 0, 'remain' => 0];
        }
        $remain = (int) $info['until'] - time();
        if ($remain <= 0) {
            // 已过期，清理
            Cache::rm(self::LOCK_KEY_PREFIX . $ip);
            return ['locked' => false, 'until' => 0, 'level' => 0, 'remain' => 0];
        }
        return [
            'locked' => true,
            'until'  => (int) $info['until'],
            'level'  => (int) $info['level'],
            'remain' => $remain,
        ];
    }

    /**
     * 累加失败次数，返回当前失败次数；达到阈值自动封禁
     * @param string $ip
     * @return array ['count'=>int, 'locked'=>bool, 'level'=>int, 'remain'=>int]
     */
    public static function addFailure($ip)
    {
        $key   = self::FAIL_KEY_PREFIX . $ip;
        $count = (int) Cache::get($key, 0);
        $count++;
        Cache::set($key, $count, self::FAIL_TTL);

        // 优先判断高阶阈值
        if ($count >= self::LEVEL2_THRESHOLD) {
            self::lock($ip, 2, self::LEVEL2_DURATION);
            return ['count' => $count, 'locked' => true, 'level' => 2, 'remain' => self::LEVEL2_DURATION];
        }
        if ($count >= self::LEVEL1_THRESHOLD) {
            self::lock($ip, 1, self::LEVEL1_DURATION);
            return ['count' => $count, 'locked' => true, 'level' => 1, 'remain' => self::LEVEL1_DURATION];
        }
        return ['count' => $count, 'locked' => false, 'level' => 0, 'remain' => 0];
    }

    /**
     * 清零失败计数与解除 IP 锁定（成功登录后调用）
     * 需求：登录成功后立即清除该 IP 的失败计数和锁定状态
     * @param string $ip
     * @return void
     */
    public static function resetFailure($ip)
    {
        Cache::rm(self::FAIL_KEY_PREFIX . $ip);
        Cache::rm(self::LOCK_KEY_PREFIX . $ip);
    }



    /**
     * 主动封禁 IP
     * @param string $ip
     * @param int $level 1=5分钟 2=48小时
     * @param int $duration 秒
     * @return void
     */
    public static function lock($ip, $level, $duration)
    {
        Cache::set(self::LOCK_KEY_PREFIX . $ip, [
            'until' => time() + $duration,
            'level' => $level,
        ], $duration);
    }

    /**
     * 友好显示剩余时间
     * @param int $seconds
     * @return string
     */
    public static function formatRemain($seconds)
    {
        if ($seconds <= 0) {
            return '0 秒';
        }
        if ($seconds < 60) {
            return $seconds . ' 秒';
        }
        if ($seconds < 3600) {
            return floor($seconds / 60) . ' 分钟';
        }
        if ($seconds < 86400) {
            return floor($seconds / 3600) . ' 小时' . floor(($seconds % 3600) / 60) . ' 分钟';
        }
        return floor($seconds / 86400) . ' 天' . floor(($seconds % 86400) / 3600) . ' 小时';
    }
}
