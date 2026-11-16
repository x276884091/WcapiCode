<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | API后端代理基类（Proxy 专用）
// +----------------------------------------------------------------------
namespace app\getapi\library;

use app\getapi\model\GetapiSetting;

abstract class ApiBackendBase
{
    /**
     * 当前接口的后端接口标识
     * @var string
     */
    protected $api = '';

    /**
     * 最近一次上游调用跟踪数据（供 GatewayService 读取 upstream_request_id）
     * @var array
     */
    protected $lastCall = ['latency_ms' => 0, 'upstream_request_id' => ''];

    /**
     * 网关注入的上下文信息（如 uid、source 等）
     * @var array
     */
    protected $context = [];

    /**
     * 设置当前接口的后端接口标识（代理类插件按此分发）
     * @param string $api
     * @return $this
     */
    public function setApi($api)
    {
        $this->api = $api;
        return $this;
    }

    /**
     * 设置网关上下文（uid/source 等，供插件按需读取）
     * @param array $ctx
     * @return $this
     */
    public function setContext(array $ctx)
    {
        $this->context = array_merge($this->context, $ctx);
        return $this;
    }

    /**
     * 读取上下文
     * @param string $key
     * @param mixed  $default
     * @return mixed
     */
    protected function getContext($key, $default = null)
    {
        return isset($this->context[$key]) ? $this->context[$key] : $default;
    }

    /**
     * 执行 API 调用
     * @param array $params 业务参数（已去除鉴权字段）
     * @return array ['code' => 0, 'desc' => '成功', 'data' => [...]]
     */
    abstract public function invoke(array $params): array;

    /**
     * 读取模块设置
     * @param string $key
     * @param mixed  $default
     * @return mixed
     */
    protected function setting($key, $default = null)
    {
        return GetapiSetting::get($key, $default);
    }

    /**
     * 返回成功
     */
    protected function success($data = null, $desc = '成功')
    {
        return ['code' => 0, 'desc' => $desc, 'data' => $data];
    }

    /**
     * 返回失败
     */
    protected function error($desc = '操作失败', $code = 50000, $data = null)
    {
        return ['code' => $code, 'desc' => $desc, 'data' => $data];
    }

    /**
     * HTTP POST 请求（JSON）
     */
    protected function httpPostJson($url, $data = [], $headers = [], $timeout = 10)
    {
        $start = microtime(true);
        $ch = curl_init();
        $jsonBody = json_encode($data, JSON_UNESCAPED_UNICODE);
        $defaultHeaders = ['Content-Type: application/json', 'Content-Length: ' . strlen($jsonBody)];
        $headers = array_merge($defaultHeaders, $headers);
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $jsonBody,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);
        $response = curl_exec($ch);
        $errno    = curl_errno($ch);
        $error    = curl_error($ch);
        curl_close($ch);
        $this->lastCall['latency_ms'] = (int) ((microtime(true) - $start) * 1000);
        if ($errno) {
            // 异常码使用 curl_errno 本身（而不是统一塑 50001）：调用方需要区分
            // 「连接期失败（请求未送达，可安全重试）」与「读超时（已送达并已执行，不可重试）」。
            // 文案保留不变，仅异常码变精确。
            throw new \Exception("HTTP请求失败: {$error}", (int) $errno ?: 50001);
        }
        return $response;
    }

    /**
     * 获取最近一次上游调用跟踪数据（供 GatewayService 读取）
     */
    public function getLastCall()
    {
        return $this->lastCall;
    }



}
