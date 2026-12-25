<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 黑名单 IP 拦截统一响应（页面 / JSON）
// +----------------------------------------------------------------------
namespace app\common\library;

use think\exception\HttpResponseException;
use think\Response;

class BlacklistGuard
{
    const MESSAGE = '异常操作，禁止访问';

    /**
     * 拦截提示文案
     * @return string
     */
    public static function message()
    {
        return self::MESSAGE;
    }

    /**
     * 渲染禁止访问提示页（独立模板 templates/blocked.html）
     * @param int $code HTTP 状态码（默认 200，避免被 Nginx error_page 接管替换内容）
     * @return Response
     */
    public static function html($code = 200)
    {
        $static  = config('template.tpl_replace_string.__STATIC__');
        $message = self::MESSAGE;
        ob_start();
        include ROOT_PATH . 'templates' . DS . 'blocked.html';
        $html = ob_get_clean();
        return Response::create($html, 'html', $code);
    }

    /**
     * 是否期待 JSON 响应（AJAX / JSON 请求体 / Accept: application/json）
     * @param \think\Request|null $request
     * @return bool
     */
    public static function isJsonRequest($request = null)
    {
        if (!$request) {
            $request = request();
        }
        if ($request->isAjax() || $request->isJson()) {
            return true;
        }
        return stripos((string) $request->header('accept', ''), 'application/json') !== false;
    }

    /**
     * 构造 JSON 拦截响应（HTTP 200，code=403）
     * @param int $code
     * @return Response
     */
    public static function json($code = 403)
    {
        $payload = [
            'code' => $code,
            'msg'  => self::MESSAGE,
            'time' => time(),
            'data' => null,
        ];
        return Response::create($payload, 'json', 200);
    }

    /**
     * 按请求类型返回拦截响应
     * @param \think\Request|null $request
     * @return Response
     */
    public static function response($request = null)
    {
        if (self::isJsonRequest($request)) {
            return self::json();
        }
        return self::html();
    }

    /**
     * 中止请求（控制器场景使用）
     * @param \think\Request|null $request
     * @throws HttpResponseException
     */
    public static function abort($request = null)
    {
        throw new HttpResponseException(self::response($request));
    }
}
