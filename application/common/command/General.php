<?php
/*
通用计划任务-每天 01:30 执行一次（宝塔任务 d22f095de80ebe0b4fe7f774a9b78a31）
cd /www/wwwroot/你的站点目录
/www/server/php/74/bin/php think General

注意：各子任务自带日锁/幂等，重复执行不会重复扣费或重复清理。
*/

namespace app\common\command;
use think\console\Command; // 引入ThinkPHP Console Command 类
use think\console\Input;
use think\console\Output;
use think\facade\Request;
use think\facade\Log;
use think\Db;
use app\getapi\model\GetapiLog;
use app\getapi\model\GetapiSetting;
use app\getapi\service\PostpaidPullService;
use app\getapi\service\PostpaidReconcile as PostpaidReconcileService;
use app\getapi\service\CallCountService;

class General extends Command {
	
	// 配置命令名称和描述
    protected function configure() {
        $this->setName('General')->setDescription('补单手续费扣除');
    }
	
	// 执行命令逻辑
	protected function execute(Input $input, Output $output) {
		$this->fund_log(); 
		$this->msg_notification();
		$this->member_loginlog();
		$this->admin_loginlog();
		$this->aimodule_task_log();
		$this->adminlog();
		$this->ems_sms();
		$this->xt_order();
		$this->getapi_log();
		$this->getapi_task_idem();
		$this->getapi_async_tasks();
		$this->getapi_task_refund_retry();
		$this->call_count_flush();
		$this->postpaid_bill_pull();
		$this->postpaid_reconcile();
		$this->prepay_refund_sweep();
		$this->postpaid_nonce();
		$this->postpaid_bill();
		$this->search_daily();
    }
	
	// 清理超过1年的资金日志（收入/支出财务凭证，留存1年；未结算后付费相关流水由 Retention 守卫保留）
	protected function fund_log() {
		$inputtime = strtotime('-365 day', time());
		$query = Db::name('pay_fund_log')->where('inputtime', '<', $inputtime);
		$result = \app\getapi\service\PostpaidRetention::protectSpendQuery($query)->delete();
		echo "清理超过1年的资金日志 - 成功删除 {$result} 条记录。";
		echo PHP_EOL;
	}
	
	// 清理历史消息通知
	protected function msg_notification() {
		$inputtime = strtotime('-7 day', time()); // 当前时间减少N小时
		$result = Db::name('msg_notification')->where('inputtime', '<', $inputtime)->delete();
		echo "清理历史消息通知 - 成功删除 {$result} 条数据。";
		echo PHP_EOL;
	}
	
	// 清理超过60天的会员登录日志
	protected function member_loginlog() {
		$inputtime = strtotime('-60 day', time());
		$result = Db::name('member_loginlog')->where('login_time', '<', $inputtime)->delete();
		echo "清理超过60天的会员登录日志 - 成功删除 {$result} 条记录。";
		echo PHP_EOL;
	}

	// 清理超过60天的管理员登录日志
	protected function admin_loginlog() {
		$inputtime = strtotime('-60 day', time());
		$result = Db::name('admin_loginlog')->where('login_time', '<', $inputtime)->delete();
		echo "清理超过60天的管理员登录日志 - 成功删除 {$result} 条记录。";
		echo PHP_EOL;
	}

	// 清理超过60天的AI任务执行日志（每日兜底；TaskExecutor 内另有1%概率清理，读同一设置 log_retain_days=60）
	protected function aimodule_task_log() {
		$inputtime = strtotime('-60 day', time());
		$result = Db::name('aimodule_task_log')->where('create_time', '<', $inputtime)->delete();
		echo "清理超过60天的AI任务日志 - 成功删除 {$result} 条记录。";
		echo PHP_EOL;
	}

	// 清理超过1年的管理员操作审计日志
	protected function adminlog() {
		$inputtime = strtotime('-365 day', time());
		$result = Db::name('adminlog')->where('create_time', '<', $inputtime)->delete();
		echo "清理超过1年的管理员操作日志 - 成功删除 {$result} 条记录。";
		echo PHP_EOL;
	}

	// 清理超过30天的邮箱/短信验证码记录（验证码分钟级即失效，30天留存纯审计）
	protected function ems_sms() {
		$inputtime = strtotime('-30 day', time());
		$ems = Db::name('ems')->where('create_time', '<', $inputtime)->delete();
		$sms = Db::name('sms')->where('create_time', '<', $inputtime)->delete();
		echo "清理超过30天的验证码记录 - 邮箱 {$ems} 条、短信 {$sms} 条。";
		echo PHP_EOL;
	}

