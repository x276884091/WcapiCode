<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: phpwc
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 公众号图文同步核心业务逻辑
// | 职责：Markdown→HTML 转换、图片上传到微信、草稿创建/发布
// +----------------------------------------------------------------------
namespace app\wechatgzh\library;

use app\cms\library\ArticleSchema;
use think\Db;
use think\facade\Log;

class ArticleSync
{
    /** 微信图文正文最大字符数 */
    const MAX_CONTENT_LENGTH = 20000;

    /** 单次最多图文篇数 */
    const MAX_ARTICLES = 8;

    /** 公众号平台标识：写在 yzn_article.sync_website 里做去重 */
    const PLATFORM_GZH = ArticleSchema::PLATFORM_GZH;

    /**
     * 获取绑定栏目下可同步的文章列表
     * 口径：已发布 + 有封面 + sync_website 不含 gzh（尚未发到公众号）
     * @param string $bindCatids 绑定的栏目ID，逗号分隔
     * @param int $limit 最多返回条数
     * @return array
     */
    public static function getAvailableArticles($bindCatids, $limit = 20)
    {
        if (empty($bindCatids)) {
            return [];
        }
        $catids = array_filter(array_map('intval', explode(',', $bindCatids)));
        if (empty($catids)) {
            return [];
        }

        $where = [
            ['catid', 'in', $catids],
            ['status', '=', 1],
            // 无封面无法创建公众号草稿，直接在列表层过滤，避免勾选后整批失败
            ['thumb', '<>', ''],
        ];

        // 唯一去重口径：sync_website 是否含 gzh，不再叠加同步记录兜底
        $result = Db::name('article')
            ->where($where)
            ->whereRaw("(sync_website = '' OR FIND_IN_SET('" . self::PLATFORM_GZH . "', sync_website) = 0)")
            ->field('id,catid,title,thumb,description,inputtime,sync_website')
            ->order('inputtime desc, id desc')
            ->limit($limit)
            ->select();
        // ThinkPHP 5.1 select() 可能返回数组或Collection，统一转数组
        if (is_object($result) && method_exists($result, 'toArray')) {
            return $result->toArray();
        }
        return is_array($result) ? $result : [];
    }

    /**
     * 将本站文章转为微信草稿并创建
     * 创建成功后把这些文章标记为已发布到公众号（sync_website 追加 gzh）
     * @param array $articleIds 本站文章ID数组
     * @return array ['media_id' => string, 'article_ids' => array] 或抛出异常
     * @throws \Exception
     */
    public static function createDraft(array $articleIds)
    {
        if (empty($articleIds)) {
            throw new \Exception('请至少选择一篇文章');
        }
        if (count($articleIds) > self::MAX_ARTICLES) {
            throw new \Exception('最多支持' . self::MAX_ARTICLES . '篇图文');
        }

        $app = WeChatFactory::app();
        $articles = [];
        $usedIds  = [];

        foreach ($articleIds as $aid) {
            $aid     = intval($aid);
            $article = self::buildWxArticle($aid, $app);
            if ($article) {
                $articles[] = $article;
                $usedIds[]  = $aid;
            }
        }

        if (empty($articles)) {
            throw new \Exception('没有有效的文章可同步');
        }

        // 调用微信草稿API
        $result = $app->draft->add(['articles' => $articles]);
        $result = is_array($result) ? $result : (array)$result;

        if (!empty($result['errcode']) && $result['errcode'] != 0) {
            throw new \Exception('创建草稿失败：' . ($result['errmsg'] ?? '未知错误'));
        }

        // 草稿已进公众号草稿箱，标记去重（其他平台标记原样保留）
        self::markSyncWebsite($usedIds, self::PLATFORM_GZH);

        $result['article_ids'] = $usedIds;
        return $result;
    }

    /**
     * 给文章追加平台标记（sync_website，逗号分隔，幂等）
     * @param array  $articleIds
     * @param string $platform
     * @return int 实际更新的文章数
     */
    public static function markSyncWebsite(array $articleIds, $platform)
    {
        return self::updateSyncWebsite($articleIds, $platform, true);
    }

