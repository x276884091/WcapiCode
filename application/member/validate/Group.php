<?php
// +----------------------------------------------------------------------
// | 网程CMS [ 网程科技（http://www.phpwc.cn） ]
// +----------------------------------------------------------------------
// | Copyright (c) 2018 http://phpwc.cn All rights reserved.
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 模型验证
// +----------------------------------------------------------------------
namespace app\member\validate;

use think\Validate;

class Group extends Validate
{
    //定义验证规则
    protected $rule = [
        'name|会员组名称' => 'unique:member_group|require|chsDash|length:1,20',
        'point|积分' => 'require|number',
        'starnum|星星数' => 'require|number',

        'allowmessage|最大短消息数' => 'number',
        'allowpostnum|日最大投稿数' => 'number',

    ];
}
