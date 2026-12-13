<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | AI 文章响应解析器
// | 将 AI 返回的内容（JSON / Markdown / 损坏格式）解析为结构化文章数据
// |
// | 解析优先级：
// |   1. 直接 json_decode（AI 通常返回有效 JSON）
// |   2. ```json ... ``` 代码块提取
// |   3. 第一个 { ... } 块提取
// |   4. 损坏 JSON 关键字段正则提取
// |   5. Markdown 格式回退解析
// +----------------------------------------------------------------------
namespace app\aimodule\service\handler\cms;

class ArticleParser
{
    /**
     * 解析 AI 响应中的文章数据
     *
     * @param string $content AI 返回的原始内容
     * @return array|null 解析后的文章数组（含 title/content 等字段），失败返回 null
     */
    public function parse($content)
    {
        $json = trim($content);

        // 第一步：直接尝试 json_decode
        $data = @json_decode($json, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($data)) {
            if (!empty($data['title'])) {
                return $data;
            }
            // API 包装格式：{content: "...", usage: {...}, model: "..."}
            if (!empty($data['content']) && is_string($data['content'])) {
                $inner = $this->parseFromMarkdown($data['content']);
                if ($inner && !empty($inner['title'])) {
                    return $inner;
                }
            }
        }

        // 第二步：提取 ```json ... ``` 包裹
        if (strpos($json, '```') === 0) {
            $start = strpos($json, "\n");
            if ($start !== false) {
                $inner = substr($json, $start + 1);
                $end = strrpos($inner, '```');
                if ($end !== false) {
                    $inner = trim(substr($inner, 0, $end));
                    $data = @json_decode($inner, true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($data) && !empty($data['title'])) {
                        return $data;
                    }
                }
            }
        }

        // 第三步：尝试提取第一个 { ... } 块
        if (preg_match('/^\s*\{[\s\S]+\}\s*$/', $json, $matches)) {
            $data = @json_decode($matches[0], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($data) && !empty($data['title'])) {
                return $data;
            }
        }

        // 第四步：损坏 JSON 关键字段提取
        $broken = $this->extractFromBrokenJson($json);
        if ($broken) return $broken;

        // 第五步：Markdown 格式回退解析
        return $this->parseFromMarkdown($json);
    }

    /**
     * 从损坏的 JSON 中提取关键字段（正则方式）
     */
    protected function extractFromBrokenJson($json)
    {
        $result = [];

        if (preg_match('/"title"\s*:\s*"([^"]+)"/', $json, $m)) {
            $result['title'] = $m[1];
        }
        if (preg_match('/"description"\s*:\s*"([^"]+)"/', $json, $m)) {
            $result['description'] = $m[1];
        }
        if (preg_match('/"keywords"\s*:\s*"([^"]+)"/', $json, $m)) {
            $result['keywords'] = $m[1];
        }
        if (preg_match('/"tags"\s*:\s*"([^"]+)"/', $json, $m)) {
            $result['tags'] = $m[1];
        }
        // content 提取（可能包含换行，需特殊处理）
        if (preg_match('/"content"\s*:\s*"(.+?)(?=\n\s*"(?:description|keywords|tags|seo_summary|faq_json|toc)")/s', $json, $m)) {
            $content = preg_replace('/",?\s*$/', '', $m[1]);
            $result['content'] = $content;
        }
        if (preg_match('/"seo_summary"\s*:\s*"([^"]+)"/', $json, $m)) {
            $result['seo_summary'] = $m[1];
        }
        if (preg_match('/"faq_json"\s*:\s*"([^"]*)"/', $json, $m)) {
            $result['faq_json'] = $m[1];
        }

        return (!empty($result['title']) && !empty($result['content'])) ? $result : null;
    }

