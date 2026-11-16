<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 分类管理（后台）
// +----------------------------------------------------------------------
namespace app\getapi\controller;

use app\common\controller\Adminbase;
use app\getapi\model\GetapiCategory as CategoryModel;
use app\getapi\model\GetapiProduct;

class Category extends Adminbase
{
    protected function initialize()
    {
        parent::initialize();
        $this->modelClass    = new CategoryModel;
        $this->modelValidate = true;
    }

    public function del()
    {
        $ids = $this->request->param('ids/a', null);
        if (empty($ids)) {
            $this->error('参数错误！');
        }
        if (!is_array($ids)) {
            $ids = [$ids];
        }
        // 检查是否有产品引用待删分类
        if (GetapiProduct::where('category_id', 'in', $ids)->count()) {
            $this->error('所选分类下存在接口，请先迁移接口！');
        }
        $count = CategoryModel::destroy($ids);
        if ($count) {
            $this->success('操作成功！');
        }
        $this->error('没有数据删除！');
    }
}
