<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 网关编排服务（鉴权 → 校验 → 扣费 → 分发 → 日志）
// +----------------------------------------------------------------------
namespace app\getapi\service;

use app\getapi\library\ApiResponse;
use app\getapi\library\GatewayContext;
use app\getapi\model\GetapiAppProduct;
use app\getapi\model\GetapiLog;
use app\getapi\model\GetapiProduct;
use app\getapi\model\GetapiSetting;
use think\Db;
use think\facade\Cache;

class GatewayService
{
    /**
     * 执行 API 调用全流程（外部请求，含鉴权）
     * @param string $jkMark 接口标识
     * @param array  $params 请求参数(含鉴权字段)
     * @param string $source 请求来源: test/developer/web/other
     * @return array {code, desc, data, request_id}
     */
    public static function handle($jkMark, $params, $source = 'other')
    {
        $requestId = ApiResponse::genRequestId();
        try {
            // 鉴权（用户级）
            $authUser = AuthService::verify();
            $uid = (int) $authUser['id'];

            // 读取自动添加接口开关
            $adjApiOpen = (int) Db::name('member_api')->where('uid', $uid)->value('adj_api_open');

            // 提取业务参数（剔除凭证字段，防止混进上游入参）
            // pid/sign 已不是鉴权字段（静态签名通道下线），仍剔除以防调用方伪造
            $bizParams = $params;
            foreach (['pid', 'sign', 'appkey', 'dep_key', 'token'] as $k) {
                unset($bizParams[$k]);
            }

            return self::doHandle($uid, $jkMark, $bizParams, $params, $source, $requestId, $adjApiOpen);
        } catch (\Throwable $e) {
            // \Throwable 同时覆盖 \Error（如内存耗尽），\Exception 挡不住 PHP7 的 Error
            $code = $e->getCode() ?: 50000;
            $desc = $e->getMessage();
            // 鉴权失败也记录日志（安全监控）
            // uid 尽力还原（pid 与 member.id/member_api.uid 同值），避免恒为 0 导致按用户回查不到
            self::pushLogToQueue([
                'app_id' => 0, 'product_id' => 0, 'uid' => self::resolveAttemptedUid(),
                'jk_mark' => $jkMark,
                'ip' => request()->ip(), 'params' => self::maskParams($params),
                'code' => $code, 'point_cost' => 0,
                'count_cost' => 0, 'price_mode' => '',
                'usage' => '', 'upstream_request_id' => '', 'latency_ms' => 0,
                'request_id' => $requestId, 'response_desc' => $desc,
                'response_data' => null, 'source' => $source, 'create_time' => time(),
            ]);
            return [
                'code'       => $code,
                'desc'       => $desc,
                'data'       => null,
                'request_id' => $requestId,
            ];
        }
    }

    /**
     * 受信调用（已鉴权场景，如 MCP Server / 内部服务）
     * 跳过凭证鉴权与 IP 白名单，保留计费、通道分发、日志全流程。
     * 调用方必须已完成身份校验：Mcp.php 走 AuthService::verifyByKey（内部 resolveKey），
     * Api.php::test 走登录态。本方法不自己验 key，不得直接暴露给外部请求。
     * @param int    $uid       已认证用户ID
     * @param string $jkMark    接口标识
     * @param array  $bizParams 业务参数（不含鉴权字段）
     * @param string $source    请求来源
     * @return array {code, desc, data, request_id}
     */
    public static function handleTrusted($uid, $jkMark, $bizParams, $source = 'other')
    {
        $requestId = ApiResponse::genRequestId();
        try {
            $uid = (int) $uid;
            $member = Db::name('member')->where('id', $uid)->find();
            if (!$member || $member['status'] != 1) {
                throw new \Exception('用户不存在或已禁用', 40101);
            }

            // 读取自动添加接口开关
            $adjApiOpen = (int) Db::name('member_api')->where('uid', $uid)->value('adj_api_open');

            return self::doHandle($uid, $jkMark, $bizParams, $bizParams, $source, $requestId, $adjApiOpen);
        } catch (\Throwable $e) {
            $code = $e->getCode() ?: 50000;
            $desc = $e->getMessage();
            // 受信调用失败也记录日志
            self::pushLogToQueue([
                'app_id' => 0, 'product_id' => 0, 'uid' => (int) $uid,
                'jk_mark' => $jkMark,
                'ip' => request()->ip(), 'params' => self::maskParams($bizParams),
                'code' => $code, 'point_cost' => 0,
                'count_cost' => 0, 'price_mode' => '',
                'usage' => '', 'upstream_request_id' => '', 'latency_ms' => 0,
                'request_id' => $requestId, 'response_desc' => $desc,
                'response_data' => null, 'source' => $source, 'create_time' => time(),
            ]);
            return [
                'code'       => $code,
                'desc'       => $desc,
                'data'       => null,
                'request_id' => $requestId,
            ];
        }
    }

