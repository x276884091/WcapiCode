<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 短信息后台管理
// +----------------------------------------------------------------------
namespace app\message\controller;

use app\member\controller\MemberBase;
use app\member\model\Member as Member_Model;
use app\message\model\Message as Message_Model;
use app\message\model\MessageData as MessageData_Model;
use app\message\model\MessageGroup as MessageGroup_Model;
use think\Db;
use think\facade\Config;

class Index extends MemberBase
{
    //初始化
    protected function initialize() {
        parent::initialize();
        $this->groupCache = cache("Member_Group"); //会员模型
    }

    //发送消息
    public function send()
    {
        if ($this->request->isPost()) {
            //判断当前会员，是否可发，短消息．
            $this->messagecheck($this->auth->id);
            $data = $this->request->post('info/a');
            //验证码
            if (!captcha_check($this->request->post('verify/s', ''))) {
                $this->error('验证码输入错误！');
                return false;
            }
            $data['send_from'] = $this->auth->username;
            $result = $this->validate($data, 'message');
            if (true !== $result) {
                return $this->error($result);
            }
            if ($data['send_to'] == $this->auth->username) {
                return $this->error('不能发给自己');
            }
            if (!Member_Model::getByUsername($data['send_to'])) {
                return $this->error('用户不存在');
            }
            if (Message_Model::create($data)) {
                $this->success('发送成功！', url('outbox'));
            } else {
                $this->error('发送失败！');
            }
        } else {
			$seo['title'] = "发送消息 - 短消息 - ";
			$this->assign('SEO',$seo);
            return $this->fetch('/send');
        }
    }

    //查看短消息
    public function read()
    {
        $messageid = $this->request->param('id/d', 0);
        empty($messageid) && $this->error('参数不能为空！');
        $info = Message_Model::where([
            'id' => $messageid,
            'send_to' => $this->auth->username,
        ])->findOrEmpty();

        empty($info) && $this->error('你查看的信息不存在！');
        if (0 == $info['status']) {
            $info->status = 1;
            $info->save();
        }
        $this->assign("info", $info);
		$seo['title'] = "查看短消息 - 短消息 - ";
		$this->assign('SEO',$seo);
        return $this->fetch('/read');

    }

    //查看自己发的短消息
    public function read_only()
    {
        $messageid = $this->request->param('id/d', 0);
        empty($messageid) && $this->error('参数不能为空！');
        $info = Message_Model::where([
            'id' => $messageid,
            'send_from' => $this->auth->username,
        ])->find();
        empty($info) && $this->error('你查看的信息不存在！');
        $this->assign("info", $info);
		$seo['title'] = "查看已发送消息 - 短消息 - ";
		$this->assign('SEO',$seo);
        return $this->fetch('/read');

    }

    //系统消息列表
    public function group()
    {
        if ($this->request->isAjax()) {
            $limit = $this->request->param('limit/d', 10);
            $page = $this->request->param('page/d', 1);
            $_list = MessageGroup_Model::page($page, $limit)->order('id DESC')->select();
            $total = MessageGroup_Model::count();

            // 未读已读判断：注册之前发送的系统消息一律视为已读，不打扰新用户
            $regTime = (int) Db::name('member')->where('id', $this->auth->id)->value('reg_time');
            foreach ($_list as $key => $val) {
                if ((int) $val['create_time'] < $regTime) {
                    $_list[$key]['isread'] = 1;
                    continue;
                }
                $d = MessageData_Model::where(array('userid' => $this->auth->id, 'group_message_id' => $val['id']))->find();
                if (!$d) {
                    $_list[$key]['isread'] = 0;
                } else {
                    $_list[$key]['isread'] = 1;
                }
            }
            $result = array("code" => 0, "count" => $total, "data" => $_list);
            return json($result);
        }
		$seo['title'] = "系统消息列表 - 短消息 - ";
		$this->assign('SEO',$seo);
        return $this->fetch('/group');
    }

    /**
     * 获取当前会员未读的最新 N 条系统消息（默认 2 条）
     * 用于会员中心首页右下角弹窗提示
     */
    public function unread()
    {
        $limit = $this->request->param('limit/d', 2);
        $limit = $limit > 0 && $limit <= 10 ? $limit : 2;
        // 已读的 group_message_id 列表
        $readIds = MessageData_Model::where('userid', $this->auth->id)->column('group_message_id');
        // 注册之前发出的系统消息默认视为已读，不进弹窗提示
        // 直接查 DB 拿 reg_time，避免 auth 对象魔术方法/缓存干扰
        $regTime = (int) Db::name('member')->where('id', $this->auth->id)->value('reg_time');
        $query = MessageGroup_Model::where('create_time', '>=', $regTime)->order('id DESC');
        if (!empty($readIds)) {
            $query->where('id', 'NOT IN', $readIds);
        }
        $list = $query->limit($limit)->select();
        $data = [];
        foreach ($list as $item) {
            $data[] = [
                'id'          => $item['id'],
                'subject'     => $item['subject'],
                'content'     => $item['content'],
                'url'         => isset($item['url']) ? $item['url'] : '',
                'create_time' => $item['create_time'],
            ];
        }
        return json(['code' => 0, 'data' => $data]);
    }

