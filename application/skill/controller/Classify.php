<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | Skill分类管理（后台）
// +----------------------------------------------------------------------
namespace app\skill\controller;

use app\common\controller\Adminbase;
use app\skill\model\Classify as ClassifyModel;
use app\skill\model\Skill as SkillModel;
use think\exception\ValidateException;

class Classify extends Adminbase
{
    protected function initialize()
    {
        parent::initialize();
        $this->modelClass         = new ClassifyModel;
        $this->modelValidate      = true;
        $this->modelSceneValidate = true;
    }

    /**
     * 列表：追加状态 / 关键词（名称或标识）筛选
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            if ($this->request->request('keyField')) {
                return $this->selectpage();
            }
            list($page, $limit, $where) = $this->buildTableParames();
            $order = $this->request->param("order/s", "ASC");
            $sort  = $this->request->param("sort", 'listorder');

            $status = $this->request->get('status', '');
            if ($status !== '' && $status !== '-1') {
                $where[] = ['status', '=', intval($status)];
            }
            $keyword = trim((string) $this->request->get('keyword', ''));
            if ($keyword !== '') {
                $where[] = function ($query) use ($keyword) {
                    $query->whereOr('name', 'like', "%{$keyword}%")
                          ->whereOr('mark', 'like', "%{$keyword}%");
                };
            }

            $count = $this->modelClass->where($where)->order($sort, $order)->count();
            $list  = $this->modelClass->where($where)->order($sort, $order)->page($page, $limit)->select();

            // 每个分类下的 Skill 数量（列表展示用）
            $used = SkillModel::where('classify', '<>', '')->group('classify')->column('count(*) as num', 'classify');
            foreach ($list as &$v) {
                $v['skill_count'] = isset($used[$v['mark']]) ? (int) $used[$v['mark']] : 0;
            }
            unset($v);

            return json(["code" => 0, 'count' => $count, 'data' => $list]);
        }
        return $this->fetch();
    }

    /**
     * 新增：标识全表查重后走模型验证入库
     */
    public function add()
    {
        if ($this->request->isPost()) {
            $params = $this->request->post("row/a");
            if ($params) {
                $params = $this->preExcludeFields($params);
                if (isset($params['mark']) && ClassifyModel::where('mark', $params['mark'])->count()) {
                    $this->error('分类标识已存在，请更换');
                }
                $result = false;
                try {
                    $name     = str_replace("\\model\\", "\\validate\\", get_class($this->modelClass));
                    $validate = $this->modelSceneValidate ? $name . '.add' : $name;
                    $this->validateFailException(true)->validate($params, $validate);
                    $result = $this->modelClass->allowField(true)->save($params);
                } catch (ValidateException $e) {
                    $this->error($e->getMessage());
                } catch (\Exception $e) {
                    $this->error($e->getMessage());
                }
                if ($result !== false) {
                    $this->success('新增成功');
                } else {
                    $this->error('未插入任何行');
                }
            }
            $this->error('参数不能为空');
        }
        $this->view->assign('data', [
            'name'      => '',
            'mark'      => '',
            'icon'      => '',
            'listorder' => 0,
            'status'    => 1,
        ]);
        return $this->fetch();
    }

    /**
     * 编辑：标识查重排除自身 id
     */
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
                if (isset($params['mark']) && ClassifyModel::where('mark', $params['mark'])->where('id', '<>', $id)->count()) {
                    $this->error('分类标识已存在，请更换');
                }
                $result = false;
                try {
                    $name     = str_replace("\\model\\", "\\validate\\", get_class($this->modelClass));
                    $validate = $this->modelSceneValidate ? $name . '.edit' : $name;
                    $this->validateFailException(true)->validate($params, $validate);
                    $result = $row->allowField(true)->save($params);
                } catch (ValidateException $e) {
                    $this->error($e->getMessage());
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
        $this->view->assign("data", $row);
        return $this->fetch();
    }

    /**
     * 删除：分类下仍有 Skill 时禁止删除（覆盖 Curd trait 的 del）
     */
    public function del()
    {
        $ids = $this->request->param('ids/a', null);
        if (empty($ids)) {
            $this->error('参数错误！');
        }
        if (!is_array($ids)) {
            $ids = array(0 => $ids);
        }
        $list  = $this->modelClass->where('id', 'in', $ids)->select();
        $marks = [];
        foreach ($list as $v) {
            $marks[] = $v['mark'];
        }
        if ($marks && SkillModel::where('classify', 'in', $marks)->count()) {
            $this->error('所选分类下仍有 Skill，请先调整这些 Skill 的分类后再删除');
        }
        $count = 0;
        try {
            foreach ($list as $v) {
                $count += $v->delete();
            }
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }
        if ($count) {
            $this->success('操作成功！');
        } else {
            $this->error('没有数据删除！');
        }
    }

    // multi 复用 Curd trait：白名单 status,listorder（列表开关与排序）
}