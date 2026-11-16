<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 安装脚本
// +----------------------------------------------------------------------
namespace app\aimodule\install;

use think\Db;
use \sys\InstallBase;

class install extends InstallBase
{
    /**
     * 安装完回调
     * @return boolean
     */
    public function end()
    {
        // 填充默认配置到 yzn_module.setting
        $Setting = include APP_PATH . 'aimodule/install/setting.php';
        if (!empty($Setting) && is_array($Setting)) {
            Db::name("Module")->where('module', 'aimodule')->setField('setting', serialize($Setting));
        }
        return true;
    }

}
