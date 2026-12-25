<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | fastadmin: https://www.fastadmin.net/
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 邮箱验证码接口
// +----------------------------------------------------------------------
namespace app\api\controller;

use app\common\controller\Api;
use app\common\library\Ems as Emslib;
use app\member\model\Member;
use app\member\service\Blacklist;
use think\facade\Hook;
use think\facade\Validate;

/**
 * @title 邮箱验证码接口
 * @controller api\controller\Ems
 * @group base
 */
class Ems extends Api
{
    /**
     * @title 发送验证码
     * @desc 最基础的接口注释写法
     * @author 网程科技
     * @url /api/Ems/send
     * @method POST
     * @tag 邮箱 验证码
     * @param name:email type:string require:1 desc:邮箱
     * @param name:event type:string require:1 desc:事件名称
     * @param name:ems_verify type:string require:1 desc:滑块验证通过凭证
     * @return name:data type:array ref:definitions\dictionary
     */
    public function send()
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式错误');
        }
        $email      = trim((string) $this->request->post("email"));
        $event      = $this->request->post("event");
        $event      = $event ? $event : 'register';
        $emsVerify  = trim((string) $this->request->post('ems_verify', ''));

        if (!$email || !Validate::isEmail($email)) {
            $this->error('邮箱格式不正确！');
        }
        if (Blacklist::isEmailBlocked($email)) {
            $this->error('该邮箱已被列入黑名单，禁止操作！');
        }
        // 必须先通过滑动验证（一次性凭证），防止公开接口被脚本刷取
        if (!$this->checkSliderToken($emsVerify)) {
            $this->error('请先完成安全验证！');
        }
        $allowEvents = ['register', 'resetpwd', 'resetoppwd', 'changeemail', 'actemail', 'changepwd'];
        if (!in_array($event, $allowEvents, true)) {
            $this->error('不支持的事件');
        }
        $last = Emslib::get($email, $event);
        if ($last && time() - $last['create_time'] < 60) {
            $this->error('发送频繁');
        }
        $userinfo = Member::getByEmail($email);
        if ($event == 'register' && $userinfo) {
            $this->error('已被注册');
        } elseif ($event == 'changeemail' && $userinfo) {
            $this->error('已被占用');
        } elseif (in_array($event, ['changepwd', 'resetpwd', 'actemail', 'resetoppwd'], true) && !$userinfo) {
            $this->error('未注册');
        }
        if (!Hook::get('ems_send')) {
            $this->error('请在后台插件管理安装邮箱验证插件');
        }
        $ret = Emslib::send($email, null, $event);
        if ($ret) {
            $this->success('发送成功');
        } else {
            $this->error(Emslib::getError() ?: '发送失败');
        }
    }

    /**
     * 校验滑块验证通过凭证（一次性消费）
     * @param string $token 滑块验证返回的 verify_token
     * @return boolean
     */
    protected function checkSliderToken($token)
    {
        $token = trim((string) $token);
        if ($token === '' || strlen($token) !== 32 || !ctype_xdigit($token)) {
            return false;
        }
        $class = 'addons\\ajcaptcha\\library\\SliderCaptcha';
        if (!class_exists($class)) {
            return false;
        }
        $config  = function_exists('get_addon_config') ? get_addon_config('ajcaptcha') : [];
        $captcha = new $class(is_array($config) ? $config : []);
        return $captcha->checkToken($token);
    }

    /**
     * @title 检测验证码
     * @desc 最基础的接口注释写法
     * @author 网程科技
     * @url /api/Ems/check
     * @method GET
     * @tag 邮箱 验证码
     * @param name:email type:string require:1 desc:邮箱
     * @param name:event type:string require:1 desc:事件名称
     * @param name:captcha type:string require:1 desc:验证码
     * @return name:data type:array ref:definitions\dictionary
     */
    public function check()
    {

    }

}