    /**
     * 移除文章的平台标记（sync_website，幂等）
     * @param array  $articleIds
     * @param string $platform
     * @return int 实际更新的文章数
     */
    public static function unmarkSyncWebsite(array $articleIds, $platform)
    {
        return self::updateSyncWebsite($articleIds, $platform, false);
    }

    /**
     * 批量维护 sync_website 标记
     * @param array  $articleIds
     * @param string $platform
     * @param bool   $add true=追加 false=移除
     * @return int
     */
    protected static function updateSyncWebsite(array $articleIds, $platform, $add)
    {
        $ids = array_values(array_filter(array_map('intval', $articleIds)));
        if (empty($ids)) {
            return 0;
        }
        $rows     = Db::name('article')->where('id', 'in', $ids)->column('id,sync_website');
        $affected = 0;
        foreach ($rows as $id => $raw) {
            $list    = array_filter(array_map('trim', explode(',', (string) $raw)));
            $hasIt   = in_array($platform, $list, true);
            if ($add === $hasIt) {
                continue;
            }
            $list = $add ? array_merge($list, [$platform]) : array_values(array_diff($list, [$platform]));
            Db::name('article')->where('id', $id)->update(['sync_website' => implode(',', $list)]);
            $affected++;
        }
        return $affected;
    }

    /**
     * 构建单篇微信图文数据
     * @param int $articleId 本站文章ID
     * @param \EasyWeChat\OfficialAccount\Application $app
     * @return array|null
     */
    protected static function buildWxArticle($articleId, $app)
    {
        $info = Db::name('article')->where('id', $articleId)->find();
        if (!$info || $info['status'] != 1) {
            return null;
        }
        // 已发布到公众号的直接跳过，避免重复建草稿（去重口径与列表一致）
        if (ArticleSchema::hasPlatform(isset($info['sync_website']) ? $info['sync_website'] : '', self::PLATFORM_GZH)) {
            return null;
        }

        // 获取正文（附表）
        $data = Db::name('article_data')->where('did', $articleId)->find();
        $rawContent = $data ? $data['content'] : '';

        // Markdown → HTML
        $html = self::markdownToHtml($rawContent);

        // HTML 清洗
        $html = self::sanitizeHtml($html);

        // 样式内联化（对齐原文 .neirong 视觉风格）
        $html = self::inlineStyles($html);

        // 上传正文图片
        $html = self::uploadContentImages($html, $app);

        // 长度限制
        if (mb_strlen($html) > self::MAX_CONTENT_LENGTH) {
            $html = mb_substr($html, 0, self::MAX_CONTENT_LENGTH - 100) . '<p>...（内容过长已截断）</p>';
        }

        // 封面图
        $thumbMediaId = self::uploadThumbImage($info, $html, $app);

        // 标题限制32字
        $title = mb_substr($info['title'], 0, 32);

        // 摘要
        $digest = !empty($info['description']) ? mb_substr($info['description'], 0, 120) : '';

        $item = [
            'title'              => $title,
            'author'             => '',
            'digest'             => $digest,
            'content'            => $html,
            'content_source_url' => 'https://' . self::getSiteDomain() . '/shows/' . $info['catid'] . '/' . $info['id'],
            'thumb_media_id'     => $thumbMediaId,
            'need_open_comment'  => 1,
            'only_fans_can_comment' => 0,
        ];

        return $item;
    }

    /**
     * Markdown 转 HTML
     * @param string $raw 数据库中的原始内容（htmlspecialchars编码）
     * @return string HTML
     */
    protected static function markdownToHtml($raw)
    {
        if (empty($raw)) {
            return '<p>（正文为空）</p>';
        }
        $decoded = htmlspecialchars_decode($raw);

        // 检测是否已经是 HTML 格式（包含较多HTML标签则直通）
        $tagCount = substr_count($decoded, '<p') + substr_count($decoded, '<div') + substr_count($decoded, '<h');
        if ($tagCount > 3) {
            // 已是 HTML，直接返回
            return $decoded;
        }

        // 使用项目自带的 Markdown 解析器
        $parser = new \util\Parser();
        $parser->enableHtml(true);
        return $parser->makeHtml($decoded);
    }

