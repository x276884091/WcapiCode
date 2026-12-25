<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 个人资料
// +----------------------------------------------------------------------
namespace app\admin\controller;

use app\admin\model\Adminlog as AdminlogModel;
use app\admin\model\Adminloginlog;
use app\admin\model\AdminUser;
use app\common\controller\Adminbase;
use app\common\library\Ems;
use think\Db;
use think\facade\Hook;
use think\facade\Session;
use think\facade\Validate;

class Profile extends Adminbase
{

    //操作日志（原个人资料页拆分后仅保留日志）
    public function index()
    {
        if ($this->request->isAjax()) {
            $this->modelClass           = new AdminlogModel;
            list($page, $limit, $where) = $this->buildTableParames();
            $order                      = $this->request->param("order/s", "DESC");
            $sort                       = $this->request->param("sort", !empty($this->modelClass) && $this->modelClass->getPk() ? $this->modelClass->getPk() : 'id');
            $count                      = $this->modelClass
                ->where($where)
                ->where('uid', (int) $this->auth->id)
                ->order($sort, $order)
                ->count();
            $list = $this->modelClass
                ->where($where)
                ->where('uid', (int) $this->auth->id)
                ->order($sort, $order)
                ->page($page, $limit)
                ->select();

            $result = ["code" => 0, 'count' => $count, 'data' => $list];
            return json($result);
        }
        return $this->fetch();
    }

    //登录日志（仅当前管理员自己）
    public function loginlog()
    {
        if ($this->request->isAjax()) {
            $this->modelClass           = new Adminloginlog;
            list($page, $limit, $where) = $this->buildTableParames();
            $list = Adminloginlog::where($where)
                ->where('uid', (int) $this->auth->id)
                ->order('login_time', 'desc')
                ->page($page, $limit)
                ->select();
            $count = Adminloginlog::where($where)
                ->where('uid', (int) $this->auth->id)
                ->count();
            foreach ($list as &$item) {
                $item['login_time_str'] = !empty($item['login_time']) ? date('Y-m-d H:i:s', $item['login_time']) : '';
            }
            return json(['code' => 0, 'count' => $count, 'data' => $list]);
        }
        return;
    }

    //资料设置（独立页面）
    public function setup()
    {
        // 自愈：yzn_admin.safe_region 字段不存在时自动补全（老版本升级场景，免手动跑 SQL）
        $this->ensureSafeRegionColumn();

        $admin = AdminUser::get($this->auth->id);
        $userInfo = $admin ? $admin->toArray() : array();
        $this->assign('userInfo', $userInfo);
        return $this->fetch();
    }

    /**
     * 检测并自动追加 yzn_admin.safe_region 字段
     * 只会执行一次，出错静默忽略（不阻断页面加载）
     */
    protected function ensureSafeRegionColumn()
    {
        try {
            $prefix = config('database.prefix');
            $rows = Db::query("SHOW COLUMNS FROM `{$prefix}admin` LIKE 'safe_region'");
            if (empty($rows)) {
                Db::execute("ALTER TABLE `{$prefix}admin` ADD `safe_region` VARCHAR(255) NOT NULL DEFAULT '' COMMENT '安全地区(逗号分隔,模糊匹配)' AFTER `last_login_region`");
            }
        } catch (\Exception $e) {
            // 静默忽略，避免资料页被迁移异常阻断
        }
    }

    //更新个人信息
    public function update()
    {
        if ($this->request->isPost()) {
            $params = $this->request->post();
            // 安全地区：可独立修改（允许多次调整，不受"已设置后禁改"限制），提前取出
            $safeRegionInput = isset($params['safe_region']) ? trim((string) $params['safe_region']) : null;

            $params = array_filter(array_intersect_key(
                $params,
                array_flip(array('email', 'nickname', 'password', 'op_password', 'avatar'))
            ));

            // 服务端双保险：密码 / E-mail / 操作密码 一旦已设置，禁止从该页修改
            $current = AdminUser::get($this->auth->id);
            if ($current) {
                if (!empty($current->password) && isset($params['password'])) {
                    unset($params['password']);
                }
                if (!empty($current->email) && isset($params['email'])) {
                    unset($params['email']);
                }
                if (!empty($current->op_password) && isset($params['op_password'])) {
                    unset($params['op_password']);
                }
            }

            if (isset($params['email']) && !Validate::isEmail($params['email'])) {
                $this->error('请输入正确的Email地址');
            }
            if (isset($params['password'])) {
                if (!Validate::regex($params['password'], "/^[\S]{6,16}$/")) {
                    $this->error('密码长度必须在6-16位之间，不能包含空格');
                }
                $data               = encrypt_password($params['password']);
                $params['encrypt']  = $data['encrypt'];
                $params['password'] = $data['password'];
            }
            // 操作密码：仅限制长度 8-32 位，不限制字符组合（仅禁止空格）
            if (isset($params['op_password'])) {
                $opRaw = (string) $params['op_password'];
                if (strlen($opRaw) < 8 || strlen($opRaw) > 32 || preg_match('/\s/', $opRaw)) {
                    $this->error('操作密码格式不正确：长度 8-32 位，不能含空格');
                }
                $opData                 = encrypt_password($opRaw);
                $params['op_encrypt']   = $opData['encrypt'];
                $params['op_password']  = $opData['password'];
            }
            if (isset($params['email'])) {
                $exist = AdminUser::where('email', $params['email'])->where('id', '<>', (int) $this->auth->id)->find();
                if ($exist) {
                    $this->error('邮箱已经存在！');
                }
            }
            // 安全地区：表单字段存在则同步写入（留空也会被写入 = 清空，使异地判定回退到"省+地级市"逻辑）
            if ($safeRegionInput !== null) {
                if (mb_strlen($safeRegionInput) > 255) {
                    $this->error('安全地区长度不能超过 255 字符');
                }
                // 规整：中文逗号、顿号、分号 统一为半角逗号；去除多余空格与重复项
                $list = \app\admin\library\LoginRegionHelper::parseSafeRegions($safeRegionInput);
                $params['safe_region'] = implode(',', $list);
            }
            if ($params) {
                $admin = AdminUser::get($this->auth->id);
                $admin->save($params);
                //因为个人资料面板读取的Session显示，修改自己资料后同时更新Session
                Session::set("admin", $admin->toArray());
                $this->success('修改成功！');
            }
            $this->error();
        }
        return;
    }

