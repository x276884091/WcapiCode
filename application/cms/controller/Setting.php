<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | CMS设置
// +----------------------------------------------------------------------
namespace app\cms\controller;

use app\admin\model\Module as Module_Model;
use app\common\controller\Adminbase;

class Setting extends Adminbase
{
    //cms设置
    public function index()
    {
        if ($this->request->isPost()) {
            $setting         = $this->request->param('setting/a');
            $data['setting'] = serialize($setting);
            if (Module_Model::update($data, ['module' => 'cms'])) {
                cache('Cms_Config', null);
                $this->success("更新成功！");
            } else {
                $this->success("更新失败！");
            }
        } else {
            $setting = Module_Model::where('module', 'cms')->value("setting");
            $this->assign("setting", unserialize($setting));
            return $this->fetch();
        }
    }
}