    /**
     * 网关核心流程（统一编排：校验 → 计费 → 转发 → 结算 → 日志）
     * @param int    $uid        用户ID
     * @param string $jkMark     接口标识
     * @param array  $bizParams  业务参数（已去除鉴权字段）
     * @param array  $logParams  日志记录用参数（handle 含鉴权字段，trusted 同 bizParams）
     * @param string $source     请求来源
     * @param string $requestId  请求唯一ID
     * @param int    $adjApiOpen 自动添加接口开关（1=开启）
     * @return array {code, desc, data, request_id}
     */
    protected static function doHandle($uid, $jkMark, $bizParams, $logParams, $source, $requestId, $adjApiOpen = 0)
    {
        $ctx = new GatewayContext($uid, $jkMark, $bizParams, $logParams, $source, $requestId);
        $ctx->adjApiOpen = (int) $adjApiOpen;

        // 核心流程：鉴权已在上层完成，此处仅 校验 → 转发 → 结算
        try {
            self::process($ctx);
        } catch (\Throwable $e) {
            $ctx->code = $e->getCode() ?: 50000;
            $ctx->desc = $e->getMessage();
        }

        // 后置处理：日志/消费/计数（异步队列，始终执行，不阻塞响应）
        self::finalize($ctx);

        return [
            'code'       => $ctx->code,
            'desc'       => $ctx->desc,
            'data'       => $ctx->data,
            'request_id' => $ctx->requestId,
        ];
    }

