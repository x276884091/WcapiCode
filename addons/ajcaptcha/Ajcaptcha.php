<?php
// +----------------------------------------------------------------------
// | 滑动拼图验证码插件
// +----------------------------------------------------------------------
namespace addons\ajcaptcha;

use addons\ajcaptcha\library\SliderCaptcha;
use sys\Addons;
use think\facade\Config;
use think\facade\Session;
use think\Validate;

class Ajcaptcha extends Addons
{
    // 安装
    public function install()
    {
        return true;
    }

    // 卸载
    public function uninstall()
    {
        return true;
    }

    /**
     * actionBegin Hook：覆盖 Validate captcha 规则 + 兼容 captcha_check()
     * 启用本插件后，所有验证码校验将由滑动验证 token 替代
     */
    public function actionBegin()
    {
        $request = request();
        $verifyToken = $request->param('verify/s', '');

        // 如果提交的 verify 是我们的 token（32位十六进制），预校验并注入 session
        // 这样直接调用 captcha_check() 的代码也能通过
        if ($verifyToken && strlen($verifyToken) == 32 && ctype_xdigit($verifyToken)) {
            $config = $this->getAddonConfig();
            $captcha = new SliderCaptcha($config);
            if ($captcha->checkToken($verifyToken)) {
                // 注入 ThinkPHP captcha session，使 captcha_check() 也能通过
                $this->injectCaptchaSession($verifyToken);
                // 标记本次请求已通过滑动验证
                $request->ajcaptcha_passed = true;
            }
        }

        // 覆盖 Validate captcha 规则
        Validate::extend('captcha', function ($value, $id = "") use ($request) {
            // 如果 actionBegin 已经预验证通过
            if (!empty($request->ajcaptcha_passed)) {
                return true;
            }
            // 否则尝试校验 token（兜底）
            if (!$value) {
                Validate::setTypeMsg('captcha', '请先完成滑动验证！');
                return false;
            }
            Validate::setTypeMsg('captcha', '验证已过期，请重新验证！');
            return false;
        });
    }

    /**
     * 注入 ThinkPHP captcha session，兼容直接调用 captcha_check() 的代码
     */
    protected function injectCaptchaSession($code)
    {
        $captchaConfig = (array) Config::pull('captcha');
        $seKey = isset($captchaConfig['seKey']) ? $captchaConfig['seKey'] : 'ThinkPHP.CN';

        // 模拟 ThinkPHP Captcha::authcode 逻辑
        $keyStr = substr(md5($seKey), 5, 8);
        $sessionKey = md5($keyStr . substr(md5($seKey), 8, 10));
        $verifyCode = md5($keyStr . substr(md5(strtoupper($code)), 8, 10));

        Session::set($sessionKey, [
            'verify_code' => $verifyCode,
            'verify_time' => time(),
        ], '');
    }

    /**
     * 管理员登录页注入滑动验证（可选 Hook）
     */
    public function adminLoginForm()
    {
        $this->fetch('ajcaptcha');
    }

    /**
     * 通用 Hook：在任意页面输出滑动验证组件
     * 在模板中使用 {:hook('captcha_render')} 调用
     * 自动检测页面 .verify-box 元素并替换
     */
    public function captchaRender()
    {
        $this->fetch('ajcaptcha');
    }
}
