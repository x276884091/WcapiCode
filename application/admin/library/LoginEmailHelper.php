<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 后台登录邮箱验证码（密码错误 / 异地登录后强制启用，5 分钟有效）
// |
// | 状态机：
// |   ① markPending(username) —— 登录密码错或异地登录时调用，仅写入
// |      "需邮箱码"标记位（5 分钟过期），不发送邮件
// |   ② sendCode(username)    —— 用户点[获取验证码]按钮主动触发，
// |      生成 6 位码 + 通过 hook('ems_notice') 发邮件
// |   ③ verify(username,code) —— 登录提交时校验，校验通过后清除 pending 与 code
// |
// | 60 秒最小重发间隔；登录成功调 clear() 兜底清理。
// +----------------------------------------------------------------------
namespace app\admin\library;

use app\admin\model\AdminUser;
use think\facade\Cache;
use think\facade\Log;

class LoginEmailHelper
{
    // "需邮箱码"标记 key 前缀（密码错/异地后写入，TTL 与 CODE_TTL 对齐）
    const PENDING_KEY_PREFIX = 'admin_login_pending_';
    // 验证码 key 前缀（按 username 维度）
    const CODE_KEY_PREFIX = 'admin_login_email_code_';
    // 验证码有效期 / pending 标记有效期
    const CODE_TTL = 300; // 5 分钟
    // 同一账号最小重发间隔（防止短时间反复刷码）
    const RESEND_GAP = 60;

    /**
     * 标记账号"需要邮箱验证码"（密码错 / 异地登录场景调用）
     * 仅写入标记位，不生成验证码、不发邮件；前端引导用户点[获取验证码]。
     *
     * @param string $username
     * @return void
     */
    public static function markPending($username)
    {
        $username = trim((string) $username);
        if ($username === '') {
            return;
        }
        Cache::set(self::PENDING_KEY_PREFIX . $username, [
            'time' => time(),
        ], self::CODE_TTL);
    }

    /**
     * 检查指定账号是否处于"需要邮箱验证码"状态
     * pending 标记存在 或 已发送过验证码 → 均视为需要二次验证
     *
     * @param string $username
     * @return bool
     */
    public static function hasPendingCode($username)
    {
        $username = trim((string) $username);
        if ($username === '') {
            return false;
        }
        if (Cache::has(self::PENDING_KEY_PREFIX . $username)) {
            return true;
        }
        $info = Cache::get(self::CODE_KEY_PREFIX . $username);
        return !empty($info) && !empty($info['code']);
    }

    /**
     * 主动发送邮箱验证码（前端[获取验证码]按钮触发）
     * - 调用前由控制器校验：IP 未锁、滑块通过、账号密码正确（任一不通过不发邮件）
     * - 必须先处于 pending 状态（即密码错或异地后才允许发码）
     * - 60 秒重发间隔保护
     * - 找不到账号 / 邮箱为空时返回 false
     * - 仅完成"校验+写 cache"，不发邮件；邮件由 controller 在响应输出后调 sendMailSync 同步发，
     *   避免 SMTP 阻塞前端按钮（外网邮件服务器响应慢时按钮会卡在"发送中..."）
     *
     * @param string $username
     * @return array ['ok'=>bool, 'msg'=>string, 'sent'=>bool, 'gap'=>int,
     *                'email'=>string, 'username'=>string, 'code'=>string,
     *                'client_ip'=>string, 'send_time'=>int]
     */
    public static function sendCode($username)
    {
        $username = trim((string) $username);
        if ($username === '') {
            return ['ok' => false, 'msg' => '账号不能为空', 'sent' => false, 'gap' => 0];
        }

        // 必须先处于 pending（异常登录后）状态才允许发码，防止滥用接口刷邮件
        if (!Cache::has(self::PENDING_KEY_PREFIX . $username)
            && !Cache::has(self::CODE_KEY_PREFIX . $username)) {
            return ['ok' => false, 'msg' => '当前不需要邮箱验证码', 'sent' => false, 'gap' => 0];
        }

        $admin = AdminUser::get(['username' => $username]);
        if (!$admin) {
            return ['ok' => false, 'msg' => '账号不存在', 'sent' => false, 'gap' => 0];
        }
        $email = trim((string) $admin->email);
        if (!$email) {
            return ['ok' => false, 'msg' => '该账号未配置安全邮箱，请联系超级管理员补充邮箱后重试', 'sent' => false, 'gap' => 0];
        }

        $key  = self::CODE_KEY_PREFIX . $username;
        $info = Cache::get($key);
        $now  = time();

        // 60 秒重发间隔保护
        if (!empty($info) && !empty($info['code'])) {
            $elapsed = $now - (int) ($info['send_time'] ?? 0);
            if ($elapsed < self::RESEND_GAP) {
                $remain = self::RESEND_GAP - $elapsed;
                return [
                    'ok'   => false,
                    'msg'  => '请等待 ' . $remain . ' 秒后再获取',
                    'sent' => false,
                    'gap'  => $remain,
                ];
            }
        }

        // 生成 6 位数字验证码并写入缓存（写完 cache 即可让登录提交时 verify 校验生效）
        $code    = str_pad((string) mt_rand(0, 999999), 6, '0', STR_PAD_LEFT);
        $payload = [
            'code'      => $code,
            'send_time' => $now,
            'email'     => $email,
        ];
        Cache::set($key, $payload, self::CODE_TTL);

        $clientIp = request()->ip();

        // 关键：不在此处发邮件，控制器拿到本结果后先把 JSON 响应 flush 给客户端，
        //       再调 sendMailSync 同步发邮件，避免前端按钮卡在"发送中..."
        return [
            'ok'        => true,
            'msg'       => '验证码已发送至 ' . self::maskEmail($email) . '，请稍候查收（5 分钟内有效）',
            'sent'      => true,
            'gap'       => self::RESEND_GAP,
            'email'     => $email,
            'username'  => $username,
            'code'      => $code,
            'client_ip' => $clientIp,
            'send_time' => $now,
        ];
    }

