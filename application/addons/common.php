<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 插件函数文件
// +----------------------------------------------------------------------
/**
 * 检查插件控制器是否存在某操作
 * @param string $name 插件名
 * @param string $controller 控制器
 * @param string $action 动作
 * @author 蔡伟明 <314013107@qq.com>
 * @return bool
 */
function plugin_action_exists($name = '', $controller = '', $action = '')
{
    if (strpos($name, '/')) {
        list($name, $controller, $action) = explode('/', $name);
    }
    return method_exists("addons\\{$name}\\controller\\{$controller}", $action);
}
