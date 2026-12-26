<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 网关请求上下文对象
// | 贯穿单次 API 调用的核心流程与后置处理，避免在方法间传递大量散参，
// | 同时集中承载解析结果（product/appProduct/plugin）与计费/响应结果。
// +----------------------------------------------------------------------
namespace app\getapi\library;

class GatewayContext
{
    // ===== 请求标识 =====
    /** @var int 用户ID */
    public $uid = 0;
    /** @var string 接口标识 */
    public $jkMark = '';
    /** @var string 请求唯一ID */
    public $requestId = '';
    /** @var string 请求来源: test/developer/web/other */
    public $source = 'other';
    /** @var float 请求开始时间(microtime) */
    public $startTime = 0.0;
    /** @var string 客户端IP */
    public $userIp = '';

    // ===== 入参 =====
    /** @var array 业务参数(已去除鉴权字段) */
    public $bizParams = [];
    /** @var array 日志记录用参数(handle 含鉴权字段, trusted 同 bizParams) */
    public $logParams = [];

    // ===== 解析结果 =====
    /** @var array|null 接口产品 */
    public $product = null;
    /** @var array|null 用户申请记录 */
    public $appProduct = null;
    /** @var object|null 插件实例 */
    public $plugin = null;
    /** @var array|null 后付费调用前意图 */
    public $postpaidIntent = null;
    /** @var int 异步任务幂等占坑记录ID（yzn_getapi_task_idem.id，0=未占坑或已落定/已释放） */
    public $idemClaimId = 0;
    /** @var bool 本次响应为任务幂等命中（本地短路返回原任务，未转发上游、未扣费） */
    public $idemHit = false;
    /** @var int 异步任务台账行ID（yzn_getapi_async_tasks.id，0=无） */
    public $taskRowId = 0;
    /** @var bool 异步任务占坑尚未落定（doHandle 兜底释放条件） */
    public $taskRowPending = false;

    // ===== 用户配置 =====
    /** @var int 自动添加接口开关（1=开启时未申请的接口自动添加） */
    public $adjApiOpen = 0;

    // ===== 响应/计费结果 =====
    /** @var int 业务返回码 */
    public $code = 0;
    /** @var string 业务返回描述 */
    public $desc = '成功';
    /** @var mixed 业务返回数据 */
    public $data = null;
    /** @var float 本次扣除点数(元) */
    public $pointCost = 0;
    /** @var string 本次预扣点数(元，4位定点字符串；per_upstream_cost 转发前预扣，冲正算差额用） */
    public $prepayPoint = '0.0000';
    /** @var string 本次预扣 PP 流水单号（落 intent.prepay_order_no，对账资金落点凭据） */
    public $prepayOrderNo = '';
    /** @var string|int 用量(per_call=1, 五种按量模式=字符数/张数/页数/秒数/KB, per_upstream_cost=回调后填) */
    public $logUsage = '';
    /** @var string 上游唯一编号 */
    public $upstreamRequestId = '';

    /**
     * @param int    $uid       用户ID
     * @param string $jkMark    接口标识
     * @param array  $bizParams 业务参数
     * @param array  $logParams 日志参数
     * @param string $source    请求来源
     * @param string $requestId 请求唯一ID
     */
    public function __construct($uid, $jkMark, $bizParams, $logParams, $source, $requestId)
    {
        $this->uid       = (int) $uid;
        $this->jkMark    = $jkMark;
        $this->bizParams = $bizParams;
        $this->logParams = $logParams;
        $this->source    = $source;
        $this->requestId = $requestId;
        $this->startTime = microtime(true);
        $this->userIp    = request()->ip();
    }

    /**
     * 从请求开始到当前的耗时(毫秒)
     * @return int
     */
    public function latencyMs()
    {
        return (int) ((microtime(true) - $this->startTime) * 1000);
    }

    /**
     * 产品ID(产品未解析时返回 0)
     * @return int
     */
    public function productId()
    {
        return $this->product ? (int) $this->product['id'] : 0;
    }

    /**
     * 计价模式(产品未解析时返回空串)
     * @return string
     */
    public function priceMode()
    {
        return $this->product ? (string) $this->product['price_mode'] : '';
    }
}
