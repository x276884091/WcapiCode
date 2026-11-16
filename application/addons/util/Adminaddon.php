<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 后台插件类
// +----------------------------------------------------------------------
namespace app\addons\util;

use app\common\controller\Adminbase;

class Adminaddon extends Adminbase
{
    //插件标识
    public $addonName = null;
    //插件基本信息
    protected $addonInfo = null;
    //插件路径
    protected $addonPath = null;

    protected function initialize()
    {

        parent::initialize();
        $this->addonName = \think\Loader::parseName($this->request->controller());
        $this->addonPath = ADDON_PATH . $this->addonName . DIRECTORY_SEPARATOR;
    }

    /**
     * 加载模板输出
     * @access protected
     * @param  string $template 模板文件名
     * @param  array  $vars     模板输出变量
     * @param  array  $config   模板参数
     * @return mixed
     */
    protected function fetch($template = '', $vars = [], $config = [], $renderContent = false)
    {
        return $this->view->fetch($this->parseAddonTemplateFile($template, $this->addonPath), $vars, $config, $renderContent);
    }

    /**
     * 自动定位模板文件
     * @access private
     * @param  string $template 模板文件规则
     * @param type $addonPath 插件目录
     * @return string
     */
    private function parseAddonTemplateFile($template, $addonPath)
    {
        if (0 !== strpos($template, '/')) {
            $template = str_replace(['/', ':'], DIRECTORY_SEPARATOR, $template);
            if ($this->addonName) {
                if ('' == $template) {
                    // 如果模板文件名为空 按照默认规则定位
                    $template = str_replace('.', DIRECTORY_SEPARATOR, $this->addonName) . DIRECTORY_SEPARATOR . $this->request->action();
                } elseif (false === strpos($template, DIRECTORY_SEPARATOR)) {
                    $template = str_replace('.', DIRECTORY_SEPARATOR, $this->addonName) . DIRECTORY_SEPARATOR . $template;
                }
            }
        } else {
            $template = str_replace(['/', ':'], DIRECTORY_SEPARATOR, substr($template, 1));
        }
        return $addonPath . 'view' . DIRECTORY_SEPARATOR . ltrim($template, '/') . '.html';

    }

}
