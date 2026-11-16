<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | CMS 文章发布回调处理器
// | callback_action = 'cms_publish'
// |
// | AI 返回的内容经解析后发布到 CMS 文章系统
// | callback_params 示例: {"catid": 196, "status": 1, "uid": 1}
// |
// | 职责划分（v2.1 拆分）：
// |   CmsPublishHandler  - 发布编排、校验、入库（本文件）
// |   ArticleParser      - AI 响应解析（JSON/Markdown/损坏格式）
// |   ContentCleaner     - 内容清洗、内链规范化、TOC 生成
// |   ImageGenerator     - 封面图 AI 生成
// |   MetadataGenerator  - 元数据 AI 补全
// +----------------------------------------------------------------------
namespace app\aimodule\service\handler;

use think\Db;
use app\aimodule\service\handler\cms\ArticleParser;
use app\aimodule\service\handler\cms\ContentCleaner;
use app\aimodule\service\handler\cms\ImageGenerator;
use app\aimodule\service\handler\cms\MetadataGenerator;

class CmsPublishHandler extends BaseCallbackHandler
{
    /** @var ArticleParser */
    protected $parser;

    /** @var ContentCleaner */
    protected $cleaner;

    /** @var ImageGenerator */
    protected $imageGen;

    /** @var MetadataGenerator */
    protected $metaGen;

    public function __construct()
    {
        $this->parser  = new ArticleParser();
        $this->cleaner = new ContentCleaner();
        $this->imageGen = new ImageGenerator();
        $this->metaGen  = new MetadataGenerator();
    }

    public static function getActionName()
    {
        return 'cms_publish';
    }

    public static function getActionLabel()
    {
        return '发布CMS文章';
    }

