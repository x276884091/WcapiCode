<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | SEO静态文件生成器（sitemap.xml / rss.xml / llms.txt / llms-full.txt）
// +----------------------------------------------------------------------
namespace app\seotool\library;

use think\Db;

class SeoFileGenerator
{
    // 站点描述兜底文案：yzn_config 未配置 web_site_ms 时使用，避免 RSS/llms 描述为空
    const DEFAULT_DESC = 'API 聚合接口平台，提供身份核验、物流查询、图像识别、数据查询、生活服务等 API 服务，统一接入、按需计费、开发者友好。';

    protected $domain;
    protected $siteName;
    protected $siteDesc;
    protected $publicPath;

    public function __construct()
    {
        // CLI/计划任务下 Config 行为未加载，config() 可能为空；
        // 空域名会生成 https:///shows/... 这类坏 URL 并覆盖线上正确文件，必须三级兜底
        $host = $this->configValue('web_site_xtym');
        $this->domain = 'https://' . ($host !== '' ? $host : 'www.phpwc.com');

        $siteName = $this->configValue('web_site_jc');
        if ($siteName === '') {
            $siteName = $this->configValue('web_site_xtname');
        }
        $this->siteName = $siteName !== '' ? $siteName : '网程聚合API';

        // web_site_ms 未配置时用兜底描述，否则 RSS channel 的 <description> 为空（RSS 2.0 必填）
        $siteDesc = $this->configValue('web_site_ms');
        $this->siteDesc   = $siteDesc !== '' ? $siteDesc : self::DEFAULT_DESC;
        $this->publicPath = realpath(ROOT_PATH) . DS . 'public' . DS;
    }