	// 清理超过1年的充值订单：只删已支付终态(status=1) 的订单
	protected function xt_order() {
		$inputtime = strtotime('-365 day', time());
		$result = Db::name('xt_order')->where('status', 1)->where('inputtime', '<', $inputtime)->delete();
		echo "清理超过1年的充值订单 - 成功删除 {$result} 条记录。";
		echo PHP_EOL;
	}

	// 清理过期的 API 调用日志（移出请求路径，改由本定时任务触发；GetapiLog 内置 Redis 日锁保证幂等）
	protected function getapi_log() {
		GetapiLog::cleanOldLogs();
		$this->postpaid_intent();
		echo "清理过期 API 调用日志 - 完成（按 call_log_days 设置，日锁幂等）。";
		echo PHP_EOL;
	}

	// 异步任务提交幂等记录：幂等建表 + 清理超过有效期的记录（有效期 8 天，与上游 7 天任务留存对齐）
	protected function getapi_task_idem() {
		try {
			$changes = \app\getapi\library\TaskIdemSchema::ensure(config('database.prefix'));
			$deleted = \app\getapi\service\TaskIdemService::cleanup();
			echo "清理过期异步任务幂等记录 - " . ($changes ? '新建表 ' . count($changes) . ' 张，' : '') . "删除 {$deleted} 条。";
			echo PHP_EOL;
		} catch (\Throwable $e) {
			// 幂等表清理失败不影响其他计划任务子任务
			Log::error('getapi_task_idem cleanup error: ' . $e->getMessage());
			echo "清理过期异步任务幂等记录 - 失败：" . $e->getMessage();
			echo PHP_EOL;
		}
	}

	// 异步任务台账：幂等建表 + 清理僵死占坑行（1 小时未落定）与 10 天前终态行（保护未闭环后付费 intent 对应的行）
	protected function getapi_async_tasks() {
		try {
			$changes = \app\getapi\library\AsyncTaskSchema::ensure(config('database.prefix'));
			$deleted = 0;
			// 僵死占坑：无 task_id 且超过 1 小时未落定（进程崩溃遗留）
			$deleted += (int) Db::name('getapi_async_tasks')
				->whereNull('task_id')
				->where('updated_at', '<', date('Y-m-d H:i:s', time() - 3600))
				->delete();
			// 10 天前终态行；失败待退款行、未闭环后付费 intent 对应的任务行保护不删。
			// 重要：保护条件必须是「未闭环 intent（状态非 settled/expired）」，绝不能收紧为 prepay_point>0——
			// 失败任务预扣已退（prepay_point=0）但 intent 未结算时，台账行被删会让迟到账单丢失失败依据，
			// 按成功任务全额扣费（资金事故）。失败已退款任务由 intent.last_error 标记放行（迟到账单仍按失败全额退）。
			$prefix = config('database.prefix');
			if (is_string($prefix) && preg_match('/^[A-Za-z0-9_]*$/', $prefix)) {
				$cutoff = date('Y-m-d H:i:s', time() - 10 * 86400);
				$refundMark = \app\getapi\service\PostpaidIntentService::TASK_FAILED_REFUND_MARK;
				$sql = "DELETE t FROM `{$prefix}getapi_async_tasks` t"
					. " WHERE t.created_at < ? AND t.status IN ('finish','fail')"
					. " AND (t.status = 'finish' OR t.refund_status IN (1,2))"
					. " AND NOT EXISTS (SELECT 1 FROM `{$prefix}getapi_postpaid_intent` i"
					. " WHERE i.jk_mark = t.jk_mark AND i.status NOT IN ('settled','expired')"
					. " AND ((t.tracking_id <> '' AND i.request_id = t.tracking_id)"
					. " OR (t.intent_no <> '' AND i.intent_no = t.intent_no))"
					. " AND i.last_error <> ?)";
				$deleted += (int) Db::execute($sql, [$cutoff, $refundMark]);
			}
			echo "清理过期异步任务台账 - " . ($changes ? '新建表 ' . count($changes) . ' 张，' : '') . "删除 {$deleted} 条。";
			echo PHP_EOL;
		} catch (\Throwable $e) {
			// 台账表清理失败不影响其他计划任务子任务
			Log::error('getapi_async_tasks cleanup error: ' . $e->getMessage());
			echo "清理过期异步任务台账 - 失败：" . $e->getMessage();
			echo PHP_EOL;
		}
	}

	// 异步任务失败退款重试：扫描 status=fail 且 refund_status=0 的历史行补退（可重入，防双退）
	protected function getapi_task_refund_retry() {
		try {
			$result = \app\getapi\service\AsyncTaskService::retryPendingRefunds();
			echo "异步任务失败退款重试 - 扫描 {$result['scanned']} 条，退款 {$result['refunded']} 条。";
			echo PHP_EOL;
		} catch (\Throwable $e) {
			Log::error('getapi_task_refund_retry error: ' . $e->getMessage());
			echo "异步任务失败退款重试 - 失败：" . $e->getMessage();
			echo PHP_EOL;
		}
	}

