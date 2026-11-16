<?php
/*
队列消息通知消费端
cd /www/wwwroot/api.phpwc.com
/www/server/php/72/bin/php think MsgNotification

说明：
  - 消费 yzn_msg_notification 队列，status=0 待发送 → 1 成功 / 4 跳过（数据损坏或无收件人）/ 7 失败（SMTP/微信异常，不再重试）
  - type=1 邮件 → \app\common\library\Ems::notice()
  - type=3 公众号 → EasyWeChat template_message（复用 app\wechatgzh\library\WeChatFactory）
      模板 ID 从 yzn_module.setting（module=wechatgzh）读取 notice_template_id
      data 字段键：first / keyword1(账户) / keyword2(剩余点数 或 事件类型) / keyword3(预警值 或 时间) / remark
  - openid / email 缺失 → 反查 member_ext 兜底（member_ext.tz_openid / member_ext.tz_email > member.email）

本项目无码牌业务，不实现 paid 分支。
*/

namespace app\common\command;

use think\console\Command;
use think\console\Input;
use think\console\Output;
use think\facade\Request;
use think\facade\Log;
use think\Db;
use app\wechatgzh\library\WeChatFactory;

class MsgNotification extends Command
{
    /** 单次批次上限 */
    const GZH_BATCH_LIMIT   = 100;
    const EMAIL_BATCH_LIMIT = 30;

    protected function configure()
    {
        $this->setName('MsgNotification')->setDescription('发送队列消息通知');
    }

    protected function execute(Input $input, Output $output)
    {
        $this->gzhtz();
        $this->emailtz();
    }

