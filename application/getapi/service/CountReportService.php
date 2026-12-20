<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 接口统计报表服务（日/月两张报表 + 前台热门聚合）
// |
// | yzn_getapi_user_daycount_log   用户×接口×日，计划任务每日 01:00 重建昨日+前2日
// | yzn_getapi_user_monthcount_log 用户×接口×月，计划任务每月 1 日 05:00 聚合上月日报
// |
// | 取代旧 TotalCountService 的两张窗口物化表：报表按归属期分区重建，
// | 不再需要全表重算与累计继承；前台热门排序由 hotCounts() 聚合日报得出。
// +----------------------------------------------------------------------
namespace app\getapi\service;

use think\Db;
use app\getapi\library\CountReportSchema;

class CountReportService
{
    /**
     * 重建指定自然日的日报（事务内 DELETE 该日 + INSERT...SELECT 聚合日志）
     *
     * 口径：仅 uid>0；count_success=code=0，count_fail=code<>0，count_total=全部流水；
     * use_points 只取已结算（point_status=1）的 point_cost；
     * average_time 为成功且 latency_ms>0 的调用均值换算成秒；
     * jk_mark/jk_name 取产品表快照，接口已删除时回落日志 jk_mark（沿用旧口径）。
     *
     * @param string $date 归属日，格式 Y-m-d
     * @return int 写入行数
     */
    public static function buildDaily($date)
    {
        $dayStart = strtotime($date);
        if ($dayStart === false || date('Y-m-d', $dayStart) !== $date) {
            throw new \InvalidArgumentException('invalid date: ' . $date);
        }
        $dayEnd = $dayStart + 86400;
        $year   = (int) date('Y', $dayStart);
        $month  = (int) date('n', $dayStart);
        $day    = (int) date('j', $dayStart);
        $now    = time();

        $prefix    = config('database.prefix');
        $reportTb  = $prefix . 'getapi_user_daycount_log';
        $productTb = $prefix . 'getapi_product';
        $logTb     = $prefix . 'getapi_log';

        // 时间边界在 PHP 侧算成整数后 %d 内联，避免 PDO 同名占位符重复绑定问题
        $sql = sprintf(
            "INSERT INTO `%s`
                (`uid`,`jk_id`,`jk_mark`,`jk_name`,
                 `count_success`,`count_fail`,`count_total`,`use_points`,`average_time`,
                 `count_year`,`count_month`,`count_day`,`created_at`)
             SELECT l.`uid`, l.`product_id`,
                IFNULL(MAX(p.`jk_mark`), MAX(l.`jk_mark`)),
                IFNULL(MAX(p.`name`), MAX(l.`jk_mark`)),
                IFNULL(SUM(IF(l.`code` = 0, 1, 0)), 0),
                IFNULL(SUM(IF(l.`code` <> 0, 1, 0)), 0),
                COUNT(*),
                IFNULL(SUM(IF(l.`point_status` = 1, l.`point_cost`, 0)), 0),
                IFNULL(AVG(IF(l.`code` = 0 AND l.`latency_ms` > 0, l.`latency_ms`, NULL)), 0) / 1000,
                %d, %d, %d, %d
             FROM `%s` l
             LEFT JOIN `%s` p ON p.`id` = l.`product_id`
             WHERE l.`uid` > 0 AND l.`create_time` >= %d AND l.`create_time` < %d
             GROUP BY l.`uid`, l.`product_id`",
            $reportTb,
            $year, $month, $day, $now,
            $logTb,
            $productTb,
            $dayStart, $dayEnd
        );

        Db::startTrans();
        try {
            Db::execute("DELETE FROM `{$reportTb}` WHERE `count_year` = {$year} AND `count_month` = {$month} AND `count_day` = {$day}");
            $rows = (int) Db::execute($sql);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            \think\facade\Log::error('count report buildDaily error (' . $date . '): ' . $e->getMessage());
            throw $e;
        }
        return $rows;
    }

