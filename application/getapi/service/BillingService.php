<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 计费服务（统一六模式：调用前预估校验 + code=0 成功后结算）
// | 六种计费模式（与上游 app/services/_common/price_calc.py 同口径）：
// |   per_call 每次 / per_input_chars 每百字符 / per_image 每张 /
// |   per_page 每页 / per_second 每秒 / per_size 每100kb
// | per_upstream_cost 转发前原子预扣 prepay()/失败退预扣 refund()，
// | 账单到达后由 PostpaidSettleService 按实际消费冲正（多退少补），不走本 settle()
// | 硬约束（铁律）：file_id / content·text（同属文本类，可同传取 content）/ image_several 三类互斥；
// | 计费模式与字段严格绑定，缺参/文件类型不符/元数据无效一律 40002，不兜底；
// | 全部向上取整，费用 4 位小数。
// +----------------------------------------------------------------------
namespace app\getapi\service;

use app\getapi\library\PostpaidMoney;
use app\getapi\library\PythonSyncClient;
use app\pay\library\FundLog;
use think\Db;
use think\facade\Log;

require_once __DIR__ . '/../../pay/library/FundLog.php';

class BillingService
{
    /** 六种计费模式白名单（顺序即对客展示顺序） */
    const PRICE_MODES = ['per_call', 'per_input_chars', 'per_image', 'per_page', 'per_second', 'per_size'];

    /** 需要按请求内容计量的五种模式（除按次外） */
    const METERED_MODES = ['per_input_chars', 'per_image', 'per_page', 'per_second', 'per_size'];

    /** 互斥分组（铁律）：三类仅可命中一类；content 与 text 同属文本类，可同传（取 content） */
    const EXCLUSIVE_GROUPS = [
        'file_id'       => ['file_id'],
        'content/text'  => ['content', 'text'],
        'image_several' => ['image_several'],
    ];
    const EXCLUSIVE_MSG = '请求参数 file_id、content/text、image_several 仅可传入一类';

    /** 对客错误文案（40002；不兜底） */
    const FILE_TYPE_MSG = '传入的文件类型不符合要求';
    const META_INVALID_MSG = '文件信息异常，无法计费';

    /** 按页 / 按时长支持的文件后缀（与上游 app/utils/file_meta.py 同源） */
    const PAGE_EXTS = ['pdf', 'pptx'];
    const MEDIA_EXTS = ['mp3', 'wav', 'aac', 'flac', 'mp4', 'mov', 'mkv', 'webm'];

    /**
     * 预估费用（调用前校验 + 计量；六模式统一口径）
     * 注意：计量失败（三类互斥/缺参/文件类型不符/元数据无效/文件不存在）直接抛 40002，不兜底；
     * 查询文件元数据内部通信失败抛 50001。
     * @param array $product   产品记录（price_mode/price）
     * @param array $bizParams 业务参数（已去除鉴权字段）
     * @return array ['cost' => float 本次费用(元), 'est_tokens' => int|null 字符数(per_input_chars),
     *               'require_balance' => bool 是否仅校验余额>0（per_upstream_cost 为 true）,
     *               'usage' => int|string 原始计量数, 'units' => int 计费单位数,
     *               'usage_source' => string 用量来源]
     */
    public static function estimate($product, $bizParams)
    {
        $mode   = isset($product['price_mode']) ? $product['price_mode'] : 'per_call';
        $jkMark = isset($product['jk_mark']) ? trim((string) $product['jk_mark']) : '';

        // 三类互斥铁律：对所有计费模式生效
        self::validateExclusiveFields($bizParams);

        // per_upstream_cost：调用前不可知实际用量，不精确预估，仅校验余额 > 0
        if ($mode === 'per_upstream_cost') {
            return ['cost' => 0, 'est_tokens' => null, 'require_balance' => true,
                    'usage' => '', 'units' => 0, 'usage_source' => ''];
        }

        // per_call：固定单价
        if ($mode === 'per_call') {
            return ['cost' => self::calcFee(isset($product['price']) ? $product['price'] : 0, 1),
                    'est_tokens' => null, 'require_balance' => false,
                    'usage' => 1, 'units' => 1, 'usage_source' => ''];
        }

        if (!in_array($mode, self::METERED_MODES, true)) {
            throw new \Exception('不支持的计费类型', 40002);
        }

        $usage = self::calcMeteredUsage($mode, $bizParams, $jkMark);
        $cost  = self::calcFee(isset($product['price']) ? $product['price'] : 0, $usage['units']);
        return [
            'cost'            => $cost,
            'est_tokens'      => $mode === 'per_input_chars' ? $usage['quantity'] : null,
            'require_balance' => false,
            'usage'           => $usage['quantity'],
            'units'           => $usage['units'],
            'usage_source'    => 'estimated',
        ];
    }

