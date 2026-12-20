<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | 客户服务 - 邮件通知服务（委托 NotifyHelper 入队 yzn_msg_notification，uid 可为 0 支持访客）
// +----------------------------------------------------------------------
namespace app\clientserve\service;

use app\common\library\NotifyHelper;
use think\Db;

class NotifyService
{
    use NotifyHelper;

    /**
     * 任意邮箱入队（委托 NotifyHelper trait：uid>0 走 emailtz，uid=0 走 systemEmailtz，均为 type=1 邮件）
     * @return int|false msg_notification.id
     */
    public static function enqueue($email, $title, $content, $uid = 0, $username = '')
    {
        $email = trim((string)$email);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $helper = new self();
        $uid = (int)$uid;
        if ($uid > 0) {
            return $helper->emailtz([
                'uid'      => $uid,
                'title'    => $title,
                'content'  => $content,
                'email'    => $email,
                'username' => (string)$username,
            ]);
        }
        return $helper->systemEmailtz([
            'title'   => $title,
            'content' => $content,
            'email'   => $email,
        ]);
    }

    /**
     * 提交后通知：提交回执（开关控制）+ 管理员提醒（邮箱非空时）
     */
    public static function afterSubmit($type, $row)
    {
        $settings = TicketService::settings();
        $siteName = (string)config('web_site_jc');
        $code = TicketService::code($type, $row['id']);
        $typeName = TicketService::typeName($type);
        $timeText = date('Y-m-d H:i:s', (int)$row['inputtime']);
        $username = isset($row['username']) ? (string)$row['username'] : '';

        if (!empty($settings['receipt_mail_enable']) && !empty($row['email'])) {
            $title = '【' . $siteName . '客户服务】您提交的' . $typeName . '已收到（编号 ' . $code . '）';
            $content = '<p>您好：</p>'
                . '<p>您提交的' . $typeName . '已收到，申请编号：' . $code . '。</p>'
                . '<p>提交时间：' . $timeText . '</p>'
                . '<p>我们会在 1~3 个工作日内处理，结果将通过邮件通知您，请留意查收。</p>';
            self::enqueue($row['email'], $title, $content, (int)$row['uid'], $username);
        }

        $adminEmail = trim((string)$settings['admin_notify_email']);
        if ($adminEmail !== '') {
            $submitter = $username !== '' ? $username : '访客';
            $title = '【' . $siteName . '客户服务】新的' . $typeName . '（编号 ' . $code . '）';
            $content = '<p>有新的' . $typeName . '提交，编号：' . $code . '。</p>'
                . '<p>提交人：' . $submitter . '</p>'
                . '<p>联系邮箱：' . $row['email'] . '</p>'
                . '<p>提交时间：' . $timeText . '</p>'
                . '<p>请登录后台「主要业务 → 客户服务」查看处理。</p>';
            self::enqueue($adminEmail, $title, $content, 0, '系统管理员');
        }
    }

    /**
     * 受理结果通知：入队并回写 notify_status / notify_time
     * @param array  $row        业务表整行（含 id/email/uid/username/inputtime/result/status 及发票字段）
     * @param string $resultText 可选，覆盖 $row['result']（受理保存后的最新结果）
     */
    public static function handleResult($type, $row, $resultText = null)
    {
        $siteName = (string)config('web_site_jc');
        $code = TicketService::code($type, $row['id']);
        $typeName = TicketService::typeName($type);
        $statusText = TicketService::statusText($row['status']);
        $result = $resultText === null ? (string)$row['result'] : (string)$resultText;
        $username = isset($row['username']) ? (string)$row['username'] : '';

        $title = '【' . $siteName . '客户服务】您的' . $typeName . '已受理（编号 ' . $code . '）';
        $html = '<p>您好：</p>'
            . '<p>您的' . $typeName . '（编号 ' . $code . '）已处理，当前状态：<strong>' . $statusText . '</strong>。</p>'
            . '<p>处理结果：<br>' . nl2br($result) . '</p>';
        if ($type === 'invoice') {
            $invoiceNo = isset($row['invoice_no']) && $row['invoice_no'] !== '' ? $row['invoice_no'] : '-';
            $invoiceDate = !empty($row['invoice_date']) ? $row['invoice_date'] : '-';
            $html .= '<p>发票信息：</p><ul>'
                . '<li>发票号码：' . $invoiceNo . '</li>'
                . '<li>开票日期：' . $invoiceDate . '</li>'
                . '<li>开票金额：' . number_format((float)$row['amount'], 2, '.', '') . ' 元</li>'
                . '<li>发票抬头：' . $row['invoice_title'] . '</li>'
                . '</ul>';
        }
        $html .= '<p>提交时间：' . date('Y-m-d H:i:s', (int)$row['inputtime']) . '</p>'
            . '<p>您可登录会员中心「我的工单」查看详情。</p>';

        $msgId = self::enqueue($row['email'], $title, $html, (int)$row['uid'], $username);
        $table = TicketService::table($type);
        Db::name($table)->where('id', (int)$row['id'])->update([
            'notify_status' => $msgId ? 1 : 2,
            'notify_time'   => time(),
            'updatetime'    => time(),
        ]);
        return $msgId ? true : false;
    }
}
