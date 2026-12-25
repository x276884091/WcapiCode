<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 用户黑名单服务：有效行缓存、IP/邮箱/手机/证件/企业识别号命中判断、账号一键入黑名单
// +----------------------------------------------------------------------
namespace app\member\service;

use think\Db;
use think\facade\Cache;

class Blacklist
{
    const CACHE_KEY = 'blacklist_sh:active';
    const CACHE_TTL = 300;

    /**
     * 读取有效黑名单行（status=0），带短缓存；缓存异常时兜底直查 DB
     * @return array
     */
    public static function activeRows()
    {
        try {
            $cached = Cache::get(self::CACHE_KEY);
            if (is_array($cached)) {
                return $cached;
            }
        } catch (\Throwable $e) {
            $cached = null;
        }

        $rows = Db::name('blacklist_sh')
            ->where('status', 0)
            ->field('id,legal_cert_no,legal_mobile_no,license_code,email,ip')
            ->select();
        if (!is_array($rows)) {
            $rows = [];
        }

        try {
            Cache::set(self::CACHE_KEY, $rows, self::CACHE_TTL);
        } catch (\Throwable $e) {
            // 缓存写入失败不影响本次校验
        }
        return $rows;
    }

    /**
     * 清除有效黑名单缓存（后台增删改/一键入黑名单后调用）
     */
    public static function clearCache()
    {
        try {
            Cache::rm(self::CACHE_KEY);
        } catch (\Throwable $e) {
            // 忽略缓存异常
        }
    }

    /**
     * 访问者 IP 是否命中黑名单（支持单 IP / CIDR / IPv6，多行逗号分隔）
     * @param string $ip
     * @return bool
     */
    public static function isIpBlocked($ip)
    {
        $ip = trim((string) $ip);
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        foreach (self::activeRows() as $row) {
            $raw = isset($row['ip']) ? trim((string) $row['ip']) : '';
            if ($raw === '') {
                continue;
            }
            if (function_exists('ip_in_list')) {
                if (ip_in_list($ip, $raw)) {
                    return true;
                }
            } elseif ($raw === $ip) {
                return true;
            }
        }
        return false;
    }

    /**
     * 手机号是否命中黑名单
     * @param string $mobile
     * @return bool
     */
    public static function isMobileBlocked($mobile)
    {
        return self::matchValue('legal_mobile_no', $mobile, 'mobile');
    }

    /**
     * 身份证号码是否命中黑名单
     * @param string $idNo
     * @return bool
     */
    public static function isIdCardBlocked($idNo)
    {
        return self::matchValue('legal_cert_no', $idNo, 'upper');
    }

    /**
     * 企业识别号（统一社会信用代码）是否命中黑名单
     * @param string $code
     * @return bool
     */
    public static function isLicenseCodeBlocked($code)
    {
        return self::matchValue('license_code', $code, 'upper');
    }

    /**
     * 邮箱是否命中黑名单（不区分大小写）
     * @param string $email
     * @return bool
     */
    public static function isEmailBlocked($email)
    {
        return self::matchValue('email', $email, 'email');
    }

