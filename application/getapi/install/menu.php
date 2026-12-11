<?php
return [
    [
        //父菜单ID，NULL或者不写系统默认，0为顶级菜单
        "parentid"  => 0,
        //地址，[模块/]控制器/方法
        "route"     => "getapi/product/index",
        //类型，1：权限认证+菜单，0：只作为菜单
        "type"      => 0,
        //状态，1是显示，0不显示（需要参数的，建议不显示，例如编辑,删除等操作）
        "status"    => 1,
        //名称
        "name"      => "API接口",
        //图标
        "icon"      => "icon-links-line",
        //备注
        "remark"    => "",
        //排序
        "listorder" => 6,
        //子菜单列表
        "child"     => [
            [
                "route"  => "getapi/product/index",
                "type"   => 1,
                "status" => 1,
                "name"   => "接口管理",
                "icon"   => "icon-apps-line",
            ],
            [
                "route"  => "getapi/category/index",
                "type"   => 1,
                "status" => 1,
                "name"   => "分类管理",
                "icon"   => "icon-menu-line",
            ],
            // 后端通道菜单已废弃（所有 API 统一走 wcpython 通道）
            [
                "route"  => "getapi/calllog/index",
                "type"   => 1,
                "status" => 1,
                "name"   => "调用日志",
                "icon"   => "icon-file-text-line",
            ],
            [
                "route"  => "getapi/report/index",
                "type"   => 1,
                "status" => 1,
                "name"   => "接口统计报表",
                "icon"   => "icon-bar-chart-line",
            ],
            [
                "route"  => "getapi/product_group/index",
                "type"   => 1,
                "status" => 1,
                "name"   => "接口组",
                "icon"   => "icon-group-line",
            ],
            [
                "route"  => "getapi/app_product/index",
                "type"   => 1,
                "status" => 1,
                "name"   => "用户接口",
                "icon"   => "icon-user-shared-line",
            ],
            [
                "route"  => "getapi/setting/index",
                "type"   => 1,
                "status" => 1,
                "name"   => "模块设置",
                "icon"   => "icon-settings-3-line",
            ],
        ],
    ],
];
