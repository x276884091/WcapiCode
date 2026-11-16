<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 文章内容清洗器
// | 负责：
// |   1. 清理正文中混入的元数据段落（AI 用 bold/heading 格式输出的 SEO 信息）
// |   2. 规范化产品内链（jk_mark/数字ID 互转，剔除死链）
// |   3. 从 Markdown 正文自动生成 TOC
// +----------------------------------------------------------------------
namespace app\aimodule\service\handler\cms;

use think\Db;

class ContentCleaner
{
    /**
     * 清理正文中混入的元数据段落
     * AI 有时用 Markdown 加粗格式（**SEO Title**、**封面图生成描述**）而非 HTML 注释输出元数据，
     * 此方法从 content 中截断第一个元数据标记之后的所有内容，并尝试回补提取。
     *
     * @param array $article 文章数据（含 content 及其他元数据字段）
     * @return array 清理后的文章数据
     */
    public function cleanMetadataFromContent(array $article): array
    {
        $content = $article['content'] ?? '';
        if (empty($content)) return $article;

        // 已知的元数据标记关键词（bold text 或 heading 格式）
        $metaPatterns = [
            'SEO\s*Title',
            'SEO\s*Description',
            'SEO\s*Keywords',
            'SEO\s*Summary',
            'Keywords',
            'Tags',
            'FAQ\s*问答',
            '封面图生成描述',
            'image[_\s]*prompt',
            '元数据',
        ];

        $firstPos = strlen($content);
        foreach ($metaPatterns as $pattern) {
            // Bold text 格式: **SEO Title**
            if (preg_match('/\n\s*\*\*\s*' . $pattern . '[^\n]*\*\*/iu', $content, $m, PREG_OFFSET_CAPTURE)) {
                if ($m[0][1] < $firstPos) {
                    $firstPos = $m[0][1];
                }
            }
            // Heading 格式: ### 元数据（SEO / 标签 / ...）
            if (preg_match('/\n\s*#{1,6}\s+[^\n]*' . $pattern . '[^\n]*/iu', $content, $m, PREG_OFFSET_CAPTURE)) {
                if ($m[0][1] < $firstPos) {
                    $firstPos = $m[0][1];
                }
            }
        }

        // 找到元数据标记，截断并尝试回补提取
        if ($firstPos < strlen($content)) {
            $metaSection = substr($content, $firstPos);
            $content = rtrim(substr($content, 0, $firstPos));

            // 回补提取 image_prompt（bold text 格式）
            if (empty($article['image_prompt'])
                && preg_match('/\*\*\s*(?:封面图生成描述|image[_\s]*prompt)[^\n]*\*\*\s*:?\s*\n?(.+?)(?=\n\n|\n\*\*|$)/ius', $metaSection, $m)) {
                $article['image_prompt'] = trim($m[1]);
            }
            // 回补提取 SEO Title
            if (empty($article['meta_title'])
                && preg_match('/\*\*\s*SEO\s*Title[^\n]*\*\*\s*:?\s*(.+?)(?=\n\n|\n\*\*|$)/ius', $metaSection, $m)) {
                $article['meta_title'] = trim($m[1]);
            }
            // 回补提取 SEO Description
            if (empty($article['description'])
                && preg_match('/\*\*\s*(?:SEO\s*Description|SEO\s*描述)[^\n]*\*\*\s*:?\s*(.+?)(?=\n\n|\n\*\*|$)/ius', $metaSection, $m)) {
                $article['description'] = trim($m[1]);
            }
            // 回补提取 Keywords
            if (empty($article['keywords'])
                && preg_match('/\*\*\s*(?:SEO\s*)?Keywords[^\n]*\*\*\s*:?\s*(.+?)(?=\n\n|\n\*\*|$)/ius', $metaSection, $m)) {
                $article['keywords'] = trim($m[1]);
            }
            // 回补提取 Tags
            if (empty($article['tags'])
                && preg_match('/\*\*\s*Tags[^\n]*\*\*\s*:?\s*(.+?)(?=\n\n|\n\*\*|$)/ius', $metaSection, $m)) {
                $article['tags'] = trim($m[1]);
            }
            // seo_summary 回补：若 AI 无单独 SEO Summary，复用 SEO Description
            if (empty($article['seo_summary']) && !empty($article['description'])) {
                $article['seo_summary'] = $article['description'];
            }

            $article['content'] = $content;
        }

        return $article;
    }

