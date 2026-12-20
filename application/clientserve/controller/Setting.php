<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | 客户服务 - 模块参数设置（保存于 yzn_module.setting）
// +----------------------------------------------------------------------
namespace app\clientserve\controller;

use app\admin\model\Module as Module_Model;
use app\clientserve\service\TicketService;
use app\common\controller\Adminbase;

class Setting extends Adminbase
{
    /**
     * 参数设置（GET 渲染 / POST 保存；视图 application/clientserve/view/setting/index.html）
     */
    public function index()
    {
        if ($this->request->isPost()) {
            $input   = $this->request->post('setting/a', []);
            $setting = [];

            // 7 个开关
            $switches = [
                'form_custom_enable',
                'form_feedback_enable',
                'form_invoice_enable',
                'form_cooperation_enable',
                'cooperation_captcha_enable',
                'rate_limit_enable',
                'receipt_mail_enable',
            ];
            foreach ($switches as $key) {
                $setting[$key] = !empty($input[$key]) ? 1 : 0;
            }
            $setting['rate_limit_interval'] = isset($input['rate_limit_interval']) ? max(0, (int)$input['rate_limit_interval']) : 60;
            $setting['rate_limit_daily']    = isset($input['rate_limit_daily']) ? max(0, (int)$input['rate_limit_daily']) : 5;
            $setting['admin_notify_email']  = isset($input['admin_notify_email']) ? trim((string)$input['admin_notify_email']) : '';
            if ($setting['admin_notify_email'] !== '' && !filter_var($setting['admin_notify_email'], FILTER_VALIDATE_EMAIL)) {
                $this->error('管理员通知邮箱格式不正确');
            }

            // 文本类字段：长度裁剪
            $textLimits = [
                'seller_name'          => 100,
                'seller_tax_no'        => 50,
                'seller_addr'          => 255,
                'seller_tel'           => 50,
                'seller_bank'          => 100,
                'seller_account'       => 50,
                'invoice_notice'       => 500,
                'invoice_api_url'      => 255,
                'invoice_api_key'      => 255,
                'invoice_api_secret'   => 255,
                'invoice_api_tax_no'   => 100,
                'invoice_api_callback' => 255,
            ];
            foreach ($textLimits as $key => $maxLen) {
                $val = isset($input[$key]) ? trim((string)$input[$key]) : '';
                if (mb_strlen($val, 'UTF-8') > $maxLen) {
                    $this->error('配置项 ' . $key . ' 长度不能超过 ' . $maxLen . ' 字');
                }
                $setting[$key] = $val;
            }

            // 可开票订单事件范围：去空白，空值回退默认
            $eventsRaw = isset($input['invoice_order_events']) ? trim((string)$input['invoice_order_events']) : '';
            $eventsRaw = preg_replace('/\s+/', '', $eventsRaw);
            if ($eventsRaw === '') {
                $eventsRaw = 'addmoney_pay,smrz_base';
            }
            $setting['invoice_order_events'] = $eventsRaw;
            // v1 固定人工登记模式
            $setting['invoice_auto_mode'] = 'manual';

            $row      = Module_Model::where(['module' => 'clientserve'])->value('setting');
            $existing = $row ? @unserialize($row) : [];
            if (!is_array($existing)) {
                $existing = [];
            }
            $merged = array_merge($existing, $setting);
            if (Module_Model::update(['setting' => serialize($merged)], ['module' => 'clientserve'])) {
                $this->success('保存成功！');
            } else {
                $this->error('保存失败！请确认客户服务模块已安装（yzn_module 存在 clientserve 记录）');
            }
        }

        $row     = Module_Model::where(['module' => 'clientserve'])->value('setting');
        $setting = $row ? @unserialize($row) : [];
        if (!is_array($setting)) {
            $setting = [];
        }
        $setting = array_merge(TicketService::defaultSettings(), $setting);
        $this->assign('setting', $setting);
        return $this->fetch();
    }
}
