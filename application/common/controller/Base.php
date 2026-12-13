<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 公共控制模块
// +----------------------------------------------------------------------
namespace app\common\controller;
use think\facade\Request;
use think\Controller;

class Base extends Controller {
	
	// 全局变量（原 inc.php）
	protected $_W = [];
	protected $_user = [];
	
	protected function initialize(){

	}
	
	/**
	 * 初始化全局变量 $_W / $_user（替代 inc.php）
	 */
	protected function initW() {
		$this->_W = basics_overall();
		$this->_user = $this->getUserinfoForW();
	}
	
	/**
	 * 获取用户信息（子类可重写）
	 */
	protected function getUserinfoForW() {
		if (isset($this->auth) && is_object($this->auth) && method_exists($this->auth, 'getUserinfo')) {
			return $this->auth->getUserinfo() ?: [];
		}
		return [];
	}
	
	
	/**
	 * 重写 fetch，自动注入 $_W / $user 到模板
	 */
	protected function fetch($template = '', $vars = [], $config = [], $renderContent = false) {
		$this->assign('_W', $this->_W);
		$this->assign('user', $this->_user);
		return parent::fetch($template, $vars, $config, $renderContent);
	}
	
    /**
     * 404 提示：复用 error() 的主题化提示页，但把响应状态码落成 404
     * error() 内部 Response 默认 200，详情页/栏目不存在时会形成「软404」，不利于收录
     */
    protected function error404($msg = '', $url = null) {
        try {
            $this->error($msg, $url);
        } catch (\think\exception\HttpResponseException $e) {
            $e->getResponse()->code(404);
            throw $e;
        }
    }

    //空操作
    public function _empty() {
        $this->error404('该页面不存在！');
    }
	
}