    /**
     * 规范化正文中的产品内链 /docs/api/{jk_mark}
     *
     * AI 可能输出数字产品ID或 jk_mark 标识。
     * 处理规则：
     *   1. jk_mark 标识且产品存在 → 保留（归一化小写，补全域名）
     *   2. 数字ID → 按 ID 反查 jk_mark，命中则重写为标识
     *   3. 旧格式 /docs/api/id/{xxx} → 统一转换为 /docs/api/{jk_mark}
     *   4. 无法解析 → 保留链接文字、剔除链接，避免前台 404 死链
     *
     * @param string $content 正文内容
     * @param callable|null $logger 日志回调（可选）
     * @param string $domain 站点域名（用于生成绝对URL，如 https://www.phpwc.com）
     * @return string 规范化后的正文
     */
    public function normalizeInternalLinks(string $content, $logger = null, string $domain = ''): string
    {
        if ($content === '' || (strpos($content, '/docs/api/') === false && strpos($content, '/docs/api/id/') === false)) {
            return $content;
        }

        // 产品表映射（一次查询全表，产品量级小）
        $products = Db::name('getapi_product')->field('id,jk_mark')->select();
        $markSet  = [];
        $idToMark = [];
        foreach ($products as $p) {
            if (!empty($p['jk_mark'])) {
                $markSet[strtolower($p['jk_mark'])] = true;
                $idToMark[intval($p['id'])] = strtolower($p['jk_mark']);
            }
        }

        $fixed = 0;
        $removed = 0;

        // 先处理旧格式 /docs/api/id/{xxx} → 绝对URL
        $content = preg_replace_callback(
            '~(https?://[A-Za-z0-9.\-]+)?/docs/api/id/([A-Za-z0-9_\-]+)~',
            function ($m) use ($markSet, $idToMark, $domain, &$fixed, &$removed) {
                $seg = $m[2];
                $url = $domain . '/docs/api/';
                if (ctype_digit($seg) && isset($idToMark[intval($seg)])) {
                    $fixed++;
                    return $url . $idToMark[intval($seg)];
                }
                if (isset($markSet[strtolower($seg)])) {
                    $fixed++;
                    return $url . strtolower($seg);
                }
                $removed++;
                return '';
            },
            $content
        );

        // 处理新格式 /docs/api/{jk_mark}（排除 test/favorite 等保留路径）
        $reserved = ['test' => true, 'favorite' => true];
        $content = preg_replace_callback(
            '~(https?://[A-Za-z0-9.\-]+)?/docs/api/([A-Za-z0-9_\-]+)~',
            function ($m) use ($markSet, $idToMark, $reserved, $domain, &$fixed, &$removed) {
                $seg = $m[2];
                if (isset($reserved[strtolower($seg)])) {
                    return $m[0];
                }
                $url = $domain . '/docs/api/';
                if (ctype_digit($seg) && isset($idToMark[intval($seg)])) {
                    $fixed++;
                    return $url . $idToMark[intval($seg)];
                }
                if (isset($markSet[strtolower($seg)])) {
                    return $url . strtolower($seg);
                }
                $removed++;
                return '';
            },
            $content
        );

        // 清理剔除链接后的残留：URL 为空的 markdown 链接只保留文字
        $content = preg_replace('/\[([^\]]*)\]\(\s*\)/', '$1', $content);

        if (($fixed || $removed) && $logger) {
            $logger("内链规范化：重写 {$fixed} 处，剔除死链 {$removed} 处");
        }

        return $content;
    }

    /**
     * 从 Markdown 正文自动提取标题生成 TOC（JSON 数组）
     * 输出格式: [{"level":2,"text":"标题","anchor":"标题"},...]
     *
     * @param string $content Markdown 正文
     * @return string JSON 字符串，无标题返回空字符串
     */
    public function generateToc($content): string
    {
        // 去除封面图行（第一行 ![...](...)）
        $content = preg_replace('/^!\[.*?\]\(.*?\)\s*\n/', '', $content);
        if (!preg_match_all('/^(#{2,4})\s+(.+)$/m', $content, $matches, PREG_SET_ORDER)) {
            return '';
        }
        $toc = [];
        foreach ($matches as $m) {
            $text = trim($m[2]);
            // 跳过 FAQ 段内的 Q: 行（它们不是真正的章节标题）
            if (preg_match('/^Q[：:]/', $text)) continue;
            $toc[] = [
                'level'  => strlen($m[1]),
                'text'   => $text,
                'anchor' => $text,
            ];
        }
        return $toc ? json_encode($toc, JSON_UNESCAPED_UNICODE) : '';
    }

    /**
     * 规范化标签串
     * AI 常常输出 `` `#标签` `#标签` 或「标签, 标签」，这类原文入库后会让 /tag/{标签} 精确匹配不上，
     * 统一清洗为英文逗号分隔的纯净串（去 # 反引号 首尾标点、全角分隔转英文、去重）
     * 注：yzn_tags/yzn_tags_content 的 tag 列是 char(20)，单个标签超长会被截断
     *
     * @param  string $tags 原始标签串
     * @return string 清洗后的标签串，无有效标签返回空串
     */
    public function normalizeTags($tags): string
    {
        return implode(',', $this->tagTokens($tags));
    }

    /**
     * 拆分并清洗标签串为数组
     * 分隔符判定与 Cms::tagDispose 保持一致：含英文逗号按逗号切，否则按空白切
     *
     * @param  string $tags 原始标签串
     * @return array  清洗后的标签数组
     */
    public function tagTokens($tags): array
    {
        $tags = (string) $tags;
        if (trim($tags) === '') {
            return [];
        }
        //全角逗号、顿号、分号等统一为英文逗号
        $tags = str_replace(['，', '、', '；', ';', '｜', '|', ','], ',', $tags);
        //含逗号时按逗号切，否则按空白切（兼容 “#A #B” 写法）
        $tokens = strpos($tags, ',') !== false ? explode(',', $tags) : preg_split('/\s+/u', $tags);
        if (!is_array($tokens)) {
            return [];
        }
        $result = [];
        foreach ($tokens as $token) {
            //去掉反引号、话题符 # 和首尾中英文标点
            $token = preg_replace('/^[\s`#、，。；：:;,]+|[\s`#、，。；：:;,]+$/u', '', $token);
            if (!is_string($token) || $token === '') {
                continue;
            }
            $token = mb_substr($token, 0, 20);
            $result[$token] = $token;
        }
        return array_values($result);
    }
}
