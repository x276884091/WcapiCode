<?php
/*
点数不足预警检测（生产端）
cd /www/wwwroot/api.phpwc.com
/www/server/php/72/bin/php think DianshuTZ

业务口径：
  1. 每用户自设阈值 member_ext.point_yjz（DECIMAL(12,4)，与 member.point 同单位，0=不预警）；
     用户未配置（member_ext 无记录）时按默认阈值 DEFAULT_YJZ=10 判定，与表列 DEFAULT 保持一致
  2. 命中条件：m.status=1 AND m.last_login_time 距今 <= N 天 AND COALESCE(ms.point_yjz, 默认值) > 0 AND m.point <= COALESCE(ms.point_yjz, 默认值)
  3. 去重：yzn_xt_notice(uid, event='dianshu')；cishu>0 视为本轮已提醒过，跳过；充值回调会复位为 0（见 AddmoneyHandler/Payment）
  4. 通知：邮件 + 公众号（走 NotifyHelper → yzn_msg_notification 队列，实际发送由 MsgNotification 消费）

说明：
  - 本项目 member.point 为 decimal(10,4) 语义 = 点数（1元=1点），不再 /10000；
  - 不校验 ischeck_shiming（用户决策③：按活跃度界定，不卡实名）。
*/

namespace app\common\command;

use think\console\Command;
use think\console\Input;
use think\console\Output;
use think\Db;
use think\facade\Log;
use app\common\library\NotifyHelper;

class DianshuTZ extends Command
{
    use NotifyHelper;

    /** 单次执行批次上限（保护） */
    const BATCH_LIMIT = 2000;

    /** 活跃度窗口（天），可通过 config('dianshu_tz_days') 覆盖，缺省 30 */
    const DEFAULT_ACTIVE_DAYS = 30;

    /**
     * 点数预警阈值默认值（用户未配置时生效）
     * 必须与 yzn_member_ext.point_yjz 的列 DEFAULT、Index::POINT_YJZ_DEFAULT 保持一致
     */
    const DEFAULT_YJZ = 10;

    protected function configure()
    {
        $this->setName('DianshuTZ')->setDescription('用户点数不足检测与预警入队');
    }

