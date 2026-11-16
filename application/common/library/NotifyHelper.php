<?php
/**
 * 通知创建 trait
 * --------------------------------------------------------------------
 * 业务侧（生产者）统一入口：
 *   $this->emailtz([...]);  // 创建邮件通知（type=1）
 *   $this->gzhtz([...]);    // 创建公众号通知（type=3）
 *
 * 设计原则：
 *   1. 入表锁定收件人 —— 把 email/openid 写进 data，避免事后改邮箱/取关导致历史通知错发
 *   2. 兜底反查 —— 业务侧没传 email/openid/username 时，内部按 uid 反查 member 表
 *   3. 校验先行 —— 必填字段缺失或未绑定收件人则不入表，返回 false
 *   4. 异常隔离 —— 入表 DB 异常仅记日志，不向业务侧抛出
 *
 * 消费侧（发送）见 application/common/command/MsgNotification.php
 */

namespace app\common\library;

use think\Db;
use think\facade\Log;

trait NotifyHelper
{
    /**
     * 创建邮件通知（type=1）
     *
     * @param array $params
     *   uid       int    必填 — 通知归属用户ID
     *   title     string 必填 — 邮件标题
     *   content   string 必填 — 邮件正文（HTML 格式）
     *   email     string 可选 — 收件人邮箱（不传则按 uid 反查 member_ext.tz_email > email 兜底）
     *   username  string 可选 — 入表 username 字段（不传则反查 member.username）
     *
     * ⚠ content 会以 HTML 渲染发送（由 PHPMailer 插件处理）：
     *   - 换行请用 <br>，不要用 \n（会被 HTML 压成空格）
     *   - 提供 URL 请用 <a href='…' target='_blank'>点我查看/处理</a> 包装，方便点击
     *   - HTML 特殊字符如 <>&" 请提前转义（如拼接用户输入等不可信数据）
     *
     * @return int|false 入表 id；参数缺失/未绑定邮箱/DB 异常返回 false
     */
    protected function emailtz(array $params)
    {
        $uid     = isset($params['uid']) ? (int)$params['uid'] : 0;
        $title   = isset($params['title'])   ? trim($params['title'])   : '';
        $content = isset($params['content']) ? (string)$params['content'] : '';
        if ($uid <= 0 || $title === '' || $content === '') {
            return false;
        }

        $email    = isset($params['email'])    ? trim($params['email'])    : '';
        $username = isset($params['username']) ? trim($params['username']) : '';

        // 邮箱或 username 缺失则按 uid 反查 member/ext 兆底
        if ($email === '' || $username === '') {
            $member = Db::name('member')
                ->where('id', $uid)
                ->field('username,email')
                ->find();
            if (!$member) {
                return false;
            }
            if ($username === '') {
                $username = (string)$member['username'];
            }
            if ($email === '') {
                // 优先从 ext 表查 tz_email
                $ext = Db::name('member_ext')->where('uid', $uid)->field('tz_email')->find();
                if (!empty($ext['tz_email'])) {
                    $email = $ext['tz_email'];
                } elseif (!empty($member['email'])) {
                    $email = $member['email'];
                }
            }
        }
        if ($email === '') {
            return false; // 未绑定邮箱
        }

        $row = [
            'data' => serialize([
                'email'   => $email,
                'title'   => $title,
                'content' => $content,
            ]),
            'type'      => '1',
            'uid'       => $uid,
            'username'  => $username,
            'inputtime' => time(),
        ];
        try {
            return Db::name('msg_notification')->insertGetId($row);
        } catch (\Exception $e) {
            Log::error("[NotifyHelper.emailtz] uid={$uid} insert fail: " . $e->getMessage());
            return false;
        }
    }

    /**
     * 创建公众号通知（type=3）
     *
     * @param array $params
     *   uid       int    必填
     *   event     string 必填 — 通知类型（→ phrase5，微信限制 ≤5 字）
     *   title     string 必填 — 通知标题（→ thing33，微信限制 ≤20 字符）
     *   content   string 必填 — 变更原因（→ thing28，微信限制 ≤20 字符）
     *   url       string 必填 — 详情 URL
     *   openid    string 可选 — 接收 openid（不传则反查 member_ext.tz_openid 兜底）
     *   username  string 可选 — 入表 username 字段（不传则反查 member.username）
     *
     * ⚠ 微信模板字段长度超限会被拒 (data.xxx.value invalid)，调用时务必遵守上述限制。
     * 详细信息（IP/时间/订单号等）请放在 emailtz 的 content 中，公众号仅作为触达提醒。
     *
     * @return int|false 入表 id；参数缺失/未绑定 openid/DB 异常返回 false
     */
    protected function gzhtz(array $params)
    {
        $uid     = isset($params['uid']) ? (int)$params['uid'] : 0;
        $event   = isset($params['event'])   ? trim($params['event'])   : '';
        $title   = isset($params['title'])   ? trim($params['title'])   : '';
        $content = isset($params['content']) ? trim($params['content']) : '';
        $url     = isset($params['url'])     ? trim($params['url'])     : '';
        if ($uid <= 0 || $event === '' || $title === '' || $content === '' || $url === '') {
            return false;
        }

        $openid   = isset($params['openid'])   ? trim($params['openid'])   : '';
        $username = isset($params['username']) ? trim($params['username']) : '';

        // openid 或 username 缺失则按 uid 反查 member/ext 兆底
        if ($openid === '' || $username === '') {
            $member = Db::name('member')
                ->where('id', $uid)
                ->field('username')
                ->find();
            if (!$member) {
                return false;
            }
            if ($username === '') {
                $username = (string)$member['username'];
            }
            if ($openid === '') {
                // 从 ext 表查 tz_openid
                $ext = Db::name('member_ext')->where('uid', $uid)->field('tz_openid')->find();
                if (!empty($ext['tz_openid'])) {
                    $openid = $ext['tz_openid'];
                }
            }
        }
        if ($openid === '') {
            return false; // 未绑定 openid
        }

        $row = [
            'data' => serialize(array_merge([
                'openid'  => $openid,
                'event'   => $event,
                'title'   => $title,
                'content' => $content,
                'url'     => $url,
            ], (isset($params['extra']) && is_array($params['extra'])) ? $params['extra'] : [])),
            'type'      => '3',
            'uid'       => $uid,
            'username'  => $username,
            'inputtime' => time(),
        ];
        try {
            return Db::name('msg_notification')->insertGetId($row);
        } catch (\Exception $e) {
            Log::error("[NotifyHelper.gzhtz] uid={$uid} insert fail: " . $e->getMessage());
            return false;
        }
    }

