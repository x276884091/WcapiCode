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
 * 用户组验证器
 */
class AuthGroup extends Validate
{
    //定义验证规则
    protected $rule = [
        'title' => 'require',

    ];

    //定义验证提示
    protected $message = [
        'title.require' => '用户组名称不得为空',

    ];

    //定义验证场景
    protected $scene = [

    ];
}
