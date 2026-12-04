<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 需鉴权的非接口类 GET 端点（/authtool/* 命名空间）
// | 与 PythonCode app/authtool/router.py 逐字段同构，供技能包在
// | 「调用因点数不足失败」后引导用户充值：拿账户信息与本站充值链接。
// |
// | 与免鉴权的 /tool（公共元查询）区分：/authtool 一律要求携带调用凭证
// | （主key / 副key 任一）。今后需要鉴权的非接口类 GET 一律放本控制器。
// |
// | 口径：
// | - 鉴权：复用 AuthService::extractKey() + verifyByKey()，与网关 _authenticate
// |   同一套（含账号级开关、key 级开关、IP 白名单）；失败按 40101/40104/40106 返回。
// | - 限流：按凭证（key）维度，60 分钟窗口内最多 2 次，超限 42901。
// |   用 Cache 计数（首次钉 TTL，与 Py 侧 INCR+首次 EXPIRE 的固定窗口同语义）。
// | - 不扣点、不写调用日志：/authtool/* 不进 api/:api 网关分发。
// +----------------------------------------------------------------------
namespace app\getapi\controller;

use app\common\controller\Api as ApiController;
use app\getapi\library\ApiResponse;
use app\getapi\service\AuthService;
use think\Db;
use think\facade\Cache;

class Authtool extends ApiController
{
    /** 限流窗口（秒）与阈值：每 key 每 60 分钟最多 2 次 */
    const RATE_WINDOW = 3600;
    const RATE_LIMIT  = 2;

    /** 点数预警阈值默认值：必须与 DianshuTZ::DEFAULT_YJZ、member_ext.point_yjz 列 DEFAULT 一致 */
    const DEFAULT_YJZ = '10';

    /**
     * 覆盖父类初始化：与 Gateway/Tool 一致，CORS/OPTIONS 由 Nginx 统一处理
     */
    protected function initialize()
    {
        $this->request->filter('trim');
    }

    /**
     * GET /authtool/account
     * 携带调用凭证查询账户基本信息，返回 {uid, username, email, point,
     * point_warn_threshold, key_type, recharge_url}。
     */
    public function account()
    {
        $got    = AuthService::extractKey();
        $rawKey = $got['key'];
        if ($rawKey === '') {
            return ApiResponse::make(40101, '缺少调用凭证（请用 Authorization: Bearer 头或 ?appkey= 传递）', null);
        }

        // 鉴权：与网关同口径，失败抛 40101/40104/40106
        try {
            $member = AuthService::verifyByKey($rawKey, $got['carrier']);
        } catch (\Exception $e) {
            $code = (int) $e->getCode();
            if ($code < 40000) {
                $code = 40101;
            }
            return ApiResponse::make($code, $e->getMessage(), null);
        }

        // 按 key 维度限流（固定窗口，从首次调用起算）
        $rateKey = 'authtool:acct:' . md5($rawKey);
        $cnt     = (int) Cache::inc($rateKey);
        if ($cnt === 1) {
            Cache::set($rateKey, 1, self::RATE_WINDOW);
        }
        if ($cnt > self::RATE_LIMIT) {
            return ApiResponse::make(42901, '查询过于频繁，每 60 分钟限 2 次，请稍后再试', null);
        }

        $uid       = (int) $member['id'];
        $threshold = $this->pointWarnThreshold($uid);

        return ApiResponse::make(0, '成功', [
            'uid'                  => $uid,
            'username'             => (string) (isset($member['username']) ? $member['username'] : ''),
            'email'                => (string) (isset($member['email']) ? $member['email'] : ''),
            'point'                => (string) (isset($member['point']) ? $member['point'] : '0'),
            'point_warn_threshold' => $threshold,
            'key_type'             => isset($member['key_type']) ? $member['key_type'] : 'main',
            'recharge_url'         => $this->rechargeUrl($uid),
        ]);
    }

    /**
     * 点数预警阈值：读 member_ext.point_yjz（0=不预警），无记录回退默认 10。
     * 以字符串返回，与 Py 侧 point_warn_threshold 字段同类型。
     */
    private function pointWarnThreshold($uid)
    {
        $yjz = Db::name('member_ext')->where('uid', $uid)->value('point_yjz');
        if ($yjz === null || $yjz === false) {
            return self::DEFAULT_YJZ;
        }
        return (string) floatval($yjz);
    }

    /**
     * 本站充值链接：https://{web_site_xtym}/paypoint?uid={uid}
     * 域名取站点配置（空回退 www.phpwc.com，与 DianshuTZ 同口径），剥离可能存在的协议前缀。
     */
    private function rechargeUrl($uid)
    {
        $domain = trim((string) config('web_site_xtym'));
        if ($domain === '') {
            $domain = 'www.phpwc.com';
        }
        $domain = preg_replace('#^https?://#i', '', $domain);
        return 'https://' . $domain . '/paypoint?uid=' . $uid;
    }
}
