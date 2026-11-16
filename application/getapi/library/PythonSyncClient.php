<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | PythonCode /api-sync 数据同步客户端（唯一实现）
// |
// | 【为什么抽出来】后台同步（Sync 控制器）与定时任务（General::postpaid_bill_pull）
// |   都要带凭证调 PythonCode 的 /api-sync/* 端点。凭证与 curl 逻辑只此一份，
// |   两处共用，避免第三份拷贝漂移（鉴权方式改一处忘另一处 = 整条同步链路静默失败）。
// |
// | 【已下线】pid + sign 静态签名（X-Pid / X-Sign），改为单一 Authorization: Bearer 头。
// |   wcpython_pid 已废弃，本类不再读取它。
// | 【已废弃】X-AppKey 头（2026-11-15 载体收敛），GET/POST 两处均改发 Bearer。
// +----------------------------------------------------------------------
namespace app\getapi\library;

use app\getapi\model\GetapiSetting;
use think\facade\Log;

class PythonSyncClient
{
    /**
     * GET 调用 PythonCode /api-sync/{endpoint}
     *
     * @param string $endpoint 端点名（如 products / categories / postpaid-bills）
     * @param array  $params   查询参数（自动 http_build_query）
     * @param int    $timeout  超时秒数
     * @return array|false  成功返回解码后的响应数组（已校验 code===0），失败返回 false
     */
    public static function get($endpoint, array $params = [], $timeout = 30)
    {
        $auth = self::auth($endpoint);
        if ($auth === null) {
            return false;
        }
        list($baseUrl, $appkey) = $auth;

        $url = rtrim($baseUrl, '/') . '/api-sync/' . $endpoint;
        if (!empty($params)) {
            $url .= '?' . http_build_query($params);
        }

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $appkey],
        ]);
        $response = curl_exec($ch);
        $error    = curl_error($ch);
        curl_close($ch);

        return self::decode($endpoint, $response, $error);
    }

    /**
     * POST 调用 PythonCode /api-sync/{endpoint}（JSON body）
     *
     * 【为什么不用 get() 发】结算回写要带一批 bill_no，塞 query string 受 URL 长度
     * 限制且日志难看。凭证与 GET 逐字相同（同一份 auth()），不会两处漂移。
     *
     * @param string $endpoint 端点名（如 postpaid-bills/settled）
     * @param array  $body     JSON 请求体
     * @param int    $timeout  超时秒数
     * @return array|false
     */
    public static function post($endpoint, array $body = [], $timeout = 30)
    {
        $auth = self::auth($endpoint);
        if ($auth === null) {
            return false;
        }
        list($baseUrl, $appkey) = $auth;

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => rtrim($baseUrl, '/') . '/api-sync/' . $endpoint,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_UNICODE),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $appkey,
                'Content-Type: application/json',
            ],
        ]);
        $response = curl_exec($ch);
        $error    = curl_error($ch);
        curl_close($ch);

        return self::decode($endpoint, $response, $error);
    }

    /**
     * 同步配置 + 凭证（GET/POST 共用，只此一处）
     *
     * 凭证只走 Authorization: Bearer 头（X-AppKey 已废弃）；自定义头名只能用连字符，
     * Nginx 默认丢弃含下划线的请求头。
     * @return array|null [baseUrl, appkey]，配置缺失返回 null
     */
    private static function auth($endpoint)
    {
        $baseUrl = (string) GetapiSetting::get('wcpython_url', '');
        $appkey  = (string) GetapiSetting::get('wcpython_appkey', '');
        if ($baseUrl === '' || $appkey === '') {
            Log::warning('PythonSyncClient: wcpython_url/appkey 未配置，跳过 ' . $endpoint);
            return null;
        }
        return [rtrim($baseUrl, '/'), $appkey];
    }

    /**
     * 统一解响应：必须是 JSON 数组且 code===0，否则返回 false 并留错误日志
     * @return array|false
     */
    private static function decode($endpoint, $response, $error)
    {
        if ($error) {
            Log::error('PythonSyncClient: curl error on ' . $endpoint . ': ' . $error);
            return false;
        }
        $data = json_decode((string) $response, true);
        if (!is_array($data) || ($data['code'] ?? -1) !== 0) {
            Log::error('PythonSyncClient: bad response on ' . $endpoint . ': ' . substr((string) $response, 0, 200));
            return false;
        }
        return $data;
    }
}
