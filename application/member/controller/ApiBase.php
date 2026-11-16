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
        $path       = str_replace('.', '/', $controllername) . '/' . $actionname;
        if (substr($this->request->module(), 0, 7) == 'public_' || !$this->auth->match($this->noNeedLogin)) {
            //初始化
            $this->auth->init($token);
            //检测是否登录
            if (!$this->auth->isLogin()) {
                $this->error('请登录后再操作', null, 401);
            }
            // 判断是否需要验证权限
            /*if (!$this->auth->match($this->noNeedRight)) {

        }*/
        } else {
            // 如果有传递token才验证是否登录状态
            if ($token) {
                $this->auth->init($token);
            }
        }
    }
}
