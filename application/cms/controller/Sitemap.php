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

use think\Db;
use think\Response;

/**
 * RSS Feed 控制器
 *
 * 说明：sitemap.xml / rss.xml / llms.txt / llms-full.txt 四个静态文件统一由
 * app\seotool\library\SeoFileGenerator + php think SeoTool build 生成（落 public/），
 * 本控制器只保留 /feed 动态订阅；原有的 index()/llmsfull() 与生成器重复且无路由，已删除。
 */
class Sitemap extends Cmsbase
{
    protected $noNeedLogin = ['*'];
    protected $noNeedRight = [];

    /**
     * RSS Feed - RSS 2.0 格式内容订阅
     */
    public function feed()
    {
        $domain = 'https://' . config('web_site_xtym');
        $siteName = config('web_site_jc') ?: config('web_site_xtname');
        $siteDesc = config('web_site_ms') ?: \app\seotool\library\SeoFileGenerator::DEFAULT_DESC;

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

        // TP5.1 的 contentType() 会自动追加 "; charset=utf-8"，这里不能再手写 charset，否则出现双 charset
        return Response::create($xml, 'xml')->contentType('application/rss+xml');
    }
}
