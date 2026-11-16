<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------
namespace app\admin\validate;

use \think\Validate;

/**
 * 用户验证器
 */
class Menu extends Validate
{
    //定义验证规则
    protected $rule = [
        'parentid|上级菜单'  => 'require|number',
        'title|名称'       => 'require|chsAlphaNum',
        'app|模块'         => 'require|alpha',
        'controller|控制器' => 'require|regex:/^[a-zA-Z_]+$/',
        'action|方法'      => 'require|alphaNum',
    ];

    //定义验证提示
    protected $message = [
    ];

    //定义验证场景
    protected $scene = [
        'add'  => ['parentid', 'title', 'app', 'controller', 'action'],
        'edit' => ['parentid', 'title', 'app', 'controller', 'action'],
    ];
}
