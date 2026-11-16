<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 封面图生成器
// | 通过 DashScope AI 生图接口生成文章封面图
// | 支持内容审核拒绝时使用通用安全 prompt 重试
// | 生成成本计入任务日志 cost 字段
// +----------------------------------------------------------------------
namespace app\aimodule\service\handler\cms;

use app\aimodule\service\DashScopeClient;
use app\aimodule\service\TaskExecutor;

class ImageGenerator
{
    /**
     * 生成文章封面图
     *
     * @param string        $imagePrompt 图片描述 prompt（为空时使用文章标题自动生成）
     * @param string        $title       文章标题（兜底 prompt 用）
     * @param callable|null $logger      日志回调（可选）
     * @return array ['path' => string, 'cost' => float]
     *               path 为空字符串表示生成失败
     */
    public function generate($imagePrompt, $title, $logger = null): array
    {
        $result = ['path' => '', 'cost' => 0.0];
        $log = $logger ?: function($msg) {};

        $log('=== 封面图生成开始 ===');
        $log('image_prompt: ' . ($imagePrompt ? mb_substr($imagePrompt, 0, 80) . '...' : '(EMPTY)'));

        // 兜底：如果 AI 未输出 image_prompt，从文章标题自动生成
        if (empty($imagePrompt)) {
            $imagePrompt = "简洁现代的插画风格，主题为「{$title}」。"
                . "干净的渐变背景，搭配与主题相关的抽象科技元素，"
                . "色调柔和，蓝白灰为主，构图简洁大方，"
                . "类似微信公众号封面、知乎文章配图的风格，"
                . "画面中不包含任何文字、字母或水印";
            $log('使用兜底 image_prompt');
        }

        try {
            // 从模块设置读取图片生成模型
            $executor = new TaskExecutor();
            $imageModel = $executor->getModelFromSettings('model_image');
            $log('image_model: ' . ($imageModel ? "#{$imageModel['id']} {$imageModel['model_id']}" : 'NULL'));

            if (!$imageModel) {
                $log('ERROR: 未找到启用的图片模型');
                return $result;
            }

            $client = new DashScopeClient();

            // 第一次尝试：使用原始 image_prompt
            $log('调用 generateImage, model=' . $imageModel['model_id']);
            try {
                $thumbPath = $client->generateImage($imagePrompt, $imageModel['model_id'], '2K');
                if ($thumbPath) {
                    $result['path'] = $thumbPath;
                    $result['cost'] = floatval($imageModel['input_price'] ?? 0);
                }
                $log('generateImage 返回: ' . ($thumbPath ?: '(EMPTY)'));
            } catch (\Throwable $e) {
                $errMsg = $e->getMessage();
                $log('第一次失败: ' . mb_substr($errMsg, 0, 200));

                // 内容审核失败时，用通用安全 prompt 重试
                if (strpos($errMsg, 'DataInspection') !== false || strpos($errMsg, 'Green net') !== false) {
                    $safePrompt = "简洁现代的抽象科技风格插画，"
                        . "干净的渐变背景搭配几何图形和流动光线，"
                        . "蓝白灰色调，构图简洁大方，16:9横版，"
                        . "画面中不包含任何文字、字母或水印";
                    $log('内容审核拒绝，使用通用安全 prompt 重试');
                    $thumbPath = $client->generateImage($safePrompt, $imageModel['model_id'], '2K');
                    if ($thumbPath) {
                        $result['path'] = $thumbPath;
                        $result['cost'] = floatval($imageModel['input_price'] ?? 0);
                    }
                    $log('重试 generateImage 返回: ' . ($thumbPath ?: '(EMPTY)'));
                } else {
                    throw $e;
                }
            }
        } catch (\Throwable $e) {
            $log('EXCEPTION: ' . get_class($e) . ': ' . $e->getMessage());
        }

        return $result;
    }
}
