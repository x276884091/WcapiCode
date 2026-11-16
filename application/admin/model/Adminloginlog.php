<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 后台管理员登录日志
// +----------------------------------------------------------------------
namespace app\admin\model;

use app\member\model\MemberLoginlog;
use think\Model;

class Adminloginlog extends Model
{
    // 显式指定数据表名（不含前缀），对齐建表 SQL: yzn_admin_loginlog
    protected $name = 'admin_loginlog';

    protected $autoWriteTimestamp = false;

    /**
     * 记录登录日志
     * @param int    $uid        管理员ID
     * @param string $username   管理员用户名
     * @param bool   $isOffsite  是否异地登录
     * @return bool
     */
    public static function record($uid, $username, $isOffsite = false)
    {
        try {
            $request   = request();
            $userAgent = $request->server('HTTP_USER_AGENT', '');
            // 复用会员端的 UA / IP 解析逻辑，避免重复实现
            $device = MemberLoginlog::parseDevice($userAgent);
            $ip     = $request->ip();
            $ipInfo = MemberLoginlog::parseIpLocation($ip);
            $uaInfo = MemberLoginlog::parseUserAgent($userAgent);

            return self::create([
                'uid'        => (int) $uid,
                'username'   => (string) $username,
                'login_time' => time(),
                'login_ip'   => $ip,
                'region'     => $ipInfo['region'],
                'network'    => $ipInfo['network'],
                'device'     => $device,
                'os'         => $uaInfo['os'],
                'browser'    => $uaInfo['browser'],
                'status'     => 1,
                'is_offsite' => $isOffsite ? 1 : 0,
            ]) ? true : false;
        } catch (\Throwable $e) {
            // 日志写入失败不影响登录主流程，但记录真实异常便于排查
            try {
                \think\facade\Log::error('Adminloginlog::record failed: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            } catch (\Throwable $ignored) {
            }
            return false;
        }
    }

    /**
     * 清理超过指定天数的日志
     * @param int $days 保留天数
     * @return int 删除条数
     */
    public static function cleanOld($days = 90)
    {
        $expireTime = time() - ($days * 86400);
        return self::where('login_time', '<', $expireTime)->delete();
    }
}
