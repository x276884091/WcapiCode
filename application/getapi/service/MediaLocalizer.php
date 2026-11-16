<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 远程媒体本地化服务（防盗链）
// | 【解耦】同步只写库（content/cover_image 原样保留远程 URL，故永不超时）；
// |   本服务按 getapi_product.media_localized=0 队列分批把正文图/音/视频与封面
// |   转存本地。Web 轮询（Sync::localizeMedia）与 cron（WcapiSync）共用本实现。
// | 【无登录态】cron/CLI 下没有 session/cookie，附件记录 aid/uid=0。
// | 【幂等】已本地(相对路径 / 同 host)跳过；md5 命中已有附件则复用；下载失败
// |   保留原 URL 不抛异常；单条异常不中断整批。
// | 【路径口径】附件 path 存「根相对」/uploads/...（与 Upload::saveFile 落库口径
// |   一致，且与 SAPI 无关）——不用 config('public_url')，因其在 CLI 下会带上
// |   'public/' 前缀（IF_PUBLIC 仅 public/index.php 定义），cron 场景会拼错。
// +----------------------------------------------------------------------
namespace app\getapi\service;

use app\attachment\model\Attachment as AttachmentModel;
use think\Db;
use think\facade\Log;
use think\facade\Request;
use util\MediaExtractor;

class MediaLocalizer
{
    // 扩展名白名单：图片 + 音频 + 视频（不在名单内一律跳过，不下载）
    private static $allowExt = [
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp',
        'mp3', 'wav', 'ogg', 'm4a', 'aac', 'flac',
        'mp4', 'webm', 'mov', 'avi', 'mkv', 'flv',
    ];

    /**
     * 本站 host（best-effort，兼容 cron/CLI）
     * 优先级：app_host 配置 > public_url 解析 > 当前请求 host > 空串。
     * 说明：本服务落库为「根相对」路径，再扫描时经 isLocal() 的相对路径规则即可
     *   命中本地，故 selfHost 仅作为「绝对 URL 恰指向本站」这一边缘场景的兜底；
     *   CLI 下取不到 host 返回空串不影响主流程。
     * @return string
     */
    public static function selfHost()
    {
        static $host = null;
        if ($host !== null) {
            return $host;
        }
        $appHost = config('app_host');
        if (!empty($appHost)) {
            $host = parse_url($appHost, PHP_URL_HOST) ?: $appHost;
            return $host;
        }
        $pubHost = parse_url((string) config('public_url'), PHP_URL_HOST);
        if (!empty($pubHost)) {
            $host = $pubHost;
            return $host;
        }
        try {
            $reqHost = Request::instance()->host(true);
            if (!empty($reqHost)) {
                $host = $reqHost;
                return $host;
            }
        } catch (\Exception $e) {
            // CLI 下无请求上下文，忽略
        }
        $host = '';
        return $host;
    }

    /**
     * 是否已本地（无需下载）
     * 规则：空 / 相对路径(以 / 开头) / 非 http(s) / host 等于本站 → 已本地
     * @param string $url
     * @return bool
     */
    public static function isLocal($url)
    {
        $url = trim((string) $url);
        if ($url === '') {
            return true;
        }
        if ($url[0] === '/') {
            return true;                       // 根相对路径（本站落库口径）
        }
        if (!preg_match('/^https?:\/\//i', $url)) {
            return true;                       // data:/锚点/FA 类名等，非远程媒体
        }
        $self = self::selfHost();
        if ($self !== '') {
            $h = parse_url($url, PHP_URL_HOST);
            if ($h !== null && strcasecmp($h, $self) === 0) {
                return true;                   // 绝对 URL 但指向本站
            }
        }
        return false;
    }

