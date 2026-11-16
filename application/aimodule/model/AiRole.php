<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | AI 角色模型
// +----------------------------------------------------------------------
namespace app\aimodule\model;

use think\Model;

class AiRole extends Model
{
    protected $name = 'aimodule_role';
    protected $autoWriteTimestamp = true;

    /**
     * 启用角色列表（下拉选项用）
     */
    public static function enabledOptions()
    {
        return self::where('status', 1)
            ->order('id desc')
            ->column('name', 'id');
    }
}
