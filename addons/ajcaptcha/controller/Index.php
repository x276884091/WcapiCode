<?php
// +----------------------------------------------------------------------
// | 滑动拼图验证码 API 控制器
// +----------------------------------------------------------------------
namespace addons\ajcaptcha\controller;

use addons\ajcaptcha\library\SliderCaptcha;
use app\addons\util\AddonsBase;

class Index extends AddonsBase
{
    protected $config = [];

    protected function initialize()
    {
        parent::initialize();
        $this->config = get_addon_config('ajcaptcha');
    }

    /**
     * 获取验证码图片
     * GET /addons/ajcaptcha/get
     */
    public function get()
    {
        $captcha = new SliderCaptcha($this->config);
        $data = $captcha->generate();
        return json([
            'code' => 1,
            'msg'  => 'success',
            'data' => $data,
        ]);
    }

    /**
     * 校验滑动位置
     * POST /addons/ajcaptcha/check
     */
    public function check()
    {
        $token = $this->request->post('token/s', '');
        $x     = $this->request->post('x/f', 0);

        if (!$token) {
            return json(['code' => 0, 'msg' => '参数错误']);
        }

        $captcha = new SliderCaptcha($this->config);
        $verifyToken = $captcha->verify($token, $x);

        if ($verifyToken === false) {
            return json(['code' => 0, 'msg' => '验证失败，请重试']);
        }

        return json([
            'code' => 1,
            'msg'  => '验证通过',
            'data' => ['verify_token' => $verifyToken],
        ]);
    }
}
