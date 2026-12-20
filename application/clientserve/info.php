<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | 客户服务模块信息文件
// +----------------------------------------------------------------------
return array(
    //模块名称[必填]
    'name'        => '客户服务',
    //模块简介[选填]
    'introduce'   => '客户服务模块：接口定制申请、问题反馈、订单发票申请、商务合作四类表单提交，后台查看受理与受理结果邮件通知。',
    //模块作者[选填]
    'author'      => 'wccms',
    //作者地址[选填]
    'authorsite'  => 'http://www.phpwc.cn',
    //作者邮箱[选填]
    'authoremail' => '',
    //版本号，请不要带除数字外的其他字符[必填]
    'version'     => '1.0.0',
    //适配最低wccms版本[必填]
    'adaptation'  => '1.0.0',
    //签名[必填]
    'sign'        => 'f3a1c8e6b2d94f07a5c3e1d8b6f2094c',
    //依赖模块
    'need_module' => [
        ['member', '1.0.0'],
    ],
    //依赖插件
    'need_plugin' => [],
    //缓存，格式：缓存key=>array('module','model','action')
    'cache'       => [],
    // 数据表，不要加表前缀[有数据库表时必填]
    'tables'      => [
        'clientserve_custom',
        'clientserve_feedback',
        'clientserve_invoice',
        'clientserve_cooperation',
        'clientserve_invoice_profile',
    ],
);
