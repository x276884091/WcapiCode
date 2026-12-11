<?php
/*
通用计划任务-每天 01:30 执行一次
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

class General extends Command {
	
	// 配置命令名称和描述
    protected function configure() {
        $this->setName('General')->setDescription('补单手续费扣除');
    }
	
	// 执行命令逻辑
	protected function execute(Input $input, Output $output) {
		$this->account(); 
		$this->spend();
		$this->msg_notification();
		$this->member_loginlog();
		$this->admin_loginlog();
		$this->aimodule_task_log();
		$this->adminlog();
		$this->ems_sms();
		$this->xt_order();
		$this->getapi_log();
		$this->spend_queue();
		$this->log_queue();
		$this->call_count_flush();
		$this->postpaid_bill_pull();
		$this->postpaid_reconcile();
		$this->prepay_refund_sweep();
		$this->postpaid_nonce();
		$this->postpaid_bill();
		$this->search_daily();
    }
	
	// 清理超过1年的积分增加流水日志（入账记录属财务凭证，留存1年）
	// 只删 status=succ 终态行：旧回调路径靠 Account::settle() 查行落账，
	// 未终态行保留防迟到支付无法入账（与后台一键清理的分级保护同口径）
	protected function account() {
		$inputtime = strtotime('-365 day', time());
		$result = Db::name('pay_account')->where('status', 'succ')->where('addtime', '<', $inputtime)->delete();
		echo "清理超过1年的积分增加流水日志 - 成功删除 {$result} 条记录。";
		echo PHP_EOL;
	}
	
	// 清理超过1年的积分减少流水日志（消费记录属财务凭证，留存1年；未结算后付费流水由 Retention 守卫保留）
	protected function spend() {
		$inputtime = strtotime('-365 day', time());
		$query = Db::name('pay_spend')->where('addtime', '<', $inputtime);
		$result = \app\getapi\service\PostpaidRetention::protectSpendQuery($query)->delete();
		echo "清理过期的积分减少流水日志 - 成功删除 {$result} 条记录。";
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

	// 清理超过1年的充值订单：只删已支付终态(status=1)；
	// 未支付行保留，与 pay_account「非终态保留防迟到回调」的保护语义一致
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
	// 必须晚于 spend() 执行且留存长于 pay_spend 的365天：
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

	// 网关队列专用 Redis 连接（库编号取 config/cache.php redis.select，与 GatewayService::getQueueRedis 同库）
	// 未启用 Redis 缓存时返回 null，相关任务自动跳过
	protected function getRedis() {
		$type = (string) config('cache.type');
		if ($type === 'complex') {
			$type = (string) config('cache.default.type');
		}
		if ($type !== 'redis' || !extension_loaded('redis')) {
			return null;
		}
		try {
			$r = new \Redis();
			$r->connect('127.0.0.1', 6379);
			$r->select((int) config('cache.redis.select'));
			return $r;
		} catch (\Exception $e) {
			\think\facade\Log::error('General 定时任务 Redis 连接失败：' . $e->getMessage());
			return null;
		}
	}

	// [已废弃] 消费网关扣费流水队列 gw:spend_queue → 批量写入 yzn_pay_spend
	// 日志已改为同步写 DB，此方法仅清理历史残留队列数据
	protected function spend_queue() {
		$r = $this->getRedis();
		if (!$r) {
			echo "消费扣费流水队列 - Redis 不可用，跳过。";
			echo PHP_EOL;
			return;
		}
		$ok = 0; $fail = 0; $limit = 5000; // 单次上限，防止队列堆积导致执行超时
		for ($i = 0; $i < $limit; $i++) {
			$raw = $r->rPop('gw:spend_queue');
			if ($raw === false || $raw === null) break; // 队列已空
			$entry = json_decode($raw, true);
			if (!is_array($entry) || empty($entry)) { $fail++; continue; }
			try {
				Db::name('pay_spend')->strict(false)->insert($entry);
				$ok++;
			} catch (\Exception $e) {
				$fail++;
				$r->lPush('gw:spend_queue', $raw); // 落库失败塞回队列左端，下次重试（不丢数据）
				\think\facade\Log::error('spend_queue 落库失败：' . $e->getMessage());
			}
		}
		echo "消费扣费流水队列 - 成功 {$ok} 条，失败 {$fail} 条。";
		echo PHP_EOL;
	}

	// [已废弃] 消费调用日志队列 gw:log_queue → 批量写入 yzn_getapi_log
	// 日志已改为同步写 DB，此方法仅清理历史残留队列数据
	protected function log_queue() {
		$r = $this->getRedis();
		if (!$r) {
			echo "消费调用日志队列 - Redis 不可用，跳过。";
			echo PHP_EOL;
			return;
		}
		$ok = 0; $fail = 0; $limit = 5000;
		for ($i = 0; $i < $limit; $i++) {
			$raw = $r->rPop('gw:log_queue');
			if ($raw === false || $raw === null) break;
			$entry = json_decode($raw, true);
			if (!is_array($entry) || empty($entry)) { $fail++; continue; }
			try {
				Db::name('getapi_log')->strict(false)->insert($entry);
				$ok++;
			} catch (\Exception $e) {
				$fail++;
				$r->lPush('gw:log_queue', $raw);
				\think\facade\Log::error('log_queue 落库失败：' . $e->getMessage());
			}
		}
		echo "消费调用日志队列 - 成功 {$ok} 条，失败 {$fail} 条。";
		echo PHP_EOL;
	}

	// 回写网关调用计数 gw:call_count:{id} → yzn_getapi_product.call_count
	// （计数迁移：请求路径改为 Redis INCR，由此定时任务回写 DB；用 getSet 原子取增量，幂等且不丢并发计数）
	protected function call_count_flush() {
		$r = $this->getRedis();
		if (!$r) {
			echo "回写接口调用次数 - Redis 不可用，跳过。";
			echo PHP_EOL;
			return;
		}
		$updated = 0;
		$prefix = 'gw:call_count:';
		$iterator = null;
		do {
			$keys = $r->scan($iterator, $prefix . '*', 500);
			if (!empty($keys)) {
				foreach ($keys as $key) {
					// getSet 原子取出增量并归零：即使本任务重复执行也不会重复累加
					$delta = (int) $r->getSet($key, 0);
					if ($delta > 0) {
						$pid = (int) substr($key, strlen($prefix));
						if ($pid > 0) {
							Db::name('getapi_product')->where('id', $pid)->setInc('call_count', $delta);
							$updated++;
						}
					}
					// 仅当 key 仍为 0（期间无新 INCR）时清理，避免误删并发新计数
					if ((int) $r->get($key) === 0) {
						$r->del($key);
					}
				}
			}
		} while ($iterator > 0);
		echo "回写接口调用次数 - 更新 {$updated} 个接口。";
		echo PHP_EOL;
	}

	// 对账快照与 上游 worker 使用同一原子导出入口；失败开响，不静默跳过。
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