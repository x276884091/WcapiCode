<?php
/*
本模块版权所有：网程科技（http://www.phpwc.com），QQ：276884091，微信：16638312565
*/
// 后台管理 - 关于我们模块专用，请勿与其他模块混淆

namespace app\about\controller;
use app\common\controller\Adminbase;
use app\common\model\Modelbase as List_Model;
use think\Db;

class Admin extends Adminbase {

    // 初始化
    protected $modelClass = null;
    protected function initialize() {
        parent::initialize();
        $this->modelClass = new List_Model;
    }

    // 内容配置 - 选项卡页面
    public function index() {
        $_W = $this->_W;
        $_G = $this->request->param();
        $_P = $this->request->post();

        // 获取模块配置
        $m_set_cx = db('module')->where('module','about')->find();
        $m_set = !empty($m_set_cx['setting']) ? unserialize($m_set_cx['setting']) : [];

        // 获取 about 主表数据
        $aboutData = Db::name('about')->find(1);
        if (!$aboutData) {
            $aboutData = ['id' => 1, 'about' => '', 'cooperate' => ''];
        }

        // 处理表单提交（about / cooperate editormd 内容保存）
        if ($this->request->isPost()) {
            // 使用 $_POST 直接读取，避免 ThinkPHP post() 对 [field] 格式名称处理异常
            $post = $_POST;
            $tab = isset($post['tab']) ? $post['tab'] : 'about';

            if (in_array($tab, ['about', 'cooperate'])) {
                // editormd textarea name 为裸字段名（fieldArr 为空时），$_POST key 即 'about'/'cooperate'
                $content = isset($post[$tab]) ? $post[$tab] : '';
                $data = [
                    $tab         => $content,
                    'updatetime' => time(),
                ];
                if (Db::name('about')->where('id', 1)->find()) {
                    $result = Db::name('about')->where('id', 1)->update($data);
                } else {
                    $data['id'] = 1;
                    $data['inputtime'] = time();
                    $result = Db::name('about')->insert($data);
                }
                if ($result !== false) {
                    $this->success('保存成功');
                } else {
                    $this->error('保存失败，请重试');
                }
            }
        }

        // 模版赋值
        $this->assign([
            '_W'       => $_W,
            '_G'       => $_G,
            'setting'  => $m_set,
            'aboutData'=> $aboutData,
        ]);

        // ajax 请求
        if ($this->request->isAjax()) {
            return json($result ?? []);
        }
        return $this->fetch('admin/index/index');
    }

    // 参数设置
    public function setting() {
        $_W = $this->_W;
        $module = $_W['module'];
        // 获取当前模块参数
        $m_set_cx = db('module')->where('module','about')->find();
        $m_set = !empty($m_set_cx['setting']) ? unserialize($m_set_cx['setting']) : [];

        if ($this->request->isPost()) {
            $post_get = $this->request->post('');
            $data['setting'] = serialize($post_get);
            $sqlczjg = \app\admin\model\Module::update($data, ['module' => $module]);
            if ($sqlczjg) {
                $this -> success('操作成功');
            } else {
                $this -> error('操作失败');
            }
        }

        // 模版赋值
        $this->assign([
            'setting' => $m_set,
        ]);
        return $this->fetch('admin/setting/index');
    }

    // 资质照片管理入口
    public function aptitude() {
        $_W = $this->_W;
        $_G = $this->request->param();
        $_P = $this->request->post();
        include_once ROOT_PATH."application/{$_W['module']}/controller/{$_W['controller']}/{$_W['action']}.php";

        if ($this->request->isAjax()) {
            return json($result);
        }
        return $this->fetch("{$htmlmbmc}");
    }

    // 特色功能管理入口
    public function feature() {
        $_W = $this->_W;
        $_G = $this->request->param();
        $_P = $this->request->post();
        include_once ROOT_PATH."application/{$_W['module']}/controller/{$_W['controller']}/{$_W['action']}.php";

        if ($this->request->isAjax()) {
            return json($result);
        }
        return $this->fetch("{$htmlmbmc}");
    }

    // 图片/图标上传接口（admin后台专用）
    public function uploadImg() {
        if (!$this->request->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式错误']);
        }

        $file = $this->request->file('file');
        if (empty($file)) {
            return json(['code' => 0, 'msg' => '请选择要上传的文件']);
        }

        // 使用系统上传机制
        $info = $file->validate(['size' => 5 * 1024 * 1024, 'ext' => 'jpg,jpeg,png,gif,webp,ico,svg'])->move(ROOT_PATH . 'public' . DS . 'uploads' . DS . 'about');
        if ($info) {
            $savePath = DS . 'uploads' . DS . 'about' . DS . $info->getSaveName();
            $savePath = str_replace('\\', '/', $savePath);
            return json(['code' => 1, 'msg' => '上传成功', 'data' => ['path' => $savePath]]);
        } else {
            return json(['code' => 0, 'msg' => $file->getError()]);
        }
    }
}
