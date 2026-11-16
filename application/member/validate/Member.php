<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 模型验证
// +----------------------------------------------------------------------
namespace app\member\validate;

use think\Validate;

class Member extends Validate
{
    //定义验证规则
    protected $rule = [
        'username|用户名' => 'unique:member|require|alphaDash|length:3,20',
        'nickname|昵称'  => 'unique:member|chsDash|length:3,20',
        'password|密码'  => 'require|length:3,20',
        'email|邮箱'     => 'unique:member|require|email',
        'groupid|会员组'  => 'require|number',
    ];

    public function sceneEdit()
    {
        return $this->remove('password', 'require');
    }

    public function sceneRegister()
    {
        return $this->remove('groupid', 'require');
    }

}