    /**
     * HTML 清洗：移除微信不支持的标签和属性
     * @param string $html
     * @return string
     */
    protected static function sanitizeHtml($html)
    {
        // 移除 script 标签及其内容
        $html = preg_replace('#<script[^>]*>.*?</script>#is', '', $html);
        // 移除 iframe/object/embed 标签
        $html = preg_replace('#<(iframe|object|embed|form|input|textarea|select|button)[^>]*>.*?</\\1>#is', '', $html);
        $html = preg_replace('#<(iframe|object|embed|form|input|textarea|select|button)[^>]*/?>#is', '', $html);
        // 移除 style 标签（保留内联样式）
        $html = preg_replace('#<style[^>]*>.*?</style>#is', '', $html);
        // 移除所有 on* 事件属性（onclick, onload, onerror 等）
        $html = preg_replace('#\s+on\w+\s*=\s*["\'][^"\']*["\']#i', '', $html);
        $html = preg_replace('#\s+on\w+\s*=\s*\S+#i', '', $html);
        // 移除 javascript: 协议链接
        $html = preg_replace('#href\s*=\s*["\']?\s*javascript:[^"\'>\s]*["\']?#i', 'href="#"', $html);

        return $html;
    }

    /**
     * 将样式内联化（微信图文不支持外部CSS，必须用inline style）
     * 对齐原文 .neirong 的视觉风格
     * @param string $html
     * @return string
     */
    protected static function inlineStyles($html)
    {
        // 外层容器样式
        $html = '<section style="font-size:16px;line-height:1.8;color:#333;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',\'PingFang SC\',\'Hiragino Sans GB\',\'Microsoft YaHei\',sans-serif;word-break:break-word;">' . $html . '</section>';

        // h1 样式
        $html = preg_replace('#<h1([^>]*)>#i',
            '<h1$1 style="font-size:24px;font-weight:600;color:#1a1a1a;line-height:1.4;margin:36px 0 16px;">',
            $html);

        // h2 样式（带左侧蓝色边框）
        $html = preg_replace('#<h2([^>]*)>#i',
            '<h2$1 style="font-size:20px;font-weight:600;color:#1a1a1a;line-height:1.4;margin:36px 0 16px;padding-left:12px;border-left:4px solid #1677ff;">',
            $html);

        // h3 样式
        $html = preg_replace('#<h3([^>]*)>#i',
            '<h3$1 style="font-size:18px;font-weight:600;color:#1a1a1a;line-height:1.4;margin:28px 0 14px;">',
            $html);

        // h4 样式（带左侧蓝色边框，原文主要用h4作为小节标题）
        $html = preg_replace('#<h4([^>]*)>#i',
            '<h4$1 style="font-size:19px;font-weight:600;color:#1a1a1a;line-height:1.4;margin:32px 0 15px;padding-left:12px;border-left:4px solid #1677ff;">',
            $html);

        // h5 样式
        $html = preg_replace('#<h5([^>]*)>#i',
            '<h5$1 style="font-size:17px;font-weight:600;color:#1a1a1a;line-height:1.4;margin:24px 0 12px;">',
            $html);

        // h6 样式
        $html = preg_replace('#<h6([^>]*)>#i',
            '<h6$1 style="font-size:15px;font-weight:600;color:#555;line-height:1.4;margin:20px 0 10px;">',
            $html);

        // p 段落样式
        $html = preg_replace('#<p([^>]*)>#i',
            '<p$1 style="font-size:16px;text-align:justify;margin:0 0 16px;line-height:1.8;">',
            $html);

        // strong 加粗样式
        $html = preg_replace('#<strong([^>]*)>#i',
            '<strong$1 style="font-weight:600;color:#1a1a1a;">',
            $html);

        // b 标签（同strong）
        $html = preg_replace('#<b([^>]*)>#i',
            '<b$1 style="font-weight:600;color:#1a1a1a;">',
            $html);

        // a 链接样式
        $html = preg_replace('#<a([^>]*)>#i',
            '<a$1 style="color:#1677ff;text-decoration:none;">',
            $html);

        // blockquote 引用样式
        $html = preg_replace('#<blockquote([^>]*)>#i',
            '<blockquote$1 style="margin:20px 0;padding:12px 20px;border-left:3px solid #1677ff;background:#f0f5ff;border-radius:0 8px 8px 0;font-size:15px;color:#555;line-height:1.7;">',
            $html);

        // hr 分隔线样式
        $html = preg_replace('#<hr([^>]*)/?>#i',
            '<hr$1 style="border:none;border-top:1px solid #e8e8e8;margin:28px 0;"/>',
            $html);

        // img 图片样式
        $html = preg_replace('#<img([^>]+)/?>#i',
            '<img$1 style="max-width:100%;margin:10px 0;border-radius:8px;display:block;"/>',
            $html);

        // table 样式
        $html = preg_replace('#<table([^>]*)>#i',
            '<table$1 style="border-collapse:collapse;width:100%;margin:24px 0;font-size:15px;line-height:1.6;">',
            $html);

        // th 表头样式
        $html = preg_replace('#<th([^>]*)>#i',
            '<th$1 style="background:#e6f4ff;color:#0958d9;font-weight:600;text-align:left;border:1px solid #bae0ff;padding:12px 16px;">',
            $html);

        // td 单元格样式
        $html = preg_replace('#<td([^>]*)>#i',
            '<td$1 style="border:1px solid #e8eef7;padding:11px 16px;color:#444;">',
            $html);

        // ul 无序列表样式
        $html = preg_replace('#<ul([^>]*)>#i',
            '<ul$1 style="margin:0 0 16px;padding-left:24px;">',
            $html);

        // ol 有序列表样式
        $html = preg_replace('#<ol([^>]*)>#i',
            '<ol$1 style="margin:0 0 16px;padding-left:24px;">',
            $html);

        // li 列表项样式
        $html = preg_replace('#<li([^>]*)>#i',
            '<li$1 style="margin-bottom:8px;line-height:1.8;">',
            $html);

        return $html;
    }

