<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 文章元数据生成器
// | 当主 AI 未输出 SEO/标签/FAQ 等可选元数据时，通过轻量 AI 调用补全
// | 使用廉价文本模型（model_memory 或最便宜的启用文本模型）节省成本
// |
// | 注：meta_title/keywords/faq_json 为硬性必填，由 AI 主任务生成，
// |     不在本生成器的补全范围内（缺失直接判定任务失败）
// +----------------------------------------------------------------------
namespace app\aimodule\service\handler\cms;

use app\aimodule\service\DashScopeClient;
use app\aimodule\service\TaskExecutor;

class MetadataGenerator
{
    /**
     * 通过轻量 AI 调用生成文章元数据
     * 当主 AI 未输出可选元数据时调用，确保字段不会缺失
     *
     * @param string        $title   文章标题
     * @param string        $content 文章正文（含 Markdown 标记）
     * @param callable|null $logger  日志回调（可选）
     * @return array|null 生成的元数据数组，失败返回 null
     *                     可能包含: keywords, tags, description, seo_summary, faq_json, image_prompt
     */
    public function generate($title, $content, $logger = null)
    {
        $log = $logger ?: function($msg) {};

        try {
            // 从模块设置读取廉价文本模型
            $executor = new TaskExecutor();
            $cheapModel = $executor->getCheapTextModel();

            if (!$cheapModel) {
                $log('ERROR: 未找到可用的文本模型');
                return null;
            }

            $log("使用模型: {$cheapModel['model_id']} 生成元数据");

            // 构建 prompt
            $excerpt = mb_substr(strip_tags($content), 0, 800);
            $metaPrompt = "根据以下文章标题和内容摘要，生成SEO元数据。\n\n"
                . "标题：{$title}\n\n"
                . "内容摘要：\n{$excerpt}\n\n"
                . "请输出以下JSON格式（不要输出其他内容）：\n"
                . '{"keywords":"关键词1,关键词2,关键词3,关键词4,关键词5",'
                . '"tags":"标签1,标签2,标签3",'
                . '"description":"50-150字的文章摘要，用于SEO展示",'
                . '"seo_summary":"20-40字的AI摘要，概括文章核心内容",'
                . '"faq_json":"[{\\"q\\":\\"常见问题1\\",\\"a\\":\\"回答1\\"},{\\"q\\":\\"常见问题2\\",\\"a\\":\\"回答2\\"},{\\"q\\":\\"常见问题3\\",\\"a\\":\\"回答3\\"}]",'
                . '"image_prompt":"50-100字中文封面图描述，16:9横版，简洁大方，不含文字"}';

            $client = new DashScopeClient();
            $result = $client->chatWithRetry(
                [['role' => 'user', 'content' => $metaPrompt]],
                [
                    'model'           => $cheapModel['model_id'],
                    'max_tokens'      => 1024,
                    'enable_thinking' => false,
                    'response_format' => ['type' => 'json_object'],
                ]
            );

            $raw = $result['content'] ?? '';
            $data = @json_decode($raw, true);

            if (!$data || !is_array($data)) {
                $log('ERROR: AI 返回非 JSON: ' . mb_substr($raw, 0, 200));
                return null;
            }

            // 验证 faq_json（确保是合法 JSON 字符串）
            if (!empty($data['faq_json']) && is_string($data['faq_json'])) {
                $faqDecoded = @json_decode($data['faq_json'], true);
                if (!is_array($faqDecoded)) {
                    $data['faq_json'] = '[]';
                }
            } elseif (is_array($data['faq_json'])) {
                $data['faq_json'] = json_encode($data['faq_json'], JSON_UNESCAPED_UNICODE);
            } else {
                $data['faq_json'] = '[]';
            }

            $log('生成结果: keywords=' . ($data['keywords'] ?? '') . ', tags=' . ($data['tags'] ?? ''));
            return $data;

        } catch (\Throwable $e) {
            $log('EXCEPTION: ' . get_class($e) . ': ' . $e->getMessage());
            return null;
        }
    }
}
