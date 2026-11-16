<?php
/*
本模块版权所有：网程科技（http://www.phpwc.com），QQ：276884091，微信：16638312565
*/

namespace app\biaodan\controller;
use app\admin\model\Module as Module_Model;
use app\common\controller\Adminbase;

// 参数设置
class Setting extends Adminbase {
	
	// 参数设置
    public function index() {
		$_W = $this->_W;
		$module = $_W['module']; //获取当前模块标识
		
        if ($this->request->isPost()) {
			$post_get = $this->request->post(''); //获取提交的参数
			$data['setting'] = serialize($post_get); //将提交的参数值序列化
			$sqlczjg = Module_Model::update($data, ['module' => $module]); //写入数据库
			if ($sqlczjg) {
				$this -> success('操作成功');
			}else{
				$this -> error('操作失败');
			}
        }
		
		// 模版赋值
		$m_set = $_W['m_set']; // 获取当前模块信息
		$this->assign([
			'setting' => $m_set,
		]);
		return $this->fetch();
    }

}

/*
@版权所有：网程科技（http://www.phpwc.com），QQ：276884091，微信：16638312565
*/
