<?php
// 客户服务模块默认配置（唯一默认值真值源，TicketService::defaultSettings 亦读取本文件）
return [
    // 表单开关
    'form_custom_enable'         => 1,
    'form_feedback_enable'       => 1,
    'form_invoice_enable'        => 1,
    'form_cooperation_enable'    => 1,
    // 防刷
    'cooperation_captcha_enable' => 1,
    'rate_limit_enable'          => 1,
    'rate_limit_interval'        => 60,
    'rate_limit_daily'           => 5,
    // 通知
    'receipt_mail_enable'        => 0,
    'admin_notify_email'         => '',
    // 发票：开票主体信息
    'seller_name'                => '',
    'seller_tax_no'              => '',
    'seller_addr'                => '',
    'seller_tel'                 => '',
    'seller_bank'                => '',
    'seller_account'             => '',
    // 发票：可开票订单事件范围（逗号分隔）
    'invoice_order_events'       => 'addmoney_pay,smrz_base',
    // 发票：前台须知文案
    'invoice_notice'             => '请确认开票信息与实际支付订单一致，发票开具后不支持修改。',
    // 发票：自动开票模式（v1 固定人工登记）
    'invoice_auto_mode'          => 'manual',
    // v2 预留：第三方开票 API（v1 只存不用）
    'invoice_api_url'            => '',
    'invoice_api_key'            => '',
    'invoice_api_secret'         => '',
    'invoice_api_tax_no'         => '',
    'invoice_api_callback'       => '',
];
