<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 搜索词统计：搜索落地页与空态展示「热门搜索」时用真实搜索词
// | 表结构统一由 tableDdl() 定义，代码内幂等建表（本地无库，DDL 只能靠代码重放）
// +----------------------------------------------------------------------
namespace app\common\library;

use think\Db;

class SearchStat
{
    //热门词缓存键：搜索写入时不主动清，靠 TTL 自然过期，避免每次搜索都打表
    const CACHE_KEY = 'SearchStatHot';
    const CACHE_TTL = 300;
    //热门池大小：前台热词上限就是 30 个，多取无意义；池子一次取够，避免不同 limit 生成多份缓存
    const POOL_SIZE = 30;
    //前台热门搜索最多展示的词数
    const HOT_LIMIT = 30;
    //热搜排名窗口：只看最近 N 天内发生的搜索，按窗口内次数排名（不是历史累计）
    const WINDOW_DAYS = 30;
    //搜索词长度上限（搜索框校验 max:25，这里给 varchar(50) 留余量并兜底截断）
    const MAX_LEN = 50;

    /**
     * 主表 DDL：词粒度累计（展示词 + 累计次数 + 最近一次结果数）
     * 唯一 DDL 定义（可重放，与线上表结构必须一致）
     */
    public static function tableDdl($prefix = '')
    {
        return "
            CREATE TABLE IF NOT EXISTS `{$prefix}search_keyword` (
              `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
              `keyword` varchar(50) NOT NULL DEFAULT '' COMMENT '展示用搜索词，保留首次收录时的原始写法',
              `keyword_key` varchar(50) NOT NULL DEFAULT '' COMMENT '归一化键（转小写+折叠空白），去重依据',
              `hit_count` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '被搜索次数',
              `result_count` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '最近一次搜索的结果数',
              `last_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '最近一次搜索时间戳',
              `create_time` int(10) unsigned NOT NULL DEFAULT '0',
              PRIMARY KEY (`id`),
              UNIQUE KEY `uk_keyword_key` (`keyword_key`),
              KEY `idx_hot` (`hit_count`,`last_time`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='搜索词统计（热门搜索）';
        ";
    }

    /**
     * 按天桶表 DDL：每次搜索按「词 + 自然日」累加，热搜排名取最近 N 天 SUM
     * 单行累计无法回算滑动窗口，因此窗口必须靠每天一行留痕
     */
    public static function dailyDdl($prefix = '')
    {
        return "
            CREATE TABLE IF NOT EXISTS `{$prefix}search_keyword_daily` (
              `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
              `keyword_key` varchar(50) NOT NULL DEFAULT '' COMMENT '归一化键，关联 search_keyword.keyword_key',
              `stat_day` date NOT NULL DEFAULT '1970-01-01' COMMENT '搜索发生自然日',
              `hits` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '当天被搜索次数',
              `update_time` int(10) unsigned NOT NULL DEFAULT '0',
              PRIMARY KEY (`id`),
              UNIQUE KEY `uk_key_day` (`keyword_key`,`stat_day`),
              KEY `idx_day` (`stat_day`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='搜索词按天统计（热门搜索近30天窗口）';
        ";
    }

    /**
     * 幂等建表（首次部署或表被误删后自愈）
     */
    public static function ensureTable()
    {
        $prefix = config('database.prefix');
        Db::execute(self::tableDdl($prefix));
        //桶表缺失时建表，并把主表已有累计回填到各词 last_time 所在日：
        //避免上线瞬间热搜变空；回填只在桶表首次创建时执行一次（用 information_schema 判断）
        if (!self::tableExists($prefix . 'search_keyword_daily')) {
            Db::execute(self::dailyDdl($prefix));
            self::backfillWindow();
        }
    }

    /**
     * 表是否存在（用于区分「首次建表」与「已存在」，避免重复回填虚高）
     */
    protected static function tableExists($table)
    {
        $row = Db::query(
            'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1',
            [$table]
        );
        return !empty($row);
    }

    /**
     * 回填桶表：把主表累计次数写到各词 last_time 所在日（幂等，取较大值）
     */
    protected static function backfillWindow()
    {
        $prefix = config('database.prefix');
        Db::execute(
            'INSERT INTO `' . $prefix . 'search_keyword_daily` (`keyword_key`,`stat_day`,`hits`,`update_time`)'
            . " SELECT `keyword_key`, FROM_UNIXTIME(`last_time`, '%Y-%m-%d'), `hit_count`, `last_time`"
            . ' FROM `' . $prefix . 'search_keyword`'
            . ' WHERE `hit_count` > 0 AND `last_time` > 0'
            . ' ON DUPLICATE KEY UPDATE `hits` = GREATEST(`hits`, VALUES(`hits`))'
        );
    }

    /**
     * 记录一次有效搜索
     * 口径由调用方保证：只在「全部」分类首屏且确实命中结果时调用——
     * 避免切类型/翻页把同一次搜索重复计数；这里再兜一道：零结果词一律丢弃、不落表，
     * 保证热搜里只会出现「点了确实搜得到东西」的词
     *
     * @param string $keyword     原始搜索词
     * @param int    $resultCount 本次命中总数
     */
    public static function record($keyword, $resultCount = 0)
    {
        $resultCount = (int) $resultCount;
        if ($resultCount <= 0) {
            return;
        }
        $keyword = self::clean($keyword);
        if ($keyword === '') {
            return;
        }
        $now    = time();
        $prefix = config('database.prefix');
        $key    = self::normalize($keyword);
        $sql = 'INSERT INTO `' . $prefix . 'search_keyword`'
            . ' (`keyword`,`keyword_key`,`hit_count`,`result_count`,`last_time`,`create_time`)'
            . ' VALUES (?,?,1,?,?,?)'
            . ' ON DUPLICATE KEY UPDATE'
            . ' `hit_count`=`hit_count`+1,`result_count`=VALUES(`result_count`),`last_time`=VALUES(`last_time`)';
        //按天桶：热搜排名只看最近 30 天，主表只留累计次数与展示口径
        $dailySql = 'INSERT INTO `' . $prefix . 'search_keyword_daily`'
            . ' (`keyword_key`,`stat_day`,`hits`,`update_time`)'
            . ' VALUES (?,?,1,?)'
            . ' ON DUPLICATE KEY UPDATE `hits`=`hits`+1,`update_time`=VALUES(`update_time`)';
        try {
            self::execute($sql, [$keyword, $key, $resultCount, $now, $now]);
            self::execute($dailySql, [$key, date('Y-m-d', $now), $now]);
        } catch (\Throwable $e) {
            //统计失败绝不能影响搜索本身
        }
    }

    /**
     * 热门搜索词（最近 30 天窗口内按次数排名）
     * @param  int   $limit 取前 N 个
     * @return array [['keyword' => '词', 'count' => 窗口内次数, 'weight' => 1..5], ...]
     */
    public static function hot($limit = self::HOT_LIMIT)
    {
        $limit = (int) $limit > 0 ? min((int) $limit, self::HOT_LIMIT) : self::HOT_LIMIT;
        $pool  = cache(self::CACHE_KEY);
        if (!is_array($pool)) {
            $pool = self::weight(self::fetch());
            cache(self::CACHE_KEY, $pool, self::CACHE_TTL);
        }
        return array_slice($pool, 0, $limit);
    }

    /**
     * 清空热门词缓存（人工干预排序后调用，平时靠 TTL 即可）
     */
    public static function flush()
    {
        cache(self::CACHE_KEY, null);
    }

    /**
     * 按窗口内次数换算 1~5 级字重（沿用旧标签云那套视觉分级，前端样式零改动）
     */
    protected static function weight(array $list)
    {
        $result = [];
        foreach ($list as $row) {
            $result[] = [
                'keyword' => (string) $row['keyword'],
                'count'   => (int) $row['hit_count'],
                'weight'  => 3,
            ];
        }
        if (empty($result)) {
            return [];
        }
        $counts = array_column($result, 'count');
        $max    = max($counts);
        $min    = min($counts);
        $range  = $max > $min ? $max - $min : 1;
        foreach ($result as &$item) {
            $item['weight'] = $max == $min ? 3 : (int) ceil(($item['count'] - $min) / $range * 4) + 1;
        }
        unset($item);
        return $result;
    }

    /**
     * 查热门池：按最近 N 天窗口内次数排名，只取「确有结果」的词
     * 桶表缺失时自动建表后重试一次；窗口内没有任何数据（如刚建表）时退回累计口径，避免热搜空白
     */
    protected static function fetch()
    {
        try {
            $rows = self::fetchWindow();
        } catch (\Throwable $e) {
            if (!self::isMissingTable($e)) {
                return [];
            }
            //首次部署：建表（含回填）后重试，仍失败就当空处理，不阻断搜索页渲染
            try {
                self::ensureTable();
                $rows = self::fetchWindow();
            } catch (\Throwable $e2) {
                $rows = [];
            }
        }
        return $rows ?: self::fetchAll();
    }

    /**
     * 窗口聚合：桶表按词 SUM，回主表取展示词，并排掉零结果词
     */
    protected static function fetchWindow()
    {
        $prefix = config('database.prefix');
        $since  = date('Y-m-d', strtotime('-' . (self::WINDOW_DAYS - 1) . ' days'));
        $sql = 'SELECT k.`keyword`, SUM(d.`hits`) AS `hit_count`'
            . ' FROM `' . $prefix . 'search_keyword_daily` d'
            . ' INNER JOIN `' . $prefix . 'search_keyword` k ON k.`keyword_key` = d.`keyword_key`'
            . ' WHERE d.`stat_day` >= ? AND k.`result_count` > 0'
            . ' GROUP BY k.`keyword_key`, k.`keyword`'
            . ' ORDER BY `hit_count` DESC, MAX(d.`stat_day`) DESC'
            . ' LIMIT ' . (int) self::POOL_SIZE;
        return Db::query($sql, [$since]);
    }

    /**
     * 累计口径（兜底）：窗口内没有任何数据时按历史总次数排，保证热搜不空白
     */
    protected static function fetchAll()
    {
        $query = function () {
            return Db::name('search_keyword')
                ->field('keyword,hit_count')
                ->where('hit_count', '>', 0)
                ->where('result_count', '>', 0)
                ->order('hit_count desc,last_time desc')
                ->limit(self::POOL_SIZE)
                ->select();
        };
        try {
            return $query();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * 写入执行器（表不存在时自动建表后重试一次）
     */
    protected static function execute($sql, array $bind)
    {
        try {
            return Db::execute($sql, $bind);
        } catch (\Throwable $e) {
            if (!self::isMissingTable($e)) {
                throw $e;
            }
            self::ensureTable();
            return Db::execute($sql, $bind);
        }
    }

    /**
     * 是否为「表不存在」错误（1146），用于自愈建表
     */
    protected static function isMissingTable($e)
    {
        $message = (string) $e->getMessage();
        return strpos($message, '1146') !== false || stripos($message, "doesn't exist") !== false;
    }

    /**
     * 清洗搜索词：去控制字符、首尾空白，超长截断
     */
    protected static function clean($keyword)
    {
        $keyword = (string) $keyword;
        $keyword = preg_replace('/[\x00-\x1F\x7F]+/u', '', $keyword);
        $keyword = trim((string) $keyword);
        if (mb_strlen($keyword) > self::MAX_LEN) {
            $keyword = mb_substr($keyword, 0, self::MAX_LEN);
        }
        return $keyword;
    }

    /**
     * 归一化键：大小写、连续空白差异视为同一个搜索词
     */
    protected static function normalize($keyword)
    {
        $key = preg_replace('/\s+/u', ' ', mb_strtolower((string) $keyword, 'UTF-8'));
        return trim((string) $key);
    }
}
