<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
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

    /**
     * create_time 在表里是 int(10) unsigned，但 autoWriteTimestamp 会按
     * config('database.datetime_format') 把读出的时间戳格式化成 'Y-m-d H:i:s' 字符串：
     * Tabler 账单页按 Unix 秒做 Number(create_time) * 1000，字符串转出来是 NaN，
     * 调用时间整列渲染空白；详情页 date('Y-m-d H:i:s', $log['create_time']) 又会把
     * '2026-12-03 16:13:34' 截成前导数字 2026，显示成 1970-01-01 08:33:46。
     * 显式声明为整数，读出即库里那个秒级时间戳，两个页面按 int 处理才一致。
     */
    protected $type = [
        'create_time' => 'integer',
    ];

    public function product()
    {
        return $this->belongsTo('GetapiProduct', 'product_id', 'id');
    }

    /**
     * 清理过期调用日志（按 call_log_days 设置）
     * 使用默认缓存存储的日锁避免重复执行（文件/Redis 驱动均可，无需强依赖 Redis）
     */
    public static function cleanOldLogs()
    {
        try {
            $lockKey = 'getapi:log_cleaned:' . date('Ymd');
            if (cache($lockKey)) {
                return; // 今天已清理过
            }

            $days = (int) GetapiSetting::get('call_log_days', 90);
            if ($days <= 0) {
                // 0 = 永久保留，不清理
                cache($lockKey, '1', 3600);
                return;
            }

            $cutoff = time() - $days * 86400;
            // 失败调用也可能已产生真实上游成本；只要尚未结算，流水与 intent 都禁止删除。
            $query = self::where('create_time', '<', $cutoff);
            $deleted = \app\getapi\service\PostpaidRetention::protectCallLogQuery($query)->delete();

            cache($lockKey, '1', 86400);

            if ($deleted > 0) {
                \think\facade\Log::info("getapi log cleanup: deleted {$deleted} records older than {$days} days");
            }
        } catch (\Exception $e) {
            // 清理失败不影响主流程
            \think\facade\Log::error('getapi log cleanup error: ' . $e->getMessage());
        }
    }
}
