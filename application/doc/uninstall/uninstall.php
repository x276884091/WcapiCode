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
namespace app\doc\uninstall;

use \sys\UninstallBase;

class Uninstall extends UninstallBase
{
    // 卸载
    public function run()
    {
        // 删除路由文件
        $route_file = ROOT_PATH . 'route' . DIRECTORY_SEPARATOR . 'route_doc.php';
        if (file_exists($route_file)) {
            @unlink($route_file);
        }
        return true;
    }
}
