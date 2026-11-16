<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 短信息后台管理
// +----------------------------------------------------------------------
namespace app\message\controller;

use app\common\controller\Adminbase;
use app\member\model\Member as MemberModel;
use app\message\model\Message as MessageModel;
use app\message\model\MessageGroup as MessageGroupModel;

class Message extends Adminbase
{
    //初始化
    protected function initialize()
    {
        parent::initialize();
        $this->groupCache        = cache("Member_Group"); //会员模型
        $this->modelClass        = new MessageModel;
        $this->MessageGroupModel = new MessageGroupModel;
    }

    /**
     * 群发消息管理  ...
     */
    public function group()
    {
        if ($this->request->isAjax()) {

            list($page, $limit, $where) = $this->buildTableParames();
            $_list                      = $this->MessageGroupModel->where($where)->page($page, $limit)->select();
            foreach ($_list as $k => $v) {
                $_list[$k]['groupname'] = $this->groupCache[$v['groupid']]['name'];
            }
            $total  = $this->MessageGroupModel->where($where)->count();
            $result = array("code" => 0, "count" => $total, "data" => $_list);
            return json($result);
        }
        return $this->fetch();
    }

    /**
     * 管理按组或角色 群发消息（同时支持新增与编辑）
     * GET ?id=X 编辑现有记录；GET 无参为新增
     * POST 携带 info[id] 为更新，否则为新增
     */
    public function message_send()
    {
        if ($this->request->isPost()) {
            $data   = $this->request->post('info/a');
            $result = $this->validate($data, 'message_group');
            if (true !== $result) {
                return $this->error($result);
            }
            if (!empty($data['id'])) {
                // 编辑更新
                $info = $this->MessageGroupModel->where('id', $data['id'])->find();
                if (!$info) {
                    $this->error('该消息不存在！');
                }
                if ($info->allowField(true)->save($data) !== false) {
                    $this->success('修改成功！');
                } else {
                    $this->error('修改失败！');
                }
            } else {
                if ($this->MessageGroupModel->allowField(true)->save($data)) {
                    $this->success('发送成功！');
                } else {
                    $this->error('发送失败！');
                }
            }

        } else {
            foreach ($this->groupCache as $g) {
                $groupCache[$g['id']] = $g['name'];
            }
            $this->assign("Member_group", $groupCache);
            // 编辑模式：加载现有记录
            $id = $this->request->param('id/d', 0);
            $info = [];
            if ($id) {
                $info = $this->MessageGroupModel->where('id', $id)->find();
                if (!$info) {
                    $this->error('该消息不存在！');
                }
            }
            $this->assign('info', $info);
            return $this->fetch();
        }

    }

    /**
     * 发消息
     */
    public function send_one()
    {
        if ($this->request->isPost()) {
            $data              = $this->request->post('info/a');
            $data['send_from'] = $this->auth->username;
            $result            = $this->validate($data, 'message');
            if (true !== $result) {
                return $this->error($result);
            }
            /*if ($data['send_from'] == $this->_userinfo['username']) {
            return $this->error('不能发给自己');
            }*/
            if (!MemberModel::getByUsername($data['send_to'])) {
                return $this->error('用户不存在');
            }
            if ($this->modelClass->allowField(true)->save($data)) {
                $this->success('发送成功！');
            } else {
                $this->error('发送失败！');
            }

        } else {
            return $this->fetch();
        }
    }

    /**
     * 删除短消息
     */
    public function delete()
    {
        $ids = $this->request->param('ids/a');
        empty($ids) && $this->error('参数错误！');
        if (!is_array($ids)) {
            $ids = array($ids);
        }
        $res = $this->modelClass->where('id', 'in', $ids)->delete();
        if ($res !== false) {
            $this->success('删除成功！');
        } else {
            $this->error('删除失败！');
        }
    }

    /**
     * 删除系统 短消息
     * @param   intval  $sid
     */
    public function delete_group()
    {
        $ids = $this->request->param('ids/a');
        empty($ids) && $this->error('参数错误！');
        if (!is_array($ids)) {
            $ids = array($ids);
        }
        $res = $this->MessageGroupModel->where('id', 'in', $ids)->delete();
        if ($res !== false) {
            $this->success('删除成功！');
        } else {
            $this->error('删除失败！');
        }
    }

}
