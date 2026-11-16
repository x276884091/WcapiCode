<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 上游账单通知接收（acceptnotice）
// +----------------------------------------------------------------------
namespace app\getapi\controller;

use app\common\controller\Api as ApiController;
use app\getapi\model\GetapiSetting;
use app\getapi\service\PostpaidSettleService;
use think\Db;
use think\facade\Log;

/**
 * 上游账单通知控制器
 *
 * 接收来自 PythonCode 的账单通知，用于 per_upstream_cost 模式的异步扣费。
 * - POST getapi/acceptnotice/cost ：按 上游成本×加价倍数 扣费
 *
 * 【响应约定】PythonCode 侧以「响应体纯文本」为唯一判据（HTTP 状态码只写日志、不参与判定）：
 *   success  → 已入账，对方标记终态，不再重试
 *   skipped  → 与本站无关，不扣费，对方同样标记终态、不再重试
 *   其他/异常 → 对方判为失败，按 5分钟 / 30分钟 / 2小时 / 6小时 重试，最多重试 4 次（含首次共 5 次投递，跨约 6 小时）
 * 所以：只有「真错误且重试有意义」才允许返回失败。
 *      「这笔调用不是本站用户发起的」必须回 skipped，否则对方会白重试约 6 小时。
 *
 * 【扣费实现】签名校验、来源判定、产品/流水定位后，扣费核心统一委托
 *   PostpaidSettleService::settle()——被动通知与主动查询（cron）共用同一条结算路径，
 *   避免两套扣费逻辑漂移；防重扣闸口为 yzn_getapi_postpaid_bill.uk_bill_no + settle_status 条件更新。
 *
 * 【来源判定】notice_info.source 由 PythonCode 回传（源自本站 Proxy.php 发的 X-Call-Source 头）：
 *   gateway            → 经本站网关发起，应当扣费
 *   api/mcp/test/sync  → 对方站内直连调用（含对方开发自测），与本站无关
 *   空 / 字段缺失      → 老版本 PythonCode 或来源不明，降级为「能否在本站流水里找到」推断
 *
 * 【必填字段】notice_info.bill_no 是防重扣闸口（yzn_getapi_postpaid_bill.uk_bill_no），
 *   同时是验签票据的组成项，为空时本接口直接回 400（不再走到 settle()），
 *   对端按退避重投 5 次后放弃，这笔账就永远结不掉。下面的示例与 PythonCode 侧
 *   services/postpaid/notifier.py 逐字段对应。
 *
 * 【验签】sign = HMAC_SHA256(key = wcpython_appkey, msg = bill_no . '|' . tracking_id)，64 位小写 hex。
 *   发送端是 PythonCode app/services/notify/sender.py::generate_sign()，两侧必须同批上线
 *   （先部署本接收端，再重启对端 worker）。旧的 md5('pid=' . pid . appkey) 静态签名已下线：
 *   它不含单据信息，捕获一次即可对任意账单伪造无限额扣费指令。
 *   只签单据 ID 不签金额：charge_amount / upstream_price 是 float，Python str(0.0)="0.0"
 *   而 PHP (string)0.0="0"，跨语言规范化对不齐会造成永久 403。
 *
 * 通知内容示例：
 * {
 *   "uid": 1,
 *   "jk_mark": "doctranslate",
 *   "tracking_id": "tg01793867017272337",
 *   "notice_type": "cost",
 *   "notice_info": {
 *     "bill_no": "PB2026110516234150974",
 *     "service_module": "bailian_model",
 *     "interface_code": "qwen-mt-uni",
 *     "upstream_dosage": "本次调用，输入文档 4000 tokens。",
 *     "upstream_price": 0.08,
 *     "markup_ratio": 5,
 *     "charge_amount": 0.4,
 *     "billing_items": [
 *       {"type": "mt_document_input_token", "name": "文档输入", "quantity": 4000, "unit": "tokens", "unit_price": 0.02, "amount": 0.08}
 *     ],
 *     "usage_json": {"input_tokens": 4000, "output_tokens": 4000,
 *                    "input_tokens_details": {"document_tokens": 4000}},
 *     "upstream_tracking_id": "e47acc3f-519e-943a-ab79-e6fbebdddedd",
 *     "source": "gateway"
 *   },
 *   "created_at": 1793527431,
 *   "sign": "9f2c4a7e1b8d3f6052a9c4e7b1d8f3062a5c9e4b7d1f8036a2c5e9b4d7f1083a"
 * }
 *
 * 【降级兼容】charge_amount 缺失时 settle() 用 upstream_price × markup_ratio 兜底，
 *   markup_ratio 缺失时用产品表值兜底；billing_items / usage_json 缺失只影响明细展示，不影响扣费。
 */