    /**
     * 同步发送邮箱验证码（由 controller 在响应输出后调用）
     * 失败时仅记录日志，不回滚 cache（用户拿不到码可在 60s 后重试）
     *
     * @param string $email
     * @param string $username
     * @param string $code
     * @param string $clientIp
     * @param int    $sendTime
     * @return bool
     */
    public static function sendMailSync($email, $username, $code, $clientIp, $sendTime)
    {
        try {
            $params = [
                'email' => $email,
                'title' => '【后台登录】邮箱验证码',
                'msg'   => '您正在尝试登录后台管理系统。<br>'
                    . '本次登录验证码为：<b style="font-size:18px;color:#FF5722;">' . $code . '</b>，有效期 5 分钟。<br>'
                    . '账号：' . $username . '<br>'
                    . '操作IP：' . $clientIp . '<br>'
                    . '操作时间：' . date('Y-m-d H:i:s', $sendTime) . '<br>'
                    . '若非本人操作，请及时修改密码并联系管理员。',
            ];
            // hook(once=true) 返回单个钩子结果；插件 emsNotice 内吞掉 SMTP 异常后会返回 false
            // 这里显式判断结果并写日志，便于排查 SMTP 配置 / 网络 / 认证问题
            $ok = hook('ems_notice', $params, true, true);
            if ($ok === false || $ok === null) {
                Log::error(sprintf(
                    '[LoginEmailHelper] ems_notice hook failed. user=%s, email=%s, ip=%s。请检查 phpmailer 插件是否已启用、SMTP 配置（host/port/user/pass/verify_type/mail_type）是否正确。',
                    $username,
                    $email,
                    $clientIp
                ));
                return false;
            }
            return true;
        } catch (\Throwable $e) {
            Log::error('LoginEmailHelper::sendMailSync failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * 校验邮箱验证码（一次性消费）
     * @param string $username
     * @param string $code
     * @return bool
     */
    public static function verify($username, $code)
    {
        $username = trim((string) $username);
        $code     = trim((string) $code);
        if ($username === '' || $code === '') {
            return false;
        }
        $key  = self::CODE_KEY_PREFIX . $username;
        $info = Cache::get($key);
        if (empty($info) || empty($info['code'])) {
            return false;
        }
        if ((string) $info['code'] !== $code) {
            return false;
        }
        // 校验通过即销毁，防止重放；同时清掉 pending 标记
        Cache::rm($key);
        Cache::rm(self::PENDING_KEY_PREFIX . $username);
        return true;
    }

    /**
     * 主动清除验证码与 pending 标记（登录成功后兜底）
     * @param string $username
     * @return void
     */
    public static function clear($username)
    {
        $username = trim((string) $username);
        if ($username === '') {
            return;
        }
        Cache::rm(self::CODE_KEY_PREFIX . $username);
        Cache::rm(self::PENDING_KEY_PREFIX . $username);
    }

    /**
     * 仅清除验证码（保留 pending 标记）
     * 用于"邮件发送失败回滚"——用户仍处于异常登录待验证状态，
     * 60s 节流也应解除，便于他立刻重试 [获取验证码]。
     * @param string $username
     * @return void
     */
    public static function clearCode($username)
    {
        $username = trim((string) $username);
        if ($username === '') {
            return;
        }
        Cache::rm(self::CODE_KEY_PREFIX . $username);
    }

    /**
     * 邮箱脱敏 abc***@xxx.com
     * @param string $email
     * @return string
     */
    public static function maskEmail($email)
    {
        if (!$email || strpos($email, '@') === false) {
            return $email;
        }
        list($name, $host) = explode('@', $email, 2);
        if (strlen($name) <= 3) {
            return $name[0] . '***@' . $host;
        }
        return substr($name, 0, 3) . '***@' . $host;
    }
}