    /**
     * 发送修改资料邮箱验证码（AJAX）
     * 前置：密码 + 操作密码 + E-mail 必须全部已设置
     */
    public function sendCode()
    {
        if (!$this->request->isPost() || !$this->request->isAjax()) {
            $this->error('非法请求');
        }
        $admin = AdminUser::get($this->auth->id);
        if (!$admin) {
            $this->error('账号不存在');
        }
        if (empty($admin->password) || empty($admin->op_password) || empty($admin->email)) {
            $this->error('请先设置密码、操作密码、E-mail 后再修改');
        }
        if (!Validate::isEmail($admin->email)) {
            $this->error('当前绑定邮箱格式异常');
        }
        if (!Hook::get('ems_send')) {
            $this->error('请先在「插件管理」安装 PHPMailer 邮箱验证插件');
        }
        $event = 'adminEditAuth';
        $last  = Ems::get($admin->email, $event);
        if ($last && time() - $last['create_time'] < 60) {
            $this->error('发送频繁，请稍后再试');
        }
        $ret = Ems::send($admin->email, null, $event);
        if (!$ret) {
            $this->error(Ems::getError() ?: '发送失败，请检查 PHPMailer 插件配置');
        }
        $this->success('已发送至当前邮箱，请查收');
    }

    /**
     * 修改敏感资料（弹层提交，AJAX）
     * 仅需邮箱验证码即可提交，允许部分修改：password / op_password / email 任意一项或多项
     */
    public function editAuth()
    {
        if (!$this->request->isPost() || !$this->request->isAjax()) {
            $this->error('非法请求');
        }
        $admin = AdminUser::get($this->auth->id);
        if (!$admin) {
            $this->error('账号不存在');
        }
        if (empty($admin->password) || empty($admin->op_password) || empty($admin->email)) {
            $this->error('请先设置密码、操作密码、E-mail 后再修改');
        }

        $newPwd   = trim((string) $this->request->post('password'));
        $newOpPwd = trim((string) $this->request->post('op_password'));
        $newEmail = trim((string) $this->request->post('email'));
        $captcha  = trim((string) $this->request->post('captcha'));

        if ($captcha === '') {
            $this->error('请输入邮箱验证码');
        }
        $event = 'adminEditAuth';
        if (!Ems::check($admin->email, $captcha, $event)) {
            $this->error('邮箱验证码错误或已过期');
        }
        if ($newPwd === '' && $newOpPwd === '' && $newEmail === '') {
            $this->error('请至少修改一项（登录密码 / 操作密码 / E-mail）');
        }

        $params = array();
        // 登录密码
        if ($newPwd !== '') {
            if (!Validate::regex($newPwd, "/^[\S]{6,16}$/")) {
                $this->error('密码长度必须在6-16位之间，不能包含空格');
            }
            $data               = encrypt_password($newPwd);
            $params['password'] = $data['password'];
            $params['encrypt']  = $data['encrypt'];
        }
        // 操作密码：仅限制长度 8-32 位，不限制字符组合（仅禁止空格）
        if ($newOpPwd !== '') {
            if (strlen($newOpPwd) < 8 || strlen($newOpPwd) > 32 || preg_match('/\s/', $newOpPwd)) {
                $this->error('操作密码格式不正确：长度 8-32 位，不能含空格');
            }
            $opData                = encrypt_password($newOpPwd);
            $params['op_password'] = $opData['password'];
            $params['op_encrypt']  = $opData['encrypt'];
        }
        // E-mail
        if ($newEmail !== '') {
            if (!Validate::isEmail($newEmail)) {
                $this->error('请输入正确的Email地址');
            }
            $exist = AdminUser::where('email', $newEmail)->where('id', '<>', (int) $this->auth->id)->find();
            if ($exist) {
                $this->error('邮箱已经存在！');
            }
            $params['email'] = $newEmail;
        }

        $admin->save($params);
        Ems::flush($admin->email, $event);
        Session::set('admin', $admin->toArray());
        $this->success('修改成功');
    }
}
