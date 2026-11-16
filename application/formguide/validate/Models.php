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
namespace app\formguide\validate;

use think\Validate;

class Models extends Validate
{
    //定义验证规则
    protected $rule = [
        'name|表单名称' => 'require|chsDash|max:30|unique:model',
        'tablename|表单键名' => 'require|lower|max:20|alpha|unique:model',
    ];

    // edit 验证场景定义
    public function sceneEdit()
    {
        return $this->only(['name']);
    }
}