    protected function execute(Input $input, Output $output)
    {
        $days = (int)config('dianshu_tz_days');
        if ($days <= 0) {
            $days = self::DEFAULT_ACTIVE_DAYS;
        }
        $since = time() - $days * 86400;

        // 站点业务域名，用于拼充值链接
        $siteDomain = trim((string)config('web_site_xtym'));
        if ($siteDomain === '') {
            $siteDomain = 'www.phpwc.com';
        }
        $siteDomain = preg_replace('#^https?://#i', '', $siteDomain);
        $payUrlBase = 'https://' . $siteDomain . '/pay/addmoney/pay?uid=';

        // JOIN member_ext 拿阈值；直接使用 m.point（不除 10000）
        // 无 ext 记录的用户 LEFT JOIN 会得到 NULL，用 COALESCE 回退到默认阈值
        $rows = Db::name('member')
            ->alias('m')
            ->join('member_ext ms', 'ms.uid = m.id', 'LEFT')
            ->field('m.id, m.username, m.point, m.email, ms.tz_email, ms.tz_openid, ms.point_yjz')
            ->where('m.status', 1)
            ->where('m.last_login_time', '>=', $since)
            ->whereRaw('COALESCE(ms.point_yjz, ' . self::DEFAULT_YJZ . ') > 0')
            ->whereRaw('m.point <= COALESCE(ms.point_yjz, ' . self::DEFAULT_YJZ . ')')
            ->order('m.id', 'asc')
            ->limit(self::BATCH_LIMIT)
            ->select();

        if (empty($rows)) {
            echo "点数不足检测 - 无命中用户。";
            echo PHP_EOL;
            return;
        }

        $hitNum = 0;
        $skipNum = 0;
        foreach ($rows as $row) {
            $uid = (int)$row['id'];
            $point = floatval($row['point']);
            // ext 无记录时 point_yjz 为 NULL，按默认阈值处理
            $yjz   = (isset($row['point_yjz']) && $row['point_yjz'] !== null) ? floatval($row['point_yjz']) : (float)self::DEFAULT_YJZ;

            // 去重：xt_notice(uid, event='dianshu') cishu>0 跳过
            $notice = Db::name('xt_notice')
                ->where('uid', $uid)
                ->where('event', 'dianshu')
                ->find();
            if ($notice && (int)$notice['cishu'] > 0) {
                $skipNum++;
                continue;
            }

            $payUrl = $payUrlBase . $uid;
            $pointStr = number_format($point, 4, '.', '');
            $yjzStr   = number_format($yjz,   4, '.', '');

            // 本次通知是第几次（上面已保证 cishu 当前为 0或行不存在）
            $newCishu = $notice ? ((int)$notice['cishu'] + 1) : 1;

            // 邮件正文（HTML）
            $emailTitle = '【点数不足预警】剩余点数 ' . $pointStr;
            $emailBody  = '<p>尊敬的 <b>' . htmlspecialchars((string)$row['username']) . '</b>：</p>'
                . '<p>您账户剩余点数为 <b style="color:#FF5722;">' . $pointStr . '</b>，已低于或等于您在通知设置中配置的预警阈值 <b>' . $yjzStr . '</b>。</p>'
                . '<p>为避免服务中断，请尽快前往充值：<a href="' . $payUrl . '" target="_blank">' . $payUrl . '</a></p>'
                . '<p style="color:#999;">如已充值，可忽略本邮件；阈值可在【用户中心 → 通知设置】调整（填 0 即关闭预警）。</p>';

            $emailRecv = !empty($row['tz_email']) ? $row['tz_email'] : (string)$row['email'];
            $emailId = $this->emailtz([
                'uid'     => $uid,
                'title'   => $emailTitle,
                'content' => $emailBody,
                'email'   => $emailRecv,
                'username'=> (string)$row['username'],
            ]);

            // 公众号模板字段（yzn_wechatgzh_template id=3 “工单处理通知”）：
            //   thing33  = 工单标题 → “点数仅剩 X.XXXX”
            //   phrase5  = 工单类型 → “点数不足”（微信 phrase 限 1-5 汉字）
            //   thing24  = 归属商家 → 用户邮箱
            //   thing13  = 处理措施 → “请点击详情充值”
            //   phrase15 = 工单状态 → “已通知N次”（N 中文数字，保证 5 汉字内；微信 phrase 不接阿拉伯数字）
            $gzhTitle   = '点数仅剩 ' . $pointStr;      // thing33 ≤20 汉字
            $gzhType    = '点数不足';                     // phrase5 ≤ 5 汉字
            $gzhAction  = '请点击详情充值';               // thing13
            $cnNums     = ['一','二','三','四','五','六','七','八','九','十'];
            $cnTimes    = $newCishu <= 0 ? '一' : ($newCishu <= 10 ? $cnNums[$newCishu - 1] : '多');
            $gzhStatus  = '已通知' . $cnTimes . '次';      // phrase15（固定 5 汉字）
            $gzhId = $this->gzhtz([
                'uid'      => $uid,
                'event'    => $gzhType,
                'title'    => $gzhTitle,
                'content'  => $gzhAction,
                'url'      => $payUrl,
                'openid'   => (string)$row['tz_openid'],
                'username' => (string)$row['username'],
                'extra'    => [
                    // 保留原有字段方便事后排查/历史兼容
                    'point_current'    => $pointStr,
                    'point_threshold'  => $yjzStr,
                    'account'          => (string)$row['username'],
                    // 新模板字段专用 extra（消费端直接取用）
                    'tpl_thing33'      => $gzhTitle,
                    'tpl_phrase5'      => $gzhType,
                    'tpl_thing24'      => $emailRecv !== '' ? $emailRecv : (string)$row['username'],
                    'tpl_thing13'      => $gzhAction,
                    'tpl_phrase15'     => $gzhStatus,
                    'notice_times'     => $newCishu,
                    'merchant_email'   => $emailRecv,
                ],
            ]);

            // 记录去重计数：不存在则插入 cishu=1；存在则 setInc
            if ($notice) {
                Db::name('xt_notice')
                    ->where('id', $notice['id'])
                    ->update([
                        'cishu'     => $newCishu,
                        'inputtime' => time(),
                        'status'    => 0,
                    ]);
            } else {
                Db::name('xt_notice')->insert([
                    'uid'       => $uid,
                    'event'     => 'dianshu',
                    'cishu'     => 1,
                    'inputtime' => time(),
                    'status'    => 0,
                ]);
            }

            $hitNum++;
            if (!$emailId && !$gzhId) {
                Log::warning("[DianshuTZ] uid={$uid} 无任何收件渠道，仅记录 xt_notice");
            }
        }

        echo "点数不足检测 - 命中 {$hitNum} 条，去重跳过 {$skipNum} 条（扫描 " . count($rows) . " 条）。";
        echo PHP_EOL;
    }
}
