<?php
// +----------------------------------------------------------------------
// | 菜单分组自动判断
// +----------------------------------------------------------------------
// | 用于模板中自动判断 layui-nav-itemed，无需写 if
// | 新增菜单分组时，只需修改本文件即可
// +----------------------------------------------------------------------

/**
 * 获取当前菜单分组的展开 class
 * @param string $group 菜单分组标识
 * @return string 返回 'layui-nav-itemed' 或空字符串
 */
function get_nav_itemed($group)
{
    static $current = null;
    if ($current === null) {
        $module     = strtolower(request()->module());
        $controller = strtolower(request()->controller());

        // 各模块一级菜单分组
        $moduleGroups = [
            'member'       => 'member',
            'pay'          => 'pay',
            'message'      => 'message',
            'transfer'     => 'transfer',
            'getapi'       => 'getapi',
        ];

        if ($current === null && isset($moduleGroups[$module])) {
            $current = $moduleGroups[$module];
        }

        if ($current === null) {
            $current = '';
        }
    }

    return $current === $group ? 'layui-nav-itemed' : '';
}
