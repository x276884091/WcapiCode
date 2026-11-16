<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | AI 角色管理
// +----------------------------------------------------------------------
namespace app\aimodule\controller;

use app\common\controller\Adminbase;
use app\aimodule\model\AiRole as RoleModel;
use app\aimodule\model\AiTask as TaskModel;
use app\aimodule\model\AiModel as ModelModel;

class Role extends Adminbase
{
    protected function initialize()
    {
        parent::initialize();
        $this->modelClass    = new RoleModel;
    }

    /**
     * 列表
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            list($page, $limit, $where) = $this->buildTableParames();
            $count = $this->modelClass->where($where)->order('id desc')->count();
            $list  = $this->modelClass->where($where)->order('id desc')->page($page, $limit)->select();
            return json(['code' => 0, 'count' => $count, 'data' => $list]);
        }
        return $this->fetch();
    }

    /**
     * 添加
     */
    public function add()
    {
        if (!$this->request->isPost()) {
            $this->assign('modelList', ModelModel::enabledOptions());
        }
        return parent::add();
    }

    /**
     * 编辑
     */
    public function edit()
    {
        if (!$this->request->isPost()) {
            $this->assign('modelList', ModelModel::enabledOptions());
        }
        return parent::edit();
    }

    /**
     * 删除保护
     */
    public function del()
    {
        $ids = $this->request->param('ids/a', null);
        if (empty($ids)) {
            $this->error('参数错误！');
        }
        if (!is_array($ids)) {
            $ids = [$ids];
        }
        $taskCount = TaskModel::where('role_id', 'in', $ids)->count();
        if ($taskCount > 0) {
            $this->error("该角色被 {$taskCount} 个任务使用，请先解除引用");
        }
        $count = RoleModel::destroy($ids);
        if ($count) {
            $this->success('操作成功！');
        }
        $this->error('没有数据删除！');
    }
}