    /**
     * 成功结算（code=0 后调用；失败调用方不调用本方法，零扣费）
     * 六模式（除 per_upstream_cost）均复用 estimate() 的同一口径结果结算：
     * 全部走 member.point 原子扣；余额不足则透支为负（欠费体现为 member.point 负余额，可追缴）
     * 注意：per_upstream_cost 不走本方法，由 GatewayService 跳过，等 acceptnotice/cost 回调
     * @param int        $uid        用户ID
     * @param array      $product    产品记录
     * @param array      $bizParams  业务参数（已去除鉴权字段）
     * @param mixed      $data       插件响应 data
     * @param array      $estimate   调用前 estimate() 的结果（与预估同口径，避免二次计量/查元数据）
     * @return array ['point_cost' => float,
     *               'usage' => string|int 用量(per_call=1, 按量模式=字符数/张数/页数/秒数/KB),
     *               'usage_source' => reported/estimated/'', 'order_no' => string]
     */
    public static function settle($uid, $product, $bizParams, $data, array $estimate)
    {
        $usage       = isset($estimate['usage']) ? $estimate['usage'] : '';
        $usageSource = isset($estimate['usage_source']) ? $estimate['usage_source'] : '';
        $cost        = round((float) (isset($estimate['cost']) ? $estimate['cost'] : 0), 4);

        // 余额原子扣：单条 UPDATE 天然原子；余额不足则透支为负（欠费体现为 member.point 负余额，
        // 与 Acceptnotice 后付费口径一致）。旧 GREATEST(...,0) 把欠费 floor 到 0 → 平台吃账、欠费无凭据，故移除
        if ($cost <= 0) {
            return ['point_cost' => 0, 'usage' => $usage, 'usage_source' => $usageSource, 'order_no' => ''];
        }

        // 【扣点 + 消费流水同事务】
        // 旧行为：这里只扣点，消费流水由 GatewayService::finalize 在事务外另写一条，且
        // insert 异常被 try/catch 吞成一行日志。结果「点数已减、账单永久缺失」而接口照样
        // 返回成功，对账时钱账不平。现把两者合进一个事务：流水写不进去就整体回滚。
        // 回滚的代价是「这一单没扣到」（宁可少扣），优于「扣了钱查无此账」（无法对账/无法退）。
        $prefix = config('database.prefix');
        $orderNo = self::makeOrderNo('GC');
        Db::startTrans();
        try {
            // 扣减用相对 UPDATE（point = point - ?），并发下天然不丢更新（不需要读→写回）；
            // 读一次当前值仅用于欠费告警，不再加 FOR UPDATE：旧写法行锁跨 UPDATE + 流水 INSERT
            // 全程持有，平白拉长锁持有时间，而回读只是为了反推“实际扣了多少”。
            $before = (float) Db::name('member')->where('id', $uid)->value('point');
            $affected = Db::execute("UPDATE `{$prefix}member` SET point = point - ? WHERE id = ?", [$cost, $uid]);
            // 影响 1 行即表示扣减已发生，实际费用就是名义费用（相对扣减不会多扣也不会少扣）；
            // 0 行（用户不存在）时记 0，不写虚假金额。
            $actual = $affected > 0 ? round($cost, 4) : 0.0;
            if ($affected > 0 && round($before - $cost, 4) < 0) {
                Log::warning('billing settle: [arrears] 点数不足已透支, uid=' . $uid
                    . ', 应付=' . $cost . ', 扣后余额=' . round($before - $cost, 4));
            }

            self::writeSpendRecord($uid, $actual, $product, $orderNo);
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            // 扣费链路自身出错不能把用户请求带崩：返回 0 费用 + 错误日志留痕
            Log::error('billing settle transaction error, uid=' . $uid . ', jk_mark='
                . (isset($product['jk_mark']) ? $product['jk_mark'] : '')
                . ', cost=' . $cost . ', error=' . $e->getMessage());
            return ['point_cost' => 0, 'usage' => $usage, 'usage_source' => $usageSource, 'order_no' => ''];
        }

        return ['point_cost' => $actual, 'usage' => $usage, 'usage_source' => $usageSource, 'order_no' => $orderNo];
    }