class Acceptnotice extends ApiController
{
    /** 需要异步扣费的产品计费模式 */
    const COST_PRICE_MODE = 'per_upstream_cost';

    /**
     * 上游成本账单通知（per_upstream_cost 异步后扣费）
     *
     * PhpCode 不感知上游计费口径，仅按 上游实际费用 × 产品加价倍数 扣费。
     * @return \think\Response
     */
    public function cost()
    {
        // ── 1. 解析请求体 ──
        $rawBody = file_get_contents('php://input');
        $data = json_decode($rawBody, true);
        if (!is_array($data) || !$data) {
            Log::error('acceptnotice/cost: invalid JSON body, raw=' . substr((string) $rawBody, 0, 200));
            return $this->fail('invalid request body', 400);
        }

        $jkMark     = isset($data['jk_mark']) ? trim((string) $data['jk_mark']) : '';
        $trackingId = isset($data['tracking_id']) ? trim((string) $data['tracking_id']) : '';
        $noticeType = isset($data['notice_type']) ? trim((string) $data['notice_type']) : '';
        $sign       = isset($data['sign']) ? trim((string) $data['sign']) : '';
        $noticeInfo = (isset($data['notice_info']) && is_array($data['notice_info'])) ? $data['notice_info'] : [];

        if ($jkMark === '' || $trackingId === '') {
            Log::error('acceptnotice/cost: missing jk_mark or tracking_id');
            return $this->fail('missing required fields: jk_mark / tracking_id', 400);
        }
        // 本动作只处理成本通知；tokens/task 通知已废弃，误投必须让对方看见
        if ($noticeType !== '' && $noticeType !== 'cost') {
            Log::error('acceptnotice/cost: unsupported notice_type=' . $noticeType . ', tracking_id=' . $trackingId);
            return $this->fail('unsupported notice_type: ' . $noticeType, 400);
        }

        // ── 2. 验签：动态票据 HMAC_SHA256(key=appkey, msg=bill_no|tracking_id) ──
        // 发送端 PythonCode app/services/notify/sender.py::generate_sign()，两侧同批上线。
        // wcpython_pid 已废弃不再读取：静态签名取消后它没有任何用途。
        // 签名不符属于安全问题，重试也不会变好，但仍返回失败以便对方留下告警痕迹。
        $billNo = isset($noticeInfo['bill_no']) ? trim((string) $noticeInfo['bill_no']) : '';
        if ($billNo === '') {
            Log::error('acceptnotice/cost: missing notice_info.bill_no, tracking_id=' . $trackingId);
            return $this->fail('missing required field: notice_info.bill_no', 400);
        }
        $appkey = (string) GetapiSetting::get('wcpython_appkey', '');
        $expect = hash_hmac('sha256', $billNo . '|' . $trackingId, $appkey);
        if ($appkey === '' || !hash_equals($expect, $sign)) {
            Log::warning('acceptnotice/cost: sign mismatch, jk_mark=' . $jkMark . ', tracking_id=' . $trackingId);
            return $this->fail('signature verification failed', 403);
        }

        // ── 3. 来源判定：对方明确告知不是经本站网关发起 → 不扣费，直接结束 ──
        $source = isset($noticeInfo['source']) ? trim((string) $noticeInfo['source']) : '';
        if ($source !== '' && $source !== 'gateway') {
            Log::info('acceptnotice/cost: [skip] 非本站网关发起(source=' . $source . '), jk_mark=' . $jkMark
                . ', tracking_id=' . $trackingId);
            return $this->skipped('call not initiated by this gateway (source=' . $source . ')');
        }
        // $source === 'gateway' → 必须扣费，查不到就是真异常
        // $source === ''        → 来源不明，按「能否在本站流水里找到」推断（兼容老版本）

        // ── 4. 查找产品 ──
        // 不按 status 过滤：调用已经发生了，产品事后被下架/删除不该导致这笔账收不回来
        $product = Db::name('getapi_product')->where('jk_mark', $jkMark)->find();
        if (!$product) {
            if ($source === 'gateway') {
                // 网关放行过说明当时产品存在，现在查不到 = 产品被删/jk_mark 被改，需人工介入
                Log::error('acceptnotice/cost: [missing-bill] 网关调用却查不到产品, jk_mark=' . $jkMark
                    . ', tracking_id=' . $trackingId);
                return $this->fail('product not found: ' . $jkMark, 404);
            }
            Log::warning('acceptnotice/cost: [skip] product not found, jk_mark=' . $jkMark
                . ', tracking_id=' . $trackingId);
            return $this->skipped('product not found');
        }
        if ((int) $product['status'] !== 1) {
            Log::warning('acceptnotice/cost: 产品已下架仍收到账单, jk_mark=' . $jkMark . ', product_id=' . $product['id']);
        }

        // 计费模式不符：本站按次/按字符已在网关即时结算过，再扣就是重复扣费
        if ($product['price_mode'] !== self::COST_PRICE_MODE) {
            Log::warning('acceptnotice/cost: [skip] billing mode mismatch, jk_mark=' . $jkMark
                . ', local_mode=' . $product['price_mode'] . ', tracking_id=' . $trackingId
                . ' —— 两侧计费口径不一致，请核对产品配置');
            return $this->skipped('product billing mode mismatch: ' . $product['price_mode']);
        }

        // ── 5. 查找本站调用流水（定位扣费主体 uid；与主动查询共用 findCallLog）──
        $upstreamTrackingId = isset($noticeInfo['upstream_tracking_id'])
            ? trim((string) $noticeInfo['upstream_tracking_id']) : '';
        $log = PostpaidSettleService::findCallLog((int) $product['id'], $trackingId, $upstreamTrackingId);
        if (!$log) {
            if ($source === 'gateway') {
                // 网关发起却找不到流水 = 真漏账（流水被清空 / 写入失败 / product_id 漂移）
                Log::error('acceptnotice/cost: [missing-bill] 网关调用却查不到流水, jk_mark=' . $jkMark
                    . ', tracking_id=' . $trackingId . ', product_id=' . $product['id']
                    . ', upstream=' . $upstreamTrackingId);
                return $this->fail('call log not found for gateway-initiated call', 404);
            }
            Log::warning('acceptnotice/cost: [skip] log not found, jk_mark=' . $jkMark
                . ', tracking_id=' . $trackingId . ', product_id=' . $product['id']);
            return $this->skipped('call log not found');
        }

        // 流水 code != 0：本站网关这一侧没把结果交付成功（典型是 Proxy 的超时中断，
        // 超时上限取 getapi 模块后台设置 wcpython_timeout，代码默认 30、生产现配 185），
        // 但账单是 PythonCode 按上游真实用量算出来的——成本已经发生，就照收。
        // 【旧做法】在这里直接回 skipped、不扣费：上游已花掉的钱永久收不回，两条结算
        // 路径（通知 + cron 主动查询）都静默跳过且不告警（技术负责人裁定 16：照扣，但必须留痕）。
        // 真正的防御是上面 findCallLog 找不到流水（不知道扣谁的钱），那个依旧不扣。
        $settleNote = '';
        if ((int) $log['code'] !== 0) {
            $settleNote = sprintf('（网关未成功交付 code=%s，按上游真实成本结算）', $log['code']);
            Log::warning('acceptnotice/cost: 流水未成功却有账单，按裁定照扣并留痕, log_id=' . $log['id']
                . ', code=' . $log['code'] . ', tracking_id=' . $trackingId);
        }

        // ── 6. 交给统一结算服务（通知路径与主动查询共用同一条扣费实现，杜绝两套逻辑漂移）──
        // 扣费主体 = 本站 getapi_log.uid，绝非 PythonCode 回传的 uid（那是对方站内会员ID）。
        // charge_amount / markup_ratio 以 PythonCode 传来的为准（对方按其档位与倍数已算好）。
        $result = PostpaidSettleService::settle([
            'bill_no'       => $billNo,
            'jk_mark'       => $jkMark,
            'tracking_id'   => $trackingId,
            'uid'           => (int) $log['uid'],
            'log_id'        => (int) $log['id'],
            'upstream_cost' => isset($noticeInfo['upstream_price']) ? (float) $noticeInfo['upstream_price'] : 0.0,
            'markup_ratio'  => isset($noticeInfo['markup_ratio'])
                ? (float) $noticeInfo['markup_ratio'] : (float) $product['markup_ratio'],
            'charge_amount' => isset($noticeInfo['charge_amount']) ? (float) $noticeInfo['charge_amount'] : null,
            'billing_items' => (isset($noticeInfo['billing_items']) && is_array($noticeInfo['billing_items']))
                ? $noticeInfo['billing_items'] : [],
            'usage_json'    => (isset($noticeInfo['usage_json']) && is_array($noticeInfo['usage_json']))
                ? $noticeInfo['usage_json'] : [],
            'usage_text'    => isset($noticeInfo['upstream_dosage']) ? trim((string) $noticeInfo['upstream_dosage']) : '',
            'product_name'  => isset($product['name']) ? (string) $product['name'] : '',
            'settle_way'    => 'notice',
            'settle_note'   => $settleNote,
        ]);

        // ── 7. 结果映射到响应约定（纯文本 success/skipped 是对方唯一判据）──
        //   settled / duplicated → success（duplicated 是幂等命中，等价于已入账）
        //   failed               → 非 2xx，让对方按重试策略重投
        if ($result['status'] === PostpaidSettleService::ST_FAILED) {
            return $this->fail($result['msg'], 500);
        }
        return $this->ok();
    }

