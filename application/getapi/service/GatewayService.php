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
use app\getapi\library\PostpaidMoney;
use app\getapi\model\GetapiAppProduct;
use app\getapi\model\GetapiLog;
use app\getapi\model\GetapiProduct;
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

            // 自动添加接口开关直接取自鉴权行（resolveKey 的 JOIN 已带出 member_api.adj_api_open），
            // 不再为这一个字段单查一次 member_api
            $adjApiOpen = (int) ($authUser['adj_api_open'] ?? 0);

            // 提取业务参数（剔除凭证字段，防止混进上游入参）
            // pid/sign 已不是鉴权字段（静态签名通道下线），仍剔除以防调用方伪造
            $bizParams = $params;
            foreach (['pid', 'sign', 'appkey', 'dep_key', 'token'] as $k) {
                unset($bizParams[$k]);
            }

            // 鉴权行已带出 member.point，传给 process() 作余额预检的首次快照，省一次 SQL
            return self::doHandle($uid, $jkMark, $bizParams, $params, $source, $requestId, $adjApiOpen,
                isset($authUser['point']) ? $authUser['point'] : null);
        } catch (\Throwable $e) {
            // \Throwable 同时覆盖 \Error（如内存耗尽），\Exception 挡不住 PHP7 的 Error
            $code = $e->getCode() ?: 50000;
            $desc = $e->getMessage();
            // 失败日志只记「能归属到具体用户」的拒绝：key 已关闭、IP 不在白名单、账号被禁用
            // 这类是双方系统层面的失败（key 有效、uid 可还原），保留作安全监控。
            // 缺凭证 / key 不存在属于调用方自身问题：无法归属任何用户，写进去只能是 uid=0 的
            // 空记录（2026-12-10 实测 152 条全为此类，全部未扣费、无一成功），既污染调用日志
            // 与展示，也不构成「双方代码」层面的鉴权失败，故不落库。
            $attemptUid = self::resolveAttemptedUid();
            if ($attemptUid > 0) {
                self::pushFailureLog($jkMark, $attemptUid, $params, $code, $desc, $source, $requestId);
            }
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
            // 状态与自动添加开关一次 JOIN 取回（原来分别查 member 与 member_api 两条）
            $member = Db::name('member')->alias('m')
                ->join('member_api ma', 'ma.uid = m.id', 'LEFT')
                ->where('m.id', $uid)
                ->field('m.id, m.status, m.point, ma.adj_api_open')
                ->find();
            if (!$member || (int) $member['status'] !== 1) {
                throw new \Exception('用户不存在或已禁用', 40101);
            }

            return self::doHandle($uid, $jkMark, $bizParams, $bizParams, $source, $requestId,
                (int) $member['adj_api_open'], $member['point']);
        } catch (\Throwable $e) {
            $code = $e->getCode() ?: 50000;
            $desc = $e->getMessage();
            // 受信调用失败也记录日志；但 uid 无效（内部传参错误）时只落应用日志，
            // 不写 uid=0 的调用记录（调用日志 uid 不得为 0，2026-12-10 口径）
            if ((int) $uid > 0) {
                self::pushFailureLog($jkMark, (int) $uid, $bizParams, $code, $desc, $source, $requestId);
            } else {
                \think\facade\Log::error('trusted gateway call without uid: jk_mark=' . $jkMark
                    . ', code=' . $code . ', ' . $desc);
            }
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
     * @param mixed  $point      校验前已读到的 member.point（null=未知，由 process 自行查询）
     * @return array {code, desc, data, request_id}
     */
    protected static function doHandle($uid, $jkMark, $bizParams, $logParams, $source, $requestId, $adjApiOpen = 0, $point = null)
    {
        $ctx = new GatewayContext($uid, $jkMark, $bizParams, $logParams, $source, $requestId);
        $ctx->adjApiOpen = (int) $adjApiOpen;

        // 核心流程：鉴权已在上层完成，此处仅 校验 → 转发 → 结算
        try {
            self::process($ctx, $point);
        } catch (\Throwable $e) {
            $ctx->code = $e->getCode() ?: 50000;
            $ctx->desc = $e->getMessage();
        }

        // 幂等占坑兜底释放：创建成功会在 process 第 6.5 步落定并清零 idemClaimId；
        // 其余任何退出路径（余额不足/预扣失败/上游失败/无 task_id/异常）都释放占坑，
        // 避免同号重提被永久卡在「占坑中」
        if ($ctx->idemClaimId > 0) {
            try {
                TaskIdemService::release($ctx->idemClaimId);
            } catch (\Throwable $e) {
                \think\facade\Log::error('task idem release error: claim_id=' . $ctx->idemClaimId . ' ' . $e->getMessage());
            }
            $ctx->idemClaimId = 0;
        }

        // 异步任务台账占坑兜底释放：提交成功已回填 task_id 时 taskRowPending 已清零，
        // 其余任何退出路径（余额不足/预扣失败/调用失败/无 task_id/异常）都释放占坑，
        // 避免同号重提被卡在「占坑中」（releaseClaim 仅删仍为占坑中的行，已落定行永不误删）
        if ($ctx->taskRowPending && $ctx->taskRowId > 0) {
            try {
                AsyncTaskService::releaseClaim($ctx->taskRowId);
            } catch (\Throwable $e) {
                \think\facade\Log::error('async task release error: row_id=' . $ctx->taskRowId . ' ' . $e->getMessage());
            }
            $ctx->taskRowPending = false;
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
     * @param mixed          $knownPoint 上游已读到的 member.point（null=未知）
     * @throws \Exception
     */
    protected static function process(GatewayContext $ctx, $knownPoint = null)
    {
        // 1. 速率限制（已简化为 no-op，限流下放给上游）
        RateLimitService::check($ctx->uid, $ctx->jkMark);

        // 2. 查找接口（Redis 缓存 5 分钟）
        $product = self::resolveProduct($ctx->jkMark);
        if (!$product) {
            throw new \Exception('接口不存在或已下架', 40302);
        }
        $ctx->product = $product;

        // 3. 检查用户是否已申请该接口（Redis 缓存 5 分钟，未申请状态只缓存 1 分钟）
        $_apk = 'gw:ap:' . $ctx->uid . ':' . $product['id'];
        // 哨兵值区分「未缓存」与「已缓存为未申请(false)」：旧写法 if (!$appProduct) 会把 false
        // 当成未命中，未申请的用户每次调用都打一次 DB，缓存等于摆设
        $appCached = Cache::get($_apk, '__gw_miss__');
        if ($appCached === '__gw_miss__') {
            $rowAp = GetapiAppProduct::where('uid', $ctx->uid)
                ->where('product_id', $product['id'])
                ->where('audit_status', 1)
                ->find();
            $appCached = $rowAp ? $rowAp->toArray() : false;
            // 已申请保持 300 秒；「未申请(false)」只留 60 秒，申请/审核通过后最迟 1 分钟生效
            Cache::set($_apk, $appCached, $appCached ? 300 : 60);
        }
        $appProduct = $appCached ?: null;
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

        // 3.5 幂等裁决（分流）：
        //   a) 同步结果幂等白名单（fileupload 等无 task_id 接口）：仍走 yzn_getapi_task_idem，
        //      第一层「日志自判定」查同号成功行回放原响应，第二层「claim 占坑/等待」防并发双执行；
        //   b) 任务类接口（notice_api=1）：统一由异步任务台账 yzn_getapi_async_tasks 接管
        //      （AsyncTaskService::claimOrHit）：新表同号已落定 task_id → 本地短路返回原任务；
        //      存量兼容只读回放调用日志 / yzn_getapi_task_idem；占坑行 task_id=NULL 120s 可回收。
        // 均放在余额校验与计费之前：幂等命中不因余额不足失败，也不触发任何预扣/结算。
        // 资格排除 taskresult 等查询类（notice_api=0 且不在白名单）。
        if (TaskIdemService::isSyncResultMark($ctx->jkMark)) {
            $serial = TaskIdemService::normalizeSerial($ctx->bizParams);
            if ($serial !== '') {
                // a. 日志自判定（fail-open：判定层故障不阻断正常调用，跳过继续 claim/原流程）
                try {
                    $hitLog = TaskIdemService::lookupLog(
                        $ctx->uid, $ctx->jkMark, $serial, (int) ($product['notice_api'] ?? 0));
                } catch (\Throwable $e) {
                    \think\facade\Log::error('task idem log lookup error: uid=' . $ctx->uid
                        . ' jk_mark=' . $ctx->jkMark . ' ' . $e->getMessage());
                    $hitLog = null;
                }
                if ($hitLog) {
                    $hit = TaskIdemService::buildHitResponse($hitLog);
                    $ctx->idemHit = true;
                    $ctx->code = 0;
                    $ctx->desc = $hit['desc'];
                    $ctx->data = $hit['data'];
                    return;
                }
                // b. claim 占坑/等待（并发防护，原逻辑不变）
                $claim = null;
                try {
                    $claim = TaskIdemService::claim($ctx->uid, $ctx->jkMark, $serial, (int) $product['id']);
                } catch (\Throwable $e) {
                    if ((int) $e->getCode() === 42902) {
                        throw $e;
                    }
                    // 幂等层故障（表缺失/DB 异常）fail-open：跳过幂等继续原流程，不阻断正常调用
                    \think\facade\Log::error('task idem claim error: uid=' . $ctx->uid
                        . ' jk_mark=' . $ctx->jkMark . ' ' . $e->getMessage());
                }
                if ($claim && $claim['state'] === 'hit') {
                    $hit = TaskIdemService::buildHitResponse($claim['row']);
                    $ctx->idemHit = true;
                    $ctx->code = 0;
                    $ctx->desc = $hit['desc'];
                    $ctx->data = $hit['data'];
                    return;
                }
                if ($claim && $claim['state'] === 'claimed') {
                    $ctx->idemClaimId = (int) $claim['id'];
                }
            }
        } elseif ((int) ($product['notice_api'] ?? 0) === 1) {
            // 任务类接口：异步任务台账服务统一接管提交幂等 + 占坑 + 台账
            try {
                $claim = AsyncTaskService::claimOrHit(
                    $ctx->uid,
                    (int) $product['id'],
                    $ctx->jkMark,
                    $ctx->bizParams,
                    $ctx->userIp,
                    $ctx->requestId
                );
            } catch (\Throwable $e) {
                if ((int) $e->getCode() === 42902) {
                    throw $e;
                }
                // 台账层故障（DB 异常）fail-open：跳过幂等占坑继续原流程，不阻断正常调用
                \think\facade\Log::error('async task claim error: uid=' . $ctx->uid
                    . ' jk_mark=' . $ctx->jkMark . ' ' . $e->getMessage());
                $claim = null;
            }
            if ($claim && $claim['state'] === 'hit') {
                $ctx->idemHit = true;
                $ctx->code = 0;
                $ctx->desc = $claim['desc'];
                $ctx->data = $claim['data'];
                return;
            }
            if ($claim && $claim['state'] === 'claimed') {
                $ctx->taskRowId = (int) $claim['id'];
                $ctx->taskRowPending = true;
            }
        }

        // 4. 预估费用校验（校验与扣费均基于 member.point 点数，非 amount 余额）
        //    六模式统一口径：per_call 固定价；五种按量模式按请求内容/文件元数据计量后算出精准应付额；
        //    per_upstream_cost 的余额门槛与原子预扣在步骤 5 prepay 行锁内完成。
        //    计量失败（三字段互斥/缺参/文件类型不符/元数据无效/文件不存在）抛 40002，
        //    由 doHandle 捕获写回 ctx，转发前拦截、零扣费。
        $estimate = BillingService::estimate($product, $ctx->bizParams);
        if ($estimate['cost'] > 0) {
            // 鉴权/受信调用已带到 point 时直接用快照，不再单查一次 member
            $point = $knownPoint !== null
                ? (float) $knownPoint
                : (float) Db::name('member')->where('id', $ctx->uid)->value('point');
            if ($point < $estimate['cost']) {
                throw new \Exception(sprintf('点数不足，本次调用预估费用 %.4f 元，请先充值', $estimate['cost']), 40201);
            }
        }

        // 5. 后付费：先落 intent（prepay=0）并启动，再预扣同事务写回（F2 事务边界重排）。
        // 旧序「prepay 独立事务先提交、intent 后落库」在崩溃/退款失败时产生孤儿预扣，
        // 72h sweep 扫不到；新序下钱与单据要么一起提交要么都不提交：
        //   intent 提交后、prepay 提交前崩溃 → prepay=0，无钱被扣，sweep 无动作；
        //   prepay 提交后崩溃 → intent 已携预扣，sweep/账单冲正均可兜底。
        if ($ctx->priceMode() === 'per_upstream_cost') {
            // 预扣额为接口级配置 yzn_getapi_product.prepay_point（取代旧全局 setting）：
            // 未配置（空或 0）即禁止调用，拦截发生在 intent 创建之前，不产生无用单据；
            // 余额不足（point < 预扣额）由步骤 5 prepay 行锁内原子校验（等值允许）。
            $prepayCfg = round((float) ($product['prepay_point'] ?? 0), 4);
            if ($prepayCfg <= 0) {
                throw new \Exception('该按量付费接口未配置预扣点数金额，暂不可调用', 40303);
            }
            $ctx->postpaidIntent = PostpaidIntentService::createOrReuse(
                $ctx->uid,
                $ctx->productId(),
                $ctx->jkMark,
                $ctx->requestId,
                $ctx->priceMode(),
                '0.0000',
                ''
            );
            if (!PostpaidIntentService::markStarted((string) $ctx->postpaidIntent['intent_no'])) {
                // 重复 request_id / 状态不可重入：预扣尚未发生，无需退款（旧序会先扣再靠 CAS 守卫退，守卫失败即净丢一笔）
                throw new \Exception('后付费调用意图已存在或状态不可重入', 40901);
            }
            try {
                $prepay = BillingService::prepay($ctx->uid, $product, $prepayCfg,
                    (string) $ctx->postpaidIntent['intent_no']);
                $ctx->prepayPoint = $prepay['prepay_point'];
                $ctx->prepayOrderNo = (string) $prepay['order_no'];
            } catch (\Throwable $e) {
                // 预扣失败：钱与写回已同事务回滚，intent 置 failed（prepay=0，sweep 无动作，
                // 迟到账单可从 failed 恢复按全额结算，语义不变）
                PostpaidIntentService::markFailed((string) $ctx->postpaidIntent['intent_no'], $e->getMessage());
                throw $e;
            }
        }

        // 6. 分发给插件（统一走 wcpython 通道转发到上游）
        $plugin = PluginService::create($product['jk_mark']);
        $ctx->plugin = $plugin;
        $plugin->setContext(['request_id' => $ctx->requestId]);
        try {
            $result = $plugin->invoke($ctx->bizParams);
        } catch (\Throwable $e) {
            if ($ctx->postpaidIntent) {
                PostpaidIntentService::markFailed((string) $ctx->postpaidIntent['intent_no'], $e->getMessage());
            }
            // 上游调用异常：立即退预扣（若上游实际已执行，迟到账单按 delta=实扣−0 全额结算，净账正确）
            self::refundPrepay($ctx, '服务调用异常');
            throw $e;
        }
        $ctx->code = isset($result['code']) ? (int) $result['code'] : 0;
        $ctx->desc = isset($result['desc']) ? $result['desc'] : '成功';
        $ctx->data = isset($result['data']) ? $result['data'] : null;

        // 6.5 任务幂等落定：上游创建成功（且非幂等命中）时回填占坑记录（status=1），
        // 供同号重提本地短路；非建任务响应（无 task_id）或失败时保持占坑，由 doHandle 兜底释放。
        // 同步结果幂等类（fileupload 无 task_id）落 result_json，命中时整体回放原业务响应。
        if ($ctx->idemClaimId > 0 && $ctx->code === 0 && !$ctx->idemHit) {
            $taskId = self::extractUpstreamTaskId($ctx->data);
            $isSync = TaskIdemService::isSyncResultMark($ctx->jkMark);
            $resultJson = '';
            if ($isSync && is_array($ctx->data)) {
                $encoded = json_encode($ctx->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $resultJson = is_string($encoded) ? $encoded : '';
            }
            if ($taskId !== '' || $resultJson !== '') {
                $taskMsg = (is_array($ctx->data) && isset($ctx->data['task_msg']) && is_scalar($ctx->data['task_msg']))
                    ? (string) $ctx->data['task_msg'] : '';
                try {
                    TaskIdemService::complete($ctx->idemClaimId, $taskId, $taskMsg, $resultJson);
                    $ctx->idemClaimId = 0;
                } catch (\Throwable $e) {
                    \think\facade\Log::error('task idem complete error: claim_id=' . $ctx->idemClaimId
                        . ' ' . $e->getMessage());
                }
            }
        }

        // 6.5.2 异步任务台账落定：任务类接口创建成功且返回 task_id 时，回填占坑行
        // （task_id / task_msg 落定）；无 task_id 或失败时保持占坑，由 doHandle 兜底释放。
        if ($ctx->taskRowPending && $ctx->taskRowId > 0 && $ctx->code === 0 && !$ctx->idemHit) {
            $taskId = self::extractUpstreamTaskId($ctx->data);
            if ($taskId !== '') {
                $taskMsg = (is_array($ctx->data) && isset($ctx->data['task_msg']) && is_scalar($ctx->data['task_msg']))
                    ? (string) $ctx->data['task_msg'] : '';
                try {
                    if (AsyncTaskService::completeClaim($ctx->taskRowId, $taskId, $taskMsg)) {
                        $ctx->taskRowPending = false;
                    }
                } catch (\Throwable $e) {
                    \think\facade\Log::error('async task complete error: row_id=' . $ctx->taskRowId
                        . ' ' . $e->getMessage());
                }
            }
        }

        if ($ctx->postpaidIntent) {
            if ($ctx->idemHit) {
                // 幂等命中：无上游执行、无成本 → failed + 立即退预扣（不 markFinished，
                // 避免预扣滞留等一张永不到达的账单；并发兜底迟到 0 元账单按 delta=0 无动作）
                PostpaidIntentService::markFailed(
                    (string) $ctx->postpaidIntent['intent_no'],
                    '幂等命中，未产生费用'
                );
                self::refundPrepay($ctx, '幂等命中');
            } elseif ($ctx->code === 0) {
                $taskId = self::extractUpstreamTaskId($ctx->data);
                if (!PostpaidIntentService::markFinished((string) $ctx->postpaidIntent['intent_no'], $taskId)) {
                    PostpaidIntentService::markFailed((string) $ctx->postpaidIntent['intent_no'], 'intent finished transition rejected');
                    // 上游已成功交付，账单必到：保留预扣等 settle 冲正（intent 会被账单恢复为 unknown），绝不退预扣
                    throw new \Exception('后付费调用意图完成状态写入失败', 50001);
                }
            } else {
                PostpaidIntentService::markFailed(
                    (string) $ctx->postpaidIntent['intent_no'],
                    'upstream code=' . $ctx->code . ': ' . $ctx->desc
                );
                // 交付失败：立即退预扣并同事务置 0；迟到账单若到达按全额结算（裁定 16 不变）
                self::refundPrepay($ctx, '服务调用失败(code=' . $ctx->code . ')');
            }
        }

        // 7. 成功后扣费结算：code=0 且非幂等命中才扣费（幂等命中未执行新业务、零成本），
        // 失败零扣费；per_upstream_cost 模式跳过即时结算：保留预扣，等账单到达后冲正（多退少补）
        $billingResult = null;
        if ($ctx->code === 0 && !$ctx->idemHit && $ctx->priceMode() !== 'per_upstream_cost') {
            try {
                $billingResult = BillingService::settle($ctx->uid, $product, $ctx->bizParams, $ctx->data, $estimate);
                $ctx->pointCost = $billingResult['point_cost'];
                $ctx->logUsage  = $billingResult['usage'];
                // 消费流水已在 settle() 的同一事务内写完，不再在 finalize 里另起事务外写入；
                // 【旧行为】事务外独立写一条资金流水且 insert 异常被 try/catch 吞掉，
                // 造成「点数已减、账单缺失」而接口照样返回成功。
            } catch (\Exception $e) {
                \think\facade\Log::error('billing settle error: ' . $e->getMessage());
            }
        }

        // 7.5 异步任务台账：回写计费/财务快照（仅任务类接口占坑行）
        if ($ctx->taskRowId > 0) {
            try {
                $intentNo = $ctx->postpaidIntent ? (string) $ctx->postpaidIntent['intent_no'] : '';
                $settleOrderNo = ($billingResult && isset($billingResult['order_no']))
                    ? (string) $billingResult['order_no'] : '';
                AsyncTaskService::bindFinancials(
                    $ctx->taskRowId,
                    $ctx->priceMode(),
                    $ctx->prepayPoint,
                    $intentNo,
                    $ctx->pointCost,
                    $settleOrderNo
                );
            } catch (\Throwable $e) {
                \think\facade\Log::error('async task bind financials error: row_id=' . $ctx->taskRowId
                    . ' ' . $e->getMessage());
            }
        }

        // 7.6 任务查询响应写回台账（taskresult：状态 / 失败原因 / 结果数据；终态失败触发全额退款）
        if ($ctx->jkMark === 'taskresult' && $ctx->code === 0 && is_array($ctx->data)) {
            try {
                AsyncTaskService::applyResponse($ctx->uid, $ctx->data);
            } catch (\Throwable $e) {
                \think\facade\Log::error('async task apply response error: uid=' . $ctx->uid
                    . ' ' . $e->getMessage());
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
        // log_disabled 由上游后台同步而来，与本站计费模式无任何互斥校验，故在此强制忽略。
        $logDisabled = !empty($ctx->product['log_disabled']) && $ctx->priceMode() !== 'per_upstream_cost';

        // 8. 调用日志：同步写 DB（log_disabled=1 时跳过）
        // point_status: per_call 与五种按量计费扣费成功后写 1；per_upstream_cost 写 0（等回调）
        // 【必须已解析到接口】接口不存在或已下架（40302）时不写：这类请求没有可归属的接口，
        // 落库只能得到 product_id=0 的空记录（列表页接口名称与标识均显示「-」），
        // 既不进任何接口的调用统计，也只会干扰排查。
        if (!$logDisabled && $ctx->product) {
            $pointStatus = ($ctx->priceMode() === 'per_upstream_cost') ? 0 : ($ctx->pointCost > 0 ? 1 : 0);
            $latencyMs = $ctx->latencyMs();
            $callLogId = self::pushLogToQueue([
                'app_id'        => 0,
                'product_id'    => $ctx->productId(),
                'jk_mark'       => $ctx->jkMark,
                'uid'           => $ctx->uid,
                'ip'            => $ctx->userIp,
                'params'        => self::maskParams($ctx->logParams),
                'code'          => $ctx->code,
                'point_cost'    => $ctx->pointCost,
                // 幂等命中本地短路 / 幂等并发等待超时（42902）拒绝：均未转发上游、未产生费用，
                // price_mode 置空串，避免 per_upstream_cost 的未结算流水保护（point_status=0）
                // 把这些零费用日志永久保留（同 pushFailureLog 口径）
                'price_mode'    => ($ctx->idemHit || (int) $ctx->code === 42902) ? '' : $ctx->priceMode(),
                'usage'         => $ctx->logUsage !== '' ? $ctx->logUsage : '',
                'upstream_request_id' => $ctx->upstreamRequestId,
                // 方案 B：调用方幂等序列号入库（幂等自判定真源；非幂等接口为归一后的空串）
                'serialnumber'  => TaskIdemService::normalizeSerial($ctx->bizParams),
                'latency_ms'    => $latencyMs,
                'request_id'    => $ctx->requestId,
                'response_desc' => $ctx->desc,
                'response_data' => $ctx->data !== null ? json_encode($ctx->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'source'        => $ctx->source,
                'create_time'   => time(),
                'point_status'  => $pointStatus,
                'prepay_point'  => $ctx->prepayPoint,
            ]);
            if ($callLogId > 0 && $ctx->postpaidIntent) {
                PostpaidIntentService::attachCallLog((string) $ctx->postpaidIntent['intent_no'], $callLogId);
            }
            if ($callLogId > 0 && $ctx->taskRowId > 0) {
                try {
                    AsyncTaskService::attachLogId($ctx->taskRowId, $callLogId);
                } catch (\Throwable $e) {
                    \think\facade\Log::error('async task attach log error: row_id=' . $ctx->taskRowId
                        . ' ' . $e->getMessage());
                }
            }
        }

        // 9. 消费记录：已在 BillingService::settle() 事务内写入，此处不再重复落库
        // （旧代码在此独立写资金流水并 try/catch 吞异常，与扣点不在同一事务，已移除）

        // 10. 累加接口调用次数（Redis INCR 原子计数，由定时任务回写 DB）
        // 复用框架缓存连接，不再为此另建一条 Redis 连接；未启用 Redis 时降级跳过
        if ($ctx->product) {
            try {
                if (self::redisEnabled()) {
                    Cache::inc('gw:call_count:' . $ctx->product['id']);
                }
            } catch (\Throwable $e) {
                // 静默：计数器累加失败不影响业务
            }
        }
    }

    // ==================== 日志写入 & Redis 工具 ====================

    /**
     * 退还本次预扣（上游调用异常/交付失败路径）：加点+收入流水+intent 预扣置 0 同事务。
     * F2 后预扣永远发生在 intent 落库之后，退款必有载体；退款失败不阻断响应也不置零 ctx：
     * 预扣保留在 intent 上，账单到达正常冲正，账单永不到达则由 72h 安全网（prepayRefundSweep）兜底退还。
     */
    private static function refundPrepay(GatewayContext $ctx, $detail)
    {
        if (PostpaidMoney::parseDeduct($ctx->prepayPoint) <= 0) {
            return;
        }
        $intentNo = $ctx->postpaidIntent ? (string) $ctx->postpaidIntent['intent_no'] : '';
        $reason = '返还：调用 ' . (isset($ctx->product['name']) ? $ctx->product['name'] : '')
            . '，接口标识：' . $ctx->jkMark . '，' . $detail . '，全额退还预扣 ' . $ctx->prepayPoint . ' 元';
        try {
            BillingService::refund($ctx->uid, $ctx->prepayPoint, BillingService::makeOrderNo('PR'),
                $reason, $intentNo);
        } catch (\Throwable $e) {
            \think\facade\Log::error('prepay refund error: request_id=' . $ctx->requestId
                . ', intent_no=' . $intentNo . ', ' . $e->getMessage());
            return;
        }
        $ctx->prepayPoint = '0.0000';
    }

    /** @var \Redis|null Redis 队列连接（db2，与 ThinkPHP Cache 共享）
     *  2026-12-08：调用计数已改走 Cache::inc（复用框架连接），本连接目前无人调用，
     *  保留给后续队列类扩展；若长期无使用方应连同 getQueueRedis() 一并删除。 */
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
     * 按接口标识解析「已上架」接口（gw:product:{mark} 5 分钟缓存的唯一公共入口，
     * GatewayService / Tool 等消费方一律走本方法，不得各自复制缓存逻辑）
     * @param string $jkMark
     * @return array|null 接口不存在或已下架时返回 null
     */
    public static function resolveProduct($jkMark)
    {
        if ($jkMark === null || $jkMark === '') {
            return null;
        }
        $_ck = 'gw:product:' . $jkMark;
        // 哨兵值区分「未缓存」与「已缓存为不存在(false)」：旧写法 if (!$product) 会把 false
        // 当成未命中，随机 jk_mark 刷接口时每个请求都打一次 DB，缓存等于摆设
        $cached = Cache::get($_ck, '__gw_miss__');
        if ($cached === '__gw_miss__') {
            $product = GetapiProduct::where('jk_mark', $jkMark)->where('status', 1)->find();
            $cached = $product ? $product->toArray() : false;
            Cache::set($_ck, $cached, 300);
        }
        return $cached ?: null;
    }

    /**
     * 按接口标识解析「任意状态」接口（含已下架，gw:product_any:{mark} 5 分钟缓存）。
     * 仅供 /authtool/apiquery 详情查询使用：已下架接口也要能查到 status=0 的文档与计费信息。
     * 网关鉴权/放行仍必须走 resolveProduct（只认 status=1），不得改用本方法。
     * @param string $jkMark
     * @return array|null 接口完全不存在时返回 null
     */
    public static function resolveProductAny($jkMark)
    {
        if ($jkMark === null || $jkMark === '') {
            return null;
        }
        $_ck = 'gw:product_any:' . $jkMark;
        $cached = Cache::get($_ck, '__gw_miss__');
        if ($cached === '__gw_miss__') {
            $product = GetapiProduct::where('jk_mark', $jkMark)->find();
            $cached = $product ? $product->toArray() : false;
            Cache::set($_ck, $cached, 300);
        }
        return $cached ?: null;
    }

    /**
     * 失效接口缓存（gw:product / gw:product_any 键的唯一失效入口）。
     * 凡写 yzn_getapi_product 的路径（后台编辑/上下架/删除、上游同步增改删）
     * 落库后必须调用，否则网关最长 5 分钟仍按旧价格/旧状态计费放行。
     * 新增接口也要调：清掉可能存在的「不存在(false)」哨兵，让新接口立即可调用。
     * @param string $jkMark
     */
    public static function invalidateProduct($jkMark)
    {
        $jkMark = (string) $jkMark;
        if ($jkMark !== '') {
            Cache::rm('gw:product:' . $jkMark);
            Cache::rm('gw:product_any:' . $jkMark);
        }
    }

    /**
     * 记录鉴权 / 前置校验失败调用（只记「能归属到接口 + 能归属到用户」的请求）
     *
     * 两道归属闸，任一不满足即不落库：
     * 1) 接口不存在或已下架（含 jk_mark 拼错）：连可归属的接口都没有，写进去只能是
     *    product_id=0 的空记录 —— 列表页接口名称与标识都显示「-」，既不进任何接口的
     *    统计，也只会干扰排查。
     * 2) uid<=0（缺凭证 / key 不存在）：调用方自身问题，无法归属到任何用户，写进去
     *    只能是 uid=0 的空记录。只有 key 有效、uid 可还原的系统侧拒绝（key 已关闭、
     *    IP 不在白名单、账号被禁用等）才保留，作为安全监控依据。
     * 接口存在时先按 jk_mark 反查补全 product_id，避免写成 product_id=0。
     * price_mode 恒为空串：失败调用未产生任何费用，不能带 per_upstream_cost 标记，
     * 否则「一键清理」的未结算流水保护会把这些零费用日志当成待结账流水永久保留。
     */
    protected static function pushFailureLog($jkMark, $uid, array $params, $code, $desc, $source, $requestId)
    {
        // 最后一道闸：调用日志不允许出现 uid=0 的记录（2026-12-10 口径）。
        // 内部受信通道传错 uid 也在此拦下，不污染业务表。
        if ((int) $uid <= 0) {
            return;
        }
        $product = self::resolveProduct($jkMark);
        if (!$product) {
            return;
        }
        self::pushLogToQueue([
            'app_id' => 0, 'product_id' => (int) $product['id'], 'uid' => (int) $uid,
            'jk_mark' => $jkMark,
            'ip' => request()->ip(), 'params' => self::maskParams($params),
            'code' => $code, 'point_cost' => 0,
            'price_mode' => '',
            'usage' => '', 'upstream_request_id' => '',
            'serialnumber' => TaskIdemService::normalizeSerial($params),
            'latency_ms' => 0,
            'request_id' => $requestId, 'response_desc' => $desc,
            'response_data' => null, 'source' => $source, 'create_time' => time(),
        ]);
    }

    /**
     * 写入调用日志（同步写 DB，每次调用即时落库）
     */
    protected static function pushLogToQueue(array $entry): ?int
    {
        try {
            $log = GetapiLog::create($entry);
            return $log && !empty($log->id) ? (int) $log->id : null;
        } catch (\Throwable $e) {
            // \Throwable：内存耗尽等 \Error 也要兜住，保证写日志失败不打断响应
            \think\facade\Log::error('writeLog error: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * 从上游业务响应提取任务号；同步接口允许没有任务号，由账单 tracking_id 继续关联。
     */
    private static function extractUpstreamTaskId($data): string
    {
        if (!is_array($data)) {
            return '';
        }
        foreach (['task_id', 'upstream_task_id'] as $key) {
            if (isset($data[$key]) && is_scalar($data[$key])) {
                return substr((string) $data[$key], 0, 64);
            }
        }
        return '';
    }

    /**
     * 鉴权失败时尽力还原调用者 uid（仅用于失败日志的归属判定，不参与任何鉴权决策）
     *
     * 返回值同时决定这条失败日志落不落库：<=0（缺凭证 / key 不存在）不落，>0 才落。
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
