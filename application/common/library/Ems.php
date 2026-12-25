<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 邮箱验证码类
// +----------------------------------------------------------------------
namespace app\common\library;

use app\common\model\Ems as EmsModel;
use think\facade\Cache;
use think\facade\Validate;

class Ems
{
    /**
     * 验证码有效时长
     * @var int
     */
    protected static $expire = 600;

    /**
     * 最大允许检测的次数
     * @var int
     */
    protected static $maxCheckNums = 5;

    /**
     * 同一邮箱同一事件的发信间隔（秒）
     * @var int
     */
    protected static $sendInterval = 60;

    /**
     * 单 IP 短周期发信上限
     * @var int
     */
    protected static $ipShortLimit = 10;

    /**
     * 单 IP 短周期时长（秒）
     * @var int
     */
    protected static $ipShortWindow = 600;

    /**
     * 单 IP 每日发信上限
     * @var int
     */
    protected static $ipDayLimit = 30;

    /**
     * 单邮箱每小时发信上限
     * @var int
     */
    protected static $emailHourLimit = 5;

    /**
     * 全站每小时发信上限
     * @var int
     */
    protected static $globalHourLimit = 300;

    /**
     * 最近一次失败原因
     * @var string
     */
    protected static $error = '';

    /**
     * 获取最近一次失败原因
     * @return string
     */
    public static function getError()
    {
        return self::$error;
    }

    /**
     * 获取最后一次邮箱发送的数据
     *
     * @param   int    $email 邮箱
     * @param   string $event 事件
     * @return  Ems
     */
    public static function get($email, $event = 'default')
    {
        $ems = EmsModel::where(['email' => $email, 'event' => $event])
            ->order('id', 'DESC')
            ->find();
        hook('ems_get', $ems);
        return $ems ? $ems : null;
    }

    /**
     * 发送验证码
     *
     * @param   int    $email 邮箱
     * @param   int    $code  验证码,为空时将自动生成6位数字
     * @param   string $event 事件
     * @return  boolean
     */
    public static function send($email, $code = null, $event = 'default')
    {
        self::$error = '';
        $email       = trim((string) $email);
        if ($email === '' || !Validate::isEmail($email)) {
            self::$error = '邮箱格式不正确！';
            return false;
        }
        $ip         = request()->ip();
        $quotaError = self::consumeSendQuota($email, $event, $ip);
        if ($quotaError !== '') {
            self::$error = $quotaError;
            return false;
        }
        $code   = is_null($code) ? random_int(100000, 999999) : $code;
        $time   = time();
        $ems    = EmsModel::create(['event' => $event, 'email' => $email, 'code' => $code, 'create_time' => $time]);
        $result = hook('ems_send', $ems, true, true);
        if (!$result) {
            $ems->delete();
            // 发送失败不占用重发间隔，便于用户修正配置后重试
            Cache::rm(self::intervalKey($email, $event));
            self::$error = '邮件发送失败，请检查发信配置或稍后重试';
            return false;
        }
        return true;
    }

    /**
     * 发信间隔缓存键
     * @param   string $email 邮箱
     * @param   string $event 事件
     * @return  string
     */
    protected static function intervalKey($email, $event)
    {
        return 'ems_send_interval_' . md5(strtolower($email) . '|' . $event);
    }