	// intent 是结算主体真源；仅清理已 settled/expired 的 90 天前记录。
	protected function postpaid_intent() {
		$cutoff = time() - 90 * 86400;
		$query = Db::name('getapi_postpaid_intent')->where('created_at', '<', $cutoff);
		$deleted = \app\getapi\service\PostpaidRetention::protectIntentQuery($query)->delete();
		echo "清理已闭环后付费 intent - 删除 {$deleted} 条。";
		echo PHP_EOL;
	}

	// F8：nonce 仅防 ±300s 重放，30 天留存纯审计；留存判据统一在 PostpaidRetention。
	protected function postpaid_nonce() {
		$query = Db::name('getapi_postpaid_nonce');
		$deleted = \app\getapi\service\PostpaidRetention::nonceCleanupQuery($query)->delete();
		echo "清理过期后付费签名 nonce - 删除 {$deleted} 条。";
		echo PHP_EOL;
	}

	// 清理已结算的上游通知账单（400天，判据在 PostpaidRetention）。
	// 必须晚于 fund_log() 执行且留存长于 pay_fund_log 的365天：
	// protectSpendQuery 靠「存在已结算账单」放行 settle 消费流水，账单先删会让流水被永久保护。
	protected function postpaid_bill() {
		$query = Db::name('getapi_postpaid_bill');
		$deleted = \app\getapi\service\PostpaidRetention::billCleanupQuery($query)->delete();
		echo "清理已结算后付费账单 - 删除 {$deleted} 条。";
		echo PHP_EOL;
	}

	// 修剪热搜窗口外的搜索日桶（窗口30天，更早的桶不再参与排名，只增不减会无限膨胀）
	protected function search_daily() {
		$since = date('Y-m-d', strtotime('-' . \app\common\library\SearchStat::WINDOW_DAYS . ' days'));
		$result = Db::name('search_keyword_daily')->where('stat_day', '<', $since)->delete();
		echo "修剪热搜窗口外搜索日桶 - 删除 {$result} 条。";
		echo PHP_EOL;
	}

	// 回写网关调用计数 {cache前缀}gw:call_count:{id} → yzn_getapi_product.call_count
	// （连接参数与键前缀统一由 app\common\library\CacheConfig 解析，逻辑见 CallCountService）
	protected function call_count_flush() {
		$result = CallCountService::flush();
		if (!empty($result['skipped'])) {
			echo "回写接口调用次数 - Redis 未启用，跳过。";
			echo PHP_EOL;
			return;
		}
		$msg = "回写接口调用次数 - 更新 {$result['updated']} 个接口。";
		if (!empty($result['failed'])) {
			$msg .= " 失败 {$result['failed']} 个（详见日志）。";
		}
		echo $msg;
		echo PHP_EOL;
	}

	// 对账快照与上游 worker 使用同一原子导出入口；失败开响，不静默跳过。
	protected function postpaid_reconcile() {
		$path = PostpaidReconcileService::exportSnapshot();
		echo "后付费双侧只读对账 - 快照已导出：{$path}" . PHP_EOL;
	}

	// 预扣安全网：账单超 72h 未到达的未闭环 intent 退还预扣（CAS 置 0，不改状态；
	// 极晚账单后续到达按 delta=实扣−0 全额结算，净账不双退）。
	protected function prepay_refund_sweep() {
		$result = \app\getapi\service\PostpaidIntentService::prepayRefundSweep();
		echo "预扣超时退还安全网 - 扫描 {$result['scanned']} 条，退还 {$result['refunded']} 条。" . PHP_EOL;
	}

	// v2 keyset 查账：先重试完整失败快照，再按持久游标继续；不再读取时间窗口配置。
	protected function postpaid_bill_pull() {
		try {
			$result = PostpaidPullService::runOnce();
			echo "主动查询后付费账单 - 拉取 {$result['pages']} 页，重试 {$result['retried']}，"
				. "闭环 {$result['settled']}，待重试 {$result['retryable']}，拒绝 {$result['rejected']}。" . PHP_EOL;
		} catch (\Throwable $e) {
			// 游标和失败快照是持久真源；本轮失败开响，下轮从原游标继续，绝不静默报成功。
			Log::error('postpaid/pull: ' . $e->getMessage());
			echo "主动查询后付费账单 - 失败：" . $e->getMessage() . PHP_EOL;
			throw $e;
		}
	}
}