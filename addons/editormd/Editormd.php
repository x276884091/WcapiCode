<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | editormd插件
// +----------------------------------------------------------------------
namespace addons\editormd;

use sys\Addons;

class Editormd extends Addons
{
    //安装
    public function install()
    {
        return true;
    }

    //卸载
    public function uninstall()
    {
        return true;
    }

    /**
     * 编辑器挂载的文章内容钩子
     * @param array('name'=>'表单name','value'=>'表单对应的值')
     */
    public function markdown($data)
    {
        $this->assign('vo', $data);
        // 后台走 layui 版：模板自带 editormd 资源与初始化，后台布局不加载 cms-markdown.js；
        // 前台 Tabler 走精简版：只输出结构，由 cms-markdown.js 统一挂载。
        $template = defined('IN_ADMIN') ? 'editormd' : 'editormd_tabler';
        return $this->fetch($template);
    }
}