    /**
     * 按量付费原子预扣（转发上游之前，member 行锁内「校验 point >= 预扣额 + 扣减 + 预扣流水」单事务）。
     * 并发突发调用被行锁串行化预留，在途未出账调用数 <= floor(点数/预扣额)，预扣阶段点数不会变负。
     * $prepayAmount <= 0 时退化为仅校验 point > 0，不扣点（兼容旧口径，账单到达全额扣）。
     * 点数不足抛 40201（转发前拦截）；DB 异常回滚后抛 50001（fail-closed，与 v2 强事务一致，禁止无预留调用）。
     * F2：$intentNo 非空且实扣 > 0 时，同事务 CAS 把预扣额与 PP 单号写回 intent
     * （status IN created/upstream_started 且 prepay_point='0.0000'）；0 行即整体回滚——
     * 钱与单据要么一起提交要么都不提交，消灭「钱扣了但没有任何 intent」的孤儿预扣窗口。
     * @param int    $uid          用户ID
     * @param array  $product      产品信息（需含 name, jk_mark）
     * @param float  $prepayAmount 预扣点数(元)，来自接口级 yzn_getapi_product.prepay_point（GatewayService 已守卫 >0）
     * @param string $intentNo     关联 intent（空=不写回，兼容旧调用方）
     * @return array ['prepay_point' => string 实扣定点字符串(4位), 'order_no' => string 预扣流水号(无扣为空)]
     */
    public static function prepay($uid, $product, $prepayAmount, $intentNo = '')
    {
        $uid = (int) $uid;
        $amount = round((float) $prepayAmount, 4);
        if ($amount < 0) {
            $amount = 0.0;
        }
        $amountScaled = PostpaidMoney::parseDeduct(number_format($amount, 4, '.', ''));
        $orderNo = $amountScaled > 0 ? self::makeOrderNo('PP') : '';
        Db::startTrans();
        try {
            $member = Db::name('member')->where('id', $uid)->lock(true)->find();
            if (!$member) {
                throw new \Exception('用户不存在', 40101);
            }
            $point = PostpaidMoney::parsePoint((string) $member['point']);
            if ($amountScaled > 0) {
                if ($point < $amountScaled) {
                    throw new \Exception(sprintf('点数不足，调用该按量付费接口需预扣 %s 元，请先充值',
                        PostpaidMoney::formatDeduct($amountScaled)), 40201);
                }
                $updated = Db::name('member')->where('id', $uid)->where('point', (string) $member['point'])
                    ->update(['point' => PostpaidMoney::formatPoint($point - $amountScaled)]);
                if ($updated !== 1) {
                    throw new \RuntimeException('预扣点数条件更新失败', 50001);
                }
                self::writeSpendRecord($uid, PostpaidMoney::formatDeduct($amountScaled), $product, $orderNo,
                    '预扣：按量付费预付 ' . PostpaidMoney::formatDeduct($amountScaled) . ' 元，出账后按实际消费冲正（多退少补）', '网关预扣');
                if ($intentNo !== '') {
                    // 同事务写回 intent：状态守卫 + prepay_point='0.0000' 防重复预扣；
                    // 0 行（已终态/已有预扣/并发抢占）即抛错回滚，扣点与流水一并撤销。
                    $written = Db::name('getapi_postpaid_intent')->where('intent_no', $intentNo)
                        ->where('status', 'IN', ['created', 'upstream_started'])
                        ->where('prepay_point', '0.0000')
                        ->update([
                            'prepay_point' => PostpaidMoney::formatDeduct($amountScaled),
                            'prepay_order_no' => $orderNo,
                            'updated_at' => time(),
                        ]);
                    if ($written !== 1) {
                        throw new \RuntimeException('预扣写回 intent 条件更新失败（状态不可重入或已有预扣）', 50001);
                    }
                }
            } elseif ($point <= 0) {
                throw new \Exception('点数余额不足，请先充值', 40201);
            }
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            if ((int) $e->getCode() === 40201 || (int) $e->getCode() === 40101) {
                throw $e;
            }
            Log::error('billing prepay error, uid=' . $uid . ', jk_mark='
                . (isset($product['jk_mark']) ? $product['jk_mark'] : '') . ', error=' . $e->getMessage());
            throw new \Exception('预扣点数失败，请稍后重试', 50001);
        }
        return ['prepay_point' => PostpaidMoney::formatDeduct($amountScaled), 'order_no' => $orderNo];
    }

