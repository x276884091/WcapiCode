<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | API调用日志模型
// +----------------------------------------------------------------------
namespace app\getapi\model;

use think\Model;

class GetapiLog extends Model
{
    protected $autoWriteTimestamp = true;
    protected $updateTime = false;

    public function product()
    {
        return $this->belongsTo('GetapiProduct', 'product_id', 'id');
    }

    /**
     * 清理过期调用日志（按 call_log_days 设置）
     * 使用 Redis 日锁避免重复执行
     */
    public static function cleanOldLogs()
    {
        try {
            $redis = \think\facade\Cache::store('redis')->handler();
            $lockKey = 'getapi:log_cleaned:' . date('Ymd');
            if ($redis->get($lockKey)) {
                return; // 今天已清理过
            }

            $days = (int) GetapiSetting::get('call_log_days', 90);
            if ($days <= 0) {
                // 0 = 永久保留，不清理
                $redis->setex($lockKey, 3600, '1');
                return;
            }

            $cutoff = time() - $days * 86400;
            // 排除「按上游成本计费（per_upstream_cost）且成功但尚未结算」的流水：
            // 这类记录调用时不扣费，要等 PythonCode 回传账单通知（acceptnotice/cost）才结算，
            // 删了就等于永久漏账。同 Calllog::truncate 的保护规则。
            // 例外：调用失败（code<>0）的行本就零成本、PythonCode 不会回传通知，point_status
            // 永远停在 0，若继续无条件保护会无限累积，故一并清理。
            $deleted = self::where('create_time', '<', $cutoff)
                ->where(function ($q) {
                    $q->where('price_mode', '<>', 'per_upstream_cost')
                        ->whereOr('point_status', 1)
                        ->whereOr('code', '<>', 0);
                })
                ->delete();

            $redis->setex($lockKey, 86400, '1');

            if ($deleted > 0) {
                \think\facade\Log::info("getapi log cleanup: deleted {$deleted} records older than {$days} days");
            }
        } catch (\Exception $e) {
            // 清理失败不影响主流程
            \think\facade\Log::error('getapi log cleanup error: ' . $e->getMessage());
        }
    }
}
