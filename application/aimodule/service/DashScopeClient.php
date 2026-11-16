<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 千问AI平台（DashScope）统一客户端
// 文本对话走 OpenAI 兼容格式，图片生成走原生异步 API
// +----------------------------------------------------------------------
namespace app\aimodule\service;

use think\Exception;

class DashScopeClient
{
    /** @var string API Key */
    protected $apiKey;

    /** @var string OpenAI 兼容 base_url */
    protected $baseUrl;

    /** @var float 温度 */
    protected $temperature;

    /** @var string 图片尺寸 */
    protected $imageSize;

    /** @var string DashScope 图片生成 API 地址（wan2.7 系列同步调用） */
    const IMAGE_API_URL = 'https://dashscope.aliyuncs.com/api/v1/services/aigc/multimodal-generation/generation';

    /**
     * 构造函数：从模块设置加载配置
     */
    public function __construct()
    {
        $setting = $this->loadSettings();
        $this->apiKey      = $setting['dashscope_api_key'] ?? '';
        $this->baseUrl     = rtrim($setting['dashscope_base_url'] ?? 'https://dashscope.aliyuncs.com/compatible-mode/v1', '/');
        $this->temperature = floatval($setting['dashscope_temperature'] ?? 0.7);
        $this->imageSize   = $setting['dashscope_image_size'] ?? '1K';

        if (empty($this->apiKey)) {
            throw new Exception('DashScope API Key 未配置，请在 AI自动化平台 → 模块设置 中填写');
        }
    }

    /**
     * 文本对话（OpenAI 兼容格式）
     *
     * @param array $messages  [{role => 'system'|'user'|'assistant', content => '...'}, ...]
     * @param array $options   [model, response_format, temperature, max_tokens]
     * @return array ['content' => '...', 'usage' => ['prompt_tokens' => N, 'completion_tokens' => N, 'total_tokens' => N]]
     */
    public function chat(array $messages, array $options = [])
    {
        $model       = $options['model'] ?? '';
        $temperature = $options['temperature'] ?? $this->temperature;
        $maxTokens   = $options['max_tokens'] ?? 8192;

        if (empty($model)) {
            throw new Exception('AI 模型未指定，请检查任务链路配置');
        }

        $body = [
            'model'       => $model,
            'messages'    => $messages,
            'temperature' => $temperature,
            'max_tokens'  => $maxTokens,
        ];

        // 支持 JSON 格式输出
        if (isset($options['response_format'])) {
            $body['response_format'] = $options['response_format'];
        }

        // 推理模型开关（qwen3.8-max/deepseek-r1 等）
        // 默认关闭推理：推理模型开启 thinking 后，大 prompt 处理时间会从 ~60s 膨胀到 5+ 分钟，
        // 导致 PHP-FPM request_terminate_timeout 强杀进程、锁遗留、僵尸日志等一系列问题。
        // 如需推理能力，调用方显式传 enable_thinking=true。
        $body['enable_thinking'] = isset($options['enable_thinking']) ? (bool)$options['enable_thinking'] : false;

        $url = $this->baseUrl . '/chat/completions';
        $response = $this->httpPost($url, $body);

        if (!isset($response['choices'][0]['message']['content'])) {
            $error = $response['error']['message'] ?? json_encode($response, JSON_UNESCAPED_UNICODE);
            throw new Exception('AI 响应格式异常: ' . $error);
        }

        $content = $response['choices'][0]['message']['content'];
        $usage   = $response['usage'] ?? [];

        return [
            'content' => $content,
            'usage'   => $usage,
            'model'   => $response['model'] ?? $model,
        ];
    }

