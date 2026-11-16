<?php
namespace app\common\behavior;

use think\facade\Request;

/**
 * 智能域名路由行为（双域名模式，可选）
 *
 * 主域名（web_site_xtym）：页面访问（SEO、文档、会员中心等）
 * API域名（web_site_apiym）：API 接口调用（/api/*、/mcp）
 *
 * 规则：
 * 1. 域名未配置（为空）→ 不做任何跳转，站点按当前访问域名正常运行
 * 2. API 端点请求（/api/*、/mcp）→ 应在 API 域名，否则 301 到 API 域名
 * 3. 非 API 请求 → 应在主域名，否则 301 到主域名
 * 不会死循环：跳到目标域名后命中对应分支的 return 条件即停止
 */
class DomainRoute
{
    public function run($params)
    {
        $request = Request::instance();
        $host    = strtolower((string) $request->host());
        $mainYm  = strtolower((string) config('web_site_xtym'));
        $apiYm   = strtolower((string) config('web_site_apiym'));

        // 主域名未配置则不处理（安装后默认留空，由管理员在后台按需配置）
        if (empty($mainYm)) {
            return;
        }

        $isApi = self::isApiEndpoint($request);

        if ($isApi) {
            // API 端点：应在 API 域名
            if ($apiYm && $host !== $apiYm) {
                self::redirect301($apiYm, $request);
            }
        } else {
            // 非 API 请求：应在主域名
            if ($host !== $mainYm) {
                self::redirect301($mainYm, $request);
            }
        }
    }

    /**
     * 检测是否为 API 端点请求（/api/* 或 /mcp）
     */
    protected static function isApiEndpoint($request)
    {
        // 1. ThinkPHP 解析后的 pathinfo
        $pathInfo = strtolower((string) $request->pathinfo());
        if (strpos($pathInfo, 'api/') === 0 || $pathInfo === 'mcp') {
            return true;
        }

        // 2. 原始请求 URI（覆盖未 rewrite 场景）
        $requestUri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
        $uriPath    = strtolower(explode('?', $requestUri)[0]);
        if (strpos($uriPath, '/api/') === 0 || $uriPath === '/mcp') {
            return true;
        }

        // 3. s 参数（Nginx rewrite 后 s=/api/... 场景）
        $sParam = strtolower((string) $request->param('s', ''));
        if (strpos($sParam, '/api/') === 0 || $sParam === '/mcp') {
            return true;
        }

        return false;
    }

    /**
     * 执行 301 重定向（仅对 GET 请求，避免丢失 POST 数据）
     */
    protected static function redirect301($targetHost, $request)
    {
        if ($request->isPost() || $request->isAjax()) {
            return;
        }
        // 协议跟随当前请求，避免站点未启用 HTTPS 时被强制跳到 https 导致无法访问
        $target = $request->scheme() . '://' . $targetHost . $request->url();
        header('HTTP/1.1 301 Moved Permanently');
        header('Location: ' . $target);
        exit;
    }
}
