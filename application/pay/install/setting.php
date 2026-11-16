<?php
/**
 * pay 模块默认配置
 * 字段说明：
 *   epay_domain       -> 支付网关域名（如 https://pay.phpwc.com）
 *   epay_pid          -> 商户PID
 *   epay_key          -> 商户密钥
 *   epay_type         -> 接口类型（mapi/api）
 *   support_paytypes  -> 支持的支付方式（逗号分隔，如 alipay,wxpay）
 *   cz_proportion     -> 开启充值返佣（1=开启 0=关闭）
 *   sy_proportion     -> 充值返佣比例（百分比 %）
 */
return array(
    'epay_domain'      => 'https://pay.phpwc.com',
    'epay_pid'         => '1',
    'epay_key'         => '',
    'epay_type'        => 'mapi',
    'support_paytypes' => 'alipay,wxpay',
    'cz_proportion'    => '0',
    'sy_proportion'    => '1',
);