    /**
     * 带重试的文本对话（仅限限流 429 重试；超时/cURL 错误直接抛异常）
     *
     * 重试策略理由：
     * - 超时/cURL 错误通常意味着 prompt 过大或模型响应慢，重试会累计超时（导致 PHP-FPM 强杀进程）
     * - 429 是限流，短暂退避后重试有意义
     * - maxRetry=1 + timeout=480s 保证最坏情况（480+2+480+图片600=1562s），
     *   实际上图片生成仅在回调中发生，不会与重试同时命中，总耗时通常 <1200s
     *
     * @param array $messages
     * @param array $options
     * @param int   $maxRetry 最大重试次数（仅对 429 生效）
     * @return array
     */
    public function chatWithRetry(array $messages, array $options = [], $maxRetry = 1)
    {
        $lastError = null;
        for ($i = 0; $i <= $maxRetry; $i++) {
            try {
                return $this->chat($messages, $options);
            } catch (Exception $e) {
                $lastError = $e->getMessage();
                // 仅限流 429 时重试；超时/网络错误直接抛出（避免累计超时）
                if ($i < $maxRetry && strpos($lastError, '429') !== false) {
                    sleep(2); // 限流退避 2s
                    continue;
                }
                throw $e;
            }
        }
        throw new Exception('AI 调用失败（重试' . $maxRetry . '次）: ' . $lastError);
    }

    /**
     * 图片生成（DashScope 同步调用，支持 qwen-image / wan2.7 系列）
     *
     * @param string $prompt  图片描述（英文效果更佳）
     * @param string $model   图片模型 model_id（如 qwen-image-3.0-pro, wan2.7-image-pro）
     * @param string $size    分辨率：1K / 2K / 4K 或 "宽*高" 格式（自动适配模型）
     * @return string 图片本地路径（已下载到 public/uploads/images/）
     */
    public function generateImage($prompt, $model = '', $size = '')
    {
        if (empty($model)) {
            throw new Exception('图片模型未指定，请检查任务链路配置');
        }
        $size = $size ?: $this->imageSize;

        // 自动适配 size 格式：qwen-image 系列需要 "宽*高" 格式
        $size = $this->normalizeImageSize($model, $size);

        $body = [
            'model' => $model,
            'input' => [
                'messages' => [
                    [
                        'role'    => 'user',
                        'content' => [
                            ['text' => $prompt],
                        ],
                    ],
                ],
            ],
            'parameters' => [
                'size'          => $size,
                'n'             => 1,
                'watermark'     => false,
            ],
        ];

        // qwen-image 系列支持 negative_prompt 和 prompt_extend
        if (strpos($model, 'qwen-image') !== false) {
            $body['parameters']['negative_prompt'] = 'low resolution, low quality, watermark, text, logo, blurry, distorted';
            $body['parameters']['prompt_extend'] = true;
        }

        // 同步调用（生成图片通常需要 30-90 秒，高分辨率或网络波动时可能更长，timeout=600s）
        $response = $this->httpPost(self::IMAGE_API_URL, $body, [
            'Content-Type' => 'application/json',
        ], 600);

        // 检查错误响应
        if (isset($response['code']) && $response['code'] !== '') {
            $error = $response['message'] ?? json_encode($response, JSON_UNESCAPED_UNICODE);
            throw new Exception('图片生成失败: ' . $error);
        }

        // 解析响应：output.choices[0].message.content[0].image
        $imageUrl = $response['output']['choices'][0]['message']['content'][0]['image'] ?? '';
        if (empty($imageUrl)) {
            throw new Exception('图片生成响应中无图片 URL: ' . json_encode($response, JSON_UNESCAPED_UNICODE));
        }

        return $this->downloadImage($imageUrl);
    }

    // ==================== 内部方法 ====================

    /**
     * 加载模块设置（从 yzn_module.setting 读取）
     */
    protected function loadSettings()
    {
        $row = \think\Db::name('Module')->where('module', 'aimodule')->value('setting');
        $setting = $row ? @unserialize($row) : [];

        // 默认值兜底
        $defaultFile = APP_PATH . 'aimodule/install/setting.php';
        if (is_file($defaultFile)) {
            $default = include $defaultFile;
            if (is_array($default)) {
                $setting = array_merge($default, is_array($setting) ? $setting : []);
            }
        }

        return $setting;
    }

