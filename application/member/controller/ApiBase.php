<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 前台会员api管理
// +----------------------------------------------------------------------
namespace app\member\controller;

use app\common\controller\Api;
use app\common\library\AccountGuard;
use app\member\service\User;
use think\Loader;

class ApiBase extends Api
{
    //会员模型相关配置
    protected $memberConfig = array();
    //会员组缓存
    protected $memberGroup = array();
    /**
     * 无需登录的方法,同时也就不需要鉴权了
     * @var array
     */
    protected $noNeedLogin = [];
    /**
     * 无需鉴权的方法,但需要登录
     * @var array
     */
    protected $noNeedRight = [];
    /**
     * 权限Auth
     * @var Auth
     */
    protected $auth = null;

    //初始化
    protected function initialize()
    {
        parent::initialize();
        $modulename         = $this->request->module();
        $controllername     = Loader::parseName($this->request->controller());
        $actionname         = strtolower($this->request->action());
        $this->memberConfig = cache("Member_Config");
        $this->memberGroup  = cache("Member_Group");
        // 缓存丢失自愈兜底（如后台保存会员设置清缓存后）：从数据库重建，避免配置缺失误判
        if (empty($this->memberConfig)) {
            try { $this->memberConfig = model('member/Member')->member_cache(); } catch (\Exception $e) { $this->memberConfig = []; }
        }
        if (empty($this->memberGroup)) {
            try { $this->memberGroup = model('member/MemberGroup')->membergroup_cache(); } catch (\Exception $e) { $this->memberGroup = []; }
        }

        $this->auth = User::instance();
        $token      = $this->request->server('HTTP_TOKEN', $this->request->request('token', \think\facade\Cookie::get('token')));
        $needLogin  = substr($this->request->module(), 0, 7) == 'public_' || !$this->auth->match($this->noNeedLogin);
        if ($needLogin) {
            //初始化
            $this->auth->init($token);
        } elseif ($token) {
            // 如果有传递token才验证是否登录状态
            $this->auth->init($token);
        }
        // 禁用账号拦截：已禁用账号禁止调用会员接口
        // 必须在登录判断之前，否则未登录分支的 401 会先中断，无法执行强制登出
        // 若账号仍处于登录态则先强制登出（清除 Token 与登录 Cookie）
        if ($this->auth->isDisabled()) {
            $this->auth->forceLogoutDisabled();
            $this->error(AccountGuard::message($this->auth->getDisabledUser()), null, 403);
        }
        if ($needLogin && !$this->auth->isLogin()) {
            $this->error('请登录后再操作', null, 401);
        }
    }
}
