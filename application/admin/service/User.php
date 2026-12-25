<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// |  后台用户服务
// +----------------------------------------------------------------------
namespace app\admin\service;

use app\admin\library\LoginEmailHelper;
use app\admin\library\LoginLockHelper;
use app\admin\library\LoginRegionHelper;
use app\admin\model\AdminUser;
use app\admin\model\Adminloginlog;
use app\member\model\MemberLoginlog;
use think\Db;
use think\facade\Config;
use think\facade\Cookie;
use think\facade\Log;
use think\facade\Session;
use util\Random;
use util\Tree;

class User extends \libs\Auth
{
    //当前登录会员详细信息
    private static $userInfo   = array();
    protected $error           = '';
    // 错误码：用于前端区分各种登录失败状态
    //   0   普通失败（用户名不存在、状态禁用等）
    //  -100 IP 已锁定
    //  -101 需要邮箱验证码（密码错误 或 异地登录后触发）
    //  -102 邮箱验证码错误或过期
    //  -103 发送邮箱验证码时账号或密码校验失败
    //  -104 发送邮箱验证码时滑动验证失败或过期
    protected $errorCode       = 0;
    protected static $instance = null;
    const administratorRoleId  = 1;

    /**
     * 获取示例
     * @param array $options 实例配置
     * @return static
     */
    public static function instance($options = [])
    {
        if (is_null(self::$instance)) {
            self::$instance = new self($options);
        }

        return self::$instance;
    }

    public function __get($name)
    {
        return Session::get('admin.' . $name);
    }

    /**
     * 取出当前管理员所拥有权限的分组.
     *
     * @param bool $withself 是否包含当前所在的分组
     *
     * @return array
     */
    public function getChildrenGroupIds($withself = false)
    {
        //取出当前管理员所有的分组
        $groups   = $this->getGroups();
        $groupIds = [];
        foreach ($groups as $k => $v) {
            $groupIds[] = $v['id'];
        }
        $originGroupIds = $groupIds;
        foreach ($groups as $k => $v) {
            if (in_array($v['parentid'], $originGroupIds)) {
                $groupIds = array_diff($groupIds, [$v['id']]);
                unset($groups[$k]);
            }
        }
        // 取出所有分组
        $groupList = \app\admin\model\AuthGroup::where('status', 1)->cache(1800)->select()->toArray();
        $objList   = [];
        foreach ($groups as $k => $v) {
            if ($v['rules'] === '*') {
                $objList = $groupList;
                break;
            }
            // 取出包含自己的所有子节点
            $childrenList = Tree::instance()->init($groupList)->getChildren($v['id'], true);
            $obj          = Tree::instance()->init($childrenList)->getTreeArray($v['parentid']);
            $objList      = array_merge($objList, Tree::instance()->getTreeList($obj, 'title'));
        }
        $childrenGroupIds = [];
        foreach ($objList as $k => $v) {
            $childrenGroupIds[] = $v['id'];
        }
        if (!$withself) {
            $childrenGroupIds = array_diff($childrenGroupIds, $groupIds);
        }
        return $childrenGroupIds;
    }

    /**
     * 取出当前管理员所拥有权限的管理员.
     *
     * @param bool $withself 是否包含自身
     *
     * @return array
     */
    public function getChildrenAdminIds($withself = false)
    {
        $childrenAdminIds = [];
        if (!$this->isAdministrator()) {
            $groupIds         = $this->getChildrenGroupIds(false);
            $childrenAdminIds = Db::name('Admin')->where('roleid', 'in', $groupIds)->column('id');
        } else {
            //超级管理员拥有所有人的权限
            $childrenAdminIds = Db::name('Admin')->column('id');
        }
        if ($withself) {
            if (!in_array($this->id, $childrenAdminIds)) {
                $childrenAdminIds[] = $this->id;
            }
        } else {
            $childrenAdminIds = array_diff($childrenAdminIds, [$this->id]);
        }
        return $childrenAdminIds;
    }

