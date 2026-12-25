<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 全站黑名单 IP 拦截中间件（GET/POST 一律拦截）
// +----------------------------------------------------------------------
namespace app\common\middleware;

use app\common\library\BlacklistGuard;
use app\member\service\Blacklist;
use think\facade\Log;
use think\facade\Session;

class BlacklistIp
{
    /**
     * @param \think\Request $request
     * @param \Closure       $next
     * @return \think\Response
     */
    public function handle($request, \Closure $next)
    {
        $blocked = false;
        try {
            // 后台入口与已登录管理员豁免，避免运维被误锁
            $isAdminModule = strtolower((string) $request->module()) === 'admin';
            if (!$isAdminModule && !Session::has('admin')) {
                $ip = $request->ip();
                if ($ip && Blacklist::isIpBlocked($ip)) {
                    $blocked = true;
                }
            }
        } catch (\Throwable $e) {
            // 黑名单校验异常不阻断正常访问
            try {
                Log::record('blacklist ip check error: ' . $e->getMessage(), 'error');
            } catch (\Throwable $ignore) {
            }
        }

        if ($blocked) {
            return BlacklistGuard::response($request);
        }
        return $next($request);
    }
}
