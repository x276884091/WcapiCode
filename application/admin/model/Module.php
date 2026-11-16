<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 模块模型
// +----------------------------------------------------------------------
namespace app\admin\model;

use think\Model;

/**
 * 模块模型
 */
class Module extends Model
{
    protected $autoWriteTimestamp = true;
    //自动完成
    protected $auto = ['iscore' => 0, 'status' => 1];

    /**
     * 更新缓存
     * @return type
     */
    public function module_cache()
    {
        $data = self::column(true, 'module');
        if (empty($data)) {
            return false;
        }
        $module = array();
        foreach ($data as &$v) {
            to_time($v, 'create_time');
            $module[$v['module']] = $v;
        }
        unset($v);
        cache('Module', $module);
        return $module;
    }

}
