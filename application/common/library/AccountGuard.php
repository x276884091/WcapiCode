<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 禁用账号统一拦截（页面 / JSON 响应）
// +----------------------------------------------------------------------
namespace app\common\library;

use think\exception\HttpResponseException;
use think\Response;

class AccountGuard
{
    /**
     * 提取用于展示的账号名：优先 username，其次 email
     * @param mixed $user 会员模型 / 数组
     * @return string
     */
    public static function account($user = null)
    {
        if (is_object($user)) {
            $user = method_exists($user, 'toArray') ? $user->toArray() : get_object_vars($user);
        }
        if (!is_array($user)) {
            return '';
        }
        $account = isset($user['username']) ? trim((string) $user['username']) : '';
        if ($account === '' && isset($user['email'])) {
            $account = trim((string) $user['email']);
        }
        return $account;
    }

    /**
     * 禁用提示文案
     * @param mixed $user
     * @return string
     */
    public static function message($user = null)
    {
        $account = self::account($user);
        if ($account === '') {
            return '您的账号已被系统禁用';
        }
        return '您的账号' . $account . '，已被系统禁用';
    }

    /**
     * 渲染禁用提示页（独立模板 templates/disabled.html）
     * @param mixed $user
     * @param int   $code HTTP 状态码（默认 200，避免被 Nginx error_page 接管替换内容）
     * @return Response
     */
    public static function html($user = null, $code = 200)
    {
        $message = self::message($user);
        $static  = config('template.tpl_replace_string.__STATIC__');
        ob_start();
        include ROOT_PATH . 'templates' . DS . 'disabled.html';
        $html = ob_get_clean();
        return Response::create($html, 'html', $code);
    }

    /**
     * 是否期待 JSON 响应（AJAX / JSON 请求体 / Accept: application/json）
     * @return bool
     */
    public static function isJsonRequest()
    {
        $request = request();
        if ($request->isAjax() || $request->isJson()) {
            return true;
        }
        return stripos((string) $request->header('accept', ''), 'application/json') !== false;
    }

    /**
     * 禁用页地址（携带账号名用于展示）
     * @param mixed $user
     * @return string
     */
    public static function pageUrl($user = null)
    {
        $account = self::account($user);
        $url     = url('member/index/disabled');
        return $account === '' ? $url : $url . '?username=' . rawurlencode($account);
    }

    /**
     * 构造 JSON 失败响应（HTTP 200，code != 1，携带禁用标记与禁用页地址）
     * 供前端 AJAX 统一识别并跳转禁用页
     * @param mixed $user
     * @param int   $code 业务码（非 1 即失败）
     * @return Response
     */
    public static function json($user = null, $code = 403)
    {
        $payload = [
            'code' => $code,
            'msg'  => self::message($user),
            'time' => time(),
            'data' => [
                'disabled'     => 1,
                'disabled_url' => self::pageUrl($user),
            ],
        ];
        return Response::create($payload, 'json', 200);
    }

    /**
     * 中止请求（保证控制器动作不执行）：
     * - AJAX/JSON 请求：HTTP 200 + JSON（code=403），由前端展示 msg / 跳转禁用页
     * - 普通页面请求：禁用提示页（HTTP 200，页面内容明确提示已禁用）
     * @param mixed $user
     * @throws HttpResponseException
     */
    public static function abort($user = null)
    {
        if (self::isJsonRequest()) {
            throw new HttpResponseException(self::json($user));
        }
        throw new HttpResponseException(self::html($user));
    }
}
