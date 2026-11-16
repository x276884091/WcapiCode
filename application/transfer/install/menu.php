<?php
return [
    [
        //父菜单ID，NULL或者不写系统默认，0为顶级菜单
        //业务管理菜单parentid=145
        "parentid"  => 145,
        //地址，[模块/]控制器/方法
        "route"     => "transfer/admin/index",
        //类型，1：权限认证+菜单，0：只作为菜单
        "type"      => 0,
        //状态，1是显示，0不显示（需要参数的，建议不显示，例如编辑,删除等操作）
        "status"    => 1,
        //名称
        "name"      => "快捷转账",
        //图标
        "icon"      => "icon-transfer-line",
        //备注
        "remark"    => "",
        //排序
        "listorder" => 50,
        //子菜单列表
        "child"     => [
            [
                "route"  => "transfer/admin/index",
                "type"   => 1,
                "status" => 1,
                "name"   => "快捷转账",
                "icon"   => "icon-transfer-line",
            ],
            [
                "route"  => "transfer/admin/record",
                "type"   => 1,
                "status" => 1,
                "name"   => "转账记录",
                "icon"   => "icon-file-list-line",
                "child"  => [
                    [
                        "route"  => "transfer/admin/record",
                        "type"   => 1,
                        "status" => 0,
                        "name"   => "列表",
                    ],
                    [
                        "route"  => "transfer/admin/record",
                        "type"   => 1,
                        "status" => 0,
                        "name"   => "详情",
                    ],
                    [
                        "route"  => "transfer/admin/record",
                        "type"   => 1,
                        "status" => 0,
                        "name"   => "删除",
                    ],
                ],
            ],
            [
                "route"  => "transfer/admin/setting",
                "type"   => 1,
                "status" => 1,
                "name"   => "参数设置",
                "icon"   => "icon-settings-line",
            ],
        ],
    ],
];
