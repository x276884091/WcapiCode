<?php
namespace app\common\library;

use think\Db;
use EpaySdk\EpayClass;
use app\pay\library\PayConfig;

/**
 * 平台统一收款服务
 * 业务模块通过此类发起平台自身收款，无需关心支付网关细节
 */
class PayService
{
    /**
     * 创建支付订单并发起支付（页面跳转方式）
     *
     * @param array $params 必传字段：
     *   - uid         int    用户ID
     *   - username    string 用户名
     *   - amount      float  金额(元)
     *   - event       string 业务事件标识 (addmoney_pay|smrz_base|jinjian|...)
     *   - description string 商品描述
     *   - pay_type    string 支付方式 (wxpay|alipay)
     *   - return_url  string 支付完成后同步跳转地址
     * @param array $extra 可选扩展字段（存入 extra JSON 列）：
     *   - pid         int    收款商户UID（走服务商通道时）
     *   - orderno     string 关联外部订单号
     * @return void 直接输出跳转表单并终止
     */
    public static function create(array $params, array $extra = [])
    {
        // 参数校验
        $required = ['uid', 'username', 'amount', 'event', 'description', 'pay_type', 'return_url'];
        foreach ($required as $field) {
            if (!isset($params[$field]) || $params[$field] === '') {
                throw new \InvalidArgumentException("PayService::create 缺少必填参数: {$field}");
            }
        }

        // 格式化金额
        $amount = number_format((float)$params['amount'], 2, '.', '');
        if ($amount < 0.01) {
            throw new \InvalidArgumentException("PayService::create 金额不能小于0.01元");
        }

        // 生成流水号
        $outTradeNo = \util\OrderNo::generate('PT', $params['uid']);

        // 组装订单数据
        $orderData = [
            'uid'          => $params['uid'],
            'username'     => $params['username'],
            'description'  => $params['description'],
            'amount'       => $amount,
            'out_trade_no' => $outTradeNo,
            'pay_type'     => $params['pay_type'],
            'return_url'   => $params['return_url'],
            'event'        => $params['event'],
            'inputtime'    => time(),
        ];

        // 可选：收款商户PID
        if (!empty($extra['pid'])) {
            $orderData['pid'] = $extra['pid'];
        }
        // 可选：关联外部订单号
        if (!empty($extra['orderno'])) {
            $orderData['orderno'] = $extra['orderno'];
        }
        // 扩展字段存入 extra 列
        if (!empty($extra)) {
            $orderData['extra'] = json_encode($extra, JSON_UNESCAPED_UNICODE);
        }

        // 写入订单表
        $orderId = Db::name('xt_order')->strict(false)->insertGetId($orderData);
        if (!$orderId) {
            throw new \RuntimeException("PayService::create 订单创建失败");
        }

        // 发起支付
        self::submitToGateway($orderData);
    }

    /**
     * 根据 out_trade_no 查询订单
     * @param string $outTradeNo
     * @return array|null
     */
    public static function query(string $outTradeNo): ?array
    {
        return Db::name('xt_order')->where('out_trade_no', $outTradeNo)->find();
    }



    /**
     * 调用 EpaySdk 发起支付跳转
     * @param array $orderData 订单数据
     */
    private static function submitToGateway(array $orderData)
    {
        // 支付网关域名（从 pay 模块参数设置读取）
        $epayConf = PayConfig::epayConfig();
        if (empty($epayConf['apiurl'])) {
            throw new \RuntimeException("PayService: 缺少支付网关域名，请在支付模块-参数设置中配置");
        }
        $config = [
            'apiurl' => $epayConf['apiurl'],
            'pid'    => $epayConf['pid'],
            'key'    => $epayConf['key'],
        ];

        $epay = new EpayClass($config);

        // 构造支付参数
        $parameter = [
            'pid'          => $config['pid'],
            'type'         => $orderData['pay_type'] ?: 'wxpay',
            'out_trade_no' => $orderData['out_trade_no'],
            'notify_url'   => url('pay/pay_notify/handle', '', true, true),
            'return_url'   => url('pay/pay_notify/callback', '', true, true),
            'name'         => $orderData['description'],
            'money'        => $orderData['amount'],
        ];

        // 买家识别号（非必传）
        if (!empty($orderData['username'])) {
            $parameter['buyer_id'] = $orderData['username'];
        }

        // 发起支付（API接口方式）
        $result = $epay->apiPay($parameter);
        if (!empty($result['payurl'])) {
            header('Location: ' . $result['payurl']);
            exit;
        }
        // 下单失败，抛出异常
        $msg = $result['msg'] ?? '支付发起失败';
        throw new \RuntimeException("PayService: {$msg}");
    }
}