    /**
     * 已入账：返回纯文本 success（PythonCode 判据）
     * @return \think\Response
     */
    protected function ok()
    {
        return response('success', 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /**
     * 与本站无关：不扣费，但必须让对方停止重试 → 返回纯文本 skipped
     * @param string $reason 跳过原因（仅写入响应体便于对方日志留痕）
     * @return \think\Response
     */
    protected function skipped($reason = '')
    {
        return response('skipped', 200, [
            'Content-Type'  => 'text/plain; charset=utf-8',
            'X-Skip-Reason' => $reason,
        ]);
    }

    /**
     * 真错误：返回带原因的非 2xx（让对方重试并留下告警）
     *
     * 不能用父类 error()：它走 Response::create($array, null, $code)，
     * $type 为 null 时落到 config('default_return_type')='html'，数组不会被序列化 → 响应体 0 字节，
     * 调用方日志里就是一行空白。这里显式输出 JSON。
     *
     * @param string $msg      错误原因
     * @param int    $httpCode HTTP 状态码
     * @return \think\Response
     */
    protected function fail($msg, $httpCode = 400)
    {
        $body = json_encode([
            'code' => $httpCode,
            'msg'  => $msg,
            'time' => time(),
            'data' => null,
        ], JSON_UNESCAPED_UNICODE);
        return response($body, $httpCode, ['Content-Type' => 'application/json; charset=utf-8']);
    }
}
