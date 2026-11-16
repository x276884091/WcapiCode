<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 前台会员管理
// +----------------------------------------------------------------------
namespace app\member\controller;

use app\common\controller\Homebase;
use app\member\service\User;
use think\Loader;

class MemberBase extends HomeBase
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
    protected function initialize() {
		$this->initW();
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
				// 保存当前访问URL，用于登录后跳转回原页面（含第三方登录）
				if ($this->request->isGet() && !$this->request->isAjax()) {
					$currentUrl = $this->request->url(true);
					if (!preg_match('/(member\/index\/login|member\/index\/register|member\/index\/logout|addons\/synclogin)/i', $currentUrl)) {
						\think\facade\Session::set('login_referer', $currentUrl);
					}
				}
				// 微信端直接登录
				if ($this->_W['q_set']['web_site_wxdlsz'] && $this->_W['iswx']=='wx'){
					$this->redirect('addons/synclogin/login', ['type' => 'weixin']);
				}else{
					$this->error('请登录后再操作', 'member/index/login');
				}
			}
        } else {
            // 如果有传递token才验证是否登录状态
            if ($token) {
                $this->auth->init($token);
            }
        }
        // auth 已初始化，重新加载 $_W 以填充 userinfo 等用户相关数据
        // （第 42 行的早期 initW 仅加载了基础配置，因 auth 当时还是 null）
        $this->initW();
        $this->assign('userinfo', $this->auth->getUser());
        $this->assign("Member_group", $this->memberGroup);
        $this->assign("Member_config", $this->memberConfig);
    }
}
