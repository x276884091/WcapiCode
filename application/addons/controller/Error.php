<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 空控制器
// +----------------------------------------------------------------------
namespace app\addons\controller;

use think\Request;

class Error
{
    public function _empty(Request $request)
    {
        $controller = \think\Loader::parseName($request->controller());
        $action = $request->action();
        $class = $request->param('isadmin/d') ? 'Admin' : 'Index';
        if (!plugin_action_exists($controller, $class, $action)) {
            throw new \think\Exception("插件{$controller}实例化错误！");
        }
        $object = \think\Container::get("\\addons\\" . $controller . "\\controller\\{$class}");
        return $object->$action();
    }

}