    /**
     * 标记系统消息为已读（仅插入 message_data 的访问记录，不跳转）
     */
    public function mark_read()
    {
        $groupid = $this->request->param('id/d', 0);
        if (empty($groupid)) {
            return json(['code' => 1, 'msg' => '参数错误']);
        }
        $info = MessageGroup_Model::get($groupid);
        if (!$info) {
            return json(['code' => 1, 'msg' => '系统消息不存在']);
        }
        $check = MessageData_Model::where(['userid' => $this->auth->id, 'group_message_id' => $groupid])->find();
        if (!$check) {
            MessageData_Model::create([
                'userid'           => $this->auth->id,
                'group_message_id' => $groupid,
            ]);
        }
        return json(['code' => 0, 'msg' => 'ok']);
    }

    //查看系统消息
    public function read_group()
    {
        $groupid = $this->request->param('id/d', 0);
        empty($groupid) && $this->error('参数不能为空！');
        $info = MessageGroup_Model::get($groupid);
        if (!$info) {
            $this->error('系统消息不存在！');
        }
        //检查查看表是否有记录,无则向message_data 插入浏览记录
        $check = MessageData_Model::where(['userid' => $this->auth->id, 'group_message_id' => $groupid])->find();
        if (!$check) {
            MessageData_Model::create([
                'userid' => $this->auth->id,
                'group_message_id' => $groupid,
            ]);
        }
		$seo['title'] = "查看系统消息 - 短消息 - ";
		$this->assign('SEO',$seo);
        $this->assign("info", $info);
        return $this->fetch('/read');
    }

    //收件箱列表
    public function inbox()
    {
        if ($this->request->isAjax()) {
            $limit = $this->request->param('limit/d', 10);
            $page = $this->request->param('page/d', 1);
            $_list = Message_Model::where('send_to', $this->auth->username)->page($page, $limit)->order('id DESC')->select();
            $total = Message_Model::where('send_to', $this->auth->username)->count();
            $result = array("code" => 0, "count" => $total, "data" => $_list);
            return json($result);
        }
		$seo['title'] = "收件箱 - 短消息 - ";
		$this->assign('SEO',$seo);
        return $this->fetch('/inbox');
    }

    //发件箱列表
    public function outbox()
    {
        if ($this->request->isAjax()) {
            $limit = $this->request->param('limit/d', 10);
            $page = $this->request->param('page/d', 1);
            $_list = Message_Model::where('send_from', $this->auth->username)->page($page, $limit)->order('id DESC')->select();
            $total = Message_Model::where('send_from', $this->auth->username)->count();
            $result = array("code" => 0, "count" => $total, "data" => $_list);
            return json($result);
        }
		$seo['title'] = "发件箱 - 短消息 - ";
		$this->assign('SEO',$seo);
        return $this->fetch('/outbox');
    }
	
	/**
     * 删除短消息
     */
    public function dele() {
        $id = $this->request->param('id/d', 0);
		// 归属校验：收件箱(inbox)与发件箱(outbox)共用本方法，必须「收 or 发」都算本人，
		// 只判 send_to 会导致发件箱删不掉；同文件 read()/read_only() 均有归属条件，此处为漏项
		$username = $this->auth->username;
		$res = Message_Model::where('id', $id)
			->where(function ($query) use ($username) {
				$query->where('send_to', $username)->whereOr('send_from', $username);
			})->delete();
		// delete() 未命中任何行时返回 0，旧判据 $res !== false 会把「一条没删到」也报成成功
        if ($res > 0) {
            $this->success('删除成功！');
        } else {
            $this->error('消息不存在或无权删除！');
        }
    }

    /**
     *
     * 检查当前用户短消息相关权限
     * @param  $userid 用户ID
     */
    public function messagecheck($userid)
    {
        if ($this->groupCache[$this->auth->groupid]['allowsendmessage'] == 0) {
            $this->error("对不起你没有权限发短消息！");
        } else {
            //判断是否到限定条数
            $num = Message_Model::where('send_from', $this->auth->username)->count();
            if ($num >= $this->groupCache[$this->auth->groupid]['allowmessage']) {
                $this->error('你的短消息条数已达最大值!');
            }
        }
    }

}
