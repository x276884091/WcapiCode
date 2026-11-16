<?php
/*
本模块版权所有：网程科技（http://www.phpwc.com），QQ：276884091，微信：16638312565
*/
return array(
    //模块名称[必填]
    'name'        => '关于我们',
    //模块简介[选填]
    'introduce'   => '关于我们模块，包含关于我们、联系我们、资质照片、合作机会、特色功能',
    //模块作者[选填]
    'author'      => '网程科技',
    //作者地址[选填]
    'authorsite'  => 'http://www.phpwc.com/',
    //作者邮箱[选填]
    'authoremail' => '276884091@qq.com',
    //版本号，请不要带除数字外的其他字符[必填]
    'version'     => '1.0.0',
    //适配最低wccms版本[必填]
    'adaptation'  => '1.0.0',
    //签名[必填]
    'sign'        => '',
    //依赖模块
    'need_module' => [],
    //依赖插件
    'need_plugin' => [],
    //缓存，格式：缓存key=>array('module','model','action')
    'cache'       => [],
    //数据表
    'tables'      => ['about'],
);