    public function getGroups($uid = null)
    {
        $uid = is_null($uid) ? $this->id : $uid;
        return parent::getGroups($uid);
    }

    public function getRuleIds($uid = null)
    {
        $uid = is_null($uid) ? $this->id : $uid;
        return parent::getRuleIds($uid);
    }

    /**
     * 用户登录（含 IP 锁定、邮箱验证码、异地校验、失败计数升级）
     *
     * 触发邮箱验证码 + 滑块 二次验证的场景：
     *   ① 密码错误 ② 检测到异地登录（按"省+地级市"粒度）
     * 两种场景统一走"邮箱码 + 滑块 + 原密码"闭环；不再使用操作密码。
     * 服务端不再自动发码，仅写入 pending 标记，引导前端调用 sendEmailCode 主动获取。
     *
     * @param string $username 用户名
     * @param string $password 密码
     * @param int    $keeptime 保持登录秒数
     * @param array  $opts     扩展选项：email_code
     * @return bool
     */
    public function login($username = '', $password = '', $keeptime = 0, $opts = [])
    {
        $username  = trim($username);
        $password  = trim($password);
        $emailCode = isset($opts['email_code']) ? trim((string) $opts['email_code']) : '';

        $request = request();
        $ip      = $request->ip();

        // 1. IP 锁定检查
        $lockInfo = LoginLockHelper::isLocked($ip);
        if ($lockInfo['locked']) {
            $remainTxt = LoginLockHelper::formatRemain($lockInfo['remain']);
            $this->setError('您的IP因连续登录失败已被锁定，请 ' . $remainTxt . ' 后再试', -100);
            return false;
        }

        // 2. 用户名查找
        $admin = AdminUser::get(['username' => $username]);
        if (!$admin) {
            $this->countFailureWithLock($ip, '用户名不正确');
            return false;
        }
        if ($admin['status'] !== 1) {
            $this->setError('管理员已经被禁止登录', 0);
            return false;
        }

        // 3. 密码校验（先校验密码，密码错不消耗已发送的邮箱验证码）
        if ($admin->password != encrypt_password($password, $admin->encrypt)) {
            // 密码错误：累加失败计数
            $r = LoginLockHelper::addFailure($ip);
            if ($r['locked']) {
                $remainTxt = LoginLockHelper::formatRemain($r['remain']);
                $this->setError('密码错误，IP 已被锁定 ' . $remainTxt . '，请稍后再试', -100);
                if ($r['level'] >= 2) {
                    $this->sendLockAlert($admin, $ip, $r['remain']);
                }
                return false;
            }
            // 仅标记 pending，不自动发邮件；引导前端点[获取验证码]
            LoginEmailHelper::markPending($username);
            $this->setError('密码错误，请输入正确密码并完成滑块验证后点击[获取验证码]', -101);
            return false;
        }

        // 4. 若该账号处于 pending（密码错或异地后置位），必须先校验邮箱码
        $hadPendingCode = LoginEmailHelper::hasPendingCode($username);
        if ($hadPendingCode) {
            if ($emailCode === '') {
                $this->setError('请点击[获取验证码]并输入收到的邮箱验证码', -101);
                return false;
            }
            if (!LoginEmailHelper::verify($username, $emailCode)) {
                // 邮箱码错误也累加失败
                $this->countFailureWithLock($ip, '邮箱验证码错误或已过期', -102);
                return false;
            }
        }

        // 5. 异地登录判定
        //    优先使用管理员设置的"安全地区"白名单（模糊命中即安全）；未设置时回退到"省+地级市"粒度对比
        //    若已通过本次 pendingCode 校验，则视为异地复核完成，跳过再次发码
        $regionInfo = MemberLoginlog::parseIpLocation($ip);
        $newRegion  = (string) ($regionInfo['region'] ?? '');
        $oldRegion  = trim((string) $admin->last_login_region);
        $isOffsite  = LoginRegionHelper::isOffsite($oldRegion, $newRegion, $admin->safe_region);

        if ($isOffsite && !$hadPendingCode) {
            // 首次检测到异地：仅写入 pending，引导前端获取邮箱码后再次提交
            LoginEmailHelper::markPending($username);
            $this->setError('检测到异地登录（' . $oldRegion . ' → ' . $newRegion . '），请点击[获取验证码]并完成滑块和邮箱验证后重试', -101);
            return false;
        }

        // 6. 登录成功
        LoginLockHelper::resetFailure($ip);
        LoginEmailHelper::clear($username);

        $admin->last_login_time   = time();
        $admin->last_login_ip     = $ip;
        $admin->last_login_region = $newRegion;
        $admin->loginfailure      = 0;
        $admin->token             = Random::uuid();
        $admin->save();

        Session::set("admin", $admin->toArray());
        $auth = [
            'uid'             => $admin->id,
            'username'        => $admin->username,
            'last_login_time' => $admin->last_login_time,
        ];
        Session::set('admin_user_auth', $auth);
        Session::set('admin_user_auth_sign', data_auth_sign($auth));
        $this->keeplogin($keeptime);

        // 写入登录日志
        Adminloginlog::record($admin->id, $admin->username, $isOffsite);

        return true;
    }