    /**
     * 退还预扣（交付失败立即退 / 安全网超时退），加点 + 收入流水同事务。
     * $intentNo 非空时，同事务先 CAS 将 intent.prepay_point 置 0（防 settle 再按预扣冲正造成双退）；
     * CAS 影响 0 行（已被结算/已被退）则整体回滚，绝不重复退。
     * @param int    $uid          用户ID
     * @param string $amount       退还金额定点字符串（4位，如 '10.0000'）
     * @param string $orderNo      收入流水号（PR 前缀）
     * @param string $reason       返还原因（写入资金日志 notes 附加说明）
     * @param string $intentNo     关联 intent（空=不动 intent，如 intent 尚未创建）
     * @param array  $fromStatuses 允许退预扣的 intent 状态（CAS 守卫）
     * @param string $event        资金日志事件名（默认 网关返还）
     */
    public static function refund($uid, $amount, $orderNo, $reason, $intentNo = '', array $fromStatuses = ['failed'], $event = '网关返还')
    {
        $uid = (int) $uid;
        $scaled = PostpaidMoney::parseDeduct($amount);
        if ($scaled <= 0) {
            return;
        }
        Db::startTrans();
        try {
            if ($intentNo !== '') {
                $cleared = Db::name('getapi_postpaid_intent')->where('intent_no', $intentNo)
                    ->where('status', 'IN', $fromStatuses)
                    ->where('prepay_point', $amount)
                    ->update(['prepay_point' => '0.0000', 'updated_at' => time()]);
                if ($cleared !== 1) {
                    throw new \RuntimeException('退预扣 intent 条件更新失败（已结算或已退还）', 50001);
                }
            }
            self::refundPointInTx($uid, $amount, $orderNo, $reason, $event);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            Log::error('billing refund error, uid=' . $uid . ', intent_no=' . $intentNo
                . ', amount=' . $amount . ', error=' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * 退还点数（会员行锁 + 相对校验更新 + 收入流水；不开事务、不改 intent）。
     * 供 BillingService::refund 与异步任务失败退款共用，要求在调用方事务内执行。
     * @param int    $uid     用户ID
     * @param string $amount  退还金额定点字符串（4位，如 '10.0000'）
     * @param string $orderNo 收入流水号（PR 前缀）
     * @param string $reason  返还原因（写入资金日志 notes 附加说明）
     * @param string $event   资金日志事件名（默认 网关返还）
     */
    public static function refundPointInTx($uid, $amount, $orderNo, $reason, $event = '网关返还')
    {
        $uid = (int) $uid;
        $amount = (string) $amount;
        $scaled = PostpaidMoney::parseDeduct($amount);
        if ($scaled <= 0) {
            return;
        }
        $member = Db::name('member')->where('id', $uid)->lock(true)->find();
        if (!$member) {
            throw new \RuntimeException('退还点数会员不存在', 40402);
        }
        $newPoint = PostpaidMoney::parsePoint((string) $member['point']) + $scaled;
        $updated = Db::name('member')->where('id', $uid)->where('point', (string) $member['point'])
            ->update(['point' => PostpaidMoney::formatPoint($newPoint)]);
        if ($updated !== 1) {
            throw new \RuntimeException('退还点数条件更新失败', 50001);
        }
        self::writeIncomeRecord($uid, $amount, $orderNo, $reason, $event);
    }

    /**
     * 写入收入流水（仅 INSERT pay_fund_log，不开事务、不改 point；由调用方在自身事务内调用并负责加点）。
     * 网关退预扣与 settle 多退/零成本共用，杜绝两套收入写法。固定点数口径（绝不触碰 amount/pointcard）。
     * @param int    $uid      用户ID
     * @param string $money    金额定点字符串（4位）
     * @param string $orderNo  流水号（写入 notes 订单号）
     * @param string $reason   返还原因（写入 notes 附加说明）
     * @param string $event    事件名（默认 网关返还；后付费冲正传 后付费返还）
     */
    public static function writeIncomeRecord($uid, $money, $orderNo, $reason, $event = '网关返还')
    {
        $extra = '订单号：' . $orderNo;
        $reason = trim((string) $reason);
        if ($reason !== '') {
            $extra .= '，' . $reason;
        }
        FundLog::write((int) $uid, FundLog::TYPE_POINT, $money, FundLog::CATEGORY_ADD, $event, $extra);
    }

    /**
     * 生成本模块消费流水号
     *
     * 旧算法 date('YmdHis') + mt_rand(1,99999) 在同一秒内只有 5 位随机空间，高并发下会重号；
     * 而 yzn_pay_fund_log 仅按主键自增、订单号只存在 notes 中（无唯一约束），重号会静默留下两笔同号记录，
     * 对账时无法定位。改为秒 + 12 位 hex（48-bit 随机空间）；notes 订单号与
     * getapi_postpaid_bill.spend_order_no 均为 varchar(32)，14+12=26 位前缀在内。
     */
    public static function makeOrderNo($prefix)
    {
        return $prefix . date('YmdHis') . substr(md5(uniqid(mt_rand(), true)), 0, 12);
    }

    /**
     * 写入消费流水（在 settle 的事务内调用，异常由调用方回滚，不在本方法内吞）
     * @param int    $uid     用户ID
     * @param float|string $money 实际扣费金额（元，定点字符串或 float）
     * @param array  $product 产品信息（需含 name, jk_mark）
     * @param string $orderNo 流水号（GC/PP 前缀）
     * @param string $reason  扣费原因文案（默认沿用「产生的扣费」；预扣传专属文案）
     * @param string $event   事件名（默认 网关扣费；预扣传 网关预扣）
     */
    protected static function writeSpendRecord($uid, $money, $product, $orderNo, $reason = '产生的扣费', $event = '网关扣费')
    {
        $extra = '订单号：' . $orderNo
            . '，调用：' . (isset($product['name']) ? $product['name'] : '')
            . '，接口标识：' . (isset($product['jk_mark']) ? $product['jk_mark'] : '');
        $reason = trim((string) $reason);
        if ($reason !== '') {
            $extra .= ' ' . $reason;
        }
        FundLog::write((int) $uid, FundLog::TYPE_POINT, $money, FundLog::CATEGORY_REDUCE, $event, $extra);
    }

    /**
     * 估算输入字符数（口径：优先取 content 字符数，无 content 时取 text）
     * 与上游 `app/services/_common/price_calc.py` 同口径，字符数统计不再从
     * file_url / file_base64 / input_file / file 等旧字段估算；
     * 传入 file_id 时走 filequery 元数据 file_character（见 calcMeteredUsage）。
     * @param array $bizParams 业务参数
     * @return int 字符数（未传 content / text 返回 0）
     */
    public static function estimateInputChars($bizParams)
    {
        $field = null;
        if (self::hasValue($bizParams, 'content')) {
            $field = 'content';
        } elseif (self::hasValue($bizParams, 'text')) {
            $field = 'text';
        }
        if ($field === null) {
            return 0;
        }
        $raw = $bizParams[$field];
        if (is_array($raw) || is_object($raw)) {
            throw new \Exception($field . ' 参数格式错误', 40002);
        }
        return mb_strlen((string) $raw, 'UTF-8');
    }

    /**
     * 按计费模式从请求参数解析原始计量数与计费单位数（不做价格运算）
     * 与上游 `price_calc.calc_metered_usage` 逐分支同口径：
     * - per_input_chars：content（优先）或 text 取字符数 / file_id 取 file_character；单位 = ceil(字符数/100)
     * - per_image：image_several 英文逗号分割计非空项数
     * - per_page：file_id 元数据 file_page（后缀必须 pdf/pptx）
     * - per_second：file_id 元数据 file_second（后缀必须 mp3/wav/aac/flac/mp4/mov/mkv/webm）
     * - per_size：file_id 元数据 file_size(KB)；单位 = ceil(KB/100)
     * @param string $mode      五种按量计费模式之一
     * @param array  $bizParams 业务参数
     * @param string $jkMark    接口标识（jk_mark，缺少计费字段时报错文案用）
     * @return array ['quantity' => int 原始计量数, 'units' => int 向上取整后的计费单位数]
     * @throws \Exception 40002（字段缺失 / 文件类型不符 / 元数据无效 / 文件不存在）
     */
    protected static function calcMeteredUsage($mode, $bizParams, $jkMark = '')
    {
        if ($mode === 'per_input_chars') {
            if (self::hasValue($bizParams, 'content') || self::hasValue($bizParams, 'text')) {
                $chars = self::estimateInputChars($bizParams);
            } elseif (self::hasValue($bizParams, 'file_id')) {
                $meta  = self::fetchFileMeta($bizParams['file_id']);
                $chars = (int) (isset($meta['file_character']) ? $meta['file_character'] : 0);
                if ($chars <= 0) {
                    throw new \Exception(self::META_INVALID_MSG, 40002);
                }
            } else {
                throw new \Exception(
                    '接口：' . trim((string) $jkMark) . '，缺少计费字段（content/text），请联系平台客服反馈。',
                    40002
                );
            }
            return ['quantity' => $chars, 'units' => (int) ceil($chars / 100)];
        }

        if ($mode === 'per_image') {
            if (!self::hasValue($bizParams, 'image_several')) {
                throw new \Exception('按张计费缺少 image_several 参数', 40002);
            }
            $raw = $bizParams['image_several'];
            if (!is_string($raw)) {
                throw new \Exception('image_several 参数格式错误', 40002);
            }
            $count = 0;
            foreach (explode(',', $raw) as $item) {
                if (trim($item) !== '') {
                    $count++;
                }
            }
            if ($count <= 0) {
                throw new \Exception('image_several 参数格式错误', 40002);
            }
            return ['quantity' => $count, 'units' => $count];
        }

        if ($mode === 'per_page') {
            if (!self::hasValue($bizParams, 'file_id')) {
                throw new \Exception('按页计费缺少 file_id 参数', 40002);
            }
            $meta   = self::fetchFileMeta($bizParams['file_id']);
            $suffix = strtolower((string) (isset($meta['file_suffix']) ? $meta['file_suffix'] : ''));
            if (!in_array($suffix, self::PAGE_EXTS, true)) {
                throw new \Exception(self::FILE_TYPE_MSG, 40002);
            }
            $pages = (int) (isset($meta['file_page']) ? $meta['file_page'] : 0);
            if ($pages <= 0) {
                throw new \Exception(self::META_INVALID_MSG, 40002);
            }
            return ['quantity' => $pages, 'units' => $pages];
        }

        if ($mode === 'per_second') {
            if (!self::hasValue($bizParams, 'file_id')) {
                throw new \Exception('按时长计费缺少 file_id 参数', 40002);
            }
            $meta   = self::fetchFileMeta($bizParams['file_id']);
            $suffix = strtolower((string) (isset($meta['file_suffix']) ? $meta['file_suffix'] : ''));
            if (!in_array($suffix, self::MEDIA_EXTS, true)) {
                throw new \Exception(self::FILE_TYPE_MSG, 40002);
            }
            $seconds = (int) (isset($meta['file_second']) ? $meta['file_second'] : 0);
            if ($seconds <= 0) {
                throw new \Exception(self::META_INVALID_MSG, 40002);
            }
            return ['quantity' => $seconds, 'units' => $seconds];
        }

        if ($mode === 'per_size') {
            if (!self::hasValue($bizParams, 'file_id')) {
                throw new \Exception('按文件大小计费缺少 file_id 参数', 40002);
            }
            $meta   = self::fetchFileMeta($bizParams['file_id']);
            $sizeKb = (int) (isset($meta['file_size']) ? $meta['file_size'] : 0);
            if ($sizeKb <= 0) {
                throw new \Exception(self::META_INVALID_MSG, 40002);
            }
            return ['quantity' => $sizeKb, 'units' => (int) ceil($sizeKb / 100)];
        }

        throw new \Exception('不支持的计费类型', 40002);
    }

    /**
     * 通过上游内部端点 /api-sync/file-meta 查询本人文件元数据
     * 文件不存在/非本人（上游 code=40002）→ 40002 透传文案；内部通信失败 → 50001
     * @param mixed $fileId
     * @return array
     * @throws \Exception
     */
    protected static function fetchFileMeta($fileId)
    {
        $resp = PythonSyncClient::getJson('file-meta', ['file_id' => (string) $fileId], 10);
        if (!is_array($resp)) {
            throw new \Exception('文件信息查询失败', 50001);
        }
        $code = isset($resp['code']) ? (int) $resp['code'] : -1;
        if ($code !== 0) {
            $desc = trim((string) (isset($resp['desc']) ? $resp['desc'] : ''));
            if ($code === 40002) {
                throw new \Exception($desc !== '' ? $desc : '文件不存在', 40002);
            }
            throw new \Exception('文件信息查询失败', 50001);
        }
        return isset($resp['data']) && is_array($resp['data']) ? $resp['data'] : [];
    }

    /** 字段是否实际传了非空值（与上游 price_calc._has_value 同口径） */
    protected static function hasValue($params, $key)
    {
        if (!is_array($params) || !array_key_exists($key, $params)) {
            return false;
        }
        $value = $params[$key];
        if ($value === null) {
            return false;
        }
        if (is_string($value)) {
            return trim($value) !== '';
        }
        return true;
    }

    /** 互斥校验：file_id / content·text / image_several 三类仅可命中一类，否则 40002 */
    public static function validateExclusiveFields($bizParams)
    {
        $present = 0;
        foreach (self::EXCLUSIVE_GROUPS as $fields) {
            foreach ($fields as $field) {
                if (self::hasValue($bizParams, $field)) {
                    $present++;
                    break;
                }
            }
        }
        if ($present > 1) {
            throw new \Exception(self::EXCLUSIVE_MSG, 40002);
        }
    }

    /**
     * 费用 = 单价 × 计费单位数，4 位小数（HALF_UP）；单价 <= 0 或单位数 <= 0 返回 0
     * 单价先换算为万分位整数再乘，避免浮点乘法误差（与 Python Decimal HALF_UP 同口径）
     */
    public static function calcFee($unitPrice, $units)
    {
        $priceScaled = (int) round((float) $unitPrice * 10000);
        $units       = (int) $units;
        if ($priceScaled <= 0 || $units <= 0) {
            return 0.0;
        }
        return round($priceScaled * $units / 10000, 4);
    }
}
