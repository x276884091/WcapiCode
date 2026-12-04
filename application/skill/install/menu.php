<?php
// Skill 模块菜单声明
// 挂「主要业务」下（按名称动态查父级 id，避免硬编码；查不到回退 0=顶级）
// 排序 2：介于 API接口(listorder=1) 与 微信服务号(listorder=3) 之间
$skillParentId = (int) \think\Db::name('menu')
    ->where('title', '主要业务')
    ->where('parentid', 0)
    ->value('id');

return [
    [
        //父菜单ID，NULL或者不写系统默认，0为顶级菜单
        "parentid"  => $skillParentId ?: 0,
        //地址，[模块/]控制器/方法
        "route"     => "skill/skill/index",
        //类型，1：权限认证+菜单，0：只作为菜单
        "type"      => 0,
        //状态，1是显示，0不显示（需要参数的，建议不显示，例如编辑,删除等操作）
        "status"    => 1,
        //名称
        "name"      => "Skill",
        //图标
        "icon"      => "icon-apps-line",
        //备注
        "remark"    => "",
        //排序
        "listorder" => 2,
        //子菜单列表
        "child"     => [
            [
                "route"  => "skill/skill/index",
                "type"   => 1,
                "status" => 1,
                "name"   => "Skill列表",
                "icon"   => "icon-apps-line",
                "listorder" => 1,
            ],
            [
                "route"  => "skill/classify/index",
                "type"   => 1,
                "status" => 1,
                "name"   => "Skill分类",
                "icon"   => "icon-tags-line",
                "listorder" => 2,
            ],
            [
                "route"  => "skill/setting/index",
                "type"   => 1,
                "status" => 1,
                "name"   => "Skill配置",
                "icon"   => "icon-settings-3-line",
                "listorder" => 3,
            ],
        ],
    ],
];