    /**
     * 读取站点配置：config() → cache('Config') → yzn_config 表
     * CLI 场景无 Config 行为，不兜底会产出坏域名并把线上文件覆盖成废数据
     */
    protected function configValue($name)
    {
        $val = (string) config($name);
        if ($val !== '') {
            return $val;
        }
        if (class_exists('libs\Cache_factory')) {
            $cfg = cache('Config');
            if (is_array($cfg) && isset($cfg[$name]) && $cfg[$name] !== '') {
                return (string) $cfg[$name];
            }
        }
        return (string) Db::name('config')->where('name', $name)->value('value');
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

        // 1. 首页 + 核心入口页（接口市场 / 文档中心 / 关于）
        // 不写 lastmod：这些页面由全站内容汇总而来，填「当天」等于每次生成都在报假变更
        foreach (['/' => ['daily', '1.0'], '/docs' => ['daily', '0.9'], '/doc' => ['weekly', '0.8'], '/about' => ['monthly', '0.5']] as $path => $meta) {
            $xml .= $this->buildSitemapUrl($this->domain . $path, '', $meta[0], $meta[1]);
            $urlCount++;
        }

        // 2. 栏目页
        $categories = Db::name('category')->where('status', 1)->field('id,catname,url,listorder')->order('listorder asc')->select();
        foreach ($categories as $cat) {
            $catUrl = (!empty($cat['url']) && strpos($cat['url'], 'http') === 0) ? $cat['url'] : $this->domain . '/lists/' . $cat['id'];
            $xml .= $this->buildSitemapUrl($catUrl, '', 'weekly', '0.8');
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
            $xml .= $this->buildSitemapUrl($this->domain . '/skill', '', 'weekly', '0.8');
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

        // 5. API 接口详情页（/docs/api/{jk_mark}，站内核心内容，此前整批缺失）
        // 不写 lastmod：getapi_product.update_time 每次全量同步都会被刷新，填它等于每天报全站变更
        $products = [];
        try {
            $products = Db::name('getapi_product')
                ->where('status', 1)
                ->where('jk_mark', '<>', '')
                ->field('jk_mark')
                ->order('id desc')
                ->select();
        } catch (\Exception $e) {
            $products = [];
        }
        foreach ($products as $product) {
            $mark = trim((string) $product['jk_mark']);
            if ($mark === '') {
                continue;
            }
            $xml .= $this->buildSitemapUrl($this->domain . '/docs/api/' . rawurlencode($mark), '', 'weekly', '0.8');
            $urlCount++;
        }

        // 6. API 分类页（/docs/c{code}，只收「有上线产品」的分类，与 llms.txt 口径一致）
        $catCodes = [];
        try {
            $enabledCatIds = Db::name('getapi_product')
                ->where('status', 1)
                ->group('category_id')
                ->column('category_id');
            if (!empty($enabledCatIds)) {
                $catCodes = Db::name('getapi_category')
                    ->where('status', 1)
                    ->where('id', 'in', $enabledCatIds)
                    ->field('code')
                    ->order('listorder desc, id asc')
                    ->select();
            }
        } catch (\Exception $e) {
            $catCodes = [];
        }
        foreach ($catCodes as $cat) {
            $code = trim((string) $cat['code']);
            if ($code === '') {
                continue;
            }
            $xml .= $this->buildSitemapUrl($this->domain . '/docs/c' . rawurlencode($code), '', 'weekly', '0.8');
            $urlCount++;
        }

        // 说明：搜索结果页（/search?keyword=）不列入 sitemap —— 参数页无独立价值且自身已 noindex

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

        // 核心入口
        $output .= "## 核心页面\n\n";
        $output .= "- [API 接口市场]({$this->domain}/docs)";
        $output .= " - 站内全部 API 接口分类入口\n";
        $output .= "- [API 文档中心]({$this->domain}/doc)";
        $output .= " - key 获取、鉴权、多语言调用示例、MCP 接入、错误码与计费规则\n";
        $output .= "- [关于我们]({$this->domain}/about)\n";

        // API 接口清单（站内核心内容，供 AI 引擎直接引用）
        $output .= "\n## API 接口\n\n";
        $products = [];
        try {
            $products = Db::name('getapi_product')
                ->where('status', 1)
                ->where('jk_mark', '<>', '')
                ->field('name,jk_mark,description')
                ->order('id desc')
                ->select();
        } catch (\Exception $e) {
            $products = [];
        }
        foreach ($products as $product) {
            $mark = trim((string) $product['jk_mark']);
            if ($mark === '') {
                continue;
            }
            $output .= "- [{$product['name']}]({$this->domain}/docs/api/" . rawurlencode($mark) . ")";
            $desc = trim(strip_tags((string) $product['description']));
            if ($desc !== '') {
                $output .= ' | ' . mb_substr($desc, 0, 100);
            }
            $output .= "\n";
        }

        // 栏目列表
        $output .= "\n## 栏目列表\n\n";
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

        // Skill 技能包（与 sitemap 的 /skill 收录口径一致）
        $output .= "\n## Skill 技能包\n\n";
        $output .= "- [Skill 技能包大厅]({$this->domain}/skill) - AI Agent 技能包市场，安装指南见 /install/skillhub.md\n";
        $skills = [];
        try {
            $skills = Db::name('skill_list')
                ->where('status', 1)
                ->field('name,mark,description')
                ->order('listorder desc, id desc')
                ->select();
        } catch (\Exception $e) {
            $skills = [];
        }
        foreach ($skills as $skill) {
            $mark = trim((string) $skill['mark']);
            if ($mark === '') {
                continue;
            }
            $output .= "- [{$skill['name']}]({$this->domain}/skill/" . rawurlencode($mark) . ')';
            $desc = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $skill['description'])));
            if ($desc !== '') {
                $output .= ' | ' . mb_substr($desc, 0, 100);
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
     * 生成 llms.txt（AI 爬虫用的精简站点索引）
     * 与 llms-full.txt 分工：本文件只放核心入口 + 分类 + 热门接口 + 最新文章，
     * 结构部分由 DB 自动汇总，接入/抓取说明为固定文案，保持「短索引」定位。
     * @return array ['items' => int, 'size' => string]
     */
    public function generateLlmsIndex()
    {
        $siteDesc = $this->siteDesc;

        $links  = 0;
        $output = "# {$this->siteName}\n\n";
        $output .= "> {$siteDesc}\n";
        $output .= "> 站点：{$this->domain} | 更新：" . date('Y-m-d') . "\n\n";

        // 1. 核心页面（固定入口，与 sitemap 口径一致）
        $output .= "## 核心页面\n\n";
        $core = [
            '/docs'   => ['API 接口市场', '按分类浏览全部 API 接口，每个接口有独立详情页'],
            '/doc'    => ['开发者文档中心', 'key 获取、鉴权方式、多语言调用示例、MCP 接入、错误码与计费规则'],
            '/mcp'    => ['MCP 服务端点', 'JSON-RPC 2.0，凭证与 API 同一套'],
            '/skill'  => ['Skill 技能包大厅', 'AI Agent 技能包市场，安装指南见 /install/skillhub.md'],
            '/search' => ['全站搜索', '参数 type=whole|api|skill|article、keyword=关键词；旧标签页 /tag/{标签} 已 301 至此'],
            '/about'  => ['关于我们', '站点与服务介绍'],
        ];
        foreach ($core as $path => $meta) {
            $output .= "- [{$meta[0]}]({$this->domain}{$path}): {$meta[1]}\n";
            $links++;
        }
        $output .= "- 接口详情 `/docs/api/{jk_mark}`、技能详情 `/skill/{mark}`、文章详情 `/shows/{栏目ID}/{文章ID}`、栏目列表 `/lists/{栏目ID}`\n";

        // 2. API 分类入口
        $categories = Db::name('getapi_category')
            ->where('status', 1)
            ->field('id,name,code,desc,listorder')
            ->order('listorder desc, id asc')
            ->select();
        $nonEmptyCatIds = Db::name('getapi_product')
            ->where('status', 1)
            ->group('category_id')
            ->column('category_id');
        if (!empty($categories)) {
            $output .= "\n## API 分类\n\n";
            foreach ($categories as $cat) {
                if (!in_array($cat['id'], $nonEmptyCatIds)) {
                    continue;
                }
                $code = trim((string) $cat['code']);
                if ($code === '') {
                    continue;
                }
                $output .= "- [{$cat['name']}]({$this->domain}/docs/c" . rawurlencode($code) . ')';
                $desc = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $cat['desc'])));
                $output .= $desc !== '' ? ": {$desc}\n" : "\n";
                $links++;
            }
        }

        // 3. 热门接口（调用量降序；线上 is_hot 全为 0，不用它）
        $output .= "\n## 热门接口\n\n";
        $products = Db::name('getapi_product')
            ->where('status', 1)
            ->where('jk_mark', '<>', '')
            ->field('name,jk_mark,description')
            ->order('call_count desc, id desc')
            ->limit(12)
            ->select();
        foreach ($products as $product) {
            $mark = trim((string) $product['jk_mark']);
            if ($mark === '') {
                continue;
            }
            $output .= "- [{$product['name']}]({$this->domain}/docs/api/" . rawurlencode($mark) . ')';
            $desc = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $product['description'])));
            if ($desc !== '') {
                $output .= ': ' . (mb_strlen($desc) > 60 ? mb_substr($desc, 0, 60) . '…' : $desc);
            }
            $output .= "\n";
            $links++;
        }

        // 4. 最新文章
        $output .= "\n## 最新文章\n\n";
        $articles = Db::name('article')
            ->where('status', 1)
            ->field('id,catid,title,url,updatetime,inputtime')
            ->order('updatetime desc')
            ->limit(10)
            ->select();
        foreach ($articles as $art) {
            $date = $art['updatetime'] ?: $art['inputtime'];
            $output .= "- [{$art['title']}]({$this->buildArticleUrl($art)})";
            $output .= $date ? ' (' . date('Y-m-d', (int) $date) . ")\n" : "\n";
            $links++;
        }

        // 5. 发现方式（固定）
        $output .= "\n## 发现方式\n\n";
        $output .= "- Sitemap: {$this->domain}/sitemap.xml\n";
        $output .= "- 完整内容索引: {$this->domain}/llms-full.txt\n";
        $output .= "- RSS: {$this->domain}/rss.xml\n";

        // 6. 抓取与接入说明（固定文案，保留人工维护口径）
        $output .= "\n## 抓取与接入说明\n\n";
        $output .= "- 接口详情页包含完整参数、返回字段与多语言代码示例，可直接用于索引与引用\n";
        $output .= "- 鉴权：主 key（appkey）与副 key（dep_key）平权，API 与 MCP 通用；凭证只用 Authorization: Bearer 头（首选）或 URL ?appkey=，无需签名；业务参数一律 JSON body\n";
        $output .= "- 旧的 MD5 签名、X-AppKey 头与 POST 表单 appkey 均已下线，相关旧页一律 301，请勿再索引\n";
        $output .= "- 文章详情页含完整正文；文章底部标签链接指向 /search 的主题关联结果\n";
        $output .= "- 建议每周至少抓取一次 sitemap 获取最新内容\n";

        $file = $this->publicPath . 'llms.txt';
        file_put_contents($file, $output);

        return ['items' => $links, 'size' => $this->formatSize(strlen($output))];
    }

    /**
     * 获取文件状态信息
     * @return array
     */
    public function getFileStatus()
    {
        $files = [
            'sitemap'    => $this->publicPath . 'sitemap.xml',
            'rss'        => $this->publicPath . 'rss.xml',
            'llms_index' => $this->publicPath . 'llms.txt',
            'llms'       => $this->publicPath . 'llms-full.txt',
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
        // lastmod 留空表示「无可靠修改时间」，宁缺勿造：假日期会让搜索引擎逐步忽略该字段
        $lastmodTag = $lastmod !== '' ? "    <lastmod>{$lastmod}</lastmod>\n" : '';
        $url = "  <url>\n    <loc>{$loc}</loc>\n{$lastmodTag}    <changefreq>{$changefreq}</changefreq>\n    <priority>{$priority}</priority>\n";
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
