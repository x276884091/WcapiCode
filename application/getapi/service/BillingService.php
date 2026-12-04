<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 计费服务（双模式后扣费：调用前预估校验 + code=0 成功后结算）
// | 模式: per_call 按次 / per_input_chars 按输入字符
// | per_upstream_cost 转发前原子预扣 prepay()/失败退预扣 refund()，
// | 账单到达后由 PostpaidSettleService 按实际消费冲正（多退少补），不走本 settle()
// +----------------------------------------------------------------------
namespace app\getapi\service;

use app\getapi\library\PostpaidMoney;
use app\getapi\model\GetapiAppProduct;
use think\Db;
use think\facade\Log;

class BillingService
{
    /**
     * 预估费用（调用前余额门槛校验，不实际扣费）
     * @param array      $product    产品记录（price_mode/price）
     * @param array|null $appProduct 用户接口申请记录（remaining_count）
     * @param array      $bizParams  业务参数（已去除鉴权字段）
     * @return array ['cost' => float 预估费用(元), 'est_tokens' => int|null 预估字符数(per_input_chars),
     *               'require_balance' => bool 是否需校验余额>0（用量计费模式为 true）]
     */
    public static function estimate($product, $appProduct, $bizParams)
    {
        $mode = isset($product['price_mode']) ? $product['price_mode'] : 'per_call';

        // per_input_chars / per_upstream_cost：调用前不可知实际用量，跳过精确预估，仅校验余额 > 0
        if ($mode === 'per_input_chars' || $mode === 'per_upstream_cost') {
            return ['cost' => 0, 'est_tokens' => null, 'require_balance' => true];
        }

        // per_call：次数包剩余时预估为 0
        if ($appProduct) {
            if ((int) $appProduct['remaining_count'] > 0) {
                return ['cost' => 0, 'est_tokens' => null, 'require_balance' => false];
            }
        }
        return ['cost' => (float) $product['price'], 'est_tokens' => null, 'require_balance' => false];
    }