    /**
     * 上传正文中的图片到微信，并替换URL
     * @param string $html
     * @param \EasyWeChat\OfficialAccount\Application $app
     * @return string
     */
    protected static function uploadContentImages($html, $app)
    {
        return preg_replace_callback('#<img[^>]+src=["\']([^"\']+)["\']#i', function ($matches) use ($app) {
            $originalUrl = $matches[1];
            try {
                $wxUrl = self::uploadOneImage($originalUrl, $app);
                if ($wxUrl) {
                    return str_replace($originalUrl, $wxUrl, $matches[0]);
                }
            } catch (\Exception $e) {
                Log::write('图文同步-图片上传失败[' . $originalUrl . ']: ' . $e->getMessage(), 'warning');
            }
            return $matches[0];
        }, $html);
    }

    /**
     * 上传单张图片到微信图文素材
     * @param string $url 图片URL或本地路径
     * @param \EasyWeChat\OfficialAccount\Application $app
     * @return string|null 微信URL或null
     */
    protected static function uploadOneImage($url, $app)
    {
        $tempFile = null;

        try {
            // 下载远程图片到临时文件
            if (strpos($url, 'http') === 0) {
                $tempFile = tempnam(sys_get_temp_dir(), 'wx_img_');
                $imgData = @file_get_contents($url);
                if ($imgData === false) {
                    return null;
                }
                file_put_contents($tempFile, $imgData);
            } else {
                // 本地文件（去除查询参数）
                $localPath = strtok($url, '?');
                $tempFile = rtrim(ROOT_PATH, '/\\') . '/public' . $localPath;
                if (!is_file($tempFile)) {
                    return null;
                }
            }

            // 检查文件大小，超过 900KB 则压缩
            $fileSize = filesize($tempFile);
            if ($fileSize > 900 * 1024) {
                $tempFile = self::compressImage($tempFile);
            }

            // 调用 EasyWeChat 上传图文图片
            $result = $app->material->uploadArticleImage($tempFile);
            $result = is_array($result) ? $result : (array)$result;

            if (!empty($result['url'])) {
                return $result['url'];
            }
            if (!empty($result['errcode']) && $result['errcode'] != 0) {
                throw new \Exception($result['errmsg'] ?? '上传失败');
            }

            return null;
        } finally {
            // 清理临时文件（仅远程下载的）
            if ($tempFile && strpos($url, 'http') === 0 && is_file($tempFile)) {
                @unlink($tempFile);
            }
        }
    }

