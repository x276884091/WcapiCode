<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 模型验证
// +----------------------------------------------------------------------
namespace addons\synclogin\validate;

use think\Validate;

class Member extends Validate
{
    //定义验证规则
    protected $rule = [
        'nickname|昵称' => 'chsDash|length:3,20',
        'password|密码' => 'require|length:3,20',
        'email|邮箱' => 'unique:member|require|email',
    ];

}
