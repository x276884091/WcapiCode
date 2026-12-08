<?php
// +----------------------------------------------------------------------
// | getapi - 上游 后端通用代理
// +----------------------------------------------------------------------
namespace app\getapi\library;

use app\getapi\model\GetapiSetting;

/**
 * 所有 API 统一由本类转发到 上游 后端服务，
 * 按产品的「后端接口标识」(jk_mark) 动态路由。
 *
 * 协议约定（AppKey 鉴权，Header 传凭证与元数据，JSON 传业务参数）：
 *   请求: POST {通道调用地址}/api/{后端接口标识}
 *         Content-Type: application/json
 *         Header: Authorization: Bearer {wcpython_appkey}, X-Request-ID: {追踪ID}
 *         Body:   {业务参数 JSON}
 *   响应: {"code":0,"desc":"成功","data":{...},"request_id":"..."}   code=0 表示成功
 *
 * 【已下线】pid + sign 静态签名（X-Pid / X-Sign）。签名输入只含 pid，不含业务参数、
 * 时间戳与 nonce，既无防篡改也无防重放，安全等级与直接传 key 等价，故整体取消。
 * 【已废弃】X-AppKey 头（2026-11-15 载体收敛），改发 Authorization: Bearer。
 * wcpython_appkey 从此是本网关的唯一凭证，它与 上游网关账号（uid=1）的
 * 主key（member_api.appkey）是同一份值的两处存储，改一处必须同步改另一处。
 */
class Proxy extends ApiBackendBase
{
    /**
     * 转发调用到 Python 后端
     */
    public function invoke(array $params): array
    {
        // 调用地址：统一从模块设置读取
        $baseUrl = $this->setting('wcpython_url', 'http://127.0.0.1:8900');

        // 本站 在 上游的主key（网关唯一凭证，wcpython_pid 已废弃不再读取）
        $appkey = (string) $this->setting('wcpython_appkey', '');
        if ($appkey === '') {
            return $this->error('Python后端未配置 wcpython_appkey，请在后台「API平台设置」中填写', 50001);
        }

        // 超时(秒)：配置项之上再压一道 60 秒硬上限。
        // 依据：PHP-FPM request_terminate_timeout=120s 是墙钟硬杀，历史 25814 次调用最长 30s、≥60s 为 0 次；
        // 旧值 185 永远等不到，进程先被 SIGTERM 杀掉，结果 502 + 日志与扣费都不落、上游成本已花。
        // 压到 60 让 PHP 自己干净超时，上游 gunicorn 侧 120s 尚未到点，断开后最多再跑 60s 被回收。
        $timeout = min(60, max(1, (int) $this->setting('wcpython_timeout', 30)));

        // 重试次数：从模块设置读取，默认 1 次
        $retry = max(1, (int) $this->setting('wcpython_retry', 1));

        $url = rtrim($baseUrl, '/') . '/api/' . rawurlencode($this->api);

        // 请求头：鉴权(Authorization: Bearer) + 追踪ID + 调用来源 + 终端用户信息
        // X-Call-Source: gateway —— 告知 上游「本次调用经本站网关发起」。
        // 上游 会把它记进 api_call_log.call_source，并在异步任务完成后随账单通知
        // (notice_info.source) 回传；Acceptnotice 据此判定该不该扣费——
        // 非 gateway 的通知（对方内部直连测试等）一律不扣费、直接结束，避免无谓重试。
        // 头名只能用连字符：Nginx 默认丢弃含下划线的请求头（underscores_in_headers off）。
        $headers = [
            'Authorization: Bearer ' . $appkey,
            'X-Call-Source: gateway',
        ];
        $requestId = (string) $this->getContext('request_id', '');
        if ($requestId !== '') {
            $headers[] = 'X-Request-ID: ' . $requestId;
        }
        $resp = null;
        $lastError = '';

        // 业务参数直接 JSON 发送（无需 form 包裹）
        $jsonBody = !empty($params) ? $params : new \stdClass();

        for ($i = 0; $i < max(1, $retry); $i++) {
            try {
                $resp = $this->httpPostJson($url, $jsonBody, $headers, $timeout);
                break;
            } catch (\Exception $e) {
                $lastError = $e->getMessage();
                // 【重试白名单】只对「请求确定没送达 App」的连接期错误重试。
                // 旧写法对任意 Exception 重试，而本通道是按上游用量计费的：读超时
                // （请求已送达到并已在 App 里执行）一旦重投，就会让上游跑两遍：用户多扣一倍、
                // 平台多付一份上游成本（bill_no 含 call_log_id，两次调用形不成幂等）。
                if ($i + 1 < max(1, $retry) && !self::isConnectFailure($e->getCode(), $lastError)) {
                    // 非连接期错误（读超时/上游业务报错/HTTP 5xx 等）不再重试，直接用本次错误返回
                    break;
                }
            }
        }
        if ($resp === null) {
            return $this->error('Python后端请求失败: ' . $lastError, 50001);
        }

        $data = json_decode($resp, true);
        if (!is_array($data)) {
            return $this->error('Python后端响应解析失败', 50002);
        }
        // 空对象保真：assoc 解码把 {} 变成 []，下游 json_encode 会输出 [] 而非 {}
        // （实测：上游 taskresult 未完成时 returns_data 恒 {}，代理后变 []）。
        // 对照对象形态参考只还原「空对象」，非空 dict 仍保持关联数组，下游数组访问不受影响。
        // 空对象序列化恒为 "{}"，故原文不含 "{}" 的响应不可能丢失空对象，跳过可省一次全量解析。
        if (strpos($resp, '{}') !== false) {
            $objRef = json_decode($resp, false);
            if ($objRef instanceof \stdClass) {
                self::restoreEmptyObjects($data, $objRef);
            }
        }
        // 处理 FastAPI 非标准响应（如 404 {"detail":"Not Found"}）
        if (!isset($data['code']) && isset($data['detail'])) {
            return $this->error('Python后端路由错误: ' . $data['detail'], 50003);
        }
        // 提取 上游日志追踪ID
        if (isset($data['request_id']) && $data['request_id'] !== '') {
            $this->lastCall['upstream_request_id'] = (string) $data['request_id'];
        }
        // 提取上游追踪ID（data 内部协议字段，提取后剥离）
        if (isset($data['data']['_upstream_request_id']) && $data['data']['_upstream_request_id'] !== '') {
            $this->lastCall['upstream_request_id'] = (string) $data['data']['_upstream_request_id'];
        } elseif (isset($data['data']['upstream_request_id']) && $data['data']['upstream_request_id'] !== '') {
            $this->lastCall['upstream_request_id'] = (string) $data['data']['upstream_request_id'];
        } elseif (isset($data['data']['call_id'])) {
            $this->lastCall['upstream_request_id'] = (string) $data['data']['call_id'];
        }
        // 剥离内部追踪字段
        if (isset($data['data']) && is_array($data['data'])) {
            unset($data['data']['_upstream_request_id'], $data['data']['upstream_request_id'], $data['data']['call_id']);
        }
        return [
            'code' => isset($data['code']) ? (int) $data['code'] : 0,
            'desc' => isset($data['desc']) ? $data['desc'] : '成功',
            'data' => isset($data['data']) ? $data['data'] : null,
        ];
    }