    /**
     * 获取本站主域名（web_site_xtym）
     * Web 请求下 Config 行为已将 yzn_config 合入 config；
     * CLI/计划任务场景无此行为，回退读缓存/数据库兼容
     * @return string 域名（不带协议）
     */
    protected static function getSiteDomain()
    {
        $domain = config('web_site_xtym');
        if (empty($domain)) {
            // cache() 依赖 extend/libs/Cache_factory，部分环境未加载时直接回退查库
            if (class_exists('libs\Cache_factory')) {
                $cfg = cache('Config');
                $domain = is_array($cfg) ? ($cfg['web_site_xtym'] ?? '') : '';
            }
        }
        if (empty($domain)) {
            $domain = (string) Db::name('config')->where('name', 'web_site_xtym')->value('value');
        }
        return $domain;
    }

    /**
     * 上传封面图（永久素材）获取 thumb_media_id
     * @param array $info 文章主表记录
     * @param string $html 转换后的HTML正文
     * @param \EasyWeChat\OfficialAccount\Application $app
     * @return string media_id
     * @throws \Exception
     */
    protected static function uploadThumbImage($info, $html, $app)
    {
        $thumbUrl = '';

        // 1. 优先取缩略图字段
        if (!empty($info['thumb'])) {
            $thumbUrl = $info['thumb'];
        }

        // 2. 从正文中提取第一张图片
        if (empty($thumbUrl)) {
            if (preg_match('#<img[^>]+src=["\']([^"\']+)["\']#i', $html, $m)) {
                $thumbUrl = $m[1];
            }
        }

        if (empty($thumbUrl)) {
            throw new \Exception('文章「' . $info['title'] . '」没有可用的封面图，请设置缩略图或在正文中插入图片');
        }

        // 下载并上传为永久素材
        $tempFile = null;
        $cropFile = null;
        try {
            if (strpos($thumbUrl, 'http') === 0) {
                $tempFile = tempnam(sys_get_temp_dir(), 'wx_thumb_');
                $imgData = @file_get_contents($thumbUrl);
                if ($imgData === false) {
                    throw new \Exception('封面图下载失败');
                }
                file_put_contents($tempFile, $imgData);
            } else {
                // 本地文件：thumb 字段格式为 /uploads/images/xxx.png，相对于 public 目录
                // 去除URL中的查询参数（如 ?v=114619 缓存参数）
                $localPath = strtok($thumbUrl, '?');
                $tempFile = rtrim(ROOT_PATH, '/\\') . '/public' . $localPath;
                if (!is_file($tempFile)) {
                    throw new \Exception('封面图文件不存在: ' . $tempFile . ' (ROOT_PATH=' . ROOT_PATH . ', thumb=' . $thumbUrl . ')');
                }
            }

            // 预裁剪为微信封面标准尺寸（2.35:1 / 900x383 JPEG）
            // 微信服务端对大尺寸 PNG 裁剪易报“封面裁剪失败”，预裁剪后微信侧无需再裁
            $cropFile = self::cropThumbForWx($tempFile);
            $uploadFile = $cropFile ?: $tempFile;

            $result = $app->material->uploadImage($uploadFile);
            $result = is_array($result) ? $result : (array)$result;

            if (!empty($result['media_id'])) {
                return $result['media_id'];
            }
            throw new \Exception('封面图上传失败：' . ($result['errmsg'] ?? '未知错误'));
        } finally {
            if ($tempFile && strpos($thumbUrl, 'http') === 0 && is_file($tempFile)) {
                @unlink($tempFile);
            }
            if ($cropFile && is_file($cropFile)) {
                @unlink($cropFile);
            }
        }
    }

