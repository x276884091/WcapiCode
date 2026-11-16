<?php
namespace app\seotool\library;

/**
 * 百度搜索资源平台 - URL主动推送
 * 接口文档: https://ziyuan.baidu.com/college/courseinfo?id=267&page=2
 */
class BaiduPush
{
    protected $site;
    protected $token;

    public function __construct($site = '', $token = '')
    {
        $this->site  = $site  ?: config('seo_baidu_site');
        $this->token = $token ?: config('seo_baidu_token');
    }

    /**
     * 推送URL列表到百度
     * @param array $urls URL数组
     * @return array ['status'=>bool, 'success'=>int, 'remain'=>int, 'response'=>string, 'error_msg'=>string]
     */
    public function push(array $urls)
    {
        if (empty($urls)) {
            return $this->result(false, 0, 0, '', '没有可推送的URL');
        }
        if (empty($this->site) || empty($this->token)) {
            return $this->result(false, 0, 0, '', '百度站点或Token未配置');
        }

        $apiUrl = 'http://data.zz.baidu.com/urls?site=' . $this->site . '&token=' . $this->token;
        $body   = implode("\n", $urls);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $apiUrl,
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => ['Content-Type: text/plain'],
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($error) {
            return $this->result(false, 0, 0, $response ?: '', 'CURL错误: ' . $error);
        }

        $json = @json_decode($response, true);
        $remain = isset($json['remain']) ? (int)$json['remain'] : 0;

        if ($httpCode == 200 && isset($json['success'])) {
            return [
                'status'    => true,
                'success'   => (int)$json['success'],
                'remain'    => $remain,
                'response'  => $response,
                'error_msg' => '',
            ];
        }

        // 失败时也提取remain，便于配额预警
        $errorMsg = isset($json['message']) ? $json['message'] : 'HTTP ' . $httpCode;
        if (stripos($errorMsg, 'over quota') !== false) {
            $errorMsg = "今日配额已用完（剩余{$remain}条），请明天再试";
        }
        return $this->result(false, 0, $remain, $response, $errorMsg);
    }

    private function result($status, $success, $remain, $response, $errorMsg)
    {
        return [
            'status'    => $status,
            'success'   => $success,
            'remain'    => $remain,
            'response'  => $response,
            'error_msg' => $errorMsg,
        ];
    }
}
