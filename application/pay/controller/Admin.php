<?php
// +----------------------------------------------------------------------
// | pay后台
// +----------------------------------------------------------------------
namespace app\pay\controller;
use app\common\controller\Adminbase; // 如果是后台页面要引入
use app\common\model\Modelbase as List_Model; //模型
include ROOT_PATH ."extend/WeChatDeveloper/include.php";
use think\Db; //如果有操作表要引入

class Admin extends Adminbase {
	
	// 初始化
    protected $modelClass = null;
    protected function initialize() {
        parent::initialize();
        $this->modelClass = new List_Model;
    }
	
	// 系统支付订单
	public function xtorder() {
		$_W = $this->_W;
		$_G = $this->request->param(); //获取URL地址中的参数
		include_once ROOT_PATH."application/{$_W['module']}/controller/{$_W['controller']}/{$_W['action']}.php";
		
		// ajax请求
		if ($this->request->isAjax()) {
			return json($result); //输出数据
		}
		return $this->fetch("{$htmlmbmc}"); //模版文件
	}
	
    // 提现管理
	public function balance() {
		$_W = $this->_W;
		$_G = $this->request->param(); //获取URL地址中的参数
		include_once ROOT_PATH."application/{$_W['module']}/controller/{$_W['controller']}/{$_W['action']}.php";
		
		// ajax请求
		if ($this->request->isAjax()) {
			return json($result); //输出数据
		}
		return $this->fetch("{$htmlmbmc}"); //模版文件
	}
	
	// 充值卡管理
	public function paycard() {
		$_W = $this->_W;
		$_G = $this->request->param(); //获取URL地址中的参数
		include_once ROOT_PATH."application/{$_W['module']}/controller/{$_W['controller']}/{$_W['action']}.php";
		
		// ajax请求
		if ($this->request->isAjax()) {
			return json($result); //输出数据
		}
		return $this->fetch("{$htmlmbmc}"); //模版文件
	}
	
	// 返佣订单
	public function rebate() {
		$_W = $this->_W;
		$_G = $this->request->param(); //获取URL地址中的参数
		include_once ROOT_PATH."application/{$_W['module']}/controller/{$_W['controller']}/{$_W['action']}.php";
		
		// ajax请求
		if ($this->request->isAjax()) {
			return json($result); //输出数据
		}
		return $this->fetch("{$htmlmbmc}"); //模版文件
	}
	
	// 即时转账
	public function transfer() {
		$data = $this->request->post(''); //获取提交的值
		$data['out_biz_no'] = \util\OrderNo::generate('Z');
		$data['uid'] = 1;
		$data["inputtime"]=time();
		// 查主表
		if ($this->request->isPost()) {
			$sq_upadd = Db::name('pay_transfer')->insertGetId($data);
			$transfer = Db::name('pay_transfer')->where('id',$sq_upadd)->find();
			if ($sq_upadd) {
				$this->success("提交成功");
			}else{
				$this -> error('提交失败');
			}
		}
		return $this->fetch(); //模版文件
	}
}