    /**
     * 将指定用户的实名信息、已绑定邮箱/手机号、最后登录（或注册）IP 加入黑名单
     * 同一 uid 已存在有效黑名单记录时更新合并，避免重复行
     * @param int $uid
     * @return array ['ok'=>bool, 'msg'=>string, 'id'=>int|null]
     */
    public static function addFromMember($uid)
    {
        $uid = (int) $uid;
        if ($uid <= 0) {
            return ['ok' => false, 'msg' => '参数错误'];
        }
        $member = Db::name('member')->where('id', $uid)->find();
        if (!$member) {
            return ['ok' => false, 'msg' => '该会员不存在！'];
        }
        $realname = Db::name('member_realname')->where('uid', $uid)->find();

        $mobiles = [];
        if ($realname && !empty($realname['mobile'])) {
            $mobiles[] = trim((string) $realname['mobile']);
        }
        if (!empty($member['mobile'])) {
            $mobiles[] = trim((string) $member['mobile']);
        }
        $mobiles = array_values(array_unique(array_filter($mobiles, function ($v) {
            return $v !== '';
        })));

        $email = isset($member['email']) ? strtolower(trim((string) $member['email'])) : '';
        $ip    = '';
        if (!empty($member['last_login_ip'])) {
            $ip = trim((string) $member['last_login_ip']);
        } elseif (!empty($member['reg_ip'])) {
            $ip = trim((string) $member['reg_ip']);
        }

        $data = [
            'uid'             => $uid,
            'username'        => isset($member['username']) ? (string) $member['username'] : '',
            'email'           => $email,
            'ip'              => $ip,
            'legal_name'      => ($realname && !empty($realname['legal_name'])) ? trim((string) $realname['legal_name']) : '',
            'legal_cert_no'   => ($realname && !empty($realname['legal_id'])) ? strtoupper(trim((string) $realname['legal_id'])) : '',
            'legal_mobile_no' => implode("\n", $mobiles),
            'reg_name'        => ($realname && !empty($realname['body_name'])) ? trim((string) $realname['body_name']) : '',
            'license_code'    => ($realname && !empty($realname['body_id'])) ? strtoupper(trim((string) $realname['body_id'])) : '',
        ];

        $hasBlockValue = $data['email'] !== '' || $data['ip'] !== '' || $data['legal_mobile_no'] !== ''
            || $data['legal_cert_no'] !== '' || $data['license_code'] !== '';
        if (!$hasBlockValue) {
            return ['ok' => false, 'msg' => '该用户没有可加入黑名单的有效信息'];
        }

        $now = time();
        $existing = Db::name('blacklist_sh')
            ->where('uid', $uid)
            ->where('status', 0)
            ->order('id', 'desc')
            ->find();

        if ($existing) {
            // 新值为空时保留原值；手机号/IP 做去重合并，避免覆盖后台手工补充的内容
            foreach (['email', 'legal_name', 'legal_cert_no', 'reg_name', 'license_code'] as $field) {
                if ($data[$field] === '' && !empty($existing[$field])) {
                    $data[$field] = $existing[$field];
                }
            }
            foreach (['legal_mobile_no', 'ip'] as $field) {
                $values = [];
                if (!empty($existing[$field])) {
                    $existingParts = preg_split('/[\r\n,]+/', (string) $existing[$field]);
                    foreach ($existingParts as $part) {
                        $part = trim((string) $part);
                        if ($part !== '') {
                            $values[] = $part;
                        }
                    }
                }
                if ($data[$field] !== '') {
                    $newParts = preg_split('/[\r\n,]+/', (string) $data[$field]);
                    foreach ($newParts as $part) {
                        $part = trim((string) $part);
                        if ($part !== '') {
                            $values[] = $part;
                        }
                    }
                }
                $data[$field] = implode("\n", array_values(array_unique($values)));
            }
            $data['updatetime'] = $now;
            Db::name('blacklist_sh')->where('id', $existing['id'])->update($data);
            $id = (int) $existing['id'];
        } else {
            $data['title']      = '账号编辑添加黑名单';
            $data['status']     = 0;
            $data['inputtime']  = $now;
            $data['updatetime'] = $now;
            $data['beizhu']     = '账号编辑页添加';
            $id = (int) Db::name('blacklist_sh')->strict(false)->insertGetId($data);
        }

        self::clearCache();
        return ['ok' => true, 'id' => $id, 'msg' => '已添加到黑名单'];
    }

    /**
     * 通用字段命中判断：支持单字段多值（换行/逗号/分号分隔）
     * @param string $field
     * @param string $needle
     * @param string $mode mobile|upper|email
     * @return bool
     */
    private static function matchValue($field, $needle, $mode)
    {
        $needle = self::normalize($needle, $mode);
        if ($needle === '') {
            return false;
        }
        foreach (self::activeRows() as $row) {
            $raw = isset($row[$field]) ? (string) $row[$field] : '';
            if ($raw === '') {
                continue;
            }
            $parts = preg_split('/[\r\n,;，；]+/u', $raw);
            if (!is_array($parts)) {
                $parts = [$raw];
            }
            foreach ($parts as $part) {
                if (self::normalize($part, $mode) === $needle) {
                    return true;
                }
            }
        }
        return false;
    }

    private static function normalize($value, $mode)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        switch ($mode) {
            case 'mobile':
                return preg_replace('/\D+/', '', $value);
            case 'upper':
                return strtoupper(preg_replace('/\s+/', '', $value));
            case 'email':
                return strtolower($value);
            default:
                return $value;
        }
    }
}
