<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 上游 /api-sync 数据同步客户端（唯一实现）
// |
// | 【为什么抽出来】后台同步（Sync 控制器）与定时任务（General::postpaid_bill_pull）
// |   都要带凭证调上游的 /api-sync/* 端点。凭证与 curl 逻辑只此一份，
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
     * GET 调用上游 /api-sync/{endpoint}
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
        curl_setopt_array($ch, self::tlsOptions($url) + [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $appkey],
        ]);
        $response = curl_exec($ch);
        $error    = curl_error($ch);
        curl_close($ch);

        return self::decode($endpoint, $response, $error);
    }

    /**
     * GET 调用上游 /api-sync/{endpoint}，返回解码后的原始响应数组（不校验 code===0）
     *
     * 【为什么单独一个方法】file-meta 这类查询端点用业务 code 区分结果
     * （code=0 成功 / code=40002 文件不存在等），调用方需要读到 desc 并按原码透传；
     * get() 会把非 0 一律压成 false，丢失 40002 语义。凭证与 get() 同一份 auth()。
     * 传输失败 / 非 JSON 返回 null 并留日志。
     *
     * @param string $endpoint 端点名（如 file-meta）
     * @param array  $params   查询参数（自动 http_build_query）
     * @param int    $timeout  超时秒数
     * @return array|null 解码后的响应数组（含非 0 code），传输/解析失败返回 null
     */
    public static function getJson($endpoint, array $params = [], $timeout = 10)
    {
        $auth = self::auth($endpoint);
        if ($auth === null) {
            return null;
        }
        list($baseUrl, $appkey) = $auth;

        $url = rtrim($baseUrl, '/') . '/api-sync/' . $endpoint;
        if (!empty($params)) {
            $url .= '?' . http_build_query($params);
        }

        $ch = curl_init();
        curl_setopt_array($ch, self::tlsOptions($url) + [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $appkey],
        ]);
        $response = curl_exec($ch);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($error) {
            Log::error('PythonSyncClient: curl error on ' . $endpoint . ': ' . $error);
            return null;
        }
        $data = json_decode((string) $response, true);
        if (!is_array($data)) {
            Log::error('PythonSyncClient: bad response on ' . $endpoint . ': ' . substr((string) $response, 0, 200));
            return null;
        }
        return $data;
    }

    /**
     * GET 调用 /api-sync/{endpoint} 并返回原始二进制（不解 JSON）
     *
     * 【为什么单独一个方法】Skill 技能包端点 skill-package 成功时返回 zip 二进制，
     * 走 get() 会被 json_decode 判成坏响应。凭证与 get() 同一份 auth()，不会漂移。
     * 失败语义：curl 错误 / 非 200 / 对端回 JSON（code=1 无包等）均返回 false 并留日志；
     * 只有 application/zip 响应才返回原始字节串。
     *
     * @param string $endpoint 端点名（如 skill-package）
     * @param array  $params   查询参数（自动 http_build_query）
     * @param int    $timeout  超时秒数（zip 包可能较大，调用方可适当放宽）
     * @return string|false 成功返回原始二进制，失败返回 false
     */
    public static function getRaw($endpoint, array $params = [], $timeout = 60)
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
        curl_setopt_array($ch, self::tlsOptions($url) + [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $appkey],
        ]);
        $response    = curl_exec($ch);
        $error       = curl_error($ch);
        $httpCode    = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);

        if ($error) {
            Log::error('PythonSyncClient: curl error on ' . $endpoint . ': ' . $error);
            return false;
        }
        if ($httpCode !== 200) {
            Log::error('PythonSyncClient: http ' . $httpCode . ' on ' . $endpoint);
            return false;
        }
        // 对端用 JSON 回报业务失败（如无包 code=1）；只有 zip 才是成功载荷
        if (stripos($contentType, 'application/zip') === false) {
            Log::error('PythonSyncClient: non-zip response on ' . $endpoint . ': ' . substr((string) $response, 0, 200));
            return false;
        }
        return (string) $response;
    }

    /**
     * POST 调用上游 /api-sync/{endpoint}（JSON body）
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
        curl_setopt_array($ch, self::tlsOptions(rtrim($baseUrl, '/') . '/api-sync/' . $endpoint) + [
            CURLOPT_URL            => rtrim($baseUrl, '/') . '/api-sync/' . $endpoint,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_UNICODE),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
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
     * 后付费 v2 keyset 查账。每次请求使用新 nonce，签名覆盖实际 query。
     */
    public static function getPostpaid(array $params = [], $timeout = 30)
    {
        return self::postpaidRequest('GET', 'postpaid-bills', $params, 'bill-pull', '', $timeout);
    }

    /**
     * 后付费 v2 回写。body 只规范化一次，签名与 curl 发送同一组字节。
     */
    public static function postPostpaid(array $body = [], $timeout = 30)
    {
        return self::postpaidRequest('POST', 'postpaid-bills/settled', [], 'bill-ack', $body, $timeout);
    }

    private static function postpaidRequest($method, $endpoint, array $params, $purpose, $body, $timeout)
    {
        $auth = self::auth($endpoint);
        if ($auth === null) {
            return false;
        }
        list($baseUrl, $appkey) = $auth;
        $path = '/api-sync/' . $endpoint;
        $query = [];
        foreach ($params as $key => $value) {
            $query[] = [(string) $key, (string) $value];
        }
        $canonicalQuery = PostpaidProtocol::canonicalQuery($query);
        $rawBody = $method === 'POST' ? PostpaidProtocol::canonicalJson($body) : '';
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(16));
        $signature = PostpaidProtocol::sign(
            $appkey, $method, $path, $query, $purpose, $timestamp, $nonce, $rawBody
        );
        $url = rtrim($baseUrl, '/') . $path . ($canonicalQuery === '' ? '' : '?' . $canonicalQuery);
        $options = self::tlsOptions($url) + [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $appkey,
                'X-Postpaid-Version: v2',
                'X-Postpaid-Purpose: ' . $purpose,
                'X-Postpaid-Timestamp: ' . $timestamp,
                'X-Postpaid-Nonce: ' . $nonce,
                'X-Postpaid-Signature: ' . $signature,
            ],
        ];
        if ($method === 'POST') {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = $rawBody;
            $options[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json';
        }
        $ch = curl_init();
        curl_setopt_array($ch, $options);
        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);
        return self::decode($endpoint, $response, $error);
    }

    /**
     * 所有出站请求共用的 TLS 校验；HTTPS 找不到 CA bundle 时直接失败，绝不降级。
     * 凭据只允许发往 HTTPS，或精确本机回环 HTTP；其它协议与远程 HTTP 一律拒绝。
     */
    private static function tlsOptions($url): array
    {
        $options = [
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];
        $parts = parse_url((string) $url);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass'])
            || (isset($parts['port']) && ((int) $parts['port'] < 1 || (int) $parts['port'] > 65535))) {
            throw new \RuntimeException('PythonSyncClient: 出站 URL 非法，拒绝携带凭据发起请求');
        }
        $scheme = strtolower((string) $parts['scheme']);
        // PHP parse_url() 对 IPv6 返回带方括号的 host，回环比较前需去掉。
        $host = strtolower(trim((string) $parts['host'], '[]'));
        if ($scheme === 'http') {
            if (!in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
                throw new \RuntimeException('PythonSyncClient: 禁止向远程 HTTP 目标发送凭据');
            }
            return $options;
        }
        if ($scheme !== 'https') {
            throw new \RuntimeException('PythonSyncClient: 仅允许 HTTPS 或本机回环 HTTP');
        }

        $candidates = [
            (string) getenv('WCPYTHON_CA_BUNDLE'),
            (string) ini_get('curl.cainfo'),
            (string) ini_get('openssl.cafile'),
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
        ];
        foreach ($candidates as $candidate) {
            if ($candidate !== '' && is_file($candidate)) {
                $options[CURLOPT_CAINFO] = $candidate;
                return $options;
            }
        }
        throw new \RuntimeException('PythonSyncClient: 未找到有效 CA bundle，拒绝发起 HTTPS 请求');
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
