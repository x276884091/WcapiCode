<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 后台首页
// +----------------------------------------------------------------------
namespace app\admin\controller;

use app\admin\library\LoginEmailHelper;
use app\admin\library\LoginLockHelper;
use app\common\controller\Adminbase;
use think\Db;
use think\facade\Cache;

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
     *   ② 账号处于 pending 状态（密码错或异地登录后）
     * 防滥用：60 秒重发间隔 + 仅在 pending 状态下允许发码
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

        if ($username === '') {
            $this->error('请输入用户名');
        }

        // 2. 钩子可用性预检（与 api/Ems::send 一致的容错）
        if (!\think\facade\Hook::get('ems_notice')) {
            $this->error('请在后台插件管理安装并启用邮箱通知插件（phpmailer）');
        }

        // 3. 写 cache + 取出邮件参数（不发邮件）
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
        try {
            $type = $this->request->request("type");
            switch ($type) {
                case 'all':
                case 'data':
                    \util\File::del_dir(ROOT_PATH . 'runtime' . DIRECTORY_SEPARATOR . 'cache');
                    Cache::clear();
                    // 按 yzn_cache 配方表重建全部系统缓存（与前台 Cache_factory 自愈同源，
                    // 新增模块缓存键只需注册配方，无需改此处；否则清缓存后缺键会引发全站异常）
                    $this->rebuildAllCache();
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
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }
        $this->success('清理缓存');
    }

    /**
     * 按 yzn_cache 配方表重建全部系统缓存
     * 与前台读取时的自愈链路（Cache_factory::runUpdate）完全同源；
     * 单个键重建失败不影响其余键，不阻断清缓存流程
     */
    protected function rebuildAllCache()
    {
        $keys = array_unique(Db::name('cache')->column('key'));
        foreach ($keys as $key) {
            try {
                \libs\Cache_factory::instance()->runUpdate($key);
            } catch (\Exception $e) {
                // 重建失败跳过（如模块未安装），其余键继续
            }
        }
    }
}
