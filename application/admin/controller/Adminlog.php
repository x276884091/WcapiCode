<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 日志首页
// +----------------------------------------------------------------------
namespace app\admin\controller;

use app\admin\model\Adminlog as AdminlogModel;
use app\common\controller\Adminbase;

class Adminlog extends Adminbase
{
    protected function initialize()
    {
        parent::initialize();
        $this->modelClass = new AdminlogModel;
    }

    //删除一个月前的操作日志
    public function deletelog()
    {
        AdminlogModel::where('create_time', '<= time', time() - (86400 * 30))->delete();
        $this->success("删除日志成功！");
    }

    //添加
    public function add()
    {
        $this->error();
    }

    //编辑
    public function edit()
    {
        $this->error();
    }

    //批量更新
    public function multi()
    {
        // 管理员禁止批量操作
        $this->error();
    }

}