    /**
     * 重建指定月份的月报（聚合该月日报，事务内 DELETE + INSERT...SELECT）
     *
     * average_time 按日成功次数加权：SUM(average_time*count_success)/SUM(count_success)。
     * 日报均值只含 latency_ms>0 的调用，加权是近似口径（无法从日报还原逐条耗时）。
     *
     * @param int $year  归属年
     * @param int $month 归属月（1-12）
     * @return int 写入行数
     */
    public static function buildMonthly($year, $month)
    {
        $year  = (int) $year;
        $month = (int) $month;
        if ($year < 2000 || $month < 1 || $month > 12) {
            throw new \InvalidArgumentException('invalid month: ' . $year . '-' . $month);
        }
        $now = time();

        $prefix   = config('database.prefix');
        $monthTb  = $prefix . 'getapi_user_monthcount_log';
        $dayTb    = $prefix . 'getapi_user_daycount_log';

        $sql = sprintf(
            "INSERT INTO `%s`
                (`uid`,`jk_id`,`jk_mark`,`jk_name`,
                 `count_success`,`count_fail`,`count_total`,`use_points`,`average_time`,
                 `count_year`,`count_month`,`created_at`)
             SELECT d.`uid`, d.`jk_id`, MAX(d.`jk_mark`), MAX(d.`jk_name`),
                IFNULL(SUM(d.`count_success`), 0),
                IFNULL(SUM(d.`count_fail`), 0),
                IFNULL(SUM(d.`count_total`), 0),
                IFNULL(SUM(d.`use_points`), 0),
                IFNULL(SUM(d.`average_time` * d.`count_success`) / NULLIF(SUM(d.`count_success`), 0), 0),
                %d, %d, %d
             FROM `%s` d
             WHERE d.`count_year` = %d AND d.`count_month` = %d
             GROUP BY d.`uid`, d.`jk_id`",
            $monthTb,
            $year, $month, $now,
            $dayTb,
            $year, $month
        );

        Db::startTrans();
        try {
            Db::execute("DELETE FROM `{$monthTb}` WHERE `count_year` = {$year} AND `count_month` = {$month}");
            $rows = (int) Db::execute($sql);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            \think\facade\Log::error('count report buildMonthly error (' . $year . '-' . $month . '): ' . $e->getMessage());
            throw $e;
        }
        return $rows;
    }

    /**
     * 每日计划任务入口：重建昨日 + 前 2 日共 3 天日报。
     * 滚动重建是为覆盖 per_upstream_cost 迟到结算——账单可能延后数小时~数天到达，
     * 01:00 生成昨日日报时部分流水尚未结算（point_status=0），后续两天重算时补齐。
     *
     * @return array 日期 => 行数
     */
    public static function refreshRecent()
    {
        $result = [];
        for ($i = 1; $i <= 3; $i++) {
            $date = date('Y-m-d', strtotime('-' . $i . ' day'));
            $result[$date] = self::buildDaily($date);
        }
        self::clearHotCache();
        return $result;
    }

    /**
     * 每月计划任务入口：重建上个月月报（幂等，重复执行结果一致）
     *
     * @return array ['period'=>'Y-m','rows'=>int]
     */
    public static function refreshLastMonth()
    {
        $ts    = strtotime(date('Y-m-01')) - 86400;
        $year  = (int) date('Y', $ts);
        $month = (int) date('n', $ts);
        $rows  = self::buildMonthly($year, $month);
        return ['period' => $year . '-' . str_pad($month, 2, '0', STR_PAD_LEFT), 'rows' => $rows];
    }

