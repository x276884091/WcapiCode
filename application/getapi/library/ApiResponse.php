<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 对外API网关统一响应构造器
// | 协议: {code, desc, data, request_id} + 语义化HTTP状态码
// +----------------------------------------------------------------------
namespace app\getapi\library;

use think\Response;

class ApiResponse
{
    /**
     * 构造 JSON 响应（含语义化HTTP状态码）
     * CORS 由 Nginx 层统一处理，PHP 不再设置
     * @param int    $code      业务错误码（0=成功）
     * @param string $desc      描述
     * @param mixed  $data      业务数据
     * @param string $requestId 请求追踪ID（留空自动生成）
     * @return Response
     */
    public static function make($code, $desc, $data, $requestId = '')
    {
        $code = (int) $code;
        $result = [
            'code'       => $code,
            'desc'       => $desc,
            'data'       => $data,
            'request_id' => $requestId ? $requestId : self::genRequestId(),
        ];
        return Response::create($result, 'json', self::httpStatus($code));
    }

    /**
     * 生成请求追踪ID（32位hex）
     */
    public static function genRequestId()
    {
        if (function_exists('random_bytes')) {
            return bin2hex(random_bytes(16));
        }
        return md5(uniqid('', true) . mt_rand());
    }

    /**
     * 业务错误码 → HTTP状态码映射
     * 码段约定: 400xx参数 401xx鉴权 402xx余额 403xx权限 404xx资源不存在 429xx限流
     *          500xx平台系统 501xx上游鉴权配额 502xx上游业务 503xx通道停用
     *
     * 401xx 段内有一处刻意例外：40104（该 key 已关闭）与 40106（IP 不在白名单）
     * 属于「凭证有效但被策略拒绝」，返回 403 而不是 401，与 PythonCode
     * app/middleware/auth.py 及本侧 Mcp.php 逐条同口径——调用方据此判断
     * 「该改凭证」（401）还是「该改配置」（403）。只有 40101 才是 401。
     *
     * 已下线：997（API调用已关闭）。账号级总开关关闭现由 AuthService 抛 40101，
     * key 级开关关闭抛 40104，不再有 997 这个码。
     */
    public static function httpStatus($code)
    {
        $code = (int) $code;
        if ($code === 0) {
            return 200;
        }
        if ($code === 40104 || $code === 40106) {
            return 403;
        }
        switch ((int) ($code / 100)) {
            case 400: return 400;
            case 401: return 401;
            case 402: return 402;
            case 403: return 403;
            case 404: return 404; // 40404 等，与 PythonCode error_not_found 的 HTTP 404 同口径
            case 429: return 429;
            case 500: return 500;
            case 501: return 502;
            case 502: return 502;
            case 503: return 503;
            default:
                if ($code >= 50000) {
                    return 502;
                }
                return $code >= 40000 ? 400 : 200;
        }
    }
}
