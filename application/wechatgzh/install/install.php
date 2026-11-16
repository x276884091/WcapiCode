<?php
// +----------------------------------------------------------------------
// | wechatgzh 模块安装脚本
// +----------------------------------------------------------------------
namespace app\wechatgzh\install;

use think\Db;
use \sys\InstallBase;

class install extends InstallBase
{
    /**
     * 安装完回调
     */
    public function end()
    {
        $Setting = include APP_PATH . 'wechatgzh/install/setting.php';
        if (!empty($Setting) && is_array($Setting)) {
            Db::name('Module')->where('module', 'wechatgzh')->setField('setting', serialize($Setting));
        }
        return true;
    }
}