    /**
     * 核心业务流程：限流 → 查接口 → 查申请 → 预估校验 → 转发 → 结算
     * 结果写回 $ctx；异常向上抛出由 doHandle 统一捕获
     * @param GatewayContext $ctx
     * @throws \Exception
     */
    protected static function process(GatewayContext $ctx)
    {
        // 1. 速率限制（已简化为 no-op，限流下放给上游）
        RateLimitService::check($ctx->uid, $ctx->jkMark);

        // 2. 查找接口（Redis 缓存 5 分钟）
        $_ck = 'gw:product:' . $ctx->jkMark;
        $product = Cache::get($_ck);
        if (!$product) {
            $product = GetapiProduct::where('jk_mark', $ctx->jkMark)->where('status', 1)->find();
            $product = $product ? $product->toArray() : null;
            Cache::set($_ck, $product ?: false, 300);
        }
        if (!$product) {
            throw new \Exception('接口不存在或已下架', 40302);
        }
        $ctx->product = $product;

        // 3. 检查用户是否已申请该接口（Redis 缓存 5 分钟）
        $_apk = 'gw:ap:' . $ctx->uid . ':' . $product['id'];
        $appProduct = Cache::get($_apk);
        if (!$appProduct) {
            $appProduct = GetapiAppProduct::where('uid', $ctx->uid)
                ->where('product_id', $product['id'])
                ->where('audit_status', 1)
                ->find();
            $appProduct = $appProduct ? $appProduct->toArray() : null;
            Cache::set($_apk, $appProduct ?: false, 300);
        }
        if (!$appProduct) {
            // 自动添加接口：用户开启 adj_api_open 时，未申请的接口自动添加
            if ($ctx->adjApiOpen) {
                try {
                    GetapiAppProduct::create([
                        'uid'           => $ctx->uid,
                        'app_id'        => 0,
                        'product_id'    => $product['id'],
                        'audit_status'  => 1,
                        'audit_remark'  => '自动添加',
                        'remark'        => '',
                    ]);
                    // 清除缓存（本次调用直接使用内存数据，不依赖缓存）
                    Cache::rm($_apk);
                    $appProduct = GetapiAppProduct::where('uid', $ctx->uid)
                        ->where('product_id', $product['id'])
                        ->where('audit_status', 1)
                        ->find();
                    $appProduct = $appProduct ? $appProduct->toArray() : null;
                } catch (\Exception $e) {
                    \think\facade\Log::error('adj_api_open auto-add failed: uid=' . $ctx->uid . ' product_id=' . $product['id'] . ' error=' . $e->getMessage());
                    throw new \Exception('自动添加接口失败，请稍后重试', 40301);
                }
            }
            if (!$appProduct) {
                throw new \Exception('尚未申请该接口，请先在开发者中心申请', 40301);
            }
        }
        $ctx->appProduct = $appProduct;

        // 4. 预估费用校验（后扣费：事前仅校验点数门槛；校验与扣费均基于 member.point 点数，非 amount 余额）
        $estimate = BillingService::estimate($product, $appProduct, $ctx->bizParams);
        if ($estimate['cost'] > 0) {
            $point = (float) Db::name('member')->where('id', $ctx->uid)->value('point');
            if ($point < $estimate['cost']) {
                throw new \Exception(sprintf('点数不足，本次调用预估费用 %.4f 元，请先充值', $estimate['cost']), 40201);
            }
        } elseif (!empty($estimate['require_balance'])) {
            // 用量计费（per_input_chars/per_upstream_cost）：调用前费用不可知，仅校验点数门槛，实际按用量后扣（GREATEST 防负）
            $point = (float) Db::name('member')->where('id', $ctx->uid)->value('point');
            // per_upstream_cost 专属：应用「后付费接口最低点数要求」配置，点数低于该值不允许调用（0=仅要求点数>0）
            $minPoint = ($ctx->priceMode() === 'per_upstream_cost')
                ? (float) GetapiSetting::get('postpaid_min_point', 0)
                : 0.0;
            if ($minPoint > 0 && $point < $minPoint) {
                throw new \Exception(sprintf('点数不足，调用该后付费接口需至少 %.4f 点，请先充值', $minPoint), 40201);
            }
            if ($point <= 0) {
                throw new \Exception('点数余额不足，请先充值', 40201);
            }
        }

        // 5. 分发给插件（统一走 wcpython 通道转发到 PythonCode）
        $plugin = PluginService::create($product['jk_mark']);
        $ctx->plugin = $plugin;
        $plugin->setContext(['request_id' => $ctx->requestId]);
        $result   = $plugin->invoke($ctx->bizParams);
        $ctx->code = isset($result['code']) ? (int) $result['code'] : 0;
        $ctx->desc = isset($result['desc']) ? $result['desc'] : '成功';
        $ctx->data = isset($result['data']) ? $result['data'] : null;

        // 6. 后扣费结算：code=0 成功才扣费，失败零扣费
        // per_upstream_cost 模式跳过即时结算，等 acceptnotice/cost 回调异步扣费（上游成本×加价倍数）
        if ($ctx->code === 0 && $ctx->priceMode() !== 'per_upstream_cost') {
            try {
                $billingResult  = BillingService::settle($ctx->uid, $product, $appProduct, $ctx->bizParams, $ctx->data);
                $ctx->pointCost = $billingResult['point_cost'];
                $ctx->countCost = $billingResult['remaining_used'] ? 1 : 0;
                $ctx->logUsage  = $billingResult['usage'];
                // 消费流水已在 settle() 的同一事务内写完，不再在 finalize 里另起事务外写入；
                // 【旧行为】事务外独立写一条 pay_spend 且 insert 异常被 try/catch 吞掉，
                // 造成「点数已减、账单缺失」而接口照样返回成功。
            } catch (\Exception $e) {
                \think\facade\Log::error('billing settle error: ' . $e->getMessage());
            }
        }
    }

