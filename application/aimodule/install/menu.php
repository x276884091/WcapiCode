<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | AI自动化平台 - 后台菜单注册
// +----------------------------------------------------------------------
return [
    [
        "parentid"  => 0,
        "route"     => "aimodule/index/index",
        "type"      => 0,
        "status"    => 1,
        "name"      => "AI自动化平台",
        "icon"      => "icon-mind-map",
        "remark"    => "",
        "listorder" => 7,
        "child"     => [
            [
                "route"  => "aimodule/index/index",
                "type"   => 1,
                "status" => 1,
                "name"   => "AI仪表盘",
                "icon"   => "icon-dashboard-line",
            ],
            [
                "route"  => "aimodule/ai_model/index",
                "type"   => 1,
                "status" => 1,
                "name"   => "AI模型管理",
                "icon"   => "icon-robot-line",
            ],
            [
                "route"  => "aimodule/role/index",
                "type"   => 1,
                "status" => 1,
                "name"   => "AI角色管理",
                "icon"   => "icon-user-star-line",
            ],
            [
                "route"  => "aimodule/task/index",
                "type"   => 1,
                "status" => 1,
                "name"   => "AI任务管理",
                "icon"   => "icon-task-line",
            ],
            [
                "route"  => "aimodule/tasklog/index",
                "type"   => 1,
                "status" => 1,
                "name"   => "任务记录",
                "icon"   => "icon-file-list-3-line",
            ],
            [
                "route"  => "aimodule/setting/index",
                "type"   => 1,
                "status" => 1,
                "name"   => "模块设置",
                "icon"   => "icon-settings-3-line",
            ],
            // 隐藏菜单（编辑页）
            [
                "route"  => "aimodule/ai_model/edit",
                "type"   => 1,
                "status" => 0,
                "name"   => "编辑模型",
                "icon"   => "",
            ],
            [
                "route"  => "aimodule/role/edit",
                "type"   => 1,
                "status" => 0,
                "name"   => "编辑角色",
                "icon"   => "",
            ],
            [
                "route"  => "aimodule/task/edit",
                "type"   => 1,
                "status" => 0,
                "name"   => "编辑任务",
                "icon"   => "",
            ],
            [
                "route"  => "aimodule/task/script",
                "type"   => 1,
                "status" => 0,
                "name"   => "任务脚本",
                "icon"   => "",
            ],
            [
                "route"  => "aimodule/tasklog/detail",
                "type"   => 1,
                "status" => 0,
                "name"   => "任务记录详情",
                "icon"   => "",
            ],
            [
                "route"  => "aimodule/tasklog/feedback",
                "type"   => 1,
                "status" => 0,
                "name"   => "提交反馈",
                "icon"   => "",
            ],
        ],
    ],
];
