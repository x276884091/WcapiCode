<?php
/*
本模块专用：about 关于我们模块后台菜单
*/
return [
    [
        //父菜单ID，业务管理菜单parentid=145
        "parentid"  => 145,
        //地址，[模块/]控制器/方法
        "route"     => "about/admin/index",
        //类型，1：权限认证+菜单，0：只作为菜单
        "type"      => 0,
        //状态，1是显示，0不显示
        "status"    => 1,
        //名称
        "name"      => "关于我们",
        //图标
        "icon"      => "icon-info-line",
        //备注
        "remark"    => "",
        //排序
        "listorder" => 60,
        //子菜单列表
        "child"     => [
            [
                "route"  => "about/admin/index",
                "type"   => 1,
                "status" => 1,
                "name"   => "内容配置",
                "icon"   => "icon-file-text-line",
            ],
            [
                "route"  => "about/admin/setting",
                "type"   => 1,
                "status" => 1,
                "name"   => "参数设置",
                "icon"   => "icon-settings-line",
            ],
        ],
    ],
];