    /**
     * 执行 CMS 文章发布
     *
     * AI 返回的内容支持 JSON / Markdown 格式，包含:
     * title, content, meta_title, keywords, description, tags,
     * seo_summary, faq_json, image_prompt, toc
     */
    public function handle(array $params, $aiContent, $logId)
    {
        // 1. 解析 AI 响应
        $article = $this->parser->parse($aiContent);
        if (!$article || empty($article['title']) || empty($article['content'])) {
            return ['status' => 'error', 'message' => 'AI 响应解析失败，缺少 title 或 content'];
        }

        // 2. 清理正文中混入的元数据
        $article = $this->cleaner->cleanMetadataFromContent($article);

        // 3. 硬性必填校验：meta_title/keywords/faq_json 必须由 AI 生成，不做兜底
        $requiredMissing = [];
        if (empty($article['meta_title'])) $requiredMissing[] = 'meta_title';
        if (empty($article['keywords']))   $requiredMissing[] = 'keywords';
        if (empty($article['faq_json']))   $requiredMissing[] = 'faq_json';
        if ($requiredMissing) {
            return ['status' => 'error', 'message' => 'AI 未输出必需元数据: ' . implode('/', $requiredMissing) . '，任务失败，未发布文章'];
        }
        if (!is_array(@json_decode($article['faq_json'], true))) {
            return ['status' => 'error', 'message' => 'AI 输出的 faq_json 不是合法 JSON，任务失败，未发布文章'];
        }

        // 4. 规范化内链（补全域名为绝对URL，微信公众号需要）
        $logFn = function($msg) { $this->log('link_normalize.log', $msg); };
        $domain = $this->getSiteDomain();
        $article['content'] = $this->cleaner->normalizeInternalLinks($article['content'], $logFn, $domain);

        // 5. 发布参数
        $catid       = intval($params['catid'] ?? 0);
        $status      = intval($params['status'] ?? 1);
        $uid         = intval($params['uid'] ?? 1);
        $isOriginal  = intval($params['is_original'] ?? 0);
        $author      = trim($params['author'] ?? '') ?: $this->getSiteJc();
        $flag        = trim($params['flag'] ?? '4');
        $username    = $author; // username 与 author 保持一致

        if ($catid <= 0) {
            return ['status' => 'error', 'message' => 'callback_params 缺少 catid'];
        }

        $now = time();
        $title   = trim($article['title']);
        $content = $article['content'];

        // 6. 智能补全元数据：AI 未输出的可选字段通过轻量 AI 调用生成
        $missingFields = [];
        if (empty($article['tags']))         $missingFields[] = 'tags';
        if (empty($article['description']))  $missingFields[] = 'description';
        if (empty($article['seo_summary']))  $missingFields[] = 'seo_summary';
        if (empty($article['image_prompt'])) $missingFields[] = 'image_prompt';

        if (count($missingFields) >= 3) {
            $this->log('meta_debug.log', "AI 未输出元数据，缺失: " . implode(',', $missingFields));
            $metaLog = function($msg) { $this->log('meta_debug.log', $msg); };
            $generated = $this->metaGen->generate($title, $content, $metaLog);
            if ($generated) {
                foreach ($missingFields as $field) {
                    if (!empty($generated[$field])) {
                        $article[$field] = $generated[$field];
                    }
                }
                $this->log('meta_debug.log', "AI 补全成功: " . implode(',', array_keys(array_filter($generated))));
            } else {
                $this->log('meta_debug.log', "AI 补全失败，使用简单兜底");
            }
        }

        // 7. 最终兜底：仅对可选字段兜底（meta_title/keywords/faq_json 已硬性校验，不兜底）
        if (empty($article['description'])) {
            $article['description'] = mb_substr(strip_tags($content), 0, 150) . '...';
        }
        if (empty($article['tags'])) {
            $kws = array_map('trim', explode(',', $article['keywords']));
            $article['tags'] = implode(',', array_slice($kws, 0, 3));
        }
        if (empty($article['seo_summary'])) {
            $article['seo_summary'] = mb_substr(strip_tags($content), 0, 80) . '...';
        }

        // 7.5 兜底替换：AI 可能在正文/元数据中写了 {:web_site_jc} 或 {{web_site_jc}} 变量原文
        $siteJc = $this->getSiteJc();
        if ($siteJc !== '') {
            $content = str_replace(['{:web_site_jc}', '{{web_site_jc}}'], $siteJc, $content);
            $title   = str_replace(['{:web_site_jc}', '{{web_site_jc}}'], $siteJc, $title);
            foreach (['meta_title', 'keywords', 'description', 'tags', 'seo_summary'] as $f) {
                if (!empty($article[$f])) {
                    $article[$f] = str_replace(['{:web_site_jc}', '{{web_site_jc}}'], $siteJc, $article[$f]);
                }
            }
        }

        // 7.6 标签规范化：AI 输出的 `#标签`、「标签, 标签」等格式清洗为英文逗号串，保证 /tag/{标签} 能精确命中
        $article['tags'] = $this->cleaner->normalizeTags($article['tags']);

        // 8. 封面图生成
        $imgLog = function($msg) { $this->log('img_debug.log', $msg); };
        $imgResult = $this->imageGen->generate($article['image_prompt'] ?? '', $title, $imgLog);
        $thumbPath = $imgResult['path'];
        $imageCost = $imgResult['cost'];

        // 9. 构建入库数据
        $articleData = [
            'catid'       => $catid,
            'title'       => mb_substr($title, 0, 255),
            'meta_title'  => mb_substr($article['meta_title'], 0, 255),
            'keywords'    => mb_substr($article['keywords'], 0, 255),
            'description' => $article['description'],
            'tags'        => mb_substr($article['tags'], 0, 255),
            'uid'         => $uid,
            'username'    => $username,
            'sysadd'      => 1,
            'is_original' => $isOriginal,
            'author'      => mb_substr($author, 0, 50),
            'author_url'  => '',
            'inputtime'   => $now,
            'updatetime'  => $now,
            'status'      => $status,
            'listorder'   => 100,
            'flag'        => $flag,
            'thumb'       => $thumbPath,
            'url'         => '',
            'hits'        => 0,
        ];

        // 封面图插入正文第一行（Markdown 图片语法）
        if (!empty($thumbPath)) {
            $content = '![' . $title . '](' . $thumbPath . ')' . "\n\n" . $content;
        }

        // 附表数据
        $articleDataExt = [
            'content'       => htmlspecialchars(stripslashes($content)),
            'seo_summary'   => $article['seo_summary'],
            'faq_json'      => $article['faq_json'],
            'toc'           => !empty($article['toc']) ? $article['toc'] : $this->cleaner->generateToc($content),
        ];

        // 10. 入库
        try {
            $articleId = Db::name('article')->insertGetId($articleData);
            $articleDataExt['did'] = $articleId;
            Db::name('article_data')->insert($articleDataExt);
            Db::name('category')->where('id', $catid)->setInc('items');

            // 文章入库后登记标签关联（yzn_tags_content），否则 /tag/{标签} 页查不到本文
            if ($status) {
                $this->registerTags($articleData['tags'], $articleId, $catid);
            }

            $articleUrl = function_exists('buildContentUrl') ? buildContentUrl($catid, $articleId) : '';

            // IndexNow 推送
            if ($status && function_exists('indexnow_push') && function_exists('buildContentUrl')) {
                $pushUrl = buildContentUrl($catid, $articleId);
                if (strpos($pushUrl, '://') === false) {
                    $pushUrl = 'https://' . config('web_site_xtym') . $pushUrl;
                }
                @indexnow_push($pushUrl);
            }

            // 清理 CMS 缓存
            cache('Category', null);

            return [
                'status'      => 'success',
                'message'     => '文章发布成功',
                'article_id'  => $articleId,
                'article_url' => $articleUrl,
                'title'       => $articleData['title'],
                'image_cost'  => $imageCost,
            ];
        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => '文章发布失败: ' . $e->getMessage()];
        }
    }

    /**
     * 登记标签关联（yzn_tags + yzn_tags_content）
     * 后台发文经过 Cms::add() 自动登记，AI 发布是直写文章表，不补这一步标签页会是空列表
     * 失败只记日志，不能影响文章发布结果
     */
    protected function registerTags($tags, $articleId, $catid)
    {
        $keyword = array_values(array_filter(array_map('trim', explode(',', (string) $tags))));
        if (!$keyword || !$articleId || !$catid) {
            return;
        }
        try {
            $modelid = (int) Db::name('category')->where('id', $catid)->value('modelid');
            if ($modelid <= 0) {
                $this->log('tags_debug.log', "栏目 {$catid} 未配置 modelid，跳过标签登记");
                return;
            }
            model('cms/Tags')->addTag($keyword, $articleId, $catid, $modelid);
        } catch (\Throwable $e) {
            $this->log('tags_debug.log', '标签登记失败: ' . $e->getMessage());
        }
    }

    /**
     * 获取站点域名（含协议）
     * CLI/计划任务场景 request()->domain() 为空，回退读配置/缓存/数据库
     */
    protected function getSiteDomain(): string
    {
        $domain = (string) config('web_site_xtym');
        if ($domain === '') {
            if (class_exists('libs\Cache_factory')) {
                $cfg = cache('Config');
                $domain = is_array($cfg) ? ($cfg['web_site_xtym'] ?? '') : '';
            }
        }
        if ($domain === '') {
            $domain = (string) Db::name('config')->where('name', 'web_site_xtym')->value('value');
        }
        return $domain ? 'https://' . $domain : 'https://www.phpwc.com';
    }

    /**
     * 获取站点简称 web_site_jc（author 兜底用）
     * CLI/计划任务场景无 Config 行为，回退读缓存/数据库兼容
     */
    protected function getSiteJc(): string
    {
        $jc = (string) config('web_site_jc');
        if ($jc === '') {
            if (class_exists('libs\Cache_factory')) {
                $cfg = cache('Config');
                $jc = is_array($cfg) ? ($cfg['web_site_jc'] ?? '') : '';
            }
        }
        if ($jc === '') {
            $jc = (string) Db::name('config')->where('name', 'web_site_jc')->value('value');
        }
        return $jc;
    }
}