    /**
     * 取 URL 的白名单扩展名（小写、无点、去 query）；不在白名单返回 ''
     * @param string $url
     * @return string
     */
    private static function extOf($url)
    {
        $path = parse_url($url, PHP_URL_PATH);
        if (empty($path)) {
            return '';
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return in_array($ext, self::$allowExt, true) ? $ext : '';
    }

    /**
     * 建目录并强制 0777（不受进程 umask 掩码影响）。
     * cron(root) 与 FPM(www) 都可能创建/写入 uploads 子目录；若 mkdir 被 umask（root 022）
     * 掩成 0755，会产生「root 建的目录 www 写不进」导致 http_down/rename 落盘失败。
     * 临时 umask(0) 保证递归创建的每一级目录都是 0777（比仅对叶子目录 @chmod 更彻底）。
     * @param string $dir
     * @return bool
     */
    public static function ensureWritableDir($dir)
    {
        if (is_dir($dir)) {
            return true;
        }
        $oldUmask = umask(0);
        $ok       = @mkdir($dir, 0777, true);
        umask($oldUmask);
        return $ok || is_dir($dir);
    }

    /**
     * 本地化单个 URL
     * 成功返回本站「根相对」路径；无需处理/失败一律返回原 URL（不抛异常）。
     * @param string $url
     * @param string $type  存放子目录（默认 getapi）
     * @param array|null $stats  引用计数：['files'=>新转存数,'reused'=>命中已有附件复用数,'failed'=>下载/处理失败数]
     * @return string
     */
    public static function localizeUrl($url, $type = 'getapi', &$stats = null)
    {
        $url = trim((string) $url);
        if ($url === '' || self::isLocal($url)) {
            return $url;                       // 已本地，原样返回，不计入统计
        }
        $ext = self::extOf($url);
        if ($ext === '') {
            return $url;                       // 非白名单扩展名，跳过
        }

        $tempDir = ROOT_PATH . 'public' . DS . 'uploads' . DS . 'temp' . DS;
        self::ensureWritableDir($tempDir);   // umask(0) 建目录，跨 SAPI(root/www) 可写
        $tempFile = $tempDir . md5($url) . '.' . $ext;

        try {
            if (http_down($url, $tempFile, 20) === false) {
                if (is_array($stats)) { $stats['failed']++; }
                return $url;                   // 下载失败，保留原 URL
            }
            if (!is_file($tempFile) || filesize($tempFile) <= 0) {
                @unlink($tempFile);
                if (is_array($stats)) { $stats['failed']++; }
                return $url;
            }

            $md5 = hash_file('md5', $tempFile);
            // md5 去重：命中已有附件直接复用其 path，删临时文件（不重复占盘）。
            // 计入 reused 而非 files：本次并没有真正新存盘一个文件，避免提示谎报「又转存了一遍」
            if ($exists = AttachmentModel::get(['md5' => $md5])) {
                @unlink($tempFile);
                if (is_array($stats)) { $stats['reused']++; }
                return $exists['path'];
            }

            $sha1 = hash_file('sha1', $tempFile);
            $size = filesize($tempFile);
            $mime = function_exists('mime_content_type') ? (mime_content_type($tempFile) ?: '') : '';

            $subDir  = $type . DS . date('Ymd');
            $saveDir = ROOT_PATH . 'public' . DS . 'uploads' . DS . $subDir;
            self::ensureWritableDir($saveDir);   // 同 tempDir：递归每级都 0777
            $fname    = $md5 . '.' . $ext;
            $destFile = $saveDir . DS . $fname;
            // 根相对访问路径（与本站 public 根部署一致：public/uploads/... → /uploads/...）
            $relPath  = '/uploads/' . str_replace(DS, '/', $subDir) . '/' . $fname;

            if (!rename($tempFile, $destFile)) {
                @unlink($tempFile);
                if (is_array($stats)) { $stats['failed']++; }
                return $url;
            }

            AttachmentModel::create([
                'aid'    => 0,                 // cron/CLI 无登录态
                'uid'    => 0,
                'module' => 'getapi',
                'thumb'  => '',
                'md5'    => $md5,
                'sha1'   => $sha1,
                'size'   => $size,
                'mime'   => $mime,
                'name'   => substr(htmlspecialchars(strip_tags(basename($url))), 0, 100),
                'path'   => $relPath,
                'ext'    => $ext,
            ]);
            if (is_array($stats)) { $stats['files']++; }
            return $relPath;
        } catch (\Exception $e) {
            Log::warning('MediaLocalizer localizeUrl fail: ' . $url . ' - ' . $e->getMessage());
            @unlink($tempFile);
            if (is_array($stats)) { $stats['failed']++; }
            return $url;
        }
    }

    /**
     * 本地化正文：提取全部远程媒体逐个转存，并把原 URL 替换为本地路径
     * 仅替换成功转存（返回值 !== 原 URL）的项；失败项保留原 URL。
     * @param string $content
     * @param array|null $stats
     * @return string
     */
    public static function localizeContent($content, &$stats = null)
    {
        if (empty($content)) {
            return $content;
        }
        $urls = MediaExtractor::extractMedia($content);
        foreach ($urls as $url) {
            if (self::isLocal($url)) {
                continue;
            }
            $local = self::localizeUrl($url, 'getapi', $stats);
            if ($local !== $url && $local !== '') {
                $content = str_replace($url, $local, $content);
            }
        }
        return $content;
    }

    /**
     * 本地化封面：单 URL，非本地则转存，否则原样
     * @param string $cover
     * @param array|null $stats
     * @return string
     */
    public static function localizeCover($cover, &$stats = null)
    {
        $cover = trim((string) $cover);
        if ($cover === '' || self::isLocal($cover)) {
            return $cover;
        }
        return self::localizeUrl($cover, 'getapi', $stats);
    }

    /**
     * 本地化批次（队列消费核心）
     * 取 getapi_product 中 media_localized=0 的前 $limit 条（order by id）逐条处理，
     * 回写 content/cover_image 并置 media_localized=1（即使部分 URL 失败也置 1，记 warning，
     * 同时清空 sync_media_hash 让下次全量同步重新入队重试，避免坏 URL 死循环）。单条异常 try/catch 不中断整批。
     * @param int $limit 本批处理条数（钳制 1~50）
     * @return array ['processed'=>int,'remaining'=>int,'files'=>int,'reused'=>int,'failed'=>int]
     */
    public static function localizeBatch($limit)
    {
        $limit = (int) $limit;
        if ($limit < 1) { $limit = 1; }
        if ($limit > 50) { $limit = 50; }

        $rows = Db::name('getapi_product')
            ->where('media_localized', 0)
            ->order('id', 'asc')
            ->limit($limit)
            ->field('id,content,cover_image')
            ->select();

        $processed = 0;
        $files     = 0;
        $reused    = 0;
        $failed    = 0;

        foreach ($rows as $row) {
            $stats = ['files' => 0, 'reused' => 0, 'failed' => 0];
            try {
                $newContent = self::localizeContent($row['content'] ?? '', $stats);
                $newCover   = self::localizeCover($row['cover_image'] ?? '', $stats);
                $update = [
                    'content'         => $newContent,
                    'cover_image'     => $newCover,
                    'media_localized' => 1,
                ];
                if ($stats['failed'] > 0) {
                    // 有失败项→清掉同步指纹：下次全量同步会因指纹不匹配重新入队重试
                    //（否则 ProductSyncService 会把它当「未变更且已本地化」永远跳过）
                    $update['sync_media_hash'] = '';
                }
                Db::name('getapi_product')->where('id', $row['id'])->update($update);
                $processed++;
                $files  += $stats['files'];
                $reused += $stats['reused'];
                $failed += $stats['failed'];
            } catch (\Exception $e) {
                // 单条异常不中断整批；仍置 1 避免坏数据死循环，并清掉指纹靠下次同步重新入队重试
                Log::warning('MediaLocalizer batch item fail id=' . $row['id'] . ': ' . $e->getMessage());
                try {
                    Db::name('getapi_product')->where('id', $row['id'])->update([
                        'media_localized' => 1,
                        'sync_media_hash' => '',
                    ]);
                } catch (\Exception $e2) {
                    // 忽略：下批会重扫
                }
                $processed++;
                $failed++;
            }
        }

        $remaining = (int) Db::name('getapi_product')->where('media_localized', 0)->count();
        return [
            'processed' => $processed,
            'remaining' => $remaining,
            'files'     => $files,
            'reused'    => $reused,
            'failed'    => $failed,
        ];
    }
}