    /**
     * 成功结算（code=0 后调用；失败调用方不调用本方法，零扣费）
     * 结算优先级（仅 per_call）：剩余次数 → 余额原子扣
     * per_input_chars：直接余额原子扣；余额不足则透支为负（欠费体现为 member.point 负余额，可追缴）
     * 注意：per_upstream_cost 不走本方法，由 GatewayService 跳过，等 acceptnotice/cost 回调
     * @param int        $uid        用户ID
     * @param array      $product    产品记录
     * @param array|null $appProduct 用户接口申请记录（由调用方传入，避免重复查询）
     * @param array      $bizParams  业务参数（已去除鉴权字段）
     * @param mixed      $data       插件响应 data
     * @return array ['point_cost' => float, 'remaining_used' => bool,
     *               'usage' => string|int 用量(per_call=1, per_input_chars=实际字符数), 'usage_source' => reported/estimated/'']
     */
    public static function settle($uid, $product, $appProduct, $bizParams, $data)
    {
        $mode = isset($product['price_mode']) ? $product['price_mode'] : 'per_call';
        $cost = 0.0;
        $usage = ($mode === 'per_call') ? 1 : '';
        $usageSource = '';

        if ($mode === 'per_input_chars') {
            // 从请求参数计算输入字符数
            $inputChars = self::estimateInputChars($bizParams);
            $usage = $inputChars;
            $cost = round((float) $product['price'] * $inputChars / 100, 4);
            $usageSource = 'estimated';
        } elseif ($mode === 'per_call') {
            $cost = (float) $product['price'];
        }

        // 次数包（仅 per_call 支持次数包）
        if ($mode === 'per_call' && $appProduct) {
            if ((int) $appProduct['remaining_count'] > 0) {
                $affected = GetapiAppProduct::where('id', $appProduct['id'])
                    ->where('remaining_count', '>', 0)
                    ->setDec('remaining_count', 1);
                if ($affected) {
                    return ['point_cost' => 0, 'remaining_used' => true, 'usage' => 1, 'usage_source' => '', 'order_no' => ''];
                }
            }
        }

        // 余额原子扣：单条 UPDATE 天然原子；余额不足则透支为负（欠费体现为 member.point 负余额，
        // 与 Acceptnotice 后付费口径一致）。旧 GREATEST(...,0) 把欠费 floor 到 0 → 平台吃账、欠费无凭据，故移除
        if ($cost <= 0) {
            return ['point_cost' => 0, 'remaining_used' => false, 'usage' => $usage, 'usage_source' => $usageSource, 'order_no' => ''];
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
            // 行锁读取点数：与后付费结算同口径，避开「读→扣→再读」的并发窗口
            $member = Db::name('member')->where('id', $uid)->lock(true)->find();
            $before = $member ? (float) $member['point'] : 0.0;
            $newPoint = round($before - $cost, 4);
            Db::execute("UPDATE `{$prefix}member` SET point = point - ? WHERE id = ?", [$cost, $uid]);
            $after = (float) Db::name('member')->where('id', $uid)->value('point');
            $actual = round($before - $after, 4);
            if ($actual < 0) {
                $actual = 0;
            }
            if ($actual > $cost) {
                $actual = round($cost, 4); // 并发窗口兜底：最多记名义费用
            }
            if ($newPoint < 0) {
                Log::warning('billing settle: [arrears] 点数不足已透支, uid=' . $uid
                    . ', 应付=' . $cost . ', 扣后余额=' . $newPoint);
            }

            self::writeSpendRecord($uid, $actual, $product, $orderNo);
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            // 扣费链路自身出错不能把用户请求带崩：返回 0 费用 + 错误日志留痕
            Log::error('billing settle transaction error, uid=' . $uid . ', jk_mark='
                . (isset($product['jk_mark']) ? $product['jk_mark'] : '')
                . ', cost=' . $cost . ', error=' . $e->getMessage());
            return ['point_cost' => 0, 'remaining_used' => false, 'usage' => $usage, 'usage_source' => $usageSource, 'order_no' => ''];
        }

        return ['point_cost' => $actual, 'remaining_used' => false, 'usage' => $usage, 'usage_source' => $usageSource, 'order_no' => $orderNo];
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
                    '预扣：按量付费预付 ' . PostpaidMoney::formatDeduct($amountScaled) . ' 元，出账后按实际消费冲正（多退少补）');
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
     * @param string $reason       返还原因（写入 pay_account.usernote，收入页「说明」可见）
     * @param string $intentNo     关联 intent（空=不动 intent，如 intent 尚未创建）
     * @param array  $fromStatuses 允许退预扣的 intent 状态（CAS 守卫）
     */
    public static function refund($uid, $amount, $orderNo, $reason, $intentNo = '', array $fromStatuses = ['failed'])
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
            $member = Db::name('member')->where('id', $uid)->lock(true)->find();
            if (!$member) {
                throw new \RuntimeException('退预扣会员不存在', 40402);
            }
            $newPoint = PostpaidMoney::parsePoint((string) $member['point']) + $scaled;
            $updated = Db::name('member')->where('id', $uid)->where('point', (string) $member['point'])
                ->update(['point' => PostpaidMoney::formatPoint($newPoint)]);
            if ($updated !== 1) {
                throw new \RuntimeException('退预扣点数条件更新失败', 50001);
            }
            self::writeIncomeRecord($uid, $amount, $orderNo, $reason);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            Log::error('billing refund error, uid=' . $uid . ', intent_no=' . $intentNo
                . ', amount=' . $amount . ', error=' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * 写入收入流水（仅 INSERT pay_account，不开事务、不改 point；由调用方在自身事务内调用并负责加点）。
     * 网关退预扣与 settle 多退/零成本共用，杜绝两套收入写法。type=2 固定点数口径（绝不触碰 amount/pointcard）。
     * @param int    $uid     用户ID
     * @param string $money   金额定点字符串（4位）
     * @param string $orderNo 流水号（trade_sn/orderid_id 同号关联）
     * @param string $reason  返还原因（usernote，<=255 裁剪）
     */
    public static function writeIncomeRecord($uid, $money, $orderNo, $reason)
    {
        $uid = (int) $uid;
        $ip = '';
        try {
            $ip = request()->ip();
        } catch (\Throwable $e) {
            $ip = '';
        }
        Db::name('pay_account')->strict(false)->insert([
            'trade_sn'   => $orderNo,
            'orderid_id' => $orderNo,
            'uid'        => $uid,
            'username'   => (string) Db::name('member')->where('id', $uid)->value('username'),
            'money'      => $money,
            'type'       => 2,
            'pay_type'   => 'selfincome',
            'payment'    => '按量付费冲正返还',
            'usernote'   => mb_substr($reason, 0, 255),
            'status'     => 'succ',
            'addtime'    => time(),
            'paytime'    => time(),
            'ip'         => $ip,
        ]);
    }

    /**
     * 生成本模块消费流水号
     *
     * 旧算法 date('YmdHis') + mt_rand(1,99999) 在同一秒内只有 5 位随机空间，高并发下会重号；
     * 而 yzn_pay_spend 主键是 (id, creat_at)，id 自增所以重号不会报错、只会静默留下两笔同号记录，
     * 对账时无法定位。改为秒 + 12 位 hex（48-bit 随机空间）；pay_spend.creat_at 与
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
     */
    protected static function writeSpendRecord($uid, $money, $product, $orderNo, $reason = '产生的扣费')
    {
        $entry = [
            'creat_at'   => $orderNo,
            'orderid_id' => $orderNo,
            'uid'        => $uid,
            'money'      => $money,
            'type'       => 2,
            'msg'        => mb_substr('调用：' . (isset($product['name']) ? $product['name'] : '')
                . '，接口标识：' . (isset($product['jk_mark']) ? $product['jk_mark'] : '') . ' ' . $reason, 0, 255),
            'event'      => 'getapi/Gateway/handle',
            'addtime'    => time(),
            'ip'         => request()->ip(),
        ];
        Db::name('pay_spend')->strict(false)->insert($entry);
    }

    /**
     * 估算输入字符数（按固定字段名分类：content / file_url / file_base64 / input_file）
     * 如果字符计算逻辑有变化，需同步更新：输入字符计算方法文档中的描述（/doc?page=token_calc）
     * @param array $bizParams 业务参数
     * @return int 预估字符数（至少 100）
     */
    public static function estimateInputChars($bizParams)
    {
        $chars = 0;

        foreach ($bizParams as $k => $v) {
            if (!is_string($v) || $v === '') continue;

            if ($k === 'file_url') {
                // 文件 URL：HEAD 请求获取大小 + URL 后缀判断类型
                $chars += self::estimateFileUrlChars($v);
            } elseif ($k === 'file_base64' || $k === 'input_file') {
                // Data URI 格式：data:{mime};base64,{data}（input_file 为 fileupload 统一参数面，2026-11-16）
                if (preg_match('#^data:([^;]+);base64,(.+)$#s', $v, $m)) {
                    $mime = $m[1];
                    $bytes = (int) (strlen($m[2]) * 3 / 4);
                    $ratio = self::mimeCharRatio($mime);
                    $chars += (int) ceil($bytes / 1024 * $ratio);
                }
                // 非 Data URI 格式：不计入字符（格式不合规）
            } elseif ($k === 'content') {
                // 文本：直接计字符数
                $chars += mb_strlen($v, 'UTF-8');
            }
            // 其他字段（file_type、lang 等）不计入字符
        }
        return max((int) $chars, 100); // 至少 100 字符（不足 100 按 100 计，即最低 1 个计费单位）
    }

    /**
     * file_url：校验 URL 格式 + 根据后缀估算字符数（无网络请求，默认 500KB）
     * 超时 HEAD 已移除，避免阻塞 PHP 进程；实际文件大小由上游处理时确定
     * @throws \Exception URL 格式无效
     */
    public static function estimateFileUrlChars($url)
    {
        // 校验 URL 格式（保留：数据准备类必要校验）
        if (!preg_match('#^https?://#i', $url)) {
            throw new \Exception('file_url 必须是有效的 HTTP(S) 地址', 40002);
        }

        // 根据 URL 后缀估算字符数（默认 500KB，无网络 I/O）
        $defaultSizeKb = 500;
        $ext = strtolower(pathinfo(parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
        $ratio = self::extCharRatio($ext);
        return (int) ceil($defaultSizeKb * $ratio);
    }

    /**
     * 文件后缀 → 字符/KB 比率（用于 file_url）
     */
    protected static function extCharRatio($ext)
    {
        $map = [
            // 纯文本
            'txt' => 1000, 'csv' => 1000, 'json' => 1000, 'xml' => 1000, 'html' => 1000,
            // 压缩文档
            'pdf' => 300, 'docx' => 300, 'doc' => 300, 'xlsx' => 300, 'xls' => 300, 'pptx' => 300,
            // 图片
            'png' => 30, 'jpg' => 30, 'jpeg' => 30, 'bmp' => 30, 'gif' => 30, 'tiff' => 30, 'webp' => 30,
            // 音视频
            'mp3' => 5, 'mp4' => 5, 'wav' => 5, 'avi' => 5, 'flac' => 5,
        ];
        return isset($map[$ext]) ? $map[$ext] : 30; // 未知类型默认 30
    }

    /**
     * MIME 类型 → 字符/KB 比率（用于 file_base64 Data URI）
     */
    protected static function mimeCharRatio($mime)
    {
        $mime = strtolower($mime);
        if (strpos($mime, 'image/') === 0) return 30;             // 图片类
        if ($mime === 'application/pdf') return 300;               // PDF
        if (strpos($mime, 'application/vnd.openxmlformats') === 0) return 300; // docx/xlsx/pptx
        if (strpos($mime, 'application/msword') === 0) return 300;           // .doc
        if (strpos($mime, 'application/vnd.ms-') === 0) return 300;          // xls 等
        if (strpos($mime, 'text/') === 0) return 1000;             // 纯文本
        if (strpos($mime, 'audio/') === 0) return 5;               // 音频
        if (strpos($mime, 'video/') === 0) return 5;               // 视频
        return 30; // 默认按图片
    }
}