    /**
     * 还原 assoc 解码丢失的空对象（{} → [] → json_encode 输出 []）
     *
     * 递归对照对象形态参考（$ref = json_decode assoc=false 的结果）：
     * 仅当 $ref 为 stdClass 且 $assoc 对应位置为空数组时替换为 new \stdClass()；
     * 非空结构保持关联数组（下游 isset/数组访问行为不变；stdClass 上
     * isset($obj['key']) 安全返 false，invoke 的 unset 块有 is_array 守卫）。
     */
    protected static function restoreEmptyObjects(&$assoc, $ref)
    {
        if ($ref instanceof \stdClass) {
            if (is_array($assoc) && empty($assoc)) {
                $assoc = new \stdClass();
                return;
            }
            if (!is_array($assoc)) {
                return;
            }
            foreach ($ref as $k => $v) {
                if (array_key_exists($k, $assoc)) {
                    self::restoreEmptyObjects($assoc[$k], $v);
                }
            }
            return;
        }
        if (is_array($ref) && is_array($assoc)) {
            foreach ($ref as $k => $v) {
                if (array_key_exists($k, $assoc)) {
                    self::restoreEmptyObjects($assoc[$k], $v);
                }
            }
        }
    }

    /**
     * 判定是否为「请求未送达」的连接期错误（只有一类可以安全重试）
     *
     * httpPostJson 现在把 curl_errno 直接作为异常码抛出（28=读超时、7=连不上、6=解不了域名），
     * 优先按码判断；同时保留文案判断，兼容旧版本残留与基类之外的其他异常来源。
     */
    protected static function isConnectFailure($code, $message)
    {
        // CURLE_COULDNT_RESOLVE_HOST(6) / CURLE_COULDNT_CONNECT(7) / CURLE_OPERATION_TIMEDOUT(28)
        // 仅当前两个可重试；28（读超时）已送达，排除
        if (in_array((int) $code, [6, 7], true)) {
            return true;
        }
        return (bool) preg_match('/could not resolve host|couldn\'t connect|connection refused|failed connecting/i', (string) $message);
    }

}