    /**
     * 后置处理：上游编号提取 → 调用日志 → 消费记录 → 计数累加
     * 日志/消费记录同步写 DB，始终执行（即使核心流程抛异常）
     * @param GatewayContext $ctx
     */
    protected static function finalize(GatewayContext $ctx)
    {
        // 7. 提取上游唯一编号
        if ($ctx->plugin) {
            try {
                $lastCallForId = $ctx->plugin->getLastCall();
                if (is_array($lastCallForId) && !empty($lastCallForId['upstream_request_id'])) {
                    $ctx->upstreamRequestId = (string) $lastCallForId['upstream_request_id'];
                }
            } catch (\Exception $e) {
                // 提取失败不影响主流程
            }
        }

        // 判断是否禁用日志（产品表 log_disabled = 1 时跳过调用日志和上游日志）
        // 【后付费互斥守卫】per_upstream_cost 的结算主体 uid 完全靠调用流水定位
        // （PostpaidSettleService::findCallLog）。一旦这类产品被同步了 log_disabled=1，
        // 流水不写 → 通知与 cron 两条路径都找不到扣费对象 → 上游真实成本永久收不回且不告警。
        // log_disabled 由 PythonCode 后台同步而来，与本站计费模式无任何互斥校验，故在此强制忽略。
        $logDisabled = !empty($ctx->product['log_disabled']) && $ctx->priceMode() !== 'per_upstream_cost';

        // 8. 调用日志：同步写 DB（log_disabled=1 时跳过）
        // point_status: per_call/per_input_chars 扣费成功后写 1；per_upstream_cost 写 0（等回调）
        if (!$logDisabled) {
            $pointStatus = ($ctx->priceMode() === 'per_upstream_cost') ? 0 : (($ctx->pointCost > 0 || $ctx->countCost > 0) ? 1 : 0);
            $latencyMs = $ctx->latencyMs();
            self::pushLogToQueue([
                'app_id'        => 0,
                'product_id'    => $ctx->productId(),
                'jk_mark'       => $ctx->jkMark,
                'uid'           => $ctx->uid,
                'ip'            => $ctx->userIp,
                'params'        => self::maskParams($ctx->logParams),
                'code'          => $ctx->code,
                'point_cost'    => $ctx->pointCost,
                'count_cost'    => $ctx->countCost,
                'price_mode'    => $ctx->priceMode(),
                'usage'         => $ctx->logUsage !== '' ? $ctx->logUsage : '',
                'upstream_request_id' => $ctx->upstreamRequestId,
                'latency_ms'    => $latencyMs,
                'request_id'    => $ctx->requestId,
                'response_desc' => $ctx->desc,
                'response_data' => $ctx->data !== null ? json_encode($ctx->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'source'        => $ctx->source,
                'create_time'   => time(),
                'point_status'  => $pointStatus,
            ]);
        }

        // 9. 消费记录：已在 BillingService::settle() 事务内写入，此处不再重复落库
        // （旧代码在此独立写 pay_spend 并 try/catch 吞异常，与扣点不在同一事务，已移除）

        // 10. 累加接口调用次数（Redis INCR 原子计数，由定时任务回写 DB）
        if ($ctx->product) {
            try {
                $r = self::getQueueRedis();
                if ($r) {
                    $r->incr('gw:call_count:' . $ctx->product['id']);
                }
            } catch (\Exception $e) {
                // 静默：计数器累加失败不影响业务
            }
        }
    }

    // ==================== 日志写入 & Redis 工具 ====================

    /** @var \Redis|null Redis 队列连接（db2，与 ThinkPHP Cache 共享） */
    private static $_queueRedis = null;

    /**
     * 获取队列专用 Redis 连接（库编号取 config/cache.php redis.select，懒初始化，pconnect 持久连接）
     * 未启用 Redis 缓存时返回 null（调用计数降级跳过，不影响业务）
     */
    private static function getQueueRedis(): ?\Redis
    {
        if (self::$_queueRedis !== null) {
            return self::$_queueRedis;
        }
        if (!self::redisEnabled()) {
            return null;
        }
        try {
            $r = new \Redis();
            $r->pconnect('127.0.0.1', 6379);
            $r->select((int) config('cache.redis.select'));
            self::$_queueRedis = $r;
            return $r;
        } catch (\Exception $e) {
            \think\facade\Log::error('Queue Redis connect failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * 是否启用了 Redis 缓存（默认文件缓存时不连接 Redis）
     */
    private static function redisEnabled(): bool
    {
        $type = (string) config('cache.type');
        if ($type === 'complex') {
            $type = (string) config('cache.default.type');
        }
        return $type === 'redis' && extension_loaded('redis');
    }

    /**
     * 写入调用日志（同步写 DB，每次调用即时落库）
     */
    protected static function pushLogToQueue(array $entry): void
    {
        try {
            GetapiLog::create($entry);
        } catch (\Throwable $e) {
            // \Throwable：内存耗尽等 \Error 也要兜住，保证写日志失败不打断响应
            \think\facade\Log::error('writeLog error: ' . $e->getMessage());
        }
    }

    /**
     * 鉴权失败时尽力还原调用者 uid（仅用于失败日志的可观测性，不参与任何鉴权判定）
     *
     * 必须走 AuthService 的统一入口：它内部先做非空/长度/空白校验再查 SQL。
     * 【旧行为】直接 where('appkey', $params['appkey']) 反查，空串凭证会命中库里
     * 残留的空 appkey 行，把别人的 uid 注入到本次失败日志里（F1）。
     * 凭证只从 Header 与 query 取，与业务参数无关，故不再接收 $params。
     * @return int
     */
    protected static function resolveAttemptedUid()
    {
        $got = AuthService::extractKey();
        if ($got['key'] === '') {
            return 0;
        }
        try {
            $row = AuthService::resolveKey($got['key']);
            return $row ? (int) $row['uid'] : 0;
        } catch (\Exception $e) {
            return 0;
        }
    }

    /**
     * 入参脱敏 + 超长值摘要化
     * 超过 1024 字符的值（如文件 data URI）只记前 64 字符 + 长度 + md5 指纹：
     * 防止巨型 base64 正文整串复制进日志（内存放大 + TEXT 65535 静默截断）
     */
    protected static function maskParams($params)
    {
        $sensitive = ['pid', 'sign', 'appkey', 'dep_key', 'token', 'app_secret', 'id_card', 'bank_card', 'mobile', 'phone'];
        $masked = [];
        foreach ($params as $k => $v) {
            if (is_array($v) || is_object($v)) {
                $masked[$k] = $v;
            } elseif (in_array($k, $sensitive) && strlen($v) > 4) {
                $masked[$k] = substr($v, 0, 2) . '***' . substr($v, -2);
            } elseif (is_string($v) && strlen($v) > 1024) {
                $masked[$k] = substr($v, 0, 64) . '...[len=' . strlen($v) . ' md5=' . md5($v) . ']';
            } else {
                $masked[$k] = $v;
            }
        }
        return json_encode($masked, JSON_UNESCAPED_UNICODE);
    }
}
