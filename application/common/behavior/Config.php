<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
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

        // 不再在每次请求里预检 Module 键：唯一使用方 module_install_cache() 已自带
        // 「读不到就从 yzn_module 重建」的兜底，上传入口 isUpload() 也走同一函数，
        // 删掉这次 Redis GET 不会丢掉重建能力，只让 API 调用链少一次 Redis 访问。

        // 设置配置信息
        if (!empty($system_config)) {
            foreach ($system_config as $key => $value) {
                systemConfig::set($key, $value);
            }
        }
    }

}
