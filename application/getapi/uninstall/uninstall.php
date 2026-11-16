<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 卸载脚本
// +----------------------------------------------------------------------
namespace app\getapi\uninstall;

use think\Db;
use \sys\UninstallBase;

class Uninstall extends UninstallBase
{
    // 固定相关表
    private $modelTabList = array(
        'getapi_setting',
        'getapi_category',
        'getapi_product',
        'getapi_app_product',
        'getapi_log',
    );

    // 卸载
    public function run()
    {
        if (request()->param('clear') == 1) {
            // 删除固定表
            if (!empty($this->modelTabList)) {
                foreach ($this->modelTabList as $tablename) {
                    if (!empty($tablename)) {
                        $tablename = config('database.prefix') . $tablename;
                        Db::execute("DROP TABLE IF EXISTS `{$tablename}`;");
                    }
                }
            }
        }
        // 删除路由文件
        $route_file = ROOT_PATH . 'route' . DIRECTORY_SEPARATOR . 'route_getapi.php';
        if (file_exists($route_file)) {
            @unlink($route_file);
        }
        return true;
    }
}
