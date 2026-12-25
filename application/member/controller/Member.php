<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 会员管理
// +----------------------------------------------------------------------
namespace app\member\controller;

use app\common\controller\Adminbase;
use app\member\model\Member as Member_Model;
use app\member\model\MemberLoginlog;
use app\member\service\Blacklist;
use app\member\service\User;
use think\facade\Cookie;
use app\member\library\Token;
use think\Db; //如果有操作表要引入
use util\Random;

class Member extends Adminbase
{
    //初始化
    protected function initialize() {
        parent::initialize();
        $this->modelClass  = new Member_Model;
        $this->UserService = User::instance();
        $this->groupCache  = cache("Member_Group"); //会员模型
    }

    /**
     * 会员列表
     */
    public function index() {
		if ($this->request->isAjax()) {
			list($page, $limit, $where) = $this->buildTableParames();
			$_list = $this->modelClass->where($where)->order('id','desc')->page($page, $limit)->select();
			$total = $this->modelClass->where($where)->count();
			// 批量查询实名状态
			$uids = $_list->column('id');
			$realnameMap = [];
			if ($uids) {
				$realnameMap = Db::name('member_realname')->whereIn('uid', $uids)->column('status', 'uid') ?: [];
			}
			foreach ($_list as &$item) {
				$item['realname_status'] = isset($realnameMap[$item['id']]) ? $realnameMap[$item['id']] : 'not';
			}
			$result = array("code" => 0, "count" => $total, "data" => $_list);
			return json($result); 
		}
        return $this->fetch();
    }
	
	/**
     * 模拟会员登陆
     */
    public function login() {
		$userid = $this->request->param('id/d', 0); //要操作登陆的用户ID
		$userinfo = Member_Model::get($userid);
		$token = Random::uuid();
		Token::set($token, $userid, 3600);
		//登录成功的事件
		Cookie::set('uid', $userid, 3600);
        Cookie::set('token', $token, 3600);
		//echo '<pre>';Print_r($userid); echo '</pre>';exit();
		// 跳转登陆
		header('Location: /member');
		exit();
        return $this->fetch();
    }
	
    /**
     * 审核会员
     */
    public function userverify()
    {
        if ($this->request->isAjax()) {
            list($page, $limit, $where) = $this->buildTableParames();
            $_list                      = $this->modelClass->where($where)->where('status', 0)->page($page, $limit)->select();
            $total                      = $this->modelClass->where($where)->where('status', 0)->count();
            $result                     = array("code" => 0, "count" => $total, "data" => $_list);
            return json($result);

        }
        return $this->fetch();
    }

    /**
     * 会员增加
     */
    public function add()
    {
        if ($this->request->isPost()) {
            $data   = $this->request->post();
            $result = $this->validate($data, 'member');
            if (true !== $result) {
                return $this->error($result);
            }
            if ($this->UserService->userRegister($data['username'], $data['password'], $data['email'], 1, $data)) {
                $this->success("添加会员成功！", url("member/index"));
            } else {
                //$this->UserService->delete($memberinfo['userid']);
                $this->error($this->UserService->getError() ?: '添加会员失败！');
            }
        } else {
            foreach ($this->groupCache as $_key => $_value) {
                $groupCache[$_key] = $_value['name'];
            }
            $this->assign('groupCache', $groupCache);
            return $this->fetch();
        }
    }
	
    /**
     * 会员编辑
     */
    public function edit(){
		$_W = $this->_W;
        if ($this->request->isPost()) {
            $userid = $this->request->param('id/d', 0);
            $data   = $this->request->post();
            $result = $this->validate($data, 'member.edit');
            if (true !== $result) {
                return $this->error($result);
            }
            //获取用户信息
            $userinfo = Member_Model::get($userid);
            if (empty($userinfo)) {
                $this->error('该会员不存在！');
            }
            //修改基本资料
            if ($userinfo['username'] != $data['username'] || !empty($data['password']) || $userinfo['email'] != $data['email']) {
                $res = $this->modelClass->userEdit($userinfo['username'], '', $data['password'], $data['email'], 1);
                if (!$res) {
                    $this->error($this->modelClass->getError());
                }
            }
            unset($data['username'], $data['password'], $data['email']);
            //更新除基本资料外的其他信息
            if (false === $this->modelClass->allowField(true)->save($data, ['id' => $userid])) {
                $this->error('更新失败！');
            }
            $this->success("更新成功！", url("member/index"));

        } else {
            $userid = $this->request->param('id/d', 0);
            $data   = $this->modelClass->where(["id" => $userid])->find();
            if (empty($data)) {
                $this->error("该会员不存在！");
            }
            foreach ($this->groupCache as $_key => $_value) {
                $groupCache[$_key] = $_value['name'];
            }
			$this->assign('_W', $_W);
            $this->assign('groupCache', $groupCache);
            $this->assign("data", $data);
            return $this->fetch();
        }
    }

