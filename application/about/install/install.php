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
namespace app\about\install;

class Install
{
    // 模块安装时执行
    public function run()
    {
        return true;
    }

    // 模块安装结束执行
    public function end()
    {
        // 复制路由文件
        $route_file = APP_PATH . str_replace("/", DIRECTORY_SEPARATOR, "about/install/route_about.php");
        copy($route_file, ROOT_PATH . 'route' . DIRECTORY_SEPARATOR . 'route_about.php');
        return true;
    }
}
