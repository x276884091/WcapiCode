<?php
// +----------------------------------------------------------------------
// | 网程CMS [ 网程科技（http://www.phpwc.cn） ]
// +----------------------------------------------------------------------
// | Copyright (c) 2018 http://phpwc.cn All rights reserved.
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 前台控制模块
// +----------------------------------------------------------------------
namespace app\common\controller;

use app\common\controller\Base;
use app\member\service\User;
use think\facade\Config;

class Homebase extends Base
{
    /**
     * @var User|null 会员鉴权实例（子类可用）
     */
    protected $auth = null;

    //初始化
    protected function initialize()
    {
        //移除HTML标签
        $this->request->filter('trim,strip_tags,htmlspecialchars');
        parent::initialize();
        $config = \think\facade\Config::get('app.');
        $site   = [
            'upload_thumb_water'     => $config['upload_thumb_water'],
            'upload_thumb_water_pic' => $config['upload_thumb_water_pic'],
            'upload_image_size'      => $config['upload_image_size'],
            'upload_file_size'       => $config['upload_file_size'],
            'upload_image_ext'       => $config['upload_image_ext'],
            'upload_file_ext'        => $config['upload_file_ext'],
            'chunking'               => $config['chunking'],
            'chunksize'              => $config['chunksize'],
        ];
        $this->assign('site', $site);

        // 登录状态检测（非强制：无 token 时 $auth->isLogin() 返回 false）
        // 使所有 Homebase 页面的主导航能正确显示「用户中心」或「登录账号」
        $this->auth = User::instance();
        $token = $this->request->server('HTTP_TOKEN', $this->request->request('token', \think\facade\Cookie::get('token')));
        if ($token) {
            $this->auth->init($token);
        }
        $this->initW();
    }

    protected function fetch($template = '', $vars = [], $config = [], $renderContent = false) {
        $this->assign('_W', $this->_W);
        // 从 auth 服务获取当前用户（MemberBase::initialize() 也会赋值，值相同不冲突）
        // 原代码 $this->_user 是 Homebase 自身属性且从未赋值，会导致 userinfo 被置为 null
        if ($this->auth) {
            $this->assign('userinfo', $this->auth->getUser());
        }
        $Theme = empty(Config::get('theme')) ? 'default' : Config::get('theme');
        $module = $this->request->module();
		// PC/手机分离
		if ($this->request->isMobile()) {
			if ($module == 'cms') {
				$this->view->config('view_path', TEMPLATE_PATH . $Theme . DIRECTORY_SEPARATOR . 'wap/' .$module. DIRECTORY_SEPARATOR);
			} else {
				$this->view->config('view_path', TEMPLATE_PATH . $Theme . DIRECTORY_SEPARATOR . 'pc/' .$module. DIRECTORY_SEPARATOR);
			}
		}else{
			$this->view->config('view_path', TEMPLATE_PATH . $Theme . DIRECTORY_SEPARATOR . 'pc/' .$module. DIRECTORY_SEPARATOR);
		}
		//$this->view->config('view_path', TEMPLATE_PATH . $Theme . DIRECTORY_SEPARATOR . 'pc/' .$module. DIRECTORY_SEPARATOR);
        return $this->view->fetch($template, $vars, $config, $renderContent);
    }
}