    /**
     * 发信频率限制（间隔 + IP / 邮箱 / 全站窗口计数）
     * 窗口计数使用 Cache 存 ['count','expire']，不受验证码记录被删除影响
     * @param   string $email 邮箱
     * @param   string $event 事件
     * @param   string $ip    IP
     * @return  string 空串表示允许发送，否则为拒绝原因
     */
    protected static function consumeSendQuota($email, $event, $ip)
    {
        $now         = time();
        $emailKey    = strtolower($email) . '|' . $event;
        $intervalKey = self::intervalKey($email, $event);
        if (Cache::get($intervalKey)) {
            return '发送频繁，请稍后再试';
        }
        $windows = [
            ['ems_send_ip_short_' . md5((string) $ip), self::$ipShortLimit, self::$ipShortWindow, '发送次数过于频繁，请稍后再试'],
            ['ems_send_ip_day_' . md5((string) $ip), self::$ipDayLimit, 86400, '今日发送次数已达上限，请明天再试'],
            ['ems_send_email_hour_' . md5($emailKey), self::$emailHourLimit, 3600, '该邮箱发送次数已达上限，请稍后再试'],
            ['ems_send_global_hour', self::$globalHourLimit, 3600, '系统邮件发送繁忙，请稍后再试'],
        ];
        // 先全量检查，任一窗口超限即拒绝，避免被拒时误消耗其他窗口配额
        foreach ($windows as $item) {
            $data = Cache::get($item[0]);
            if (is_array($data) && isset($data['count'], $data['expire']) && $data['expire'] > $now && $data['count'] >= $item[1]) {
                return $item[3];
            }
        }
        foreach ($windows as $item) {
            self::hitQuotaWindow($item[0], $item[2], $now);
        }
        Cache::set($intervalKey, 1, self::$sendInterval);
        return '';
    }

    /**
     * 窗口计数自增（每次重设 TTL，避免 Redis 新键无过期时间）
     * @param   string $key 缓存键
     * @param   int    $ttl 窗口时长（秒）
     * @param   int    $now 当前时间戳
     * @return  void
     */
    protected static function hitQuotaWindow($key, $ttl, $now)
    {
        $data = Cache::get($key);
        if (!is_array($data) || !isset($data['count'], $data['expire']) || $data['expire'] <= $now) {
            $data = ['count' => 0, 'expire' => $now + $ttl];
        }
        $data['count'] = (int) $data['count'] + 1;
        Cache::set($key, $data, max(1, $data['expire'] - $now));
    }

    /**
     * 发送通知
     *
     * @param   mixed  $email    邮箱,多个以,分隔
	   @param   string $title    邮箱标题
     * @param   string $msg      消息内容
     * @param   string $template 消息模板
     * @return  boolean
     */
    public static function notice($email, $title, $msg = '', $template = null)
    {
        $params = [
            'email'    => $email,
			'title'    => $title,
            'msg'      => $msg,
            'template' => $template,
        ];
        $result = hook('ems_notice', $params, true, true);
        return $result ? true : false;
    }

    /**
     * 校验验证码
     *
     * @param   int    $email 邮箱
     * @param   int    $code  验证码
     * @param   string $event 事件
     * @return  boolean
     */
    public static function check($email, $code, $event = 'default')
    {
        $email = trim((string) $email);
        $code  = trim((string) $code);
        if ($code === '') {
            return false;
        }
        $time = time() - self::$expire;
        $ems  = EmsModel::where(['email' => $email, 'event' => $event])
            ->order('id', 'DESC')
            ->find();
        if (!$ems) {
            return false;
        }
        $times = (int) $ems['times'];
        // 过期或错误次数达到上限则清空该邮箱验证码
        if ($ems['create_time'] <= $time || $times >= self::$maxCheckNums) {
            self::flush($email, $event);
            return false;
        }
        if (!hash_equals((string) $ems['code'], $code)) {
            $times++;
            $ems->times = $times;
            $ems->save();
            if ($times >= self::$maxCheckNums) {
                self::flush($email, $event);
            }
            return false;
        }
        $result = hook('ems_check', $ems, true, true);
        if ($result) {
            // 校验成功后一次性消费，防止验证码被重放
            self::flush($email, $event);
        }
        return $result;
    }

    /**
     * 清空指定邮箱验证码
     *
     * @param   int    $email 邮箱
     * @param   string $event 事件
     * @return  boolean
     */
    public static function flush($email, $event = 'default')
    {
        EmsModel::where(['email' => $email, 'event' => $event])->delete();
        hook('ems_flush');
        return true;
    }

}
