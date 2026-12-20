<?php
// 客户服务模块菜单声明
// 挂「主要业务」下（按名称动态查父级 id，避免硬编码；查不到回退 0=顶级）
// 排序 3：模块间显示顺序参考（现有模块按 listorder 排列）
$clientserveParentId = (int) \think\Db::name('menu')
    ->where('title', '主要业务')
    ->where('parentid', 0)
    ->value('id');

$csHiddenRules = function ($controller, $actions) {
    $list = [];
    foreach ($actions as $action => $name) {
        $list[] = [
            'route'  => 'clientserve/' . $controller . '/' . $action,
            'type'   => 1,
            'status' => 0,
            'name'   => $name,
            'listorder' => 0,
        ];
    }
    return $list;
};

return [
    [
        //父菜单ID，NULL或者不写系统默认，0为顶级菜单
        "parentid"  => $clientserveParentId ?: 0,
        //地址，[模块/]控制器/方法
        "route"     => "clientserve/custom/index",
        //类型，1：权限认证+菜单，0：只作为菜单
        "type"      => 0,
        //状态，1是显示，0不显示（隐藏的权限规则用 0）
        "status"    => 1,
        //名称
        "name"      => "客户服务",
        //图标
        "icon"      => "icon-customer-service-2-line",
        //备注
        "remark"    => "客服工单与商务合作受理",
        //排序
        "listorder" => 3,
        //子菜单列表
        "child"     => array_merge(
            [
                [
                    "route"     => "clientserve/custom/index",
                    "type"      => 1,
                    "status"    => 1,
                    "name"      => "接口定制列表",
                    "icon"      => "icon-file-add-line",
                    "listorder" => 1,
                ],
                [
                    "route"     => "clientserve/feedback/index",
                    "type"      => 1,
                    "status"    => 1,
                    "name"      => "问题反馈列表",
                    "icon"      => "icon-bug-line",
                    "listorder" => 2,
                ],
                [
                    "route"     => "clientserve/invoice/index",
                    "type"      => 1,
                    "status"    => 1,
                    "name"      => "发票申请列表",
                    "icon"      => "icon-bill-line",
                    "listorder" => 3,
                ],
                [
                    "route"     => "clientserve/cooperation/index",
                    "type"      => 1,
                    "status"    => 1,
                    "name"      => "合作申请列表",
                    "icon"      => "icon-handshake-line",
                    "listorder" => 4,
                ],
                [
                    "route"     => "clientserve/setting/index",
                    "type"      => 1,
                    "status"    => 1,
                    "name"      => "客户服务配置",
                    "icon"      => "icon-settings-3-line",
                    "listorder" => 5,
                ],
            ],
            $csHiddenRules('custom', [
                'handle'   => '接口定制处理工单',
                'del'      => '接口定制删除',
                'notify'   => '接口定制通知',
                'preview'  => '接口定制需求文档预览',
                'download' => '接口定制需求文档下载',
            ]),
            $csHiddenRules('feedback', [
                'handle' => '问题反馈处理工单',
                'del'    => '问题反馈删除',
                'notify' => '问题反馈通知',
            ]),
            $csHiddenRules('invoice', [
                'handle'   => '发票申请处理工单',
                'del'      => '发票申请删除',
                'notify'   => '发票申请通知',
                'upload'   => '发票文件上传',
                'download' => '发票文件下载',
            ]),
            $csHiddenRules('cooperation', [
                'handle'   => '商务合作处理工单',
                'del'      => '商务合作删除',
                'notify'   => '商务合作通知',
                'preview'  => '商务合作文档预览',
                'download' => '商务合作文档下载',
            ])
        ),
    ],
];
