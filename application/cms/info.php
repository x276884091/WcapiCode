<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | cms模块信息文件
// +----------------------------------------------------------------------
return array(
    //模块名称[必填]
    'name'        => 'cms模块',
    //模块简介[选填]
    'introduce'   => '这是一个功能强大的内容管理模块！',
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
    'sign'        => 'b19cc279ed484c13c96c2f7142e2f437',
    //依赖模块
    'need_module' => [
        ['member', '1.0.0'],
    ],
    //依赖插件
    'need_plugin' => [],
    //缓存，格式：缓存key=>array('module','model','action')
    'cache'       => [
        'Category'   => [
            'name'   => '栏目索引',
            'model'  => 'Category',
            'action' => 'category_cache',
        ],
        'Cms_Config' => [
            'name'   => 'CMS配置',
            'model'  => 'Cms',
            'action' => 'cms_cache',
        ],
    ],
    // 数据表，不要加表前缀[有数据库表时必填]
    'tables'      => [
        'category',
        'category_priv',
        'page',
        'tags',
        'tags_content',
    ],
);
