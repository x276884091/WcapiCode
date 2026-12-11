<?php
namespace app\seotool\library;

use think\Db;

/**
 * SEO推送公共服务
 * 封装URL收集、百度/必应推送、日志记录，供Admin控制器和CLI命令共用
 */
class SeoPushService
{
    /**
     * 执行推送
     * @param string $engine 推送引擎：all|baidu|bing
     * @return array ['urls' => int, 'results' => ['baidu' => [...], 'bing' => [...]]]
     */
    public function execute($engine = 'all')
    {
        $urls = $this->collectUrls();
        if (empty($urls) || count($urls) <= 1) {
            return ['urls' => 0, 'results' => []];
        }

        $results = [];

        if ($engine == 'all' || $engine == 'baidu') {
            $results['baidu'] = $this->pushBaidu($urls);
        }

        if ($engine == 'all' || $engine == 'bing') {
            $results['bing'] = $this->pushBing($urls);
        }

        return ['urls' => count($urls), 'results' => $results];
    }

    /**
     * 阶梯策略收集URL
     * @return array URL数组
     */
    public function collectUrls()
    {
        $domain = 'https://' . config('web_site_xtym');
        $limit  = (int)(config('seo_push_limit') ?: 100);
        $now    = time();

        // 优先级1：24h内新增/更新的文章
        $articles24h = Db::name('article')
            ->where('status', 1)
            ->where('updatetime', '>=', $now - 86400)
            ->field('id,catid,url')
            ->order('updatetime desc')
            ->limit($limit)
            ->select();

        if (!empty($articles24h)) {
            return $this->buildUrls($articles24h, $domain, $limit);
        }

        // 优先级2：7天内更新的文章
        $articles7d = Db::name('article')
            ->where('status', 1)
            ->where('updatetime', '>=', $now - 604800)
            ->field('id,catid,url')
            ->order('updatetime desc')
            ->limit($limit)
            ->select();

        if (!empty($articles7d)) {
            return $this->buildUrls($articles7d, $domain, $limit);
        }

        return [];
    }

    /**
     * 推送到百度（含配额检查）
     * @param array $urls URL数组（可能被保守策略截断）
     * @return array 推送结果
     */
    public function pushBaidu(array $urls)
    {
        // 检查今日配额
        $lastBaidu = Db::name('seo_push_log')
            ->where('engine', 'baidu')
            ->whereTime('create_time', 'today')
            ->order('id desc')
            ->find();
        if ($lastBaidu && $lastBaidu['remain'] <= 0) {
            return [
                'status' => false, 'success' => 0, 'remain' => 0,
                'response' => '', 'error_msg' => '百度今日配额已用完，请明天再试',
            ];
        }

        // 跨天盲区兜底：昨天配额耗尽时保守推送
        $yesterdayLast = Db::name('seo_push_log')
            ->where('engine', 'baidu')
            ->whereTime('create_time', 'yesterday')
            ->order('id desc')
            ->find();
        if ($yesterdayLast && $yesterdayLast['remain'] <= 0 && count($urls) > 50) {
            $urls = array_slice($urls, 0, 50);
        }

        $baiduSite  = Db::name('config')->where('name', 'seo_baidu_site')->value('value') ?: config('seo_baidu_site');
        $baiduToken = Db::name('config')->where('name', 'seo_baidu_token')->value('value') ?: config('seo_baidu_token');
        $baidu  = new BaiduPush($baiduSite, $baiduToken);
        $result = $baidu->push($urls);

        $this->logResult('baidu', count($urls), $result);

        return $result;
    }

    /**
     * 推送到必应
     * @param array $urls URL数组
     * @return array 推送结果
     */
    public function pushBing(array $urls)
    {
        $bingSite = Db::name('config')->where('name', 'seo_bing_siteurl')->value('value') ?: config('seo_bing_siteurl');
        $bingKey  = Db::name('config')->where('name', 'seo_bing_apikey')->value('value') ?: config('seo_bing_apikey');
        $bing   = new BingPush($bingSite, $bingKey);
        $result = $bing->push($urls);

        $this->logResult('bing', count($urls), $result);

        return $result;
    }

    /**
     * 清理N天前的推送日志（默认60天，随 SeoTool 计划任务每日执行）
     * @param int $days 天数
     * @return int 删除条数
     */
    public function cleanOldLogs($days = 60)
    {
        $expireTime = time() - $days * 86400;
        return Db::name('seo_push_log')->where('create_time', '<', $expireTime)->delete();
    }

    // ==================== 私有方法 ====================

    /**
     * 构建完整URL列表
     */
    private function buildUrls($articles, $domain, $limit)
    {
        $urls = [$domain . '/']; // 首页

        foreach ($articles as $art) {
            if (count($urls) >= $limit) break;

            if (!empty($art['url']) && strpos($art['url'], 'http') === 0) {
                $urls[] = $art['url'];
            } else {
                $urls[] = $domain . '/shows/' . $art['catid'] . '/' . $art['id'];
            }
        }

        return array_unique($urls);
    }

    /**
     * 记录推送日志
     */
    private function logResult($engine, $pushCount, array $result)
    {
        Db::name('seo_push_log')->insert([
            'engine'      => $engine,
            'push_count'  => $pushCount,
            'success'     => $result['success'],
            'remain'      => $result['remain'],
            'response'    => $result['response'],
            'status'      => $result['status'] ? 1 : 0,
            'error_msg'   => $result['error_msg'],
            'create_time' => time(),
        ]);
    }
}