    /**
     * 创建码牌支付完成通知（type=3，公众号模板：码牌专用）
     *
     * @param array $params
     *   uid          int    必填
     *   out_trade_no string 必填 — 商户订单号（→ character_string17）
     *   pay_type     string 必填 — 支付方式（→ phrase3，例 微信支付/支付宝）
     *   amount       string 必填 — 订单金额（→ amount1）
     *   url          string 必填 — 详情 URL
     *   pay_time     int    可选 — 支付时间戳（→ time2，缺省取当前时间）
     *   openid       string 可选 — 不传则反查 member_ext.tz_openid
     *   username     string 可选 — 不传则反查 member.username
     *
     * @return int|false
     */
    protected function paidtz(array $params)
    {
        $uid          = isset($params['uid']) ? (int)$params['uid'] : 0;
        $out_trade_no = isset($params['out_trade_no']) ? trim($params['out_trade_no']) : '';
        $pay_type     = isset($params['pay_type'])     ? trim($params['pay_type'])     : '';
        $amount       = isset($params['amount'])       ? trim((string)$params['amount']) : '';
        $url          = isset($params['url'])          ? trim($params['url'])          : '';
        if ($uid <= 0 || $out_trade_no === '' || $pay_type === '' || $amount === '' || $url === '') {
            return false;
        }
        $pay_time = !empty($params['pay_time']) ? (int)$params['pay_time'] : time();

        $openid   = isset($params['openid'])   ? trim($params['openid'])   : '';
        $username = isset($params['username']) ? trim($params['username']) : '';
        if ($openid === '' || $username === '') {
            $member = Db::name('member')
                ->where('id', $uid)
                ->field('username')
                ->find();
            if (!$member) {
                return false;
            }
            if ($username === '') {
                $username = (string)$member['username'];
            }
            if ($openid === '') {
                // 从 ext 表查 tz_openid
                $ext = Db::name('member_ext')->where('uid', $uid)->field('tz_openid')->find();
                if (!empty($ext['tz_openid'])) {
                    $openid = $ext['tz_openid'];
                }
            }
        }
        if ($openid === '') {
            return false;
        }

        $row = [
            'data' => serialize([
                'template'     => 'paid', // 消费侧据此切换模板与字段映射
                'openid'       => $openid,
                'out_trade_no' => $out_trade_no,
                'pay_type'     => $pay_type,
                'amount'       => $amount,
                'pay_time'     => $pay_time,
                'url'          => $url,
            ]),
            'type'      => '3',
            'uid'       => $uid,
            'username'  => $username,
            'inputtime' => time(),
        ];
        try {
            return Db::name('msg_notification')->insertGetId($row);
        } catch (\Exception $e) {
            Log::error("[NotifyHelper.paidtz] uid={$uid} insert fail: " . $e->getMessage());
            return false;
        }
    }

    /**
     * 创建系统管理员邮件通知（type=1，无 uid 业务归属）
     * 适用场景：API分账失败 / 风控熔断 / 系统级异常等需要告知平台管理员的场景。
     * 收件人固定为 config('site_email')，无 uid 反查需求。
     *
     * @param array $params
     *   title    string 必填 — 邮件标题
     *   content  string 必填 — 邮件正文（HTML，规范同 emailtz）
     *   email    string 可选 — 收件人；缺省读 config('site_email')
     *
     * @return int|false 入表 id；参数缺失/邮箱未配置/DB 异常返回 false
     */
    protected function systemEmailtz(array $params)
    {
        $title   = isset($params['title'])   ? trim($params['title'])   : '';
        $content = isset($params['content']) ? (string)$params['content'] : '';
        if ($title === '' || $content === '') {
            return false;
        }
        $email = isset($params['email']) && trim($params['email']) !== ''
            ? trim($params['email'])
            : (string)config('site_email');
        if ($email === '') {
            Log::warning('[NotifyHelper.systemEmailtz] site_email 未配置，跳过：' . $title);
            return false;
        }

        $row = [
            'data' => serialize([
                'email'   => $email,
                'title'   => $title,
                'content' => $content,
            ]),
            'type'      => '1',
            'uid'       => 0,
            'username'  => '系统管理员',
            'inputtime' => time(),
        ];
        try {
            return Db::name('msg_notification')->insertGetId($row);
        } catch (\Exception $e) {
            Log::error('[NotifyHelper.systemEmailtz] insert fail: ' . $e->getMessage());
            return false;
        }
    }
}
