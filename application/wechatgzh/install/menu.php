<?php
/**
 * wechatgzh 后台菜单结构
 * 安装/重装时由 wccms 模块系统调用 \app\common\library\Menu::installModuleMenu() 写入 yzn_menu。
 * 本文件仅描述结构，实际注入也提供了 install/wechatgzh.sql 用于直接 SQL 注入。
 */
return [
    [
        // 顶级菜单
        'parentid'  => 0,
        'route'     => 'wechatgzh/setting/index',
        'type'      => 0,
        'status'    => 1,
        'name'      => '公众号',
        'icon'      => 'icon-wechat-line',
        'remark'    => '公众号管理',
        'listorder' => 9,
        'child'     => [
            [
                'route'  => 'wechatgzh/fans/index',
                'type'   => 1,
                'status' => 1,
                'name'   => '粉丝管理',
                'icon'   => 'icon-group-line',
            ],
            [
                'route'  => 'wechatgzh/template/index',
                'type'   => 1,
                'status' => 1,
                'name'   => '模板消息',
                'icon'   => 'icon-mail-send-line',
            ],
            [
                'route'  => 'wechatgzh/reply/index',
                'type'   => 1,
                'status' => 1,
                'name'   => '自动回复',
                'icon'   => 'icon-question-answer-line',
            ],
            [
                'route'  => 'wechatgzh/menu/index',
                'type'   => 1,
                'status' => 1,
                'name'   => '自定义菜单',
                'icon'   => 'icon-menu-line',
            ],
            [
                'route'  => 'wechatgzh/setting/index',
                'type'   => 1,
                'status' => 1,
                'name'   => '参数设置',
                'icon'   => 'icon-settings-3-line',
            ],
            [
                'route'  => 'wechatgzh/article/index',
                'type'   => 1,
                'status' => 1,
                'name'   => '图文管理',
                'icon'   => 'icon-article-line',
            ],
        ],
    ],
];
