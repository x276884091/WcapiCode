<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 邮件插件
// +----------------------------------------------------------------------
namespace addons\phpmailer;

use addons\phpmailer\library\Mailer;
use sys\Addons;
use think\Loader;

class Phpmailer extends Addons{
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
     * 邮箱发送行为
     * @param   Sms     $params
     * @return  boolean
     */
    public function emsSend($params){
		$q_set = \think\facade\config::get('app.'); //获取全局站点设置
        $obj    = new Mailer($this->getAddonConfig());
        $result = $obj->to($params['email'])->subject('邮箱验证码')->message("您本次验证码是：{$params['code']}，有效期10分钟。")->send();
        return $result;
    }

    /**
     * 邮箱发送通知
     * @param   array   $params
     * @return  boolean
     */
    public function emsNotice($params)
    {
        $obj    = new Mailer($this->getAddonConfig());
        $result = $obj->to($params['email'])->subject($params['title'])->message($params['msg'])->send();
        return $result;
    }

    /**
     * 检测验证是否正确
     * @param   Sms     $params
     * @return  boolean
     */
    public function emsCheck($params)
    {
        return true;
    }

    /**
     * 添加命名空间
     */
    public function appInit()
    {
        Loader::addNamespace('PHPMailer\\PHPMailer', ADDON_PATH . 'phpmailer' . DS . 'SDK' . DS . 'src' . DS);
    }

}
