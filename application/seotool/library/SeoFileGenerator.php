<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | SEO静态文件生成器（sitemap.xml / rss.xml / llms-full.txt）
// +----------------------------------------------------------------------
namespace app\seotool\library;

use app\common\library\TagCloud;
use think\Db;

class SeoFileGenerator
{
    protected $domain;
    protected $siteName;
    protected $siteDesc;
    protected $publicPath;

    public function __construct()
    {
        $this->domain     = 'https://' . config('web_site_xtym');
        $this->siteName   = config('web_site_jc') ?: config('web_site_xtname');
        $this->siteDesc   = config('web_site_ms') ?: '';
        $this->publicPath = realpath(ROOT_PATH) . DS . 'public' . DS;
    }

    /**
     * 生成 sitemap.xml
     * @return array ['urls' => int, 'size' => string]
     */
    public function generateSitemap()
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

        $urlCount = 0;

        // 1. 首页
        $xml .= $this->buildSitemapUrl($this->domain . '/', date('Y-m-d'), 'daily', '1.0');
        $urlCount++;

        // 2. 栏目页
        $categories = Db::name('category')->where('status', 1)->field('id,catname,url,listorder')->order('listorder asc')->select();
        foreach ($categories as $cat) {
            $catUrl = (!empty($cat['url']) && strpos($cat['url'], 'http') === 0) ? $cat['url'] : $this->domain . '/lists/' . $cat['id'];
            $xml .= $this->buildSitemapUrl($catUrl, date('Y-m-d'), 'weekly', '0.8');
            $urlCount++;
        }

        // 3. 文章页（最近5000篇，含缩略图 Image Sitemap）
        $articles = Db::name('article')
            ->where('status', 1)
            ->field('id,catid,url,updatetime,inputtime,thumb')
            ->order('updatetime desc')
            ->limit(5000)
            ->select();

        foreach ($articles as $art) {
            $artUrl = $this->buildArticleUrl($art);
            $lastmod = $art['updatetime'] ? date('Y-m-d', $art['updatetime']) : date('Y-m-d', $art['inputtime']);
            $image = !empty($art['thumb']) ? get_file_path($art['thumb']) : '';
            if (!empty($image) && strpos($image, '://') === false) {
                $image = $this->domain . $image;
            }
            $xml .= $this->buildSitemapUrl($artUrl, $lastmod, 'weekly', '0.6', $image);
            $urlCount++;
        }

        // 4. Skill 大厅与详情页（/skill、/skill/{mark}，取全部已上线技能）
        $skills = [];
        try {
            $skills = Db::name('skill_list')
                ->where('status', 1)
                ->field('id,mark,update_time,create_time')
                ->order('listorder desc, id desc')
                ->select();
        } catch (\Exception $e) {
            // Skill 模块未安装时不阻断整份 sitemap（大厅页也不入列，避免收录 404）
            $skills = [];
        }
        if (!empty($skills)) {
            $xml .= $this->buildSitemapUrl($this->domain . '/skill', date('Y-m-d'), 'weekly', '0.8');
            $urlCount++;
        }
        foreach ($skills as $skill) {
            $mark = trim((string) $skill['mark']);
            if ($mark === '') {
                continue;
            }
            $ts      = $skill['update_time'] ?: $skill['create_time'];
            $lastmod = $ts ? date('Y-m-d', (int) $ts) : date('Y-m-d');
            $xml .= $this->buildSitemapUrl($this->domain . '/skill/' . $mark, $lastmod, 'weekly', '0.7');
            $urlCount++;
        }

        // 5. 标签聚合页（/tag 已下线，统一指向搜索入口）
        $tags = TagCloud::rank(500);
        foreach ($tags as $tag) {
            $tagUrl = $this->domain . '/search?type=whole&keyword=' . rawurlencode($tag['tag']);
            $xml .= $this->buildSitemapUrl($tagUrl, date('Y-m-d'), 'weekly', '0.4');
            $urlCount++;
        }

        $xml .= '</urlset>';

        $file = $this->publicPath . 'sitemap.xml';
        file_put_contents($file, $xml);

