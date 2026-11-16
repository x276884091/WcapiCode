<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 任务并发锁管理
// | 基于缓存锁防止同一任务并发执行，内置僵尸锁接管和僵尸日志清理
// |
// | 锁机制：
// |   - 缓存锁：20 分钟自动过期（兼容图片生成 + 重试的最坏情况）
// |   - 僵尸锁接管：锁存在超 600s 且无活跃日志时强制接管
// |     （Guzzle timeout=480s + 重试退避 2s + 缓冲 ≈ 600s）
// |   - 僵尸日志清理：status=0 超 10 分钟的记录（进程已被杀死但未更新状态）
// +----------------------------------------------------------------------
namespace app\aimodule\service;

use think\Db;

class TaskLock
{
    /** 缓存键前缀 */
    const LOCK_PREFIX = 'aimodule:task_lock:';

    /** 锁自动过期时间（秒）：20 分钟，兼容图片生成最坏情况 */
    const LOCK_TTL = 1200;

    /** 僵尸锁判定阈值（秒）：超过此时间且无活跃日志则强制接管 */
    const ZOMBIE_LOCK_THRESHOLD = 600;

    /** 僵尸日志判定阈值（秒）：status=0 超过此时间视为僵尸 */
    const ZOMBIE_LOG_THRESHOLD = 600;

    /**
     * 获取并发锁（内置僵尸锁接管逻辑）
     *
     * @param string $code 任务标识
     * @return bool 是否成功获取锁
     */
    public function acquire($code)
    {
        $lockKey = self::LOCK_PREFIX . $code;
        $lockTime = cache($lockKey);

        if ($lockTime) {
            $lockAge = time() - intval($lockTime);
            if ($lockAge > self::ZOMBIE_LOCK_THRESHOLD) {
                // 双重确认：检查最新 task_log 是否仍卡在执行中
                // （避免误接管正在处理图片的正常任务）
                $runningLog = Db::name('aimodule_task_log')
                    ->alias('l')
                    ->join('aimodule_task t', 't.id = l.task_id')
                    ->where('t.code', $code)
                    ->where('l.status', 0)
                    ->where('l.create_time', '>=', time() - self::ZOMBIE_LOCK_THRESHOLD)
                    ->find();

                if (!$runningLog) {
                    // 无 10 分钟内的执行中日志 → 确认为僵尸锁，强制接管
                    @file_put_contents(
                        ROOT_PATH . 'runtime/log/task_lock_takeover.log',
                        '[' . date('Y-m-d H:i:s') . "] 僵尸锁接管 code={$code} lockAge={$lockAge}s pid=" . getmypid() . PHP_EOL,
                        FILE_APPEND
                    );
                    cache($lockKey, null);
                } else {
                    return false;
                }
            } else {
                return false;
            }
        }

        cache($lockKey, time(), self::LOCK_TTL);
        return true;
    }

    /**
     * 释放锁
     *
     * @param string $code 任务标识
     */
    public function release($code)
    {
        cache(self::LOCK_PREFIX . $code, null);
    }

    /**
     * 清理僵尸日志：status=0 且超过阈值的记录（进程已被杀死但未更新状态）
     * 每次任务执行开头主动调用，避免仅 1% 概率导致僵尸长期遗留
     */
    public function cleanupZombieLogs()
    {
        $zombieThreshold = time() - self::ZOMBIE_LOG_THRESHOLD;
        $zombies = Db::name('aimodule_task_log')
            ->where('status', 0)
            ->where('create_time', '<', $zombieThreshold)
            ->select();

        foreach ($zombies as $z) {
            Db::name('aimodule_task_log')->where('id', $z['id'])->update([
                'status'      => 2,
                'error_msg'   => '僵尸日志自动清理（进程超时终止，未正常更新状态）',
                'finish_time' => time(),
            ]);
        }

        if ($zombies) {
            @file_put_contents(
                ROOT_PATH . 'runtime/log/task_cleanup.log',
                '[' . date('Y-m-d H:i:s') . '] 清理僵尸日志 ' . count($zombies) . ' 条' . PHP_EOL,
                FILE_APPEND
            );
        }
    }

    /**
     * 清理过期任务日志（概率触发，避免每次执行都扫描）
     *
     * @param int $retainDays 保留天数（0=不清理）
     */
    public function cleanupOldLogs($retainDays)
    {
        if ($retainDays <= 0) {
            return;
        }
        $cutoff = time() - $retainDays * 86400;
        $deleted = Db::name('aimodule_task_log')->where('create_time', '<', $cutoff)->delete();
        if ($deleted) {
            @file_put_contents(
                ROOT_PATH . 'runtime/log/task_cleanup.log',
                '[' . date('Y-m-d H:i:s') . '] 清理过期日志 ' . $deleted . ' 条（保留 ' . $retainDays . ' 天）' . PHP_EOL,
                FILE_APPEND
            );
        }
    }
}
