<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 后台首页
// +----------------------------------------------------------------------
namespace app\admin\controller;

use app\admin\library\LoginEmailHelper;
use app\admin\library\LoginLockHelper;
use app\admin\model\AdminUser;
use app\common\controller\Adminbase;
use app\common\library\CacheConfig;
use app\getapi\service\CallCountService;
use libs\Cache_factory;
use think\Db;
use think\facade\Cache;
use think\facade\Log;

class Index extends Adminbase
{
    protected $noNeedLogin = [
        'admin/index/login',
        'admin/index/logout',
        'admin/index/sendEmailCode',
    ];
    protected $noNeedRight = [
        'admin/index/index',
        'admin/index/cache',
    ];

    //初始化
    protected function initialize()
    {
        parent::initialize();
        //移除HTML标签
        $this->request->filter('trim,strip_tags,htmlspecialchars');
    }

    //后台首页
    public function index()
    {
        $this->assign("SUBMENU_CONFIG", json_encode(model("admin/Menu")->getMenuList()));
        return $this->fetch();
    }

    //登录判断
    public function login()
    {
        $url = $this->request->get('url', 'index/index');
        if ($this->auth->isLogin()) {
            $this->redirect('admin/index/index');
        }

        // GET：提前查 IP 锁定情况，前端展示提示
        $ip       = $this->request->ip();
        $lockInfo = LoginLockHelper::isLocked($ip);

        if ($this->request->isPost()) {
            // 锁定优先拦截，避免任何后续逻辑
            if ($lockInfo['locked']) {
                $remainTxt = LoginLockHelper::formatRemain($lockInfo['remain']);
                $this->error('您的IP因连续登录失败已被锁定，请 ' . $remainTxt . ' 后再试', $url, [
                    'token'   => $this->request->token(),
                    'errcode' => -100,
                    'remain'  => $lockInfo['remain'],
                ]);
            }

            $data      = $this->request->post();
            $keeplogin = $this->request->post('keeplogin');
            $emailCode = trim((string) $this->request->post('email_code', ''));

            $rule = [
                'username|用户名' => 'require|alphaDash|length:3,20',
                'password|密码'   => 'require|length:3,20',
                '__token__'    => 'require|token',
            ];
            $result = $this->validate($data, $rule);
            if (true !== $result) {
                $this->error($result, $url, ['token' => $this->request->token(), 'errcode' => 0]);
            }

            $opts = [
                'email_code' => $emailCode,
            ];

            if ($this->auth->login($data['username'], $data['password'], 259200, $opts)) {
                $this->success('恭喜您，登陆成功', url('admin/Index/index'));
            } else {
                $msg     = $this->auth->getError();
                $errCode = $this->auth->getErrorCode();
                $msg     = $msg ?: '用户名或者密码错误!';
                $this->error($msg, $url, [
                    'token'   => $this->request->token(),
                    'errcode' => $errCode,
                ]);
            }
        } else {
            if ($this->auth->autologin()) {
                $this->redirect('admin/index/index');
            }
            // 把 IP 锁定状态注入到模板（前端可据此禁用登录按钮 + 倒计时显示）
            $this->assign('lockInfo', $lockInfo);
            return $this->fetch();
        }
    }

    //手动退出登录
    public function logout()
    {
        if ($this->auth->logout()) {
            //手动登出时，清空forward
            //cookie("forward", NULL);
            $this->success('注销成功！', url("admin/index/login"));
        }
    }

