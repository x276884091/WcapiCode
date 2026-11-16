<?php
/*
通用计划任务-每小时执行
cd /www/wwwroot/你的站点目录
/www/server/php/74/bin/php think General

*/

namespace app\common\command;
use think\console\Command; // 引入ThinkPHP Console Command 类
use think\console\Input;
use think\console\Output;
use think\facade\Request;
use think\Db;
use app\getapi\model\GetapiLog;
use app\getapi\model\GetapiSetting;
use app\getapi\library\PythonSyncClient;
use app\getapi\service\PostpaidSettleService;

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
		$this->getapi_log();
		$this->spend_queue();
		$this->log_queue();
		$this->call_count_flush();
		$this->postpaid_bill_pull();
    }
	
	// 清理过期的积分增加流水日志
	protected function account() {
		$inputtime = strtotime('-60 day', time()); // 当前时间减少N小时
		$result = Db::name('pay_account')->where('addtime', '<', $inputtime)->delete();
		echo "清理过期的积分增加流水日志 - 成功删除 {$result} 条记录。";
		echo PHP_EOL;
	}
	
	// 清理过期的积分减少流水日志
	protected function spend() {
		$inputtime = strtotime('-60 day', time()); // 当前时间减少N小时
		$result = Db::name('pay_spend')->where('addtime', '<', $inputtime)->delete();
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
	
	// 清理超过90天的会员登录日志
	protected function member_loginlog() {
		$inputtime = strtotime('-90 day', time());
		$result = Db::name('member_loginlog')->where('login_time', '<', $inputtime)->delete();
		echo "清理超过90天的登录日志 - 成功删除 {$result} 条记录。";
		echo PHP_EOL;
	}

	// 清理过期的 API 调用日志（移出请求路径，改由本定时任务触发；GetapiLog 内置 Redis 日锁保证幂等）
	protected function getapi_log() {
		GetapiLog::cleanOldLogs();
		echo "清理过期 API 调用日志 - 完成（按 call_log_days 设置，日锁幂等）。";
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

	// 回写网关调用计数 gw:call_count:{id} → yzn_getapi_product.call_count（前台“最热”排序用）
	// （整改 A2：请求路径改为 Redis INCR，由此定时任务回写 DB；用 getSet 原子取增量，幂等且不丢并发计数）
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

	// 主动查询 PythonCode 后付费账单并补扣（M5.4，兜底通知丢失/重试耗尽）
	// 拉取窗口 since = now - postpaid_pull_hours，覆盖 pending/notified/stop 状态（abnormal 未补录不拉，
	// 补录成功后会回到 pending）；逐条走 PostpaidSettleService::settle()（与通知回调共用同一扣费实现），
	// 靠 yzn_getapi_postpaid_bill.uk_bill_no 幂等防重扣。
	// 【窗口必须 ≥ 调度周期】本命令由面板 cron 每天 01:30 跑一次，而 since 筛的是 created_at：
	// 若窗口只 6 小时，每天其余 18 小时产生的未确认账单被处理前就已滑出窗口，永久漏收（而通知重试
	// 4 次要 ~8.5 小时才落到 stop，正好落在窗外）。故默认 25（覆盖调度周期 + 1h 余量）。
	// 若将 cron 改为每小时，本值可退回 6；两者必须始终满足「窗口 ≥ 调度周期」。
	protected function postpaid_bill_pull() {
		$hours = (int) GetapiSetting::get('postpaid_pull_hours', 25);
		$batch = (int) GetapiSetting::get('postpaid_pull_batch', 200);
		if ($hours <= 0) { $hours = 25; }
		if ($batch <= 0) { $batch = 200; }
		$since = date('Y-m-d H:i:s', strtotime("-{$hours} hour"));

		$resp = PythonSyncClient::get('postpaid-bills', [
			'status' => 'pending,notified,stop',
			'since'  => $since,
			'limit'  => $batch,
		]);
		if ($resp === false) {
			echo "主动查询后付费账单 - PythonCode 接口不可用，跳过。";
			echo PHP_EOL;
			return;
		}
		$bills = (isset($resp['data']) && is_array($resp['data'])) ? $resp['data'] : [];
		$settled = 0; $dup = 0; $skip = 0; $fail = 0;
		$settledNos = [];
		foreach ($bills as $bill) {
			$billNo     = isset($bill['bill_no']) ? trim((string) $bill['bill_no']) : '';
			$jkMark     = isset($bill['jk_mark']) ? trim((string) $bill['jk_mark']) : '';
			$trackingId = isset($bill['tracking_id']) ? trim((string) $bill['tracking_id']) : '';
			$payerKind  = isset($bill['payer_kind']) ? (string) $bill['payer_kind'] : '';
			// 仅处理网关垫付账单；自有会员自带凭证（payer_kind!=gateway）与本站无关
			if ($billNo === '' || $trackingId === '' || $payerKind !== 'gateway') { $skip++; continue; }

			$product = Db::name('getapi_product')->where('jk_mark', $jkMark)->find();
			if (!$product || $product['price_mode'] !== 'per_upstream_cost') { $skip++; continue; }

			// 定位本站扣费主体（getapi_log.uid）；找不到流水就不知道该扣谁的钱，只能跳过。
			// 流水 code != 0 不再跳过：网关没把结果交付成功，但上游成本已由 PythonCode 按真实
			// 用量算进账单里了，成本发生了就照收，只在消费流水里留痕（技术负责人裁定 16）。
			// 旧做法在这里 skip，加上通知路径同样 skip ⇒ 这笔钱永久收不回、也不告警。
			$log = PostpaidSettleService::findCallLog((int) $product['id'], $trackingId, '');
			if (!$log) { $skip++; continue; }
			$note = (int) $log['code'] !== 0
				? sprintf('（网关未成功交付 code=%s，按上游真实成本结算）', $log['code'])
				: '';

			$result = PostpaidSettleService::settle([
				'bill_no'       => $billNo,
				'jk_mark'       => $jkMark,
				'tracking_id'   => $trackingId,
				'uid'           => (int) $log['uid'],
				'log_id'        => (int) $log['id'],
				'upstream_cost' => isset($bill['upstream_cost']) ? (float) $bill['upstream_cost'] : 0.0,
				'markup_ratio'  => isset($bill['markup_ratio']) ? (float) $bill['markup_ratio'] : (float) $product['markup_ratio'],
				'charge_amount' => isset($bill['charge_amount']) ? (float) $bill['charge_amount'] : null,
				'billing_items' => (isset($bill['billing_items']) && is_array($bill['billing_items'])) ? $bill['billing_items'] : [],
				'usage_json'    => (isset($bill['usage_json']) && is_array($bill['usage_json'])) ? $bill['usage_json'] : [],
				'usage_text'    => '',
				'product_name'  => isset($product['name']) ? (string) $product['name'] : '',
				'settle_way'    => 'pull',
				'settle_note'   => $note,
			]);
			switch ($result['status']) {
				case PostpaidSettleService::ST_SETTLED:    $settled++; $settledNos[] = $billNo; break;
				case PostpaidSettleService::ST_DUPLICATED: $dup++;     $settledNos[] = $billNo; break;
				case PostpaidSettleService::ST_FAILED:     $fail++; break;
				default:                                   $skip++; break;
			}
		}
		// 回写 PythonCode（M5.4 闭环）：这边已经扣了钱，得告诉那边置 success，
		// 否则它的账单永远停在 pending/notified/stop，后台看着像没收、每轮还得重捕一次。
		// duplicated 也一并回写：那正是「钱早收了、对面状态没跟上」的情形。
		$confirmed = 0;
		if ($settledNos) {
			$ack = PythonSyncClient::post('postpaid-bills/settled', ['bills' => $settledNos]);
			if ($ack === false) {
				echo "主动查询后付费账单 - 回写 PythonCode 失败（钱已扣，对方状态下轮幂等重试）："
					 . implode(',', array_slice($settledNos, 0, 10)) . "。" . PHP_EOL;
			} else {
				$confirmed = isset($ack['data']['updated']) ? (int) $ack['data']['updated'] : 0;
			}
		}
		$total = count($bills);
		echo "主动查询后付费账单 - 拉取 {$total} 条，补扣 {$settled}，已结算 {$dup}，跳过 {$skip}，失败 {$fail}，回写成功 {$confirmed}。";
		echo PHP_EOL;
	}
}