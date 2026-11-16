<?php
namespace app\seotool\library;

/**
 * Bing Webmaster Tools - URL主动推送（Batch）
 * 接口文档: https://blogs.bing.com/webmaster/november-2019/Accessing-Bing-webmaster-tools-api-using-cURL
 */
class BingPush
{
    protected $siteUrl;
    protected $apikey;

    const BATCH_ENDPOINT = 'https://ssl.bing.com/webmaster/api.svc/json/SubmitUrlBatch';
    const QUOTA_ENDPOINT = 'https://ssl.bing.com/webmaster/api.svc/json/GetUrlSubmissionQuota';

    public function __construct($siteUrl = '', $apikey = '')
    {
        $this->siteUrl = $siteUrl ?: config('seo_bing_siteurl');
        $this->apikey  = $apikey  ?: config('seo_bing_apikey');
    }

    /**
     * 批量推送URL到必应
     * @param array $urls URL数组
     * @return array ['status'=>bool, 'success'=>int, 'remain'=>int, 'response'=>string, 'error_msg'=>string]
     */
    public function push(array $urls)
    {
        if (empty($urls)) {
            return $this->result(false, 0, 0, '', '没有可推送的URL');
        }
        if (empty($this->siteUrl) || empty($this->apikey)) {
            return $this->result(false, 0, 0, '', '必应站点或API密钥未配置');
        }

        $apiUrl  = self::BATCH_ENDPOINT . '?apikey=' . urlencode($this->apikey);
        $payload = json_encode([
            'siteUrl' => $this->siteUrl,
            'urlList' => array_values($urls),
        ]);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $apiUrl,
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'charset: utf-8',
            ],
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($error) {
            return $this->result(false, 0, 0, $response ?: '', 'CURL错误: ' . $error);
        }

        // 必应成功返回 {"d":null}，HTTP 200
        if ($httpCode == 200) {
            // 查询配额
            $quota  = $this->getQuota();
            $remain = $quota['daily'] ?? 0;
            return $this->result(true, count($urls), $remain, $response, '');
        }

        $json     = @json_decode($response, true);
        $errorMsg = isset($json['Message']) ? $json['Message'] : 'HTTP ' . $httpCode;
        return $this->result(false, 0, 0, $response, $errorMsg);
    }

    /**
     * 查询必应推送配额
     * @return array ['daily'=>int, 'monthly'=>int]
     */
    public function getQuota()
    {
        if (empty($this->siteUrl) || empty($this->apikey)) {
            return ['daily' => 0, 'monthly' => 0];
        }

        $apiUrl = self::QUOTA_ENDPOINT . '?siteUrl=' . urlencode($this->siteUrl) . '&apikey=' . urlencode($this->apikey);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $apiUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);

        $json = @json_decode($response, true);
        if (isset($json['d'])) {
            return [
                'daily'   => (int)($json['d']['DailyQuota'] ?? 0),
                'monthly' => (int)($json['d']['MonthlyQuota'] ?? 0),
            ];
        }
        return ['daily' => 0, 'monthly' => 0];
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