    /**
     * 主动获取邮箱验证码（前端[获取验证码]按钮触发）
     * 必须满足：
     *   ① IP 未被锁定
     *   ② 滑动验证通过（verify token 一次性消费）
     *   ③ 账号存在、状态正常且密码正确（密码错误计入 IP 失败锁定）
     *   ④ 账号处于 pending 状态（密码错或异地登录后）
     * 防滥用：发码前必须完成上述校验，任一不通过均不发送邮件；60 秒重发间隔。
     *
     * 实现策略：参考 api/Ems::send 的标准同步模式（注册/找回密码均使用此模式且工作正常），
     *   写 cache → 同步调用 hook('ems_notice') 发邮件 → $this->success 返回。
     */
    public function sendEmailCode()
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式错误');
        }

        // 1. IP 锁定检查
        $ip       = $this->request->ip();
        $lockInfo = LoginLockHelper::isLocked($ip);
        if ($lockInfo['locked']) {
            $remainTxt = LoginLockHelper::formatRemain($lockInfo['remain']);
            $this->error('您的IP因连续登录失败已被锁定，请 ' . $remainTxt . ' 后再试', '', [
                'errcode' => -100,
                'remain'  => $lockInfo['remain'],
            ]);
        }

        $username = trim((string) $this->request->post('username', ''));
        $password = (string) $this->request->post('password', '');
        $verify   = trim((string) $this->request->post('verify', ''));

        if ($username === '') {
            $this->error('请输入用户名', '', ['errcode' => -103]);
        }
        if ($password === '') {
            $this->error('请输入密码', '', ['errcode' => -103]);
        }

        // 2. 滑动验证检查（verify 为一次性 token，由 ajcaptcha 插件注入 session，captcha_check 统一校验）
        if ($verify === '') {
            $this->error('请先完成滑动验证', '', ['errcode' => -104]);
        }
        if (!captcha_check($verify)) {
            $this->error('滑动验证失败或已过期，请重新完成验证', '', ['errcode' => -104]);
        }

        // 3. 账号与密码校验（防止任意人触发登录风控后恶意刷邮件）
        $admin = AdminUser::get(['username' => $username]);
        if (!$admin) {
            $r = LoginLockHelper::addFailure($ip);
            if ($r['locked']) {
                $remainTxt = LoginLockHelper::formatRemain($r['remain']);
                $this->error('密码错误，IP 已被锁定 ' . $remainTxt . '，请稍后再试', '', [
                    'errcode' => -100,
                    'remain'  => $r['remain'],
                ]);
            }
            $this->error('账号或密码不正确', '', ['errcode' => -103]);
        }
        if ($admin['status'] !== 1) {
            $this->error('管理员已经被禁止登录', '', ['errcode' => 0]);
        }
        if ($admin->password != encrypt_password($password, $admin->encrypt)) {
            $r = LoginLockHelper::addFailure($ip);
            if ($r['locked']) {
                $remainTxt = LoginLockHelper::formatRemain($r['remain']);
                $this->error('密码错误，IP 已被锁定 ' . $remainTxt . '，请稍后再试', '', [
                    'errcode' => -100,
                    'remain'  => $r['remain'],
                ]);
            }
            $this->error('账号或密码不正确', '', ['errcode' => -103]);
        }

        // 4. 钩子可用性预检（与 api/Ems::send 一致的容错）
        if (!\think\facade\Hook::get('ems_notice')) {
            $this->error('请在后台插件管理安装并启用邮箱通知插件（phpmailer）');
        }

        // 5. 写 cache + 取出邮件参数（不发邮件），内部仍校验 pending 状态与 60 秒间隔
        $result = LoginEmailHelper::sendCode($username);
        if (!$result['ok']) {
            $this->error($result['msg'], '', [
                'gap' => isset($result['gap']) ? (int) $result['gap'] : 0,
            ]);
        }

        // 4. 同步发送邮件（与注册表单一致）。失败回滚 code，避免用户被 60s 节流卡住
        $sent = LoginEmailHelper::sendMailSync(
            $result['email'],
            $result['username'],
            $result['code'],
            $result['client_ip'],
            $result['send_time']
        );
        if (!$sent) {
            LoginEmailHelper::clearCode($username);
            $this->error('邮件发送失败，请稍后再试或联系管理员', '', ['gap' => 0]);
        }

        // 5. 返回 JSON 成功响应（ThinkPHP 标准通道）
        $this->success($result['msg'], '', [
            'gap' => isset($result['gap']) ? (int) $result['gap'] : 60,
        ]);
    }

    //缓存更新
    public function cache()
    {
        $type = $this->request->request("type");
        // 防呆（2026-12-30）：Redis 驱动下 Cache::clear() 等价 flushDB()、不看 prefix。
        // 统一由 CacheConfig 按框架实际生效节点校验（非空前缀 + select 命中 flush_allowed_select 白名单）。
        // 校验放在 try 之外：$this->error() 抛 HttpResponseException（\Exception 子类），
        // 若落在 try 内会被下方 catch 吞掉并改写错误信息。
        if (in_array($type, ['all', 'data'], true)) {
            $guardError = CacheConfig::flushSafetyError();
            if ($guardError !== '') {
                $this->error($guardError);
            }
        }
        $rebuildFailed = 0;
        try {
            switch ($type) {
                case 'all':
                case 'data':
                    \util\File::del_dir(ROOT_PATH . 'runtime' . DIRECTORY_SEPARATOR . 'cache');
                    // flushDB 会连同未回写的调用计数一起清掉，必须紧邻 clear 前落库；
                    // 任何失败都中止清缓存，避免丢计数（校验已在 try 外完成）
                    try {
                        $flushed = CallCountService::flush();
                    } catch (\Throwable $e) {
                        Log::error('admin cache 前置回写调用计数异常：' . $e->getMessage());
                        $this->error('接口调用计数回写异常，已中止清缓存：' . $e->getMessage());
                    }
                    if (!empty($flushed['failed'])) {
                        $this->error('接口调用计数回写失败 ' . $flushed['failed'] . ' 个，已中止清缓存以免丢失计数，请稍后重试');
                    }
                    Cache::clear();
                    // 按 yzn_cache 配方表重建全部系统缓存（与前台 Cache_factory 自愈同源，
                    // 新增模块缓存键只需注册配方，无需改此处；否则清缓存后缺键会引发全站异常）
                    $rebuildFailed = $this->rebuildAllCache();
                    if ($type == 'data') {
                        break;
                    }

                case 'template':
                    \util\File::del_dir(ROOT_PATH . 'runtime' . DIRECTORY_SEPARATOR . 'temp');
                    if ($type == 'template') {
                        break;
                    }
                case 'addons':
                    // 插件缓存
                    \sys\AddonService::refresh();
                    if ($type == 'addons') {
                        break;
                    }
            }
        } catch (\think\exception\HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }
        $this->success($rebuildFailed > 0 ? '清理缓存（' . $rebuildFailed . ' 个缓存键重建失败，详见日志）' : '清理缓存');
    }

    /**
     * 按 yzn_cache 配方表重建全部系统缓存
     * 与前台读取时的自愈链路（Cache_factory::runUpdate）完全同源；
     * 单个键重建失败不影响其余键，不阻断清缓存流程（失败数与明细记日志）
     * @return int 重建失败的键数量
     */
    protected function rebuildAllCache()
    {
        $failed = 0;
        $keys = array_unique(Db::name('cache')->column('key'));
        foreach ($keys as $key) {
            try {
                // 配方级重建失败已被 runUpdate 内部 catch 并 continue，不会上抛；
                // 只能按返回值判断是否产出有效缓存（与 Cache_factory::get 的 !empty 口径一致）
                if (empty(Cache_factory::instance()->runUpdate($key))) {
                    $failed++;
                    Log::error('rebuildAllCache 重建失败：key=' . $key . '，未产出有效缓存');
                }
            } catch (\Throwable $e) {
                $failed++;
                Log::error('rebuildAllCache 重建失败：key=' . $key . '，' . $e->getMessage());
            }
        }
        return $failed;
    }
}
