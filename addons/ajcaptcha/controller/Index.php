<?php
// +----------------------------------------------------------------------
// | 滑动拼图验证码 API 控制器
// +----------------------------------------------------------------------
namespace addons\ajcaptcha\controller;

use addons\ajcaptcha\library\SliderCaptcha;
use app\addons\util\AddonsBase;
use think\facade\Cache;

class Index extends AddonsBase
{
    protected $config = [];

    /**
     * 单 IP 取图次数上限 / 窗口（秒）
     * @var int
     */
    protected $getLimit = 60;
    protected $getWindow = 600;

    /**
     * 单 IP 校验失败次数上限 / 窗口（秒）
     * @var int
     */
    protected $checkFailLimit = 10;
    protected $checkFailWindow = 600;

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
        $getKey = 'ajcaptcha_get_' . md5((string) $this->request->ip());
        if ($this->isWindowLocked($getKey, $this->getLimit)) {
            return json(['code' => 0, 'msg' => '操作过于频繁，请稍后再试']);
        }
        $this->hitWindow($getKey, $this->getWindow);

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

        $failKey = 'ajcaptcha_check_fail_' . md5((string) $this->request->ip());
        if ($this->isWindowLocked($failKey, $this->checkFailLimit)) {
            return json(['code' => 0, 'msg' => '验证失败次数过多，请稍后再试']);
        }

        $captcha = new SliderCaptcha($this->config);
        $verifyToken = $captcha->verify($token, $x);

        if ($verifyToken === false) {
            $this->hitWindow($failKey, $this->checkFailWindow);
            return json(['code' => 0, 'msg' => '验证失败，请重试']);
        }

        // 校验通过重置失败计数
        Cache::rm($failKey);

        return json([
            'code' => 1,
            'msg'  => '验证通过',
            'data' => ['verify_token' => $verifyToken],
        ]);
    }

    /**
     * 读取窗口计数（过期视为空窗口）
     * @param  string $key
     * @return array
     */
    protected function readWindow($key)
    {
        $data = Cache::get($key);
        if (!is_array($data) || !isset($data['count'], $data['expire']) || $data['expire'] <= time()) {
            return ['count' => 0, 'expire' => 0];
        }
        return $data;
    }

    /**
     * 窗口是否已达上限
     * @param  string $key
     * @param  int    $limit
     * @return bool
     */
    protected function isWindowLocked($key, $limit)
    {
        $data = $this->readWindow($key);
        return $data['count'] >= $limit;
    }

    /**
     * 窗口计数自增（每次重设 TTL，避免 Redis 新键无过期时间）
     * @param  string $key
     * @param  int    $ttl
     * @return void
     */
    protected function hitWindow($key, $ttl)
    {
        $now  = time();
        $data = $this->readWindow($key);
        if ($data['expire'] <= $now) {
            $data = ['count' => 0, 'expire' => $now + $ttl];
        }
        $data['count'] = (int) $data['count'] + 1;
        Cache::set($key, $data, max(1, $data['expire'] - $now));
    }
}