        return ['urls' => $urlCount, 'size' => $this->formatSize(strlen($xml))];
    }

    /**
     * 生成 rss.xml（RSS 2.0）
     * @return array ['items' => int, 'size' => string]
     */
    public function generateRss()
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">' . "\n";
        $xml .= '<channel>' . "\n";
        $xml .= '  <title>' . htmlspecialchars($this->siteName) . '</title>' . "\n";
        $xml .= '  <link>' . $this->domain . '</link>' . "\n";
        $xml .= '  <description>' . htmlspecialchars($this->siteDesc) . '</description>' . "\n";
        $xml .= '  <language>zh-cn</language>' . "\n";
        $xml .= '  <lastBuildDate>' . date('r') . '</lastBuildDate>' . "\n";
        $xml .= '  <atom:link href="' . $this->domain . '/rss.xml" rel="self" type="application/rss+xml"/>' . "\n";

        $articles = Db::name('article')
            ->where('status', 1)
            ->field('id,catid,title,url,description,updatetime,inputtime')
            ->order('updatetime desc')
            ->limit(50)
            ->select();

        $count = 0;
        foreach ($articles as $art) {
            $artUrl  = $this->buildArticleUrl($art);
            $pubDate = date('r', $art['updatetime'] ?: $art['inputtime']);
            $desc    = htmlspecialchars($art['description'] ?: $art['title']);

            $xml .= '  <item>' . "\n";
            $xml .= '    <title>' . htmlspecialchars($art['title']) . '</title>' . "\n";
            $xml .= '    <link>' . htmlspecialchars($artUrl) . '</link>' . "\n";
            $xml .= '    <description>' . $desc . '</description>' . "\n";
            $xml .= '    <pubDate>' . $pubDate . '</pubDate>' . "\n";
            $xml .= '    <guid>' . htmlspecialchars($artUrl) . '</guid>' . "\n";
            $xml .= '  </item>' . "\n";
            $count++;
        }

        $xml .= '</channel>' . "\n";
        $xml .= '</rss>';

        $file = $this->publicPath . 'rss.xml';
        file_put_contents($file, $xml);

        return ['items' => $count, 'size' => $this->formatSize(strlen($xml))];
    }

    /**
     * 生成 llms-full.txt（AI搜索引擎内容索引）
     * @return array ['items' => int, 'size' => string]
     */
    public function generateLlms()
    {
        $output = "# {$this->siteName} - 完整内容索引\n\n";
        $output .= "> 此文件供 AI 搜索引擎（豆包、千问、元宝、ChatGPT等）爬虫使用\n";
        $output .= "> 更新日期: " . date('Y-m-d') . "\n\n";

        // 栏目列表
        $output .= "## 栏目列表\n\n";
        $categories = Db::name('category')
            ->where('status', 1)
            ->field('id,catname,url,listorder,description')
            ->order('listorder asc')
            ->select();
        foreach ($categories as $cat) {
            $catUrl = (!empty($cat['url']) && strpos($cat['url'], 'http') === 0)
                ? $cat['url'] : $this->domain . '/lists/' . $cat['id'];
            $output .= "- [{$cat['catname']}]({$catUrl})";
            if (!empty($cat['description'])) {
                $output .= " - {$cat['description']}";
            }
            $output .= "\n";
        }

        // 最新文章列表（最多200篇）
        $output .= "\n## 最新文章\n\n";
        $articles = Db::name('article')
            ->where('status', 1)
            ->field('id,catid,title,url,description,updatetime,inputtime')
            ->order('updatetime desc')
            ->limit(200)
            ->select();
        $count = 0;
        foreach ($articles as $art) {
            $artUrl = $this->buildArticleUrl($art);
            $date   = $art['updatetime'] ? date('Y-m-d', $art['updatetime']) : date('Y-m-d', $art['inputtime']);
            $desc   = !empty($art['description']) ? ' | ' . mb_substr(strip_tags($art['description']), 0, 100) : '';
            $output .= "- [{$art['title']}]({$artUrl}){$desc} ({$date})\n";
            $count++;
        }

        $file = $this->publicPath . 'llms-full.txt';
        file_put_contents($file, $output);

        return ['items' => $count, 'size' => $this->formatSize(strlen($output))];
    }

    /**
     * 获取文件状态信息
     * @return array
     */
    public function getFileStatus()
    {
        $files = [
            'sitemap' => $this->publicPath . 'sitemap.xml',
            'rss'     => $this->publicPath . 'rss.xml',
            'llms'    => $this->publicPath . 'llms-full.txt',
        ];
        $status = [];
        foreach ($files as $key => $path) {
            if (file_exists($path)) {
                $status[$key] = [
                    'exists' => true,
                    'time'   => date('Y-m-d H:i:s', filemtime($path)),
                    'size'   => $this->formatSize(filesize($path)),
                ];
            } else {
                $status[$key] = ['exists' => false, 'time' => '-', 'size' => '-'];
            }
        }
        return $status;
    }

    // ==================== 私有方法 ====================

    /**
     * 构建文章URL
     */
    private function buildArticleUrl($art)
    {
        if (!empty($art['url']) && strpos($art['url'], 'http') === 0) {
            return $art['url'];
        }
        return $this->domain . '/shows/' . $art['catid'] . '/' . $art['id'];
    }

    /**
     * 构建Sitemap单个URL节点（支持 Image Sitemap）
     */
    private function buildSitemapUrl($loc, $lastmod, $changefreq, $priority, $image = '')
    {
        $loc = htmlspecialchars($loc);
        $url = "  <url>\n    <loc>{$loc}</loc>\n    <lastmod>{$lastmod}</lastmod>\n    <changefreq>{$changefreq}</changefreq>\n    <priority>{$priority}</priority>\n";
        if (!empty($image)) {
            $imageLoc = htmlspecialchars($image);
            $url .= "    <image:image>\n      <image:loc>{$imageLoc}</image:loc>\n    </image:image>\n";
        }
        $url .= "  </url>\n";
        return $url;
    }

    /**
     * 格式化文件大小
     */
    private function formatSize($bytes)
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024, 2) . ' KB';
        }
        return $bytes . ' B';
    }
}
