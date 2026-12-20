<?php

/*
版权所有：网程科技（http://www.phpwc.com/）
*/

namespace app\pay\controller;
use app\member\controller\MemberBase;
use app\pay\library\FundLog;
use app\pay\model\Account as Account_Model;
use app\pay\model\Payment as Payment_Model;
use app\pay\model\Spend as Spend_Model;
use think\Db; //如果有操作表要引入

class Tixian extends MemberBase {
	
	// 提现记录
	public function index() {
		if ($this->request->isAjax()) {
            $limit = $this->request->param('limit/d', 10);
            $page  = $this->request->param('page/d', 1);
			//$member_tixian = Db::name('member_tixian')->where('uid', $data['id'])->find();
            $_list  = Db::name('member_tixian')->where('uid', $this->auth->id)->page($page, $limit)->order('id DESC')->select();
            $total  = Db::name('member_tixian')->where('uid', $this->auth->id)->count();
            $result = array("code" => 0, "count" => $total, "data" => $_list);
            return json($result);
        } else {
			$seo = [
				'title' => "提现列表 - ", //SEO标题
				'keyword' => "", //SEO关键词
				'description' => "", //SEO描述
			];
			$this->assign([
				'_W' => $_W, //全局变量
				'_G' => $_G, //URL地址中的参数
				'SEO' => $seo, //SEO标题
			]);
            return $this->fetch(); //模版文件
        }
	}
	
	// 申请余额提现（仅支持 amount 余额，需余额>0 且已实名认证）
	public function amount_add() {
		$uid = $this->auth->id;
		$member = Db::name('member')->where('id', $uid)->find();
		$balance = (float) $member['amount'];
		$is_real = ($member['ischeck_shiming'] == 9); //已实名认证

		if ($this->request->isPost()) {
			// 1. 实名校验：提现必须已实名认证
			$member_realname = Db::name('member_realname')->where('uid', $uid)->where('status', 'pass')->find();
			if (!$is_real || !$member_realname) {
				$this->error('您尚未完成实名认证，请先完成实名认证后再申请提现。', '/member/realname/index');
			}
			// 2. 余额校验：余额必须大于 0 才可提现（返佣所得余额，无需充值订单）
			if ($balance <= 0) {
				$this->error('您当前余额为 0，暂无可提现的余额。');
			}
			// 3. 金额校验
			$applyAmount = (float) $this->request->post('amount', 0);
			if ($applyAmount <= 0) {
				$this->error('提现金额必须大于 0。');
			}
			if ($applyAmount > $balance) {
				$this->error('提现金额不能超过当前余额（' . number_format($balance, 2) . ' 元）。');
			}
			// 4. 幂等校验：已有待审核的余额提现申请时禁止重复提交（防止并发双开）
			$outTradeNo = \util\OrderNo::generate('TX');
			Db::startTrans();
			try {
				$pending = Db::name('member_tixian')->where('uid', $uid)->where('shenhe', 0)->lock(true)->value('id');
				if ($pending) {
					throw new \Exception('您已有待审核的提现申请，请等待审核完成后再提交。');
				}
				// 5. 扣减余额 + 写资金日志 + 写入提现记录（后台「提现管理」审核打款）
				$r = Db::name('member')->where('id', $uid)->setDec('amount', $applyAmount);
				if ($r === false || (int) $r === 0) {
					throw new \Exception('扣减余额失败');
				}
				FundLog::write($uid, FundLog::TYPE_AMOUNT, $applyAmount, FundLog::CATEGORY_REDUCE, '余额提现', '订单号：' . $outTradeNo, time());
				Db::name('member_tixian')->insert([
					'title'        => '余额提现',
					'uid'          => $uid,
					'username'     => $member['username'],
					'inputtime'    => time(),
					'status'       => 0, //等待打款
					'type'         => 0, //API转账（后台可改为手工）
					'mc_remarks'   => trim((string) $this->request->post('mc_remarks', '')),
					'amount'       => number_format($applyAmount, 2, '.', ''),
					'out_trade_no' => $outTradeNo,
					'shenhe'       => 0, //等待审核
					'shouxufei'    => 0,
				]);
				Db::commit();
			} catch (\Exception $e) {
				Db::rollback();
				$this->error($e->getMessage());
			}
			$this->success('提现申请已提交，请等待管理员审核。', '/pay/Tixian/index');
		}

		// GET 展示申请表单（不满足条件时模版页展示提示，不阻断页面渲染）
		$tixian_set = Db::name('member_tixian_set')->where('uid', $uid)->find();
		$seo = [
			'title' => "申请余额提现 - ", //SEO标题
			'keyword' => "", //SEO关键词
			'description' => "", //SEO描述
		];
		$this->assign([
			'_W' => $_W, //全局变量
			'_G' => $_G, //URL地址中的参数
			'SEO' => $seo, //SEO标题
			'member' => $member,
			'balance' => number_format($balance, 2, '.', ''),
			'is_real' => $is_real,
			'tixian_set' => $tixian_set,
		]);
		return $this->fetch(); //模版文件
	}
	
	// 查看提现详情
	public function add() {
		$id = $this->request->param('id/d', 0);
		// 归属校验：提现单是资金凭证，只能看自己的（index() 同样带 uid 条件，此处为漏项）
		$dt = Db::name('member_tixian')->where('id',$id)->where('uid',$this->auth->id)->find();
		if (empty($dt)) {
			$this->error('提现记录不存在');
			return;
		}
		$tixian_set = Db::name('member_tixian_set')->where('uid',$this->auth->id)->find();
		// 模版赋值
		$seo = [
			'title' => "提现详情 - ", //SEO标题
			'keyword' => "", //SEO关键词
			'description' => "", //SEO描述
		];
		$this->assign([
			'_W' => $_W, //全局变量
			'_G' => $_G, //URL地址中的参数
			'SEO' => $seo, //SEO标题
			'dt' => $dt,
			'tixian_set' => $tixian_set,
		]);
		return $this->fetch(); //模版文件
	}

	// 前台不提供删除：提现申请时余额已从 member.amount 扣走，用户自行物理删除
	// 等于「钱消失且无凭据」；审核不通过由后台处理，撤销需求走客服/后台
	// （pay/controller/admin/balance.php 仍保留后台删除能力）
	public function dele() {
		$this->error('提现记录不可删除，如需撤销请联系客服');
	}
}