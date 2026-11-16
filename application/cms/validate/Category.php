<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 栏目验证
// +----------------------------------------------------------------------
namespace app\cms\validate;

use think\Validate;

class Category extends Validate
{
    //定义验证规则
    protected $rule = [
        'parentid|上级栏目'  => 'require|number',
        'modelid|所属模型'   => 'require|number',
        'type|栏目类型'      => 'require|in:1,2,3',
        'catname|栏目标题'   => 'require',
        'catdir|唯一标识'    => 'require|alphaDash',
        'listorder|栏目排序' => 'require|number',
        'status|栏目状态'    => 'require|in:0,1',
        'url|链接地址'       => 'require',
    ];

    //定义验证提示
    protected $message = [
        'modelid.number' => '所属模型不得为空',
    ];

    protected $scene = [
        'page' => ['parentid', 'type', 'catname', 'catdir', 'image', 'listorder', 'status'],
        'list' => ['parentid', 'modelid', 'type', 'catname', 'catdir', 'image', 'listorder', 'status'],
        'link' => ['parentid', 'type', 'catname', 'catdir', 'image', 'listorder', 'status', 'url'],
    ];
}