    /** 公众号通知发送 */
    protected function gzhtz()
    {
        $msg_notification = Db::name('msg_notification')
            ->where('status', 0)
            ->where('type', 3)
            ->order('id', 'asc')
            ->limit(self::GZH_BATCH_LIMIT)
            ->select();
        if (!$msg_notification) {
            echo "公众号通知-没有可执行条目。";
            echo PHP_EOL;
            return;
        }

        // 任务锁（避免并发重复发送）
        $Request  = Request::instance();
        $ROOT_PATH = $Request->env('ROOT_PATH');
        $lockFile = $ROOT_PATH . 'public/lockfile/command/gzhtzsuo.lock';
        if (!is_dir(dirname($lockFile))) {
            @mkdir(dirname($lockFile), 0755, true);
        }
        if (file_exists($lockFile)) {
            echo "上一个公众号通知实例仍在运行，退出当前实例。";
            echo PHP_EOL;
            return;
        }
        file_put_contents($lockFile, 'gzhtzsuo');

        // 读取模板 ID：优先站点配置 yzn_config.wxgongdanid（后台“业务设置 → 微信工单模板消息 ID”）
        $templateId = trim((string)config('wxgongdanid'));

        $countercg = 0;
        $skipNoTpl = 0;
        try {
            if ($templateId === '') {
                // 未配置模板 ID：本批全部置 status=7，日志提醒；不阻断邮件通道
                foreach ($msg_notification as $data) {
                    Db::name('msg_notification')->where('id', $data['id'])
                        ->update(['status' => 7, 'updatetime' => time()]);
                    $skipNoTpl++;
                }
                Log::error('[MsgNotification.gzhtz] yzn_config.wxgongdanid 未配置，本批 ' . $skipNoTpl . ' 条公众号通知置 status=7');
                echo "公众号通知：站点配置 wxgongdanid 未填写，本批 {$skipNoTpl} 条置 status=7（请在【后台 → 站点配置 → 业务设置】填写微信工单模板消息 ID）。";
                echo PHP_EOL;
                return;
            }

            if (!WeChatFactory::isReady()) {
                Log::error('[MsgNotification.gzhtz] wechatgzh appid/appsecret/token 未配置完整，跳过本批');
                echo "公众号通知：wechatgzh 基础参数未配置完整，跳过本批。";
                echo PHP_EOL;
                return;
            }
            $app = WeChatFactory::app();

            foreach ($msg_notification as $data) {
                $msg_data = @unserialize($data['data']);
                if (!is_array($msg_data)) {
                    Db::name('msg_notification')->where('id', $data['id'])
                        ->update(['status' => 4, 'updatetime' => time()]);
                    echo "公众号通知，{$data['id']} 跳过：data 反序列化失败。";
                    echo PHP_EOL;
                    continue;
                }

                // 收件 openid：入表锁定优先，缺失反查 member_ext.tz_openid
                $tz_openid = !empty($msg_data['openid'])
                    ? $msg_data['openid']
                    : Db::name('member_ext')->where('uid', $data['uid'])->value('tz_openid');
                if (!$tz_openid) {
                    Db::name('msg_notification')->where('id', $data['id'])
                        ->update(['status' => 4, 'updatetime' => time()]);
                    echo "公众号通知，{$data['id']} 跳过：uid={$data['uid']} 未绑定 tz_openid。";
                    echo PHP_EOL;
                    continue;
                }

                // 模板字段映射（yzn_wechatgzh_template id=3 “工单处理通知”）：
                //   thing33  工单标题 / phrase5 工单类型 / thing24 归属商家 / thing13 处理措施 / phrase15 工单状态
                // 生产端（如 DianshuTZ）优先将完整字段直接放入 tpl_* 键；无则从通用 event/title/content 推推入默认值。
                $event   = isset($msg_data['event']) ? (string)$msg_data['event'] : '';
                $default24 = isset($msg_data['merchant_email']) && $msg_data['merchant_email'] !== ''
                    ? (string)$msg_data['merchant_email']
                    : (string)($data['username'] ?? '');
                $payload = [
                    'touser'      => $tz_openid,
                    'template_id' => $templateId,
                    'url'         => isset($msg_data['url']) ? (string)$msg_data['url'] : '',
                    'data'        => [
                        'thing33'  => ['value' => isset($msg_data['tpl_thing33'])  ? (string)$msg_data['tpl_thing33']  : (isset($msg_data['title']) ? (string)$msg_data['title'] : '您有一条新通知')],
                        'phrase5'  => ['value' => isset($msg_data['tpl_phrase5'])  ? (string)$msg_data['tpl_phrase5']  : ($event !== '' ? $event : '通知')],
                        'thing24'  => ['value' => isset($msg_data['tpl_thing24'])  ? (string)$msg_data['tpl_thing24']  : $default24],
                        'thing13'  => ['value' => isset($msg_data['tpl_thing13'])  ? (string)$msg_data['tpl_thing13']  : (isset($msg_data['content']) ? (string)$msg_data['content'] : '请看详情')],
                        'phrase15' => ['value' => isset($msg_data['tpl_phrase15']) ? (string)$msg_data['tpl_phrase15'] : '已通知'],
                    ],
                ];

                try {
                    $resp = $app->template_message->send($payload);
                    $arr  = is_array($resp) ? $resp : (method_exists($resp, 'toArray') ? $resp->toArray() : (array)json_decode(json_encode($resp), true));
                    if (isset($arr['errcode']) && (int)$arr['errcode'] === 0) {
                        Db::name('msg_notification')->where('id', $data['id'])
                            ->update(['status' => 1, 'updatetime' => time()]);
                        $countercg++;
                        echo "公众号通知，{$data['id']} 发送成功。";
                        echo PHP_EOL;
                    } else {
                        $errmsg = isset($arr['errmsg']) ? $arr['errmsg'] : json_encode($arr, JSON_UNESCAPED_UNICODE);
                        Db::name('msg_notification')->where('id', $data['id'])
                            ->update(['status' => 7, 'updatetime' => time()]);
                        Log::error("[MsgNotification.gzhtz] id={$data['id']} uid={$data['uid']} wechat fail: {$errmsg}");
                        echo "公众号通知，{$data['id']} 发送失败：{$errmsg}";
                        echo PHP_EOL;
                    }
                } catch (\Exception $e) {
                    Db::name('msg_notification')->where('id', $data['id'])
                        ->update(['status' => 7, 'updatetime' => time()]);
                    Log::error("[MsgNotification.gzhtz] id={$data['id']} uid={$data['uid']} exception: " . $e->getMessage());
                    echo "公众号通知，{$data['id']} 异常：" . $e->getMessage();
                    echo PHP_EOL;
                }
            }
        } finally {
            if (file_exists($lockFile)) {
                unlink($lockFile);
            }
        }

        echo "公众号通知 - 共成功 {$countercg} 条。";
        echo PHP_EOL;
    }

