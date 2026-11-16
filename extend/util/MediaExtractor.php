<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 正文媒体提取器（Markdown + HTML 混合）
// | 【为什么新写】现有 util\GetImgSrc 只匹配 <img>，抓不到 Markdown 图片
// |   ![](url)，也覆盖不到音/视频 <source>/<video>/<audio>。接口介绍正文是
// |   Markdown+HTML 混合，封面兜底取「第一张图」、远程媒体本地化取「全部媒体」
// |   都统一走本类，避免各处正则漂移、漏抓。
// +----------------------------------------------------------------------
namespace util;

class MediaExtractor
{
    // Markdown 图片 ![alt](url)：取到 url（遇空白或右括号即止，与 PythonCode 侧口径一致）
    const RE_MD_IMG   = '/!\[[^\]]*\]\(\s*([^)\s]+)/';
    // HTML <img src="url">
    const RE_HTML_IMG = '/<img[^>]+src\s*=\s*["\']?([^"\'\s>]+)["\']?/i';
    // <source src="url">（<video>/<audio> 的子标签写法）
    const RE_SOURCE   = '/<source[^>]+src\s*=\s*["\']?([^"\'\s>]+)["\']?/i';
    // <video src="url"> / <audio src="url">（直接带 src 的写法）
    const RE_AV_SRC   = '/<(?:video|audio)[^>]+src\s*=\s*["\']?([^"\'\s>]+)["\']?/i';

    /**
     * 取正文第一张图的 URL（Markdown ![]() 与 <img src> 中位置最靠前者）
     * 仅认图片：音/视频不作封面。无则返回空串。
     * @param string $content
     * @return string
     */
    public static function firstImage($content)
    {
        if (empty($content)) {
            return '';
        }
        $bestUrl = '';
        $bestPos = -1;
        foreach ([self::RE_MD_IMG, self::RE_HTML_IMG] as $re) {
            if (preg_match($re, $content, $m, PREG_OFFSET_CAPTURE)) {
                $pos = $m[0][1];
                $url = trim($m[1][0]);
                if ($url !== '' && ($bestPos < 0 || $pos < $bestPos)) {
                    $bestPos = $pos;
                    $bestUrl = $url;
                }
            }
        }
        return $bestUrl;
    }

    /**
     * 提取正文中全部媒体 URL（去重、保序）
     * 覆盖：Markdown 图片、<img src>、<source src>、<video src>/<audio src>
     * 仅返回 http/https 绝对地址（协议相对 //host/x 补 https:）；相对路径已是本地，无需处理。
     * @param string $content
     * @return array 一维 URL 数组
     */
    public static function extractMedia($content)
    {
        if (empty($content)) {
            return [];
        }
        $seen = [];
        $out  = [];
        foreach ([self::RE_MD_IMG, self::RE_HTML_IMG, self::RE_SOURCE, self::RE_AV_SRC] as $re) {
            if (!preg_match_all($re, $content, $ms)) {
                continue;
            }
            foreach ($ms[1] as $url) {
                $url = trim($url);
                if ($url === '') {
                    continue;
                }
                // 协议相对地址补全，便于后续 parse_url 判定
                if (strpos($url, '//') === 0) {
                    $url = 'https:' . $url;
                }
                // 仅 http/https；相对路径(/开头)、data:、锚点等一律跳过
                if (!preg_match('/^https?:\/\//i', $url)) {
                    continue;
                }
                if (isset($seen[$url])) {
                    continue;
                }
                $seen[$url] = true;
                $out[]      = $url;
            }
        }
        return $out;
    }
}
