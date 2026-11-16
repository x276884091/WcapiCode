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

class MemberGroup extends Validate
{
    //定义验证规则
    protected $rule = [
        'name|会员组名称'          => 'unique:member_group|require|chsDash|length:1,20',
        'point|积分'            => 'require|number',
        'starnum|星星数'         => 'require|number',
        'allowmessage|最大短消息数' => 'number',
        'allowpostnum|日最大投稿数' => 'number',
    ];
}
