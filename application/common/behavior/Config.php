<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 初始化配置
// +----------------------------------------------------------------------
namespace app\common\behavior;

use think\facade\Config as systemConfig;

/**
 * 初始化配置信息行为
 * 将系统配置信息合并到本地配置
 * @package app\common\behavior
 */
class Config
{

    /**
     * 执行行为 run方法是Behavior唯一的接口
     * @access public
     * @param mixed $params  行为参数
     * @return void
     */
    public function run($params)
    {
        if (systemConfig::get('app_debug')) {
            // 如果是开发模式那么将异常模板修改成官方的
            systemConfig::set('exception_tmpl', \think\facade\Env::get('think_path') . 'tpl/think_exception.tpl');
        }
        // 读取系统配置
        $system_config = cache("Config");

        if (empty($system_config)) {
            // Config 缓存被清除后不会自动重建（仅后台保存设置时才重建），此处主动重建兜底
            try {
                $system_config = (new \app\admin\model\Config())->config_cache();
                model('member/Member')->member_cache();
                model('cms/Cms')->cms_cache();
                // Module 缓存控制会员中心模块菜单显隐(isModuleInstall)，一并重建
                (new \app\admin\model\Module())->module_cache();
            } catch (\Exception $e) {
                $system_config = null;
            }
        }

        if (empty($system_config)) {
            exit("配置读取错误！！！！");
        }

        // Module 缓存可能独立于 Config 丢失（单独删键/Redis 重启），
        // 后台模块列表与会员中心菜单的安装状态均依赖此键，丢失即从 yzn_module 表重建兜底
        if (empty(cache('Module'))) {
            try {
                (new \app\admin\model\Module())->module_cache();
            } catch (\Exception $e) {
                // 重建失败不阻断请求
            }
        }

        // 设置配置信息
        if (!empty($system_config)) {
            foreach ($system_config as $key => $value) {
                systemConfig::set($key, $value);
            }
        }
    }

}