    /**
     * HTTP POST 请求
     *
     * @param string $url
     * @param array  $body
     * @param array  $extraHeaders
     * @param int    $timeout  单次请求超时（秒）：默认 240s（文本对话），图片生成传 600s
     */
    protected function httpPost($url, array $body, array $extraHeaders = [], $timeout = 480)
    {
        $headers = [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Content-Type'  => 'application/json',
        ];
        $headers = array_merge($headers, $extraHeaders);

        // timeout 默认 480s（文本对话）：qwen3.8-max 对大 prompt 响应时间波动大，实测 60~300s，
        // 480s 提供足够余量；配合 maxRetry=1，最坏 480+2+480=962s 仍小于 PHP-FPM request_terminate_timeout=1200s
        // 图片生成需 600s（高分辨率或网络波动时）
        $client = new \GuzzleHttp\Client(['timeout' => $timeout, 'connect_timeout' => 15, 'verify' => false]);

        try {
            $response = $client->post($url, [
                'headers' => $headers,
                'json'    => $body,
            ]);
            return json_decode($response->getBody()->getContents(), true);
        } catch (\GuzzleHttp\Exception\RequestException $e) {
            $respBody = '';
            if ($e->hasResponse()) {
                $respBody = $e->getResponse()->getBody()->getContents();
            }
            // 优先用 Guzzle 异常消息（包含 cURL 错误描述），而非仅 code
            $errMsg = $e->getMessage();
            if ($respBody) {
                $errMsg .= ' | body: ' . mb_substr($respBody, 0, 500);
            }
            throw new Exception('AI 请求失败: ' . $errMsg);
        }
    }

    /**
     * HTTP GET 请求
     */
    protected function httpGet($url)
    {
        $client = new \GuzzleHttp\Client(['timeout' => 30, 'verify' => false]);

        try {
            $response = $client->get($url, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->apiKey,
                ],
            ]);
            return json_decode($response->getBody()->getContents(), true);
        } catch (\GuzzleHttp\Exception\RequestException $e) {
            throw new Exception('AI 查询请求失败: ' . $e->getMessage());
        }
    }

    /**
     * 下载图片到本地
     */
    protected function downloadImage($imageUrl)
    {
        $saveDir = ROOT_PATH . 'public/uploads/images/' . date('Ymd') . '/';
        if (!is_dir($saveDir)) {
            mkdir($saveDir, 0755, true);
            // CLI 可能以 root 运行，创建的目录 www 无法写入；强制放开权限
            @chmod($saveDir, 0777);
        }
        // 二次确认目录可写（防止历史遗留 root 目录）
        if (!is_writable($saveDir)) {
            @chmod($saveDir, 0777);
        }

        $filename = md5($imageUrl . time()) . '.png';
        $savePath = $saveDir . $filename;

        $client = new \GuzzleHttp\Client(['timeout' => 60, 'verify' => false]);
        try {
            $response = $client->get($imageUrl);
            $written = file_put_contents($savePath, $response->getBody()->getContents());
            if ($written === false) {
                throw new Exception('file_put_contents 返回 false，目录可能无写权限: ' . $saveDir);
            }
            @chmod($savePath, 0644);
        } catch (\Exception $e) {
            throw new Exception('图片下载失败: ' . $e->getMessage());
        }

        return '/uploads/images/' . date('Ymd') . '/' . $filename;
    }

    /**
     * 根据模型类型自动转换图片尺寸格式
     * qwen-image 系列需要 "宽*高" 格式，wan2.7 支持 "1K"/"2K"/"4K"
     */
    protected function normalizeImageSize($model, $size)
    {
        // 已经是 "宽*高" 格式，直接返回
        if (preg_match('/^\d+\*\d+$/', $size)) {
            return $size;
        }

        // qwen-image 系列需要转换为像素格式
        $isQwenImage = strpos($model, 'qwen-image') !== false;
        if (!$isQwenImage) {
            return $size; // wan2.7 等支持 1K/2K 格式
        }

        // 尺寸映射表（16:9 横版构图，最大宽度 1600px）
        $sizeMap = [
            '1K' => '1024*576',
            '2K' => '1600*900',
            '4K' => '1600*900',
        ];

        return $sizeMap[$size] ?? '1600*900';
    }
}