    /**
     * 前台热门聚合：近 N 个完整自然日（截至昨日）的成功调用次数，按接口汇总。
     * 取代旧 yzn_getapi_total_count 的窗口列；结果缓存 1 小时，日报重建后主动失效。
     *
     * @param int $days 窗口天数（60/365）
     * @return array jk_id => 成功调用次数（含 0 次接口不返回）
     */
    public static function hotCounts($days)
    {
        $days = max(1, (int) $days);
        $key  = 'getapi:hot_counts:' . $days;
        $cached = cache($key);
        if (is_array($cached)) {
            return $cached;
        }

        $today = strtotime(date('Y-m-d'));
        $start = $today - $days * 86400;
        $prefix = config('database.prefix');
        $dayTb  = $prefix . 'getapi_user_daycount_log';

        // 元组比较可走 idx_day 索引；上界排除今天（今日日报尚未生成）
        $rows = Db::query(sprintf(
            "SELECT `jk_id`, SUM(`count_success`) AS `cnt` FROM `%s`
             WHERE (`count_year`,`count_month`,`count_day`) >= (%d,%d,%d)
               AND (`count_year`,`count_month`,`count_day`) < (%d,%d,%d)
             GROUP BY `jk_id` HAVING `cnt` > 0",
            $dayTb,
            (int) date('Y', $start), (int) date('n', $start), (int) date('j', $start),
            (int) date('Y', $today), (int) date('n', $today), (int) date('j', $today)
        ));
        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['jk_id']] = (int) $row['cnt'];
        }
        cache($key, $map, 3600);
        return $map;
    }

    /**
     * 实时日志聚合（用户仪表盘今日卡与凌晨报表空窗兜底共用）
     *
     * 口径与 buildDaily 一致：success=code=0、fail=code<>0、points=SUM(point_cost)
     * （后付费未出账流水 point_cost 本为 0，天然不计入）；api_count=去重接口数。
     *
     * @param int $uid
     * @param int $startTs 起（含）
     * @param int $endTs   止（不含）
     * @return array ['api_count'=>int,'success'=>int,'fail'=>int,'points'=>float]
     */
    public static function liveStats($uid, $startTs, $endTs)
    {
        $prefix = config('database.prefix');
        $logTb  = $prefix . 'getapi_log';
        $sql = sprintf(
            "SELECT COUNT(DISTINCT `product_id`) AS `api_count`,
                IFNULL(SUM(IF(`code` = 0, 1, 0)), 0) AS `success`,
                IFNULL(SUM(IF(`code` <> 0, 1, 0)), 0) AS `fail`,
                IFNULL(SUM(`point_cost`), 0) AS `points`
             FROM `%s` WHERE `uid` = %d AND `create_time` >= %d AND `create_time` < %d",
            $logTb, (int) $uid, (int) $startTs, (int) $endTs
        );
        return self::normalizeStats(Db::query($sql));
    }

    /**
     * 用户仪表盘三窗口统计：昨日 / 近30日（均截至昨日）/ 近一年（最近12个完整自然月）。
     *
     * 数据源：昨日/30日走日报，近一年走月报；凌晨计划任务尚未生成对应报表时
     * 自动降级直查日志/日报（UNION 子查询保证去重接口数正确），并缩短缓存。
     * 缓存 key 带当天日期 → 跨 0 点自动失效回源，无需额外计划任务；
     * 常规 TTL 7200s 也能自然吸收每日 01:00 重建近 3 日日报的迟到结算修正。
     *
     * @param int $uid
     * @return array ['yesterday'=>stats,'d30'=>stats,'year'=>stats,'year_range'=>string,'fallback'=>bool]
     */
    public static function userDashboardStats($uid)
    {
        $uid   = (int) $uid;
        $today = strtotime(date('Y-m-d'));
        $yday  = $today - 86400;

        $dayReady   = self::dailyReady($yday);
        $lastMonth  = strtotime(date('Y-m-01')) - 86400;
        $monthReady = self::monthlyReady((int) date('Y', $lastMonth), (int) date('n', $lastMonth));
        $fallback   = !$dayReady || !$monthReady;
        $ttl        = $fallback ? 600 : 7200;
        $dateTag    = date('Ymd');

        // 昨日：日报昨日行；未生成则直查昨日日志
        $yesterday = self::rememberStats('getapi:dash_stats:' . $uid . ':yesterday:' . $dateTag, $ttl, function () use ($uid, $yday, $today, $dayReady) {
            return $dayReady
                ? self::sumDaily($uid, $yday, $today)
                : self::liveStats($uid, $yday, $today);
        });

        // 近30日：截至昨日的 30 个完整自然日；昨日日报缺失时 UNION 昨日逐条日志
        $d30 = self::rememberStats('getapi:dash_stats:' . $uid . ':d30:' . $dateTag, $ttl, function () use ($uid, $today, $yday, $dayReady) {
            $start = $today - 30 * 86400;
            return $dayReady
                ? self::sumDaily($uid, $start, $today)
                : self::sumDailyPlusLog($uid, $start, $yday, $yday, $today);
        });

        // 近一年：最近 12 个完整自然月（不含本月）；上月月报未生成时整窗降级日报
        $yearStart = strtotime('-11 month', strtotime(date('Y-m-01', $lastMonth)));
        $yearRange = date('Y-m', $yearStart) . ' ~ ' . date('Y-m', $lastMonth);
        $year = self::rememberStats('getapi:dash_stats:' . $uid . ':year:' . $dateTag, $ttl, function () use ($uid, $yearStart, $lastMonth, $today, $yday, $dayReady, $monthReady) {
            if ($monthReady) {
                return self::sumMonthly($uid, $yearStart, $lastMonth);
            }
            $monthEnd = strtotime(date('Y-m-01')); // 本月 1 日 0 点（不含）
            return $dayReady
                ? self::sumDaily($uid, $yearStart, $monthEnd)
                : self::sumDailyPlusLog($uid, $yearStart, $yday, $yday, $today);
        });

        return [
            'yesterday'  => $yesterday,
            'd30'        => $d30,
            'year'       => $year,
            'year_range' => $yearRange,
            'fallback'   => $fallback,
        ];
    }

    /**
     * 会员累计总量同步（member_api.count_total / use_points，累加不清0）。
     *
     * 口径：日报全量 SUM（count_success / 已结算 use_points），排除今日——
     * 今日日报尚未生成，且回填可能残留今日部分快照行；故累计截至昨日。
     * 采用「全量重算覆盖」而非「每轮增量累加」：daily 计划任务滚动重建近 3 日
     * （DELETE+INSERT），增量累加会重复计数且漏掉迟到结算修正；重算天然幂等、
     * 自愈迟到结算，日报表无清理逻辑故累计单调不减。
     * 无配置行的调用用户按列默认值补行（uid 唯一键，ON DUPLICATE 覆盖）。
     *
     * @return int 受影响行数（INSERT+UPDATE 合计）
     */
    public static function syncMemberTotals()
    {
        $prefix = config('database.prefix');
        $dayTb  = $prefix . 'getapi_user_daycount_log';
        $apiTb  = $prefix . 'member_api';
        $today  = strtotime(date('Y-m-d'));
        $sql = sprintf(
            "INSERT INTO `%s` (`uid`, `count_total`, `use_points`)
             SELECT `uid`, IFNULL(SUM(`count_success`), 0), IFNULL(SUM(`use_points`), 0)
             FROM `%s`
             WHERE (`count_year`,`count_month`,`count_day`) < (%d,%d,%d)
             GROUP BY `uid`
             ON DUPLICATE KEY UPDATE
               `count_total` = VALUES(`count_total`),
               `use_points`  = VALUES(`use_points`)",
            $apiTb, $dayTb,
            (int) date('Y', $today), (int) date('n', $today), (int) date('j', $today)
        );
        return (int) Db::execute($sql);
    }

    /**
     * 一次性历史回填：按日志中出现的每个自然日逐日重建日报（日志留存 365 天封顶），
     * 再按日报覆盖的每个月重建月报。幂等，可重复执行。
     *
     * @return array ['days'=>int,'months'=>int,'day_rows'=>int,'month_rows'=>int]
     */
    public static function backfill()
    {
        CountReportSchema::ensure(config('database.prefix'));

        $prefix = config('database.prefix');
        $logTb  = $prefix . 'getapi_log';
        $dayTb  = $prefix . 'getapi_user_daycount_log';

        $dates = Db::query("SELECT DISTINCT FROM_UNIXTIME(`create_time`, '%Y-%m-%d') AS `d` FROM `{$logTb}` WHERE `uid` > 0 ORDER BY `d`");
        $dayRows = 0;
        foreach ($dates as $row) {
            $dayRows += self::buildDaily($row['d']);
        }

        $months = Db::query("SELECT DISTINCT `count_year`, `count_month` FROM `{$dayTb}` ORDER BY `count_year`, `count_month`");
        $monthRows = 0;
        foreach ($months as $row) {
            $monthRows += self::buildMonthly((int) $row['count_year'], (int) $row['count_month']);
        }

        self::clearHotCache();
        return [
            'days'       => count($dates),
            'months'     => count($months),
            'day_rows'   => $dayRows,
            'month_rows' => $monthRows,
        ];
    }

    /**
     * 报表页日期下拉选项（最新在前）：日=昨日起近 30 天 Y-m-d，月=上月起近 12 个月 Y-m。
     * 今日日报尚未生成，不入选项。
     *
     * @param string $type day|month
     * @return array
     */
    public static function periodOptions($type)
    {
        $options = [];
        if ($type === 'month') {
            $first = strtotime(date('Y-m-01'));
            for ($i = 1; $i <= 12; $i++) {
                $options[] = date('Y-m', strtotime('-' . $i . ' month', $first));
            }
        } else {
            for ($i = 1; $i <= 30; $i++) {
                $options[] = date('Y-m-d', strtotime('-' . $i . ' day'));
            }
        }
        return $options;
    }

    /**
     * 报表分页查询（admin 与用户中心共用）
     *
     * @param string $type    day|month
     * @param array  $filters uid（0=不限）/ name / mark（均按包含匹配）/ period（非法或空回落最新一期）
     * @param int    $page
     * @param int    $limit
     * @return array ['count'=>int, 'data'=>array, 'period'=>string] data 附 period/created_date 展示列
     */
    public static function queryReport($type, array $filters, $page, $limit)
    {
        $isMonth = $type === 'month';
        $options = self::periodOptions($isMonth ? 'month' : 'day');
        $period  = isset($filters['period']) ? (string) $filters['period'] : '';
        if (!in_array($period, $options, true)) {
            $period = $options[0];
        }

        $table = $isMonth ? 'getapi_user_monthcount_log' : 'getapi_user_daycount_log';
        $where = [];
        if ($isMonth) {
            list($y, $m) = explode('-', $period);
            $where[] = ['count_year', '=', (int) $y];
            $where[] = ['count_month', '=', (int) $m];
        } else {
            list($y, $m, $d) = explode('-', $period);
            $where[] = ['count_year', '=', (int) $y];
            $where[] = ['count_month', '=', (int) $m];
            $where[] = ['count_day', '=', (int) $d];
        }
        if (!empty($filters['uid'])) {
            $where[] = ['uid', '=', (int) $filters['uid']];
        }
        if (isset($filters['name']) && $filters['name'] !== '') {
            $where[] = ['jk_name', 'like', '%' . self::likeEscape($filters['name']) . '%'];
        }
        if (isset($filters['mark']) && $filters['mark'] !== '') {
            $where[] = ['jk_mark', 'like', '%' . self::likeEscape($filters['mark']) . '%'];
        }

        $count = Db::name($table)->where($where)->count();
        $rows  = Db::name($table)->where($where)
            ->order('count_total desc, uid asc, jk_id asc')
            ->page(max(1, (int) $page), max(1, (int) $limit))
            ->select();
        foreach ($rows as &$row) {
            $row['period'] = $isMonth
                ? $row['count_year'] . '-' . str_pad($row['count_month'], 2, '0', STR_PAD_LEFT)
                : $row['count_year'] . '-' . str_pad($row['count_month'], 2, '0', STR_PAD_LEFT) . '-' . str_pad($row['count_day'], 2, '0', STR_PAD_LEFT);
            $row['created_date'] = $row['created_at'] > 0 ? date('Y-m-d H:i', $row['created_at']) : '-';
        }
        unset($row);
        return ['count' => $count, 'data' => $rows, 'period' => $period];
    }

    /**
     * 日报是否已生成（不限 uid，全站任意一行即视为已生成）
     */
    private static function dailyReady($ts)
    {
        $prefix = config('database.prefix');
        $dayTb  = $prefix . 'getapi_user_daycount_log';
        $rows = Db::query(sprintf(
            "SELECT 1 FROM `%s` WHERE `count_year` = %d AND `count_month` = %d AND `count_day` = %d LIMIT 1",
            $dayTb, (int) date('Y', $ts), (int) date('n', $ts), (int) date('j', $ts)
        ));
        return !empty($rows);
    }

    /**
     * 月报是否已生成（不限 uid）
     */
    private static function monthlyReady($year, $month)
    {
        $prefix  = config('database.prefix');
        $monthTb = $prefix . 'getapi_user_monthcount_log';
        $rows = Db::query(sprintf(
            "SELECT 1 FROM `%s` WHERE `count_year` = %d AND `count_month` = %d LIMIT 1",
            $monthTb, (int) $year, (int) $month
        ));
        return !empty($rows);
    }

    /**
     * 日报窗口聚合（元组比较走 idx_day，边界 PHP 侧算好 %d 内联）
     */
    private static function sumDaily($uid, $startTs, $endTs)
    {
        $prefix = config('database.prefix');
        $dayTb  = $prefix . 'getapi_user_daycount_log';
        $sql = sprintf(
            "SELECT COUNT(DISTINCT `jk_id`) AS `api_count`,
                IFNULL(SUM(`count_success`), 0) AS `success`,
                IFNULL(SUM(`count_fail`), 0) AS `fail`,
                IFNULL(SUM(`use_points`), 0) AS `points`
             FROM `%s`
             WHERE `uid` = %d
               AND (`count_year`,`count_month`,`count_day`) >= (%d,%d,%d)
               AND (`count_year`,`count_month`,`count_day`) < (%d,%d,%d)",
            $dayTb, (int) $uid,
            (int) date('Y', $startTs), (int) date('n', $startTs), (int) date('j', $startTs),
            (int) date('Y', $endTs), (int) date('n', $endTs), (int) date('j', $endTs)
        );
        return self::normalizeStats(Db::query($sql));
    }

    /**
     * 日报窗口 + 日志窗口 UNION 聚合（报表空窗兜底：去重接口数跨两段仍正确）
     */
    private static function sumDailyPlusLog($uid, $dailyStart, $dailyEnd, $logStart, $logEnd)
    {
        $prefix = config('database.prefix');
        $dayTb  = $prefix . 'getapi_user_daycount_log';
        $logTb  = $prefix . 'getapi_log';
        $sql = sprintf(
            "SELECT COUNT(DISTINCT `jk_id`) AS `api_count`,
                IFNULL(SUM(`success`), 0) AS `success`,
                IFNULL(SUM(`fail`), 0) AS `fail`,
                IFNULL(SUM(`points`), 0) AS `points`
             FROM (
                SELECT `jk_id`, `count_success` AS `success`, `count_fail` AS `fail`, `use_points` AS `points`
                FROM `%s`
                WHERE `uid` = %d
                  AND (`count_year`,`count_month`,`count_day`) >= (%d,%d,%d)
                  AND (`count_year`,`count_month`,`count_day`) < (%d,%d,%d)
                UNION ALL
                SELECT `product_id`, IF(`code` = 0, 1, 0), IF(`code` <> 0, 1, 0), `point_cost`
                FROM `%s`
                WHERE `uid` = %d AND `create_time` >= %d AND `create_time` < %d
             ) t",
            $dayTb, (int) $uid,
            (int) date('Y', $dailyStart), (int) date('n', $dailyStart), (int) date('j', $dailyStart),
            (int) date('Y', $dailyEnd), (int) date('n', $dailyEnd), (int) date('j', $dailyEnd),
            $logTb, (int) $uid, (int) $logStart, (int) $logEnd
        );
        return self::normalizeStats(Db::query($sql));
    }

    /**
     * 月报窗口聚合（含两端月份）
     */
    private static function sumMonthly($uid, $startTs, $endTs)
    {
        $prefix  = config('database.prefix');
        $monthTb = $prefix . 'getapi_user_monthcount_log';
        $sql = sprintf(
            "SELECT COUNT(DISTINCT `jk_id`) AS `api_count`,
                IFNULL(SUM(`count_success`), 0) AS `success`,
                IFNULL(SUM(`count_fail`), 0) AS `fail`,
                IFNULL(SUM(`use_points`), 0) AS `points`
             FROM `%s`
             WHERE `uid` = %d
               AND (`count_year`,`count_month`) >= (%d,%d)
               AND (`count_year`,`count_month`) <= (%d,%d)",
            $monthTb, (int) $uid,
            (int) date('Y', $startTs), (int) date('n', $startTs),
            (int) date('Y', $endTs), (int) date('n', $endTs)
        );
        return self::normalizeStats(Db::query($sql));
    }

    /**
     * 聚合结果统一类型（空结果补零）
     */
    private static function normalizeStats($rows)
    {
        $row = !empty($rows) ? $rows[0] : [];
        return [
            'api_count' => isset($row['api_count']) ? (int) $row['api_count'] : 0,
            'success'   => isset($row['success']) ? (int) $row['success'] : 0,
            'fail'      => isset($row['fail']) ? (int) $row['fail'] : 0,
            'points'    => isset($row['points']) ? (float) $row['points'] : 0.0,
        ];
    }

    /**
     * 带 TTL 的统计缓存（cache() 助手，跨 0 点由 key 中日期自然失效）
     */
    private static function rememberStats($key, $ttl, callable $builder)
    {
        $cached = cache($key);
        if (is_array($cached)) {
            return $cached;
        }
        $stats = $builder();
        cache($key, $stats, $ttl);
        return $stats;
    }

    /**
     * 转义 LIKE 通配符：用户输入的 % / _ 按字面量匹配，避免整表命中
     */
    private static function likeEscape($str)
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $str);
    }

    /**
     * 日报重建后让热门缓存立即失效（应用标准缓存路径，非 Redis 手工清除）
     */
    private static function clearHotCache()
    {
        foreach ([60, 180, 365] as $days) {
            cache('getapi:hot_counts:' . $days, null);
        }
    }
}