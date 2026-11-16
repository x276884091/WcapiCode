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

class ModelField extends Validate
{
    //定义验证规则
    protected $rule = [
        'name|字段名称' => 'require|regex:/^[a-zA-Z][A-Za-z0-9]+$/',
        'title|字段标题' => 'require|chsAlpha',
        'type|字段类型' => 'require|alphaDash',
        'setting.define|字段定义' => 'require',
        'setting.value|字段默认值' => 'chsAlphaNum',
        'ifrequire|是否必填' => 'in:0,1',
        'ifsearch|是否显示' => 'in:0,1',
        'status|字段状态' => 'in:0,1',
    ];
}
