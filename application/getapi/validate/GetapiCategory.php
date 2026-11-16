<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// +----------------------------------------------------------------------
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------
namespace app\getapi\validate;

use \think\Validate;

/**
 * API接口分类验证器
 */
class GetapiCategory extends Validate
{
    //定义验证规则
    protected $rule = [
        'name|分类名称'      => 'require|length:1,50',
        'code|路由码'        => 'require|alphaNum|length:1,30',
        'desc|分类描述'      => 'max:255',
        'listorder|排序'     => 'number',
        'status|状态'        => 'in:0,1',
    ];

    //定义验证提示
    protected $message = [
    ];

    //定义验证场景
    protected $scene = [
        'add'  => ['name', 'code', 'desc', 'listorder', 'status'],
        'edit' => ['name', 'code', 'desc', 'listorder', 'status'],
    ];
}
