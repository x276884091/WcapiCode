<?php
// +----------------------------------------------------------------------
// | 网程CMS [ 网程科技（http://www.phpwc.cn） ]
// +----------------------------------------------------------------------
// | Copyright (c) 2018 http://phpwc.cn All rights reserved.
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 前台控制模块
// +----------------------------------------------------------------------
namespace app\common\controller;

use app\common\controller\Base;
use app\common\library\AccountGuard;
use app\common\library\ThemeResolver;
use app\member\service\User;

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
            // 禁用账号拦截：任意页面 / GET / POST 一律终止，展示禁用页
            // 若账号仍处于登录态则先强制登出（清除 Token 与登录 Cookie）
            if ($this->auth->isDisabled()) {
                $this->auth->forceLogoutDisabled();
                AccountGuard::abort($this->auth->getDisabledUser());
            }
        }
        $this->initW();
        $this->assign([
            '_theme' => ThemeResolver::current(),
            '_theme_version' => ThemeResolver::VERSION,
        ]);
    }

    protected function fetch($template = '', $vars = [], $config = [], $renderContent = false) {
        $this->assign('_W', $this->_W);
        // 从 auth 服务获取当前用户（MemberBase::initialize() 也会赋值，值相同不冲突）
        // 原代码 $this->_user 是 Homebase 自身属性且从未赋值，会导致 userinfo 被置为 null
        if ($this->auth) {
            $this->assign('userinfo', $this->auth->getUser());
        }
        $module = $this->request->module();
        $device = $this->request->isMobile() && $module === 'cms' ? 'wap' : 'pc';
        $this->view->config('view_path', ThemeResolver::viewPath($module, $device));
        return $this->view->fetch($template, $vars, $config, $renderContent);
    }
}