    /**
     * 将指定会员的实名信息、已绑定邮箱/手机号、最后登录IP加入黑名单
     */
    public function add_blacklist()
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式错误');
        }
        $uid = $this->request->param('id/d', 0);
        if ($uid <= 0) {
            $this->error('参数错误');
        }
        $result = Blacklist::addFromMember($uid);
        if (empty($result['ok'])) {
            $this->error(isset($result['msg']) ? $result['msg'] : '添加失败');
        }
        $this->success(isset($result['msg']) ? $result['msg'] : '已添加到黑名单');
    }
	
	// 会员提现结算信息
	public function edit_tixian(){
		$post   = $this->request->post();
		$userid = $this->request->param('id/d', 0);
		// 查实名信息表
		$member = Db::name('member')->where('id',$userid)->find();
		$member_sm = Db::name('member_realname')->where('uid',$userid)->find();
		// 查主表
		$tixian_set = Db::name('member_tixian_set')->where('uid',$userid)->find();
		// echo '<pre>';Print_r($userid); echo '</pre>';exit();
		if ($this->request->isPost()) {		
			$sql_data = [
				'status' => $post['status'], //审核
				'review_remarks' => $post['review_remarks'], //审核备注
			];
			$sql_up = Db::name('member_tixian_set')->where(["uid" => $userid])->update($sql_data);
			
			if ($sql_up) {
				$this->success("提交成功");
			}else{
				$this -> error('提交失败');
			}
		}
		$this->assign("data", $tixian_set);
		$this->assign("member", $member);
		$this->assign("member_sm", $member_sm);
		return $this->fetch();
	}
	
	/**
     * 修改会员密码
     */
    public function editmm()
    {
        if ($this->request->isPost()) {
            $userid = $this->request->param('id/d', 0);
            $data   = $this->request->post();
            $result = $this->validate($data, 'member.edit');
            if (true !== $result) {
                return $this->error($result);
            }
            //获取用户信息
            $userinfo = Member_Model::get($userid);
            if (empty($userinfo)) {
                $this->error('该会员不存在！');
            }
            //修改基本资料
            if ($userinfo['username'] != $data['username'] || !empty($data['password']) || $userinfo['email'] != $data['email']) {
                $res = $this->modelClass->userPw($userinfo['username'], '', $data['password'], 1);
                if (!$res) {
                    $this->error($this->modelClass->getError());
                }
            }
            unset($data['username'], $data['password'], $data['email']);
            //更新除基本资料外的其他信息
            if (false === $this->modelClass->allowField(true)->save($data, ['id' => $userid])) {
                $this->error('更新失败！');
            }
            $this->success("更新成功！", url("member/index"));

        } else {
            $userid = $this->request->param('id/d', 0);
            $data   = $this->modelClass->where(["id" => $userid])->find();
            if (empty($data)) {
                $this->error("该会员不存在！");
            }
            foreach ($this->groupCache as $_key => $_value) {
                $groupCache[$_key] = $_value['name'];
            }
            $this->assign('groupCache', $groupCache);
            $this->assign("data", $data);
            return $this->fetch();
        }
    }
	
	/**
     * 会员停用
     */
    public function status_mc(){
        $sid = $this->request->param('ids',0);
		$_G = $this->request->param(); //获取URL地址中的参数
		if ($this->request->isPost()) {
			$sqjg_add = Db::name('member')->where("id",$sid)->update(['status' => $_G['status']]);
			if ($sqjg_add) {
				$this->success("操作成功");
			}else{
				$this -> error('操作失败');
			}
		}else{
			$this->assign('_G',$_G);
			$this->assign('sid',$sid);
			return $this->fetch();
		}
    }
	
    /**
     * 会员删除
     */
    public function del()
    {
        $ids = $this->request->param('ids/a', null);
        if (empty($ids)) {
            $this->error('请选择需要删除的会员！');
        }
        if (!is_array($ids)) {
            $ids = array(0 => $ids);
        }
        foreach ($ids as $uid) {
            $this->UserService->delete($uid);
        }
        $this->success("删除成功！");
    }

    /**
     * 审核会员
     */
    public function pass()
    {
        $ids = $this->request->param('ids/a', null);
        if (empty($ids)) {
            $this->error('请选择需要审核的会员！');
        }
        if (!is_array($ids)) {
            $ids = array(0 => $ids);
        }
        foreach ($ids as $uid) {
            $info = Member_Model::where('id', $uid)->update(['status' => 1]);
        }
        $this->success("审核成功！");
    }
	
	// 黑名单
	public function blacklistsh() {
		$_W = $this->_W;
		$_G = $this->request->param(); //获取URL地址中的参数
		include_once ROOT_PATH."application/{$_W['module']}/controller/{$_W['controller']}/{$_W['action']}.php";
		
		// ajax请求
		if ($this->request->isAjax()) {
			return json($result); //输出数据
		}
		return $this->fetch("{$htmlmbmc}"); //模版文件
	}

	/**
	 * 会员登录日志
	 */
	public function loginlog() {
		if ($this->request->isAjax()) {
			list($page, $limit, $where) = $this->buildTableParames();
			$list = MemberLoginlog::where($where)
				->order('login_time', 'desc')
				->page($page, $limit)
				->select();
			$total = MemberLoginlog::where($where)->count();
			foreach ($list as &$item) {
				$item['login_time_str'] = date('Y-m-d H:i:s', $item['login_time']);
			}
			return json(['code' => 0, 'count' => $total, 'data' => $list]);
		}
		return $this->fetch();
	}

	/**
	 * 一键清理会员登录日志
	 *
	 * 纯日志表，无资金与待办任务依赖：General 计划任务本就按 90 天滚动清理，
	 * 这里只是给后台一个手动全量清理入口。清空后前台「常用登录城市」统计
	 * 会随新登录重新累积，异地登录判定读的是管理员表 last_login_region，不受影响。
	 */
	public function loginlog_clean() {
		$deleted = (int) MemberLoginlog::where('1', '1')->delete();
		$this->success('已清理 ' . $deleted . ' 条登录日志');
	}

	/**
	 * 实名认证管理（列表）
	 */
	public function auth() {
		if ($this->request->isAjax()) {
			list($page, $limit, $where) = $this->buildTableParames();
			// 关键词搜索（username/legal_name/mobile）
			$keyword = $this->request->param('keyword', '');
			$query = Db::name('member_realname');
			if ($keyword !== '') {
				$query->where(function($q) use ($keyword) {
					$q->whereLike('username', "%{$keyword}%")
					  ->whereOr('legal_name', 'like', "%{$keyword}%")
					  ->whereOr('mobile', 'like', "%{$keyword}%");
				});
			}
			// 状态筛选
			$status = $this->request->param('status', '');
			if ($status !== '' && in_array($status, ['not', 'submit', 'pass', 'fail'])) {
				$query->where('status', $status);
			}
			$total = $query->count();
			$_list = $query->order('id', 'desc')->page($page, $limit)->select();
			// 格式化时间和主体类型
			foreach ($_list as &$item) {
				$item['body_type_text'] = $item['body_type'] == 1 ? '企业' : '个人';
				$item['created_at_str'] = $item['created_at'] ? date('Y-m-d H:i', $item['created_at']) : '-';
				$item['updated_at_str'] = $item['updated_at'] ? date('Y-m-d H:i', $item['updated_at']) : '-';
			}
			$result = ['code' => 0, 'count' => $total, 'data' => $_list];
			return json($result);
		}
		return $this->fetch();
	}

	/**
	 * 实名审核（详情+状态修改）
	 */
	public function auth_edit() {
		$uid = $this->request->param('uid/d', 0);
		$member = Db::name('member')->where('id', $uid)->find();
		$record = Db::name('member_realname')->where('uid', $uid)->find();
		if (!$record) {
			$this->error('该用户暂无实名认证记录');
		}
		// 预格式化时间戳
		$record['created_at_str'] = $record['created_at'] ? date('Y-m-d H:i:s', $record['created_at']) : '-';
		$record['updated_at_str'] = $record['updated_at'] ? date('Y-m-d H:i:s', $record['updated_at']) : '-';

		if ($this->request->isPost()) {
			$newStatus = $this->request->post('status', '');
			if (!in_array($newStatus, ['pass', 'fail', 'submit', 'not'])) {
				$this->error('无效的状态值');
			}
			// 状态映射到 ischeck_shiming
			$statusMap = ['pass' => 9, 'submit' => 1, 'fail' => 4, 'not' => 0];
			$newCheckVal = isset($statusMap[$newStatus]) ? $statusMap[$newStatus] : 0;

			Db::name('member_realname')->where('uid', $uid)->update([
				'status'     => $newStatus,
				'updated_at' => time(),
			]);
			Db::name('member')->where('id', $uid)->update(['ischeck_shiming' => $newCheckVal]);
			$this->success('审核状态已更新');
		}

		$this->assign('member', $member);
		$this->assign('record', $record);
		return $this->fetch();
	}

	/**
	 * 删除实名认证记录
	 */
	public function auth_del() {
		$uid = $this->request->param('uid/d', 0);
		$record = Db::name('member_realname')->where('uid', $uid)->find();
		if (!$record) {
			$this->error('记录不存在');
		}
		Db::name('member_realname')->where('uid', $uid)->delete();
		Db::name('member')->where('id', $uid)->update(['ischeck_shiming' => 0]);
		$this->success('删除成功');
	}

}
