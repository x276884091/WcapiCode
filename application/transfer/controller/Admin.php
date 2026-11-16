<?php
/*
本模块版权所有：网程科技（http://www.phpwc.com），QQ：276884091，微信：16638312565
*/
// 后台管理

namespace app\transfer\controller; // 命名空间
use app\common\controller\Adminbase; // 如果是后台页面要引入
use app\common\model\Modelbase as List_Model; //模型
use think\Db; //如果有操作表要引入

class Admin extends Adminbase {

	// 初始化
	protected $modelClass = null;
    protected function initialize() {
        parent::initialize();
        $this->modelClass = new List_Model;
    }

	// 快捷转账
	public function index() {
		$_W = $this->_W;
		$_G = $this->request->param(); //获取URL地址中的参数
		$_P = $this->request->post(); //获取表单参数
		include_once ROOT_PATH."application/{$_W['module']}/controller/{$_W['controller']}/{$_W['action']}.php";

		// ajax请求
		if ($this->request->isAjax()) {
			return json($result); //输出数据
		}
		return $this->fetch("{$htmlmbmc}"); //模版文件
	}

	// 转账记录
	public function record() {
		$_W = $this->_W;
		$_G = $this->request->param(); //获取URL地址中的参数
		include_once ROOT_PATH."application/{$_W['module']}/controller/{$_W['controller']}/{$_W['action']}.php";

		// ajax请求
		if ($this->request->isAjax()) {
			return json($result); //输出数据
		}
		return $this->fetch("{$htmlmbmc}"); //模版文件
	}

	// 参数设置
	public function setting() {
		$_W = $this->_W;
		$module = $_W['module']; //获取当前模块标识
		// 获取当前模块参数
		$m_set_cx = db('module')->where('module','transfer')->find();
		$m_set = !empty($m_set_cx['setting']) ? unserialize($m_set_cx['setting']) : [];

        if ($this->request->isPost()) {
			$post_get = $this->request->post(''); //获取提交的参数
			$data['setting'] = serialize($post_get); //将提交的参数值序列化
			$sqlczjg = \app\admin\model\Module::update($data, ['module' => $module]); //写入数据库
			if ($sqlczjg) {
				$this -> success('操作成功');
			}else{
				$this -> error('操作失败');
			}
        }

		// 模版赋值
		$this->assign([
			'setting' => $m_set,
		]);
		return $this->fetch('admin/setting/index');
    }

	/**
	 * 证书文件上传接口（admin后台专用）
	 * 调用公共工具类 app\common\library\UploadCertificate
	 * 存储路径格式：public/certificate/admin/$type/$id/原始文件名.后缀
	 */
	public function uploadCert() {
		if (!$this->request->isPost()) {
			return json(['code' => 0, 'msg' => '请求方式错误']);
		}

		$file  = $this->request->file('file');
		$type  = trim($this->request->post('type', ''));
		$id    = trim($this->request->post('id', ''));
		$field = trim($this->request->post('field', ''));

		if (empty($file)) {
			return json(['code' => 0, 'msg' => '请选择要上传的证书文件']);
		}

		// 由 uploadCert 方法控制子路径：admin/$type/$id/
		$subdir = "admin/{$type}/{$id}";
		$result = \app\common\library\UploadCertificate::upload($file, $type, $id, $field, $subdir);
		return json($result);
	}

	/**
	 * 读取证书文件内容接口（admin后台专用）
	 */
	public function readCert() {
		$path = trim($this->request->get('path', ''));
		if (empty($path)) {
			return json(['code' => 0, 'msg' => '文件路径不能为空']);
		}
		$result = \app\common\library\UploadCertificate::readContent($path);
		return json($result);
	}

	// 转账执行逻辑已迁移至 \app\common\library\TransferService
	// 调用示例：
	// \app\common\library\TransferService::transfer([
	//     'type'      => 'alipay',     // wechat/alipay 或 1/2
	//     'account'   => '13800138000',
	//     'amount'    => 0.10,
	//     'real_name' => '张三',
	//     'remark'    => '佣金结算',
	// ]);

}