    /**
     * 预裁剪封面为微信标准比例（2.35:1，输出 900x383 JPEG）
     * 居中裁剪 + 压缩，避免微信服务端“封面裁剪失败”
     * @param string $filePath 原图路径
     * @return string|null 裁剪后的临时文件路径，处理失败返回 null（回退原图）
     */
    protected static function cropThumbForWx($filePath)
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            return null;
        }
        $info = @getimagesize($filePath);
        if (!$info || empty($info[0]) || empty($info[1])) {
            return null;
        }

        try {
            $w = (int) $info[0];
            $h = (int) $info[1];
            // 微信头图封面比例 2.35:1（900x383）
            $targetW = 900;
            $targetH = 383;
            $ratio = $targetW / $targetH;

            // 计算居中裁剪区域
            if ($w / $h > $ratio) {
                $cropH = $h;
                $cropW = intval($h * $ratio);
                $srcX  = intval(($w - $cropW) / 2);
                $srcY  = 0;
            } else {
                $cropW = $w;
                $cropH = intval($w / $ratio);
                $srcX  = 0;
                $srcY  = intval(($h - $cropH) / 2);
            }

            $img = @imagecreatefromstring(file_get_contents($filePath));
            if (!$img) {
                return null;
            }

            $dst = imagecreatetruecolor($targetW, $targetH);
            // 白底填充，避免透明区域变黑
            $white = imagecolorallocate($dst, 255, 255, 255);
            imagefill($dst, 0, 0, $white);
            imagecopyresampled($dst, $img, 0, 0, $srcX, $srcY, $targetW, $targetH, $cropW, $cropH);
            imagedestroy($img);

            $outFile = sys_get_temp_dir() . '/wx_crop_' . uniqid() . '.jpg';
            imagejpeg($dst, $outFile, 85);
            imagedestroy($dst);

            return $outFile;
        } catch (\Exception $e) {
            Log::record('封面预裁剪失败: ' . $e->getMessage(), 'warning');
            return null;
        }
    }

    /**
     * 压缩图片（简易处理：使用 GD 库）
     * @param string $filePath
     * @return string 压缩后的文件路径
     */
    protected static function compressImage($filePath)
    {
        if (!function_exists('imagecreatefromjpeg')) {
            return $filePath;
        }
        $info = @getimagesize($filePath);
        if (!$info) {
            return $filePath;
        }
        $type = $info[2];
        $img = null;
        switch ($type) {
            case IMAGETYPE_JPEG:
                $img = @imagecreatefromjpeg($filePath);
                break;
            case IMAGETYPE_PNG:
                $img = @imagecreatefrompng($filePath);
                break;
        }
        if (!$img) {
            return $filePath;
        }
        // 缩放到宽度不超过 1080px
        $w = imagesx($img);
        $h = imagesy($img);
        if ($w > 1080) {
            $newW = 1080;
            $newH = intval($h * $newW / $w);
            $newImg = imagecreatetruecolor($newW, $newH);
            imagecopyresampled($newImg, $img, 0, 0, 0, 0, $newW, $newH, $w, $h);
            imagedestroy($img);
            $img = $newImg;
        }
        $outFile = $filePath . '_compressed.jpg';
        imagejpeg($img, $outFile, 85);
        imagedestroy($img);
        // 注意：不删除原文件，避免破坏数据库引用的文件
        return $outFile;
    }
}
