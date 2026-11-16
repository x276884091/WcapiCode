<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 评论管理
// +----------------------------------------------------------------------
namespace app\comments\controller;

use app\admin\model\Module as Module_Model;
use app\comments\model\Comments as Comments_Model;
use app\common\controller\Adminbase;
use think\Db;

class Comments extends Adminbase
{

    protected function initialize()
    {
        parent::initialize();
        $this->modelClass = new Comments_Model;
    }

    //显示全部评论
    public function index()
    {
        if ($this->request->isAjax()) {
            list($page, $limit, $where) = $this->buildTableParames();
            $total                      = $this->modelClass->where($where)->where('approved', 1)->count();
            $list                       = $this->modelClass->page($page, $limit)->where($where)->where('approved', 1)->withAttr('create_time', function ($value, $data) {
                return date('Y-m-d H:i:s', $value);
            })->order('id', 'desc')->select()->toArray();
            // 通过 comment_id (格式 c-{catid}-{id}) 查询文章标题
            $list = $this->_fillArticleTitles($list);
            $result = array("code" => 0, "count" => $total, "data" => $list);
            return json($result);
        } else {
            return $this->fetch();
        }
    }

    //待审核评论列表
    public function check()
    {
        if ($this->request->isAjax()) {
            list($page, $limit, $where) = $this->buildTableParames();
            $total                      = $this->modelClass->where($where)->where('approved', 0)->count();
            $list                       = $this->modelClass->page($page, $limit)->where($where)->where('approved', 0)->order('id', 'desc')->withAttr('create_time', function ($value, $data) {
                return date('Y-m-d H:i:s', $value);
            })->select()->toArray();
            $list = $this->_fillArticleTitles($list);
            $result = array("code" => 0, "count" => $total, "data" => $list);
            return json($result);
        } else {
            return $this->fetch();
        }
    }

    /**
     * 根据 comment_id 查询文章标题，同时附加 _catid/_aid 用于前端跳转
     */
    private function _fillArticleTitles($list)
    {
        foreach ($list as &$v) {
            $v['_catid'] = 0;
            $v['_aid']   = 0;
            if (empty($v['comment_id'])) {
                continue;
            }
            // comment_id 格式: "c-{catid}-{id}"
            $parts = explode('-', $v['comment_id']);
            if (count($parts) < 3 || $parts[0] !== 'c') {
                continue;
            }
            $catid = (int)$parts[1];
            $aid   = (int)$parts[2];
            $v['_catid'] = $catid;
            $v['_aid']   = $aid;
            // 查标题（缓存兜底，避免同文章重复查）
            $modelid   = getCategory($catid, 'modelid');
            $tablename = $modelid ? ucwords(getModel($modelid, 'tablename')) : '';
            if ($modelid && $tablename) {
                $article = Db::name($tablename)->where('id', $aid)->field('title')->find();
                $v['title'] = isset($article['title']) ? $article['title'] : '';
            }
        }
        unset($v);
        return $list;
    }

    //评论编辑
    public function edit()
    {
        $id  = $this->request->param('id/d', 0);
        $row = $this->modelClass->get($id);
        if (!$row) {
            $this->error('记录未找到');
        }
        if ($this->request->isPost()) {
            $params = $this->request->post();
            // 移除主键和纯展示字段
            unset($params['id'], $params['_article_title']);
            if ($params) {
                $result = $row->allowField(true)->save($params);
                if ($result !== false) {
                    $this->success('修改成功');
                } else {
                    $this->error('未更新任何行');
                }
            }
            $this->error('参数不能为空');
        }
        // GET: 查询文章标题
        $row['_article_title'] = '';
        if (!empty($row['comment_id'])) {
            $parts = explode('-', $row['comment_id']);
            if (count($parts) >= 3 && $parts[0] === 'c') {
                $catid   = (int)$parts[1];
                $aid     = (int)$parts[2];
                $modelid = getCategory($catid, 'modelid');
                $tablename = $modelid ? ucwords(getModel($modelid, 'tablename')) : '';
                if ($modelid && $tablename) {
                    $article = Db::name($tablename)->where('id', $aid)->field('title')->find();
                    $row['_article_title'] = isset($article['title']) ? $article['title'] : '';
                }
            }
        }
        $this->view->assign("data", $row);
        return $this->fetch();
    }

    //删除评论
    public function del()
    {
        $ids = $this->request->param('ids/a', null);
        if (empty($ids)) {
            $this->error('参数错误！');
        }
        if (false !== $this->modelClass->deleteComments($ids)) {
            $this->success("评论删除成功！");
        } else {
            $this->error("评论删除失败！");
        }
    }

    //垃圾评论也就是取消审核
    public function spamcomment()
    {
        $id = $this->request->param('id/d', 0);
        if (!$id) {
            $this->error("参数有误！");
        }
        $r = $this->modelClass->where("id", $id)->find();
        if ($r) {
            $approved = ((int) $r['approved'] == 1) ? 0 : 1;
            if (false !== $this->modelClass->checkComments($id, $approved)) {
                if ($approved) {
                    $this->success("评论审核成功！");
                } else {
                    $this->success("评论取消审核成功！");
                }
            } else {
                $this->error('操作失败！');
            }
        } else {
            $this->error("该评论不存在！");
        }
    }

    //评论配置
    public function config()
    {
        if ($this->request->isPost()) {
            $setting         = $this->request->param('setting/a');
            $data['setting'] = serialize($setting);
            if (Module_Model::update($data, ['module' => 'comments'])) {
                // 保存后刷新前台评论配置缓存
                model('comments/Comments')->comments_cache();
                $this->success("更新成功！");
            } else {
                $this->success("更新失败！");
            }
        } else {
            $setting = Module_Model::where('module', 'comments')->value("setting");
            $this->assign("setting", unserialize($setting));
            return $this->fetch();
        }
    }
}
