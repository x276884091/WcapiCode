<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 计费服务（双模式后扣费：调用前预估校验 + code=0 成功后结算）
// | 模式: per_call 按次 / per_input_chars 按输入字符
// | per_upstream_cost 由 acceptnotice/cost 回调异步扣费（上游成本×加价倍数），不走本 settle()
// +----------------------------------------------------------------------
namespace app\getapi\service;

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
     * @param int   $uid     用户ID
     * @param float $money   实际扣费金额（元）
     * @param array $product 产品信息（需含 name, jk_mark）
     * @param string $orderNo 流水号（GC 前缀）
     */
    protected static function writeSpendRecord($uid, $money, $product, $orderNo)
    {
        $entry = [
            'creat_at'   => $orderNo,
            'orderid_id' => $orderNo,
            'uid'        => $uid,
            'money'      => $money,
            'type'       => 2,
            'msg'        => '调用：' . (isset($product['name']) ? $product['name'] : '')
                . '，接口标识：' . (isset($product['jk_mark']) ? $product['jk_mark'] : '') . ' 产生的扣费',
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
