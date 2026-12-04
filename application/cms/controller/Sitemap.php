<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 动态Sitemap生成控制器
// +----------------------------------------------------------------------
namespace app\cms\controller;

use app\common\library\TagCloud;
use think\Db;
use think\Response;

class Sitemap extends Cmsbase
{
    protected $noNeedLogin = ['*'];
    protected $noNeedRight = [];

    /**
     * 生成XML格式的Sitemap
     */
    public function index()
    {
        $domain = 'https://' . config('web_site_xtym');

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

        // 1. 首页
        $xml .= $this->buildUrl($domain . '/', date('Y-m-d'), 'daily', '1.0');

        // 2. 栏目页
        $categories = Db::name('category')->where('status', 1)->field('id,catname,url,listorder')->order('listorder asc')->select();
        foreach ($categories as $cat) {
            $catUrl = (!empty($cat['url']) && strpos($cat['url'], 'http') === 0) ? $cat['url'] : $domain . '/lists/' . $cat['id'];
            $xml .= $this->buildUrl($catUrl, date('Y-m-d'), 'weekly', '0.8');
        }

        // 3. 文章页（取最近5000篇已发布文章，含缩略图用于Image Sitemap）
        $articles = Db::name('article')
            ->where('status', 1)
            ->field('id,catid,url,updatetime,inputtime,thumb')
            ->order('updatetime desc')
            ->limit(5000)
            ->select();

        foreach ($articles as $art) {
            if (!empty($art['url']) && strpos($art['url'], 'http') === 0) {
                $artUrl = $art['url'];
            } else {
                $artUrl = $domain . '/shows/' . $art['catid'] . '/' . $art['id'];
            }
            $lastmod = $art['updatetime'] ? date('Y-m-d', $art['updatetime']) : date('Y-m-d', $art['inputtime']);
            $image = !empty($art['thumb']) ? get_file_path($art['thumb']) : '';
            // 确保图片URL为绝对路径（Google Image Sitemap要求）
            if (!empty($image) && strpos($image, '://') === false) {
                $image = $domain . $image;
            }
            $xml .= $this->buildUrl($artUrl, $lastmod, 'weekly', '0.6', $image);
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
            $xml .= $this->buildUrl($domain . '/skill', date('Y-m-d'), 'weekly', '0.8');
        }
        foreach ($skills as $skill) {
            $mark = trim((string) $skill['mark']);
            if ($mark === '') {
                continue;
            }
            $ts      = $skill['update_time'] ?: $skill['create_time'];
            $lastmod = $ts ? date('Y-m-d', (int) $ts) : date('Y-m-d');
            $xml .= $this->buildUrl($domain . '/skill/' . $mark, $lastmod, 'weekly', '0.7');
        }

        // 5. 标签聚合页（/tag 已下线，统一指向搜索入口）
        $tags = TagCloud::rank(500);
        foreach ($tags as $tag) {
            $tagUrl = $domain . '/search?type=whole&keyword=' . rawurlencode($tag['tag']);
            $xml .= $this->buildUrl($tagUrl, date('Y-m-d'), 'weekly', '0.4');
        }

        $xml .= '</urlset>';

        return Response::create($xml, 'xml')->contentType('application/xml');
    }

    /**
     * 构建单个URL节点（支持 Image Sitemap 扩展）
     */
    private function buildUrl($loc, $lastmod, $changefreq, $priority, $image = '')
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
     * RSS Feed - RSS 2.0 格式内容订阅
     */
    public function feed()
    {
        $domain = 'https://' . config('web_site_xtym');
        $siteName = config('web_site_jc') ?: config('web_site_xtname');
        $siteDesc = config('web_site_ms') ?: '';

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">' . "\n";
        $xml .= '<channel>' . "\n";
        $xml .= '  <title>' . htmlspecialchars($siteName) . '</title>' . "\n";
        $xml .= '  <link>' . $domain . '</link>' . "\n";
        $xml .= '  <description>' . htmlspecialchars($siteDesc) . '</description>' . "\n";
        $xml .= '  <language>zh-cn</language>' . "\n";
        $xml .= '  <lastBuildDate>' . date('r') . '</lastBuildDate>' . "\n";
        $xml .= '  <atom:link href="' . $domain . '/feed" rel="self" type="application/rss+xml"/>' . "\n";

        $articles = Db::name('article')
            ->where('status', 1)
            ->field('id,catid,title,url,description,updatetime,inputtime')
            ->order('updatetime desc')
            ->limit(50)
            ->select();

        foreach ($articles as $art) {
            if (!empty($art['url']) && strpos($art['url'], 'http') === 0) {
                $artUrl = $art['url'];
            } else {
                $artUrl = $domain . '/shows/' . $art['catid'] . '/' . $art['id'];
            }
            $pubDate = date('r', $art['updatetime'] ?: $art['inputtime']);
            $desc = htmlspecialchars($art['description'] ?: $art['title']);

            $xml .= '  <item>' . "\n";
            $xml .= '    <title>' . htmlspecialchars($art['title']) . '</title>' . "\n";
            $xml .= '    <link>' . htmlspecialchars($artUrl) . '</link>' . "\n";
            $xml .= '    <description>' . $desc . '</description>' . "\n";
            $xml .= '    <pubDate>' . $pubDate . '</pubDate>' . "\n";
            $xml .= '    <guid>' . htmlspecialchars($artUrl) . '</guid>' . "\n";
            $xml .= '  </item>' . "\n";
        }

        $xml .= '</channel>' . "\n";
        $xml .= '</rss>';

        return Response::create($xml, 'xml')->contentType('application/rss+xml; charset=utf-8');
    }

    /**
     * llms-full.txt - AI 搜索引擎完整内容索引（Markdown格式）
     */
    public function llmsfull()
    {
        $domain = 'https://' . config('web_site_xtym');
        $siteName = config('web_site_jc') ?: config('web_site_xtname');

        $output = "# {$siteName} - 完整内容索引\n\n";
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
                ? $cat['url'] : $domain . '/lists/' . $cat['id'];
            $output .= "- [{$cat['catname']}]({$catUrl})";
            if (!empty($cat['description'])) {
                $output .= " - {$cat['description']}";
            }
            $output .= "\n";
        }

        // 最新文章列表（最多200篇，避免文件过大）
        $output .= "\n## 最新文章\n\n";
        $articles = Db::name('article')
            ->where('status', 1)
            ->field('id,catid,title,url,description,updatetime,inputtime')
            ->order('updatetime desc')
            ->limit(200)
            ->select();
        foreach ($articles as $art) {
            if (!empty($art['url']) && strpos($art['url'], 'http') === 0) {
                $artUrl = $art['url'];
            } else {
                $artUrl = $domain . '/shows/' . $art['catid'] . '/' . $art['id'];
            }
            $date = $art['updatetime'] ? date('Y-m-d', $art['updatetime']) : date('Y-m-d', $art['inputtime']);
            $desc = !empty($art['description']) ? ' | ' . mb_substr(strip_tags($art['description']), 0, 100) : '';
            $output .= "- [{$art['title']}]({$artUrl}){$desc} ({$date})\n";
        }

        return Response::create($output, 'txt')->contentType('text/plain; charset=utf-8');
    }
}
