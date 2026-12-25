<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | Skill管理（后台）
// +----------------------------------------------------------------------
namespace app\skill\controller;

use app\common\controller\Adminbase;
use app\skill\model\Skill as SkillModel;
use app\skill\model\Classify as ClassifyModel;
use app\skill\service\Package;
use app\skill\service\SkillSyncService;
use think\exception\ValidateException;

class Skill extends Adminbase
{
    protected function initialize()
    {
        parent::initialize();
        $this->modelClass        = new SkillModel;
        $this->modelValidate     = true;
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
            $order = $this->request->param("order/s", "DESC");
            $sort  = $this->request->param("sort", !empty($this->modelClass) && $this->modelClass->getPk() ? $this->modelClass->getPk() : 'id');

            // 筛选条件：状态 / 关键词（名称或标识）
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
            $classify = $this->request->get('classify', '');
            if ($classify !== '') {
                $where[] = ['classify', '=', $classify];
            }

            $count = $this->modelClass->where($where)->order($sort, $order)->count();
            $list  = $this->modelClass->where($where)->order($sort, $order)->page($page, $limit)->select();

            // 分类名称映射（列表展示用）
            $cmap = ClassifyModel::column('name', 'mark');
            foreach ($list as &$v) {
                $v['classify_name'] = isset($cmap[$v['classify']]) ? $cmap[$v['classify']] : '';
            }
            unset($v);

            return json(["code" => 0, 'count' => $count, 'data' => $list]);
        }
        $this->view->assign('classifyList', ClassifyModel::where('status', 1)->order('listorder asc, id asc')->select());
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
                // version 只由发布/同步工具写入，后台不接受手工提交
                unset($params['version']);
                // 标识唯一性（格式由验证器校验）
                if (isset($params['mark']) && SkillModel::where('mark', $params['mark'])->count()) {
                    $this->error('Skill 标识已存在，请更换');
                }
                $this->checkTags($params);
                // 対客安装标识：本地生成 {system_mark}-{mark}；system_mark 未配置属异常态，
                // fail-loud 拒绝保存（不产生空 skill_mark 破坏対客契约）
                try {
                    $params['skill_mark'] = SkillSyncService::localSkillMark((string) ($params['mark'] ?? ''));
                } catch (\Exception $e) {
                    $this->error($e->getMessage());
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
                    // 先建表记录，再创建空包目录（包内容由技能包维护人上传）
                    if (!Package::ensureDir($params['mark'])) {
                        $this->error('记录已保存，但包目录创建失败，请检查 application/skill/script 目录写权限');
                    }
                    $this->success('新增成功');
                } else {
                    $this->error('未插入任何行');
                }
            }
            $this->error('参数不能为空');
        }
        // 新增表单默认值（与编辑共用 form 局部模板）
        $this->view->assign('data', [
            'name'            => '',
            'mark'            => '',
            'version'         => '',
            'description'     => '',
            'icon'            => '',
            'need_key'        => 0,
            'tags'            => '',
            'classify'        => '',
            'content'         => '',
            'prompt_array'    => '',
            'related_apis'    => '',
            'seo_title'       => '',
            'seo_keywords'    => '',
            'seo_description' => '',
            'listorder'       => 0,
            'status'          => 1,
        ]);
        $this->view->assign('promptText', '');
        $this->view->assign('pkgHas', false);
        $this->view->assign('pkgVersion', '');
        $this->view->assign('pkgConsistent', false);
        $this->view->assign('classifyList', ClassifyModel::where('status', 1)->order('listorder asc, id asc')->select());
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
                // version 只由发布/同步工具写入，后台不接受手工提交
                unset($params['version']);
                // 标识唯一性（排除自身）
                if (isset($params['mark']) && SkillModel::where('mark', $params['mark'])->where('id', '<>', $id)->count()) {
                    $this->error('Skill 标识已存在，请更换');
                }
                $this->checkTags($params);
                // 対客安装标识：本地生成 {system_mark}-{mark}；mark 变更时随之重算；
                // system_mark 未配置属异常态，fail-loud 拒绝保存
                try {
                    $params['skill_mark'] = SkillSyncService::localSkillMark((string) ($params['mark'] ?? ''));
                } catch (\Exception $e) {
                    $this->error($e->getMessage());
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
        // 技能包状态：只读展示（包内 manifest 版本与库内 version 一致性告警）
        $mark    = (string) ($row['mark'] ?? '');
        $hasPkg  = $mark !== '' && Package::hasPackage($mark);
        $pkgVer  = $hasPkg ? Package::manifestVersion($mark) : '';
        $curVer  = trim((string) ($row['version'] ?? ''));
        $this->view->assign('pkgHas', $hasPkg);
        $this->view->assign('pkgVersion', $pkgVer);
        $this->view->assign('pkgConsistent', $hasPkg && $curVer !== '' && $pkgVer === $curVer);
        // 提示词用例按问答对回填（模型 prompt_arr 追加属性已解码 JSON → 空行分块文本）
        $this->view->assign('promptText', $this->promptsToText($row['prompt_arr']));
        $this->view->assign('classifyList', ClassifyModel::where('status', 1)->order('listorder asc, id asc')->select());
        return $this->fetch();
    }

    /**
     * 删除：移除记录并递归删除对应 {mark} 包目录（覆盖 Curd trait 的 del）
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
        $count = 0;
        try {
            foreach ($list as $v) {
                $count += $v->delete();
                Package::removeDir($v['mark']);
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

    /**
     * 问答对列表 → 后台编辑文本（空行分块；每块首行 prompt、次行 agent）
     */
    protected function promptsToText($items)
    {
        $blocks = [];
        foreach ((array) $items as $it) {
            $p = is_array($it) ? trim((string) ($it['prompt'] ?? '')) : trim((string) $it);
            $a = is_array($it) ? trim((string) ($it['agent'] ?? '')) : '';
            if ($p === '') {
                continue;
            }
            $blocks[] = $a !== '' ? $p . "\n" . $a : $p;
        }
        return implode("\n\n", $blocks);
    }

    /**
     * 标签数量校验：逗号分隔最多 6 个
     */
    protected function checkTags($params)
    {
        if (!isset($params['tags']) || $params['tags'] === '') {
            return;
        }
        $tags = array_filter(array_map('trim', explode(',', (string) $params['tags'])), 'strlen');
        if (count($tags) > 6) {
            $this->error('标签最多 6 个，当前 ' . count($tags) . ' 个');
        }
        foreach ($tags as $t) {
            if (mb_strlen($t) > 20) {
                $this->error('单个标签不能超过 20 字：' . $t);
            }
        }
    }
}