<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 接口组管理（后台）
// +----------------------------------------------------------------------
namespace app\getapi\controller;

use app\common\controller\Adminbase;
use app\getapi\model\GetapiProductGroup as GroupModel;
use app\getapi\model\GetapiProduct as ProductModel;

class ProductGroup extends Adminbase
{
    protected function initialize()
    {
        parent::initialize();
        $this->modelClass    = new GroupModel;
        $this->modelValidate = true;
    }

    public function add()
    {
        if ($this->request->isPost()) {
            $params = $this->request->post("row/a");
            if ($params) {
                $params = $this->preExcludeFields($params);
                $params['product_ids'] = $this->normalizeMarks($params);
                $result = false;
                try {
                    $result = $this->modelClass->allowField(true)->save($params);
                } catch (\Exception $e) {
                    $this->error($e->getMessage());
                }
                if ($result !== false) {
                    $this->success('添加成功');
                } else {
                    $this->error('没有数据插入');
                }
            }
            $this->error('参数不能为空');
        }
        return $this->fetch();
    }

    public function edit()
    {
        $id  = $this->request->param('id/d', 0);
        $row = $this->modelClass->get($id);
        if (!$row) {
            $this->error('记录未找到');
        }
        if ($this->request->isPost()) {
            $params = $this->request->post("row/a");
            if ($params) {
                $params = $this->preExcludeFields($params);
                $params['product_ids'] = $this->normalizeMarks($params);
                $result = false;
                try {
                    $result = $row->allowField(true)->save($params);
                } catch (\Exception $e) {
                    $this->error($e->getMessage());
                }
                if ($result !== false) {
                    $this->success('修改成功');
                } else {
                    $this->error('未更新任何行');
                }
            }
            $this->error('参数不能为空');
        }
        // 将逗号分隔的 jk_mark 转为换行分隔，供 textarea 回显
        $row['product_ids_text'] = str_replace(',', "\n", $row['product_ids']);
        $this->view->assign("data", $row);
        return $this->fetch();
    }

    /**
     * 查看组内接口列表
     */
    public function products()
    {
        $id = $this->request->param('id/d', 0);
        $group = GroupModel::get($id);
        if (!$group) {
            $this->error('接口组不存在');
        }
        $marks = array_filter(explode(',', $group['product_ids']), 'strlen');
        $products = [];
        if (!empty($marks)) {
            $products = ProductModel::where('jk_mark', 'in', $marks)->select();
        }
        $this->assign('group', $group);
        $this->assign('products', $products);
        return $this->fetch();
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
        $count = GroupModel::destroy($ids);
        if ($count) {
            $this->success('操作成功！');
        }
        $this->error('没有数据删除！');
    }

    /**
     * 归一化接口标识：多行文本或逗号串 → 去重去空的逗号分隔 jk_mark 串
     */
    protected function normalizeMarks(array $params)
    {
        $raw = '';
        if (isset($params['product_ids'])) {
            $raw = $params['product_ids'];
        }
        // 支持换行分隔和逗号分隔
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);
        $raw = str_replace(',', "\n", $raw);
        $arr = array_filter(array_map('trim', explode("\n", $raw)), 'strlen');
        $arr = array_unique($arr);
        return implode(',', $arr);
    }
}
