<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------
namespace app\skill\validate;

use \think\Validate;

/**
 * Skill分类 验证器
 * 标识唯一性在控制器查重（编辑排除自身 id）
 */
class Classify extends Validate
{
    protected $rule = [
        'name|分类名称'   => 'require|max:100',
        'mark|分类标识'   => 'require|regex:^[a-z][a-z_]*$|max:100',
        'icon|图标'       => 'max:100',
        'listorder|排序'  => 'number',
        'status|状态'     => 'in:0,1',
    ];

    protected $message = [
        'mark.regex' => '标识仅支持小写字母与下划线，且以小写字母开头',
    ];

    protected $scene = [
        'add'  => ['name', 'mark', 'icon', 'listorder', 'status'],
        'edit' => ['name', 'mark', 'icon', 'listorder', 'status'],
    ];
}