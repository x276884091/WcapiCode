<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// +----------------------------------------------------------------------
// | Author: phpwc
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 公众号自动回复管理（关注 + 关键词）
// +----------------------------------------------------------------------
namespace app\wechatgzh\controller;

use app\common\controller\Adminbase;
use app\wechatgzh\model\Reply as Reply_Model;

class Reply extends Adminbase
{
    /**
     * @var Reply_Model
     */
    protected $modelClass;

    protected function initialize()
    {
        parent::initialize();
        $this->modelClass = new Reply_Model;
    }

    /**
     * 列表
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            $page  = $this->request->param('page/d', 1);
            $limit = $this->request->param('limit/d', 20);
            $type  = $this->request->param('type', '');
            $where = [];
            if (in_array($type, ['subscribe', 'keyword'])) {
                $where['type'] = $type;
            }
            $count = $this->modelClass->where($where)->count();
            $list  = $this->modelClass->where($where)
                ->order(['listorder' => 'asc', 'id' => 'desc'])
                ->page($page, $limit)
                ->select();
            return json(['code' => 0, 'msg' => '', 'count' => $count, 'data' => $list]);
        }
        return $this->fetch();
    }

    /**
     * 新增
     */
    public function add()
    {
        if ($this->request->isPost()) {
            $data = $this->request->post('row/a');
            $data['type']       = in_array($data['type'] ?? '', ['subscribe', 'keyword']) ? $data['type'] : 'keyword';
            $data['reply_type'] = in_array($data['reply_type'] ?? '', ['text', 'news', 'image', 'voice']) ? $data['reply_type'] : 'text';
            $data['match_mode'] = in_array(intval($data['match_mode'] ?? 1), [1, 2]) ? intval($data['match_mode']) : 1;
            $data['status']     = isset($data['status']) ? intval($data['status']) : 1;
            $data['listorder']  = isset($data['listorder']) ? intval($data['listorder']) : 0;
            if ($data['type'] === 'keyword' && empty($data['keyword'])) {
                $this->error('关键词不能为空！');
            }
            if (empty($data['content'])) {
                $this->error('回复内容不能为空！');
            }
            if ($this->modelClass->save($data)) {
                $this->success('添加成功！', url('reply/index'));
            } else {
                $this->error('添加失败！');
            }
        }
        return $this->fetch();
    }

    /**
     * 编辑
     */
    public function edit()
    {
        $id  = $this->request->param('id/d', 0);
        $row = $this->modelClass->get($id);
        if (!$row) {
            $this->error('记录未找到');
        }
        if ($this->request->isPost()) {
            $data = $this->request->post('row/a');
            $data['type']       = in_array($data['type'] ?? '', ['subscribe', 'keyword']) ? $data['type'] : 'keyword';
            $data['reply_type'] = in_array($data['reply_type'] ?? '', ['text', 'news', 'image', 'voice']) ? $data['reply_type'] : 'text';
            $data['match_mode'] = in_array(intval($data['match_mode'] ?? 1), [1, 2]) ? intval($data['match_mode']) : 1;
            $data['status']     = isset($data['status']) ? intval($data['status']) : 0;
            $data['listorder']  = isset($data['listorder']) ? intval($data['listorder']) : 0;
            if ($data['type'] === 'keyword' && empty($data['keyword'])) {
                $this->error('关键词不能为空！');
            }
            if ($this->modelClass->where('id', $id)->update($data)) {
                $this->success('修改成功！', url('reply/index'));
            } else {
                $this->error('修改失败！');
            }
        }
        $this->assign('data', $row);
        return $this->fetch();
    }

    /**
     * 删除
     */
    public function del()
    {
        $id = $this->request->param('id/d', 0);
        if ($id <= 0) {
            $this->error('参数错误');
        }
        if ($this->modelClass->where('id', $id)->delete()) {
            $this->success('删除成功');
        } else {
            $this->error('删除失败');
        }
    }
}