    /** 邮件通知发送 */
    protected function emailtz()
    {
        $msg_notification = Db::name('msg_notification')
            ->where('status', 0)
            ->where('type', 1)
            ->order('id', 'asc')
            ->limit(self::EMAIL_BATCH_LIMIT)
            ->select();
        if (!$msg_notification) {
            echo "邮件通知-没有可执行条目。";
            echo PHP_EOL;
            return;
        }

        $Request  = Request::instance();
        $ROOT_PATH = $Request->env('ROOT_PATH');
        $lockFile = $ROOT_PATH . 'public/lockfile/command/emailtzsuo.lock';
        if (!is_dir(dirname($lockFile))) {
            @mkdir(dirname($lockFile), 0755, true);
        }
        if (file_exists($lockFile)) {
            echo "上一个邮件通知实例仍在运行，退出当前实例。";
            echo PHP_EOL;
            return;
        }
        file_put_contents($lockFile, 'emailtzsuo');

        $countercg = 0;
        try {
            foreach ($msg_notification as $data) {
                $msg_data = @unserialize($data['data']);
                if (!is_array($msg_data)) {
                    Db::name('msg_notification')->where('id', $data['id'])
                        ->update(['status' => 4, 'updatetime' => time()]);
                    echo "邮件通知，{$data['id']} 跳过：data 反序列化失败。";
                    echo PHP_EOL;
                    continue;
                }
                // 收件邮箱：入表锁定优先，缺失反查 member_ext.tz_email > member.email
                $to_email = '';
                if (!empty($msg_data['email'])) {
                    $to_email = (string)$msg_data['email'];
                } else {
                    $ext = Db::name('member_ext')->where('uid', $data['uid'])->field('tz_email')->find();
                    if (!empty($ext['tz_email'])) {
                        $to_email = $ext['tz_email'];
                    } else {
                        $to_email = (string)Db::name('member')->where('id', $data['uid'])->value('email');
                    }
                }
                if (!$to_email) {
                    Db::name('msg_notification')->where('id', $data['id'])
                        ->update(['status' => 4, 'updatetime' => time()]);
                    echo "邮件通知，{$data['id']} 跳过：uid={$data['uid']} 未绑定邮箱。";
                    echo PHP_EOL;
                    continue;
                }
                try {
                    $result = \app\common\library\Ems::notice(
                        $to_email,
                        isset($msg_data['title']) ? (string)$msg_data['title'] : '',
                        isset($msg_data['content']) ? (string)$msg_data['content'] : ''
                    );
                    if ($result) {
                        Db::name('msg_notification')->where('id', $data['id'])
                            ->update(['status' => 1, 'updatetime' => time()]);
                        $countercg++;
                        echo "邮件通知，{$to_email} 发送成功。";
                        echo PHP_EOL;
                    } else {
                        Db::name('msg_notification')->where('id', $data['id'])
                            ->update(['status' => 7, 'updatetime' => time()]);
                        Log::error("[MsgNotification.emailtz] id={$data['id']} to={$to_email} Ems::notice returned false");
                        echo "邮件通知，{$to_email} 发送失败（已置 status=7）。";
                        echo PHP_EOL;
                    }
                } catch (\Exception $e) {
                    Db::name('msg_notification')->where('id', $data['id'])
                        ->update(['status' => 7, 'updatetime' => time()]);
                    Log::error("[MsgNotification.emailtz] id={$data['id']} uid={$data['uid']} exception: " . $e->getMessage());
                    echo "邮件通知，{$data['id']} 异常：" . $e->getMessage();
                    echo PHP_EOL;
                }
            }
        } finally {
            if (file_exists($lockFile)) {
                unlink($lockFile);
            }
        }

        echo "邮件通知 - 共成功 {$countercg} 条。";
        echo PHP_EOL;
    }
}
