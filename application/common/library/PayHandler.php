<?php
namespace app\common\library;

/**
 * 平台收款业务处理器接口
 * 所有收费业务（充值、实名、进件等）需实现此接口
 */
interface PayHandler
{
    /**
     * 支付成功后的业务处理
     * @param array $order xt_order 完整记录
     * @return bool 处理是否成功
     */
    public function onPaid(array $order): bool;
}
