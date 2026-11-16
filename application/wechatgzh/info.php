<?php
// +----------------------------------------------------------------------
// | wechatgzh 公众号管理模块 - 模块信息
// +----------------------------------------------------------------------
return array(
    // 模块名称
    'name'        => '公众号管理',
    // 模块简介
    'introduce'   => '接入平台官方服务号：粉丝管理、模板消息、自动回复、参数设置。',
    // 模块作者
    'author'      => 'phpwc',
    // 作者地址
    'authorsite'  => 'http://www.phpwc.cn',
    // 作者邮箱
    'authoremail' => '276884091@qq.com',
    // 版本号
    'version'     => '1.0.0',
    // 适配最低 wccms 版本
    'adaptation'  => '1.0.0',
    // 签名（首次安装时由系统生成；这里给一个占位值）
    'sign'        => 'wechatgzh1000000000000000000000000',
    // 依赖模块（留空，避免安装时被逐字符拆分校验失败）
    'need_module' => [],
    // 依赖插件
    'need_plugin' => [],
    // 缓存（无）
    'cache'       => [],
    // 数据表，不要加表前缀
    'tables'      => [
        'wechatgzh_fans',
        'wechatgzh_fans_tag',
        'wechatgzh_template',
        'wechatgzh_reply',
        'wechatgzh_article_sync',
    ],
);
