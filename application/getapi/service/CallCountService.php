<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 网关接口调用计数回写（Redis {cache前缀}gw:call_count:{id} → yzn_getapi_product.call_count）
// | 请求路径用 Cache::inc() 累加；本服务由每日计划任务与后台清缓存前置调用。
// | 取增量与删键用 Lua 原子完成，避免「读到 0 后、del 前被并发 INCR」导致计数丢失。
// +----------------------------------------------------------------------
namespace app\getapi\service;

use app\common\library\CacheConfig;
use think\Db;
use think\facade\Log;

class CallCountService
{
    /** 计数器键前缀（实际键 = cache effective prefix + 本前缀 + product_id） */
    const KEY_PREFIX = 'gw:call_count:';

    /** 原子取出增量并删键：返回本次取出的增量（无键/非正数返回 0） */
    const LUA_TAKE = "local v = redis.call('GET', KEYS[1]) "
        . "if not v then return 0 end "
        . "v = tonumber(v) or 0 "
        . "redis.call('DEL', KEYS[1]) "
        . "if v <= 0 then return 0 end "
        . "return v";

    /**
     * 回写全部计数器到数据库
     * @return array ['skipped' => bool, 'updated' => int, 'failed' => int]
     */
    public static function flush()
    {
        $result = ['skipped' => false, 'updated' => 0, 'failed' => 0];
        if (!CacheConfig::redisEnabled()) {
            $result['skipped'] = true;
            return $result;
        }

        $options = CacheConfig::effective();
        $cachePrefix = trim((string) $options['prefix']);
        if ('' === $cachePrefix) {
            // 理论上 flushSafetyError 已拦截；此处兜底，避免扫描到全库任意键
            Log::error('CallCountService 缓存前缀为空，已跳过计数回写');
            $result['failed']++;
            return $result;
        }
        $prefix = $cachePrefix . self::KEY_PREFIX;

        try {
            $r = new \Redis();
            if (!empty($options['persistent'])) {
                $r->pconnect($options['host'], (int) $options['port'], (int) $options['timeout'], 'call_count_' . (int) $options['select']);
            } else {
                $r->connect($options['host'], (int) $options['port'], (int) $options['timeout']);
            }
            if ('' != $options['password']) {
                $r->auth($options['password']);
            }
            if (0 != $options['select']) {
                $r->select((int) $options['select']);
            }
        } catch (\Throwable $e) {
            Log::error('CallCountService Redis 连接失败：' . $e->getMessage());
            $result['failed']++;
            return $result;
        }

        $iterator = null;
        try {
            do {
                $keys = $r->scan($iterator, $prefix . '*', 500);
                if (empty($keys)) {
                    continue;
                }
                foreach ($keys as $key) {
                    $suffix = (string) substr($key, strlen($prefix));
                    if ($suffix === '' || !ctype_digit($suffix) || (int) $suffix <= 0) {
                        Log::warning('CallCountService 跳过非法计数键：' . $key);
                        continue;
                    }
                    $pid   = (int) $suffix;
                    $delta = (int) $r->eval(self::LUA_TAKE, [$key], 1);
                    if ($delta <= 0) {
                        continue;
                    }
                    try {
                        $affected = Db::name('getapi_product')->where('id', $pid)->setInc('call_count', $delta);
                        if (false === $affected || 0 === (int) $affected) {
                            // 接口已不存在：不恢复孤儿计数键，避免无限累积；记录待人工核对
                            Log::warning('CallCountService 接口不存在，计数已丢弃：id=' . $pid . '，delta=' . $delta);
                            continue;
                        }
                        $result['updated']++;
                    } catch (\Throwable $e) {
                        $result['failed']++;
                        $restored = false;
                        try {
                            $restored = false !== $r->incrBy($key, $delta);
                        } catch (\Throwable $restoreError) {
                            $restored = false;
                        }
                        Log::error('CallCountService 回写计数失败：id=' . $pid . '，delta=' . $delta
                            . '，回补Redis=' . ($restored ? '成功' : '失败（需人工核对）')
                            . '，' . $e->getMessage());
                    }
                }
            } while ($iterator > 0);
        } catch (\Throwable $e) {
            Log::error('CallCountService 扫描计数键失败：' . $e->getMessage());
            $result['failed']++;
        }
        return $result;
    }
}
