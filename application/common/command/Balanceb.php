<?php

/*
#!/bin/bash
cd /www/wwwroot/pay.example.com
php think Balanceb
*/

namespace app\common\command;
use think\console\Command; // 引入ThinkPHP Console Command 类
use think\console\Input;
use think\console\Output;
use think\Db;

class Balanceb extends Command {
	
	// 配置命令名称和描述
    protected function configure() {
        $this->setName('Balanceb')->setDescription('根据提现记录表自动打款');
    }
	
	// 执行命令逻辑
	protected function execute(Input $input, Output $output) {
		$this->implement($output); // 根据提现记录表自动打款
    }

	/**
	 * 自动打款主流程
	 * @param Output $output
	 */
	protected function implement(Output $output) {
		// 查表：未打款(status<>1) 且已审核通过(shenhe=1) 且非处理中(api_status<>2) 的提现记录
		$biao = Db::name('member_tixian')
			->where('status', '<>', 1)
			->where('shenhe', 1)
			->where(function ($q) {
				$q->whereNull('api_status')->whereOr('api_status', '<>', 2);
			})
			->order('id', 'asc')
			->select();

		$total     = count($biao);
		$countercg = 0; // 成功计数
		$counterf  = 0; // 失败计数
		$counters  = 0; // 跳过计数
		$output->writeln("[Balanceb] 待处理提现记录：{$total} 条");

		foreach ($biao as $data) {
			try {
				$tixianSet = Db::name('member_tixian_set')->where('uid', $data['uid'])->find();
				if (empty($tixianSet)) {
					Db::name('member_tixian')->where('id', $data['id'])->update([
						'api_status' => 0,
						'api_msg'    => '收款人未配置提现账号',
					]);
					$counters++;
					continue;
				}

				// 必要字段校验：金额、账号、姓名缺一则跳过
				$amount    = floatval($data['amount'] ?? 0);
				$account   = trim((string)($tixianSet['account'] ?? ''));
				$real_name = trim((string)($tixianSet['name'] ?? ''));
				if ($amount <= 0 || $account === '' || $real_name === '') {
					$miss = [];
					if ($amount <= 0)      $miss[] = '转账金额';
					if ($account === '')   $miss[] = '收款人账号';
					if ($real_name === '') $miss[] = '收款人姓名';
					Db::name('member_tixian')->where('id', $data['id'])->update([
						'api_status' => 0,
						'api_msg'    => '缺少必要参数：' . implode('、', $miss),
					]);
					$counters++;
					continue;
				}

				// 乐观锁占位：避免并发/重扫导致重复打款
				$lockRows = Db::name('member_tixian')
					->where('id', $data['id'])
					->where(function ($q) {
						$q->whereNull('api_status')->whereOr('api_status', '<>', 2);
					})
					->update(['api_status' => 2, 'api_msg' => '处理中']);
				if ($lockRows <= 0) {
					$counters++;
					continue; // 已被其它进程占用
				}

				// 幂等单号：同一提现记录每次都用相同单号，第三方接口会幂等返回，杜绝重复打款
				$out_biz_no = 'TX' . $data['id'];

				// 组装统一转账参数
				$zz = [
					'type'       => $tixianSet['type'] == 1 ? 'wechat' : 'alipay', // 1=微信 0=支付宝
					'account'    => $account,        // 收款人账号
					'amount'     => $amount,         // 转账金额
					'real_name'  => $real_name,      // 收款人真实姓名
					'remark'     => '佣金自动结算',  // 内部备注
					'out_biz_no' => $out_biz_no,     // 幂等单号
				];

				// 调用公共转账服务
				$result = \app\common\library\TransferService::transfer($zz);

				if (!empty($result['status']) && $result['status'] == 1) {
					// 成功
					Db::name('member_tixian')->where('id', $data['id'])->update([
						'status'      => 1,
						'api_status'  => 1,
						'api_msg'     => $result['msg'] ?? '转账成功',
						'api_orderid' => $result['order_id'] ?? '',
					]);
					$countercg++;
					$output->writeln("  ✓ id={$data['id']} 单号={$out_biz_no} 平台单号=" . ($result['order_id'] ?? ''));
				} else {
					// 失败：释放占位回到可重试态(api_status=0)
					Db::name('member_tixian')->where('id', $data['id'])->update([
						'api_status' => 0,
						'api_msg'    => $result['msg'] ?? '转账失败',
					]);
					$counterf++;
					$output->writeln("  ✗ id={$data['id']} 失败：" . ($result['msg'] ?? ''));
				}
			} catch (\Throwable $e) {
				// 单笔异常隔离：占位回滚便于下轮重试
				Db::name('member_tixian')->where('id', $data['id'])->update([
					'api_status' => 0,
					'api_msg'    => '执行异常：' . mb_substr($e->getMessage(), 0, 200),
				]);
				$counterf++;
				\think\facade\Log::error("[Balanceb] id={$data['id']} 异常：" . $e->getMessage());
				$output->writeln("  ! id={$data['id']} 异常：" . $e->getMessage());
			}
		}

		$output->writeln("[Balanceb] 完成：成功 {$countercg}，失败 {$counterf}，跳过 {$counters}，合计 {$total}");
    }
}