    /**
     * 从 Markdown 格式提取文章标题和正文
     * AI 有时不返回 JSON 而是直接输出 Markdown 文章，此方法作为回退解析
     *
     * @param string $text Markdown 文本
     * @return array|null ['title' => ..., 'content' => ..., ...元数据字段]
     */
    public function parseFromMarkdown($text)
    {
        // 提取元数据（HTML 注释格式）
        $meta = ['image_prompt' => ''];
        $metaKeys = [
            'IMAGE_PROMPT'  => 'image_prompt',
            'SEO_TITLE'     => 'meta_title',
            'KEYWORDS'      => 'keywords',
            'DESCRIPTION'   => 'description',
            'TAGS'          => 'tags',
            'SEO_SUMMARY'   => 'seo_summary',
            'FAQ_JSON'      => 'faq_json',
        ];
        foreach ($metaKeys as $tag => $field) {
            // 容忍未闭合的元数据注释：部分模型（如 qwen4-max）偶尔漏写 FAQ_JSON 的 -->，
            // 终止符放宽为 --> 或下一个 <!-- 或文本结尾，避免整篇因缺一个 --> 被判失败
            if (preg_match('/<!--\s*' . $tag . '\s*:\s*(.+?)(?:\s*-->|\s*<!--|\s*$)/is', $text, $m)) {
                $meta[$field] = trim($m[1]);
                $text = str_replace($m[0], '', $text);
            }
        }

        // 头部清理：丢弃选题/规划等前置段落
        if (preg_match('/^#{1,6}\s+[^\n]*文章正文[\s\S]*?$/m', $text, $m, PREG_OFFSET_CAPTURE)) {
            $text = substr($text, $m[0][1] + strlen($m[0][0]));
        } else {
            $text = preg_replace(
                '/^#{1,6}[^\n]*(?:选题|关键词(?:规划|分析)|创作规划)[^\n]*\n[\s\S]*?(?=\n---|\n#{1,6}\s)/mu',
                '', $text
            );
        }
        $text = ltrim($text);

        // 提取标题
        if (!preg_match('/^#{1,2}\s+(.+)$/m', $text, $titleMatch)) {
            return null;
        }
        $title = trim($titleMatch[1]);
        $content = substr($text, strpos($text, $titleMatch[0]) + strlen($titleMatch[0]));

        // 尾部清理：从第一个非正文 heading 开始截断
        if (preg_match('/\n#{1,6}[^\n]*(?:Step\s*\d|步骤|清单|交付|检查|缩略图)[\s\S]*$/mi', $content, $tail, PREG_OFFSET_CAPTURE)) {
            $content = substr($content, 0, $tail[0][1]);
        }

        // 细粒度清理
        // 去除 image_prompt 块
        $content = preg_replace('/\*\*\[封面图\]\*\*\s*\n>\s*\*\*image_prompt\*\*[:\s]*[\s\S]*?(?=\n\n)/', '', $content);
        // 去除断裂的本地图片引用
        $content = preg_replace('/!\[[^\]]*\]\([^\)]*\.(?:jpg|jpeg|png|gif)\)\s*\n*/i', '', $content);
        // 去除末尾英文 image prompt（从 --ar 位置往前找段落边界）
        if (preg_match('/--ar\s+\d+:\d+/', $content, $arMatch, PREG_OFFSET_CAPTURE)) {
            $arPos = $arMatch[0][1];
            $paraStart = strrpos(substr($content, 0, $arPos), "\n\n");
            if ($paraStart !== false) {
                $content = substr($content, 0, $paraStart);
            }
        }
        // 去除末尾 **交付清单** 非 heading 段落
        $content = preg_replace('/\n*\*\*交付清单\*\*[\s\S]*$/u', '', $content);
        // 去除残留的 HTML 注释标记
        $content = preg_replace('/<!--.*?-->/s', '', $content);

        $content = trim($content);

        if (empty($title) || empty($content)) {
            return null;
        }

        $result = ['title' => $title, 'content' => $content];
        foreach ($meta as $key => $value) {
            if (!empty($value)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }
}
