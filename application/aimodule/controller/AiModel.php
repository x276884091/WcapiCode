<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | AI 模型管理
// +----------------------------------------------------------------------
namespace app\aimodule\controller;

use app\common\controller\Adminbase;
use app\aimodule\model\AiModel as ModelModel;
use app\aimodule\model\AiRole as RoleModel;

class AiModel extends Adminbase
{
    protected function initialize()
    {
        parent::initialize();
        $this->modelClass    = new ModelModel;
    }

    /**
     * 列表
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            list($page, $limit, $where) = $this->buildTableParames();
            $count = $this->modelClass->where($where)->order('listorder desc, id desc')->count();
            $data  = $this->modelClass->where($where)->order('listorder desc, id desc')->page($page, $limit)->select();
            return json(['code' => 0, 'count' => $count, 'data' => $data]);
        }
        return $this->fetch();
    }

    /**
     * 删除保护：检查是否有角色引用该模型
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
        $refCount = RoleModel::where('model_id', 'in', $ids)->count();
        if ($refCount > 0) {
            $this->error("该模型被 {$refCount} 个角色使用，请先解除引用");
        }
        $count = ModelModel::destroy($ids);
        if ($count) {
            $this->success('操作成功！');
        }
        $this->error('没有数据删除！');
    }
}