    /**
     * 累加失败计数并设置错误（密码错以外的小失败也走计数，避免被绕过）
     * @param string $ip
     * @param string $msg
     * @param int $defaultCode
     * @return void
     */
    protected function countFailureWithLock($ip, $msg, $defaultCode = 0)
    {
        $r = LoginLockHelper::addFailure($ip);
        if ($r['locked']) {
            $remainTxt = LoginLockHelper::formatRemain($r['remain']);
            $this->setError($msg . '，IP 已被锁定 ' . $remainTxt, -100);
            return;
        }
        $this->setError($msg, $defaultCode);
    }

    /**
     * 发送 IP 二级封禁告警邮件（48 小时锁）
     * @param object $admin
     * @param string $ip
     * @param int $remain
     * @return void
     */
    protected function sendLockAlert($admin, $ip, $remain)
    {
        try {
            $email = trim((string) $admin->email);
            if (!$email) {
                return;
            }
            $params = [
                'email' => $email,
                'title' => '【后台安全告警】疑似暴力破解，IP 已封禁',
                'msg'   => '检测到您的后台账号在短时间内多次登录失败，对应 IP 已被封禁 ' . LoginLockHelper::formatRemain($remain) . '。<br>'
                    . '账号：' . $admin->username . '<br>'
                    . '攻击IP：' . $ip . '<br>'
                    . '时间：' . date('Y-m-d H:i:s') . '<br>'
                    . '若非本人操作，请立即排查账号安全。',
            ];
            hook('ems_notice', $params, true, true);
        } catch (\Throwable $e) {
            Log::error('User::sendLockAlert failed: ' . $e->getMessage());
        }
    }

    /**
     * 获取错误码（区分各种失败状态）
     * @return int
     */
    public function getErrorCode()
    {
        return (int) $this->errorCode;
    }

    /**
     * 刷新保持登录的Cookie
     *
     * @param int $keeptime
     * @return  boolean
     */
    protected function keeplogin($keeptime = 0)
    {
        if ($keeptime) {
            $expiretime = time() + $keeptime;
            $key        = md5(md5($this->id) . md5($keeptime) . md5($expiretime) . $this->token);
            $data       = [$this->id, $keeptime, $expiretime, $key];
            Cookie::set('keeplogin', implode('|', $data), 86400 * 30);
            return true;
        }
        return false;
    }

