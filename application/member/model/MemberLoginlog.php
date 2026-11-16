<?php
namespace app\member\model;

use think\Model;
use cznet\IpLocation;

class MemberLoginlog extends Model
{
    protected $autoWriteTimestamp = false;

    /**
     * 记录登录日志
     * @param int    $uid      会员ID
     * @param string $username 会员用户名
     * @return bool
     */
    public static function record($uid, $username)
    {
        $request   = request();
        $userAgent = $request->server('HTTP_USER_AGENT', '');
        $device    = self::parseDevice($userAgent);
        $ip        = $request->ip();
        $ipInfo    = self::parseIpLocation($ip);
        $uaInfo    = self::parseUserAgent($userAgent);

        return self::create([
            'uid'        => $uid,
            'username'   => $username,
            'login_time' => time(),
            'login_ip'   => $ip,
            'region'     => $ipInfo['region'],
            'network'    => $ipInfo['network'],
            'device'     => $device,
            'os'         => $uaInfo['os'],
            'browser'    => $uaInfo['browser'],
        ]) ? true : false;
    }

    /**
     * 简单判断设备类型
     * @param string $ua User-Agent
     * @return string
     */
    public static function parseDevice($ua)
    {
        if (preg_match('/Mobile|Android|iPhone|iPod|iPad|Windows Phone|MQQBrowser|MicroMessenger/i', $ua)) {
            return 'Mobile';
        }
        return 'PC';
    }

    /**
     * 解析IP地区和网络信息
     * @param string $ip
     * @return array ['region' => '地区', 'network' => '网络']
     */
    public static function parseIpLocation($ip)
    {
        $result = ['region' => '', 'network' => ''];
        try {
            $ipLocation = new IpLocation();
            $info = $ipLocation->getlocation($ip);
            if ($info) {
                // country = 地区（如"河南省安阳市"），去掉"省""市"字符用"-"连接
                $country = isset($info['country']) ? trim($info['country']) : '';
                $country = str_replace(['省', '市', '自治区', '特别行政区', '壮族', '维吾尔', '回族'], ['', '-', '', '', '', '', ''], $country);
                $country = rtrim($country, '-');
                $result['region'] = $country ?: '未知';

                // area = 网络运营商（如"电信""移动""联通"）
                $area = isset($info['area']) ? trim($info['area']) : '';
                $result['network'] = $area ?: '未知';
            }
        } catch (\Exception $e) {
            // IP解析失败不影响主流程
        }
        return $result;
    }

    /**
     * 解析User-Agent提取操作系统和浏览器
     * @param string $ua
     * @return array ['os' => '操作系统', 'browser' => '浏览器']
     */
    public static function parseUserAgent($ua)
    {
        $os = '未知';
        $browser = '未知';

        // 解析操作系统
        if (preg_match('/Windows NT 10\.0.*Win64/i', $ua)) {
            $os = 'Windows x64';
        } elseif (preg_match('/Windows NT 10\.0/i', $ua)) {
            $os = 'Windows 10';
        } elseif (preg_match('/Windows NT 6\.3/i', $ua)) {
            $os = 'Windows 8.1';
        } elseif (preg_match('/Windows NT 6\.1.*Win64/i', $ua)) {
            $os = 'Windows 7 x64';
        } elseif (preg_match('/Windows NT 6\.1/i', $ua)) {
            $os = 'Windows 7';
        } elseif (preg_match('/Mac OS X ([\d_]+)/i', $ua, $m)) {
            $os = 'macOS ' . str_replace('_', '.', $m[1]);
        } elseif (preg_match('/Android ([\d.]+)/i', $ua, $m)) {
            $os = 'Android ' . $m[1];
        } elseif (preg_match('/iPhone OS ([\d_]+)/i', $ua, $m)) {
            $os = 'iOS ' . str_replace('_', '.', $m[1]);
        } elseif (preg_match('/iPad.*OS ([\d_]+)/i', $ua, $m)) {
            $os = 'iPadOS ' . str_replace('_', '.', $m[1]);
        } elseif (preg_match('/Linux/i', $ua)) {
            $os = 'Linux';
        }

        // 解析浏览器（优先匹配国产/特殊浏览器，再匹配通用浏览器）
        if (preg_match('/MicroMessenger\/([\d.]+)/i', $ua, $m)) {
            $browser = '微信/' . $m[1];
        } elseif (preg_match('/QQBrowser\/([\d.]+)/i', $ua, $m)) {
            $browser = 'QQ浏览器/' . $m[1];
        } elseif (preg_match('/UCBrowser\/([\d.]+)/i', $ua, $m)) {
            $browser = 'UC/' . $m[1];
        } elseif (preg_match('/Edg\/([\d.]+)/i', $ua, $m)) {
            $browser = 'Edge/' . $m[1];
        } elseif (preg_match('/OPR\/([\d.]+)/i', $ua, $m)) {
            $browser = 'Opera/' . $m[1];
        } elseif (preg_match('/Chrome\/([\d.]+)/i', $ua, $m)) {
            $browser = 'Chrome/' . $m[1];
        } elseif (preg_match('/Firefox\/([\d.]+)/i', $ua, $m)) {
            $browser = 'Firefox/' . $m[1];
        } elseif (preg_match('/Safari\/([\d.]+)/i', $ua, $m) && preg_match('/Version\/([\d.]+)/i', $ua, $v)) {
            $browser = 'Safari/' . $v[1];
        }

        return ['os' => $os, 'browser' => $browser];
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
