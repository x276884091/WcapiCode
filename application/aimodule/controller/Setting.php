<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 模块设置
// +----------------------------------------------------------------------
namespace app\aimodule\controller;

use app\common\controller\Adminbase;
use app\aimodule\model\AiModel;
use think\Db;

class Setting extends Adminbase
{
    /**
     * 模块设置页
     */
    public function index()
    {
        if ($this->request->isPost()) {
            $post = $this->request->post();
            // 合并到现有设置
            $row = Db::name('Module')->where('module', 'aimodule')->find();
            $oldSetting = $row ? @unserialize($row['setting']) : [];
            if (!is_array($oldSetting)) {
                $oldSetting = [];
            }
            $newSetting = array_merge($oldSetting, $post);
            Db::name('Module')->where('module', 'aimodule')->update([
                'setting' => serialize($newSetting),
            ]);
            $this->success('配置保存成功');
        }

        // 读取当前设置
        $row = Db::name('Module')->where('module', 'aimodule')->value('setting');
        $setting = $row ? @unserialize($row) : [];

        // 合并默认值
        $defaultFile = APP_PATH . 'aimodule/install/setting.php';
        if (is_file($defaultFile)) {
            $default = include $defaultFile;
            if (is_array($default)) {
                $setting = array_merge($default, is_array($setting) ? $setting : []);
            }
        }

        $this->assign('setting', $setting);

        // 加载模型列表（按类型分组，供下拉框使用）
        $this->assign('textModels',  AiModel::where('status', 1)->where('type', 'text')->order('listorder desc, id asc')->column('name', 'id'));
        $this->assign('imageModels', AiModel::where('status', 1)->where('type', 'image')->order('listorder desc, id asc')->column('name', 'id'));
        $this->assign('videoModels', AiModel::where('status', 1)->where('type', 'video')->order('listorder desc, id asc')->column('name', 'id'));
        $this->assign('allModels',   AiModel::where('status', 1)->order('listorder desc, id asc')->column('name', 'id'));

        return $this->fetch();
    }
}