    /**
     * 自动登录（keeplogin cookie）
     * - 已对 token / IP / 过期时间做严格校验
     * - 通过后写一条登录日志便于审计
     * @return boolean
     */
    public function autologin()
    {
        $keeplogin = Cookie::get('keeplogin');
        if (!$keeplogin) {
            return false;
        }
        list($id, $keeptime, $expiretime, $key) = explode('|', $keeplogin);
        if ($id && $keeptime && $expiretime && $key && $expiretime > time()) {
            $admin = AdminUser::get($id);
            if (!$admin || !$admin->token) {
                return false;
            }
            //token有变更
            if ($key != md5(md5($id) . md5($keeptime) . md5($expiretime) . $admin->token)) {
                return false;
            }
            $ip = request()->ip();
            //IP有变动 → 仅在开启 loginip_check 时强制走表单登录
            if (Config::get('loginip_check') && $admin->last_login_ip != $ip) {
                Cookie::delete('keeplogin');
                return false;
            }
            // region 复核：优先走管理员设置的"安全地区"模糊匹配；未设置时回退到"省+地级市"对比
            $regionInfo = MemberLoginlog::parseIpLocation($ip);
            $newRegion  = (string) ($regionInfo['region'] ?? '');
            $oldRegion  = trim((string) $admin->last_login_region);
            if (LoginRegionHelper::isOffsite($oldRegion, $newRegion, $admin->safe_region)) {
                Cookie::delete('keeplogin');
                return false;
            }
            Session::set("admin", $admin->toArray());
            $auth = [
                'uid'             => $admin->id,
                'username'        => $admin->username,
                'last_login_time' => $admin->last_login_time,
            ];
            Session::set('admin_user_auth', $auth);
            Session::set('admin_user_auth_sign', data_auth_sign($auth));
            //刷新自动登录的时效
            $this->keeplogin($keeptime);
            // 记录登录日志（autologin 也算一次登录）
            Adminloginlog::record($admin->id, $admin->username);
            return true;
        } else {
            return false;
        }
    }

    /**
     * 检验用户是否已经登陆
     * @return boolean 失败返回false，成功返回当前登陆用户基本信息
     */
    public function isLogin()
    {
        $admin = Session::get('admin');
        if (!$admin) {
            return 0;
        }
        //判断是否同一时间同一账号只能在一个地方登录
        if (Config::get('login_unique')) {
            $my = AdminUser::get($admin['id']);
            if (!$my || $my['token'] != $admin['token']) {
                $this->logout();
                return false;
            }
        }
        //判断管理员IP是否变动
        if (Config::get('loginip_check')) {
            if (!isset($admin['last_login_ip']) || $admin['last_login_ip'] != request()->ip()) {
                $this->logout();
                return false;
            }
        }
        $user = Session::get('admin_user_auth');
        if (empty($user)) {
            return 0;
        } else {
            return Session::get('admin_user_auth_sign') == data_auth_sign($user) ? (int) $user['uid'] : 0;
        }
    }

    /**
     * 检查当前用户是否超级管理员
     * @return boolean
     */
    public function isAdministrator($uid = null)
    {
        $userInfo = Session::get('admin');
        if (!empty($userInfo) && $userInfo['roleid'] == self::administratorRoleId) {
            return true;
        }
        return false;
    }

    /**
     * 检测当前控制器和方法是否匹配传递的数组
     *
     * @param array $arr 需要验证权限的数组
     * @return bool
     */
    public function match($arr = [], $path = "")
    {
        $arr = is_array($arr) ? $arr : explode(',', $arr);
        if (!$arr) {
            return false;
        }

        $arr = array_map('strtolower', $arr);
        // 是否存在
        if (in_array(strtolower($path), $arr) || in_array('*', $arr)) {
            return true;
        }

        // 没找到匹配
        return false;
    }

    /**
     * 注销登录
     */
    public function logout()
    {
        $admin = AdminUser::get(intval($this->id));
        if ($admin) {
            $admin->token = '';
            $admin->save();
        }
        Session::delete("admin");
        Cookie::delete("keeplogin");
        return true;
    }

    /**
     * 获取错误信息
     * @access public
     * @return mixed
     */
    public function getError()
    {
        return $this->error ? $this->error : '';
    }

    /**
     * 设置错误信息
     *
     * @param string $error 错误信息
     * @param int $code 错误码（默认 0）
     * @return Auth
     */
    public function setError($error, $code = 0)
    {
        $this->error     = $error;
        $this->errorCode = (int) $code;
        return $this;
    }

}
