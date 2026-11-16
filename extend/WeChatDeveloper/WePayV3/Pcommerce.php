<?php

// +----------------------------------------------------------------------
// | WeChatDeveloper
// +----------------------------------------------------------------------
// | 版权所有 2014~2024 ThinkAdmin [ thinkadmin.top ]
// +----------------------------------------------------------------------
// | 官方网站: https://thinkadmin.top
// +----------------------------------------------------------------------
// | 开源协议 ( https://mit-license.org )
// | 免责声明 ( https://thinkadmin.top/disclaimer )
// +----------------------------------------------------------------------
// | gitee 代码仓库：https://gitee.com/zoujingli/WeChatDeveloper
// | github 代码仓库：https://github.com/zoujingli/WeChatDeveloper
// +----------------------------------------------------------------------

namespace WePayV3;

use WeChat\Contracts\Tools;
use WePayV3\Contracts\BasicWePay;

/**
 * 普通服务商
 * @class Pcommerce
 * @package WePayV3
 */
class Pcommerce extends BasicWePay {
	
	 /**
     * 微信支付订单号查询订单（普通支付）
     * @param string $transaction_id
     * @return array
     * @throws \WeChat\Exceptions\InvalidResponseException
     */
    public function getTransactionsById($data) {
        $pathinfo = "/v3/pay/partner/transactions/id/{$data['transaction_id']}?sp_mchid={$data['sp_mchid']}&sub_mchid={$data['sub_mchid']}";
        return $this->doRequest('GET', $pathinfo, '', true);
    }
	
	 /**
     * 请求分账(分账)
     * @param array $data POST请求参数
     * @return array
     * @throws \WeChat\Exceptions\InvalidResponseException
     */
    public function profitsharingOrders($data) {
		// 将分账接收人主体名称加密处理
		foreach ($data['receivers'] as &$receiver) {
			if (isset($receiver['name'])) {
				$receiver['name'] = $this->rsaEncode($receiver['name']);
			}
		}
        $pathinfo = "/v3/profitsharing/orders";
        return $this->doRequest('POST', $pathinfo, json_encode($data, JSON_UNESCAPED_UNICODE), true);
    }
   
    /**
     * 查询分账结果(分账)
     * @param array $param
     * @return array
     * @throws \WeChat\Exceptions\InvalidResponseException
     */
    public function queryProfitsharingOrders($param = [])
    {
        $pathinfo = "/v3/profitsharing/orders?" . http_build_query($param);
        return $this->doRequest('GET', $pathinfo, '', true);
    }

    /**
     * 请求分账回退(分账)
     * @param array $data POST请求参数
     * @return array
     * @throws \WeChat\Exceptions\InvalidResponseException
     */
    public function profitsharingReturnOrders($data)
    {
        $pathinfo = "/v3/profitsharing/returnorders";
        return $this->doRequest('POST', $pathinfo, json_encode($data, JSON_UNESCAPED_UNICODE), true);
    }

    /**
     * 查询分账回退结果(分账)
     * @param array $param
     * @return array
     * @throws \WeChat\Exceptions\InvalidResponseException
     */
    public function queryProfitsharingReturnOrders($param = [])
    {
        $pathinfo = "/v3/profitsharing/returnorders?" . http_build_query($param);
        return $this->doRequest('GET', $pathinfo, '', true);
    }

    /**
     * 完结分账(分账)
     * @param array $data POST请求参数
     * @return array
     * @throws \WeChat\Exceptions\InvalidResponseException
     */
    public function profitsharingFinishOrder($data)
    {
        $pathinfo = "/v3/profitsharing/finish-order";
        return $this->doRequest('POST', $pathinfo, json_encode($data, JSON_UNESCAPED_UNICODE), true);
    }

    /**
     * 查询订单剩余待分金额(分账)
     * @param string $transaction_id 微信订单号
     * @return array
     * @throws \WeChat\Exceptions\InvalidResponseException
     */
    public function profitsharingReturnOrdersAmounts($transaction_id)
    {
        $pathinfo = "/v3/profitsharing/orders/{$transaction_id}/amounts";
        return $this->doRequest('GET', $pathinfo, '', true);
    }

    /**
     * 添加分账接收方(分账)
     * @param array $data POST请求参数
     * @return array
     * @throws \WeChat\Exceptions\InvalidResponseException
     */
    public function profitsharingReceiversAdd($data){
		if($data['name']){
			$data['name'] = $this->rsaEncode($data['name']);
		}
        $pathinfo = "/v3/profitsharing/receivers/add";
        return $this->doRequest('POST', $pathinfo, json_encode($data, JSON_UNESCAPED_UNICODE), true);
    }

    /**
     * 删除分账接收方(分账)
     * @param array $data POST请求参数
     * @return array
     * @throws \WeChat\Exceptions\InvalidResponseException
     */
    public function profitsharingReceiversDelete($data)
    {
        $pathinfo = "/v3/profitsharing/receivers/delete";
        return $this->doRequest('POST', $pathinfo, json_encode($data, JSON_UNESCAPED_UNICODE), true);
    }

    /**
     * 请求补差(补差)
     * @param array $data POST请求参数
     * @return array
     * @throws \WeChat\Exceptions\InvalidResponseException
     */
    public function subsidiesCreate($data)
    {
        $pathinfo = "/v3/subsidies/create";
        return $this->doRequest('POST', $pathinfo, json_encode($data, JSON_UNESCAPED_UNICODE), true);
    }

    /**
     * 请求补差回退(补差)
     * @param array $data POST请求参数
     * @return array
     * @throws \WeChat\Exceptions\InvalidResponseException
     */
    public function subsidiesReturn($data)
    {
        $pathinfo = "/v3/subsidies/return";
        return $this->doRequest('POST', $pathinfo, json_encode($data, JSON_UNESCAPED_UNICODE), true);
    }

    /**
     * 取消补差(补差)
     * @param array $data POST请求参数
     * @return array
     * @throws \WeChat\Exceptions\InvalidResponseException
     */
    public function subsidiesCancel($data)
    {
        $pathinfo = "/v3/subsidies/cancel";
        return $this->doRequest('POST', $pathinfo, json_encode($data, JSON_UNESCAPED_UNICODE), true);
    }

    /**
     * 申请退款(退款)
     * @param array $data POST请求参数
     * @return array
     * @throws \WeChat\Exceptions\InvalidResponseException
     */
    public function refundsApply($data)
    {
        $pathinfo = "/v3/refund/domestic/refunds";
        return $this->doRequest('POST', $pathinfo, json_encode($data, JSON_UNESCAPED_UNICODE), true);
    }

    /**
     * 查询单笔退款（按商户退款单号）(退款)
     * @param string $refund_id
     * @return array
     * @throws \WeChat\Exceptions\InvalidResponseException
     */
    public function queryRefundsById($refund_id)
    {
        $pathinfo = "/v3/refunds/id/{$refund_id}";
        return $this->doRequest('GET', $pathinfo, '', true);
    }

    /**
     * 查询单笔退款（按商户退款单号）(退款)
     * @param string $out_refund_no
     * @return array
     * @throws \WeChat\Exceptions\InvalidResponseException
     */
    public function queryRefundsByNo($out_refund_no)
    {
        $pathinfo = "/v3/refunds/out-refund-no/{$out_refund_no}";
        return $this->doRequest('GET', $pathinfo, '', true);
    }

    /**
     * 查询垫付回补结果(退款)
     * @param string $refund_id
     * @return array
     * @throws \WeChat\Exceptions\InvalidResponseException
     */
    public function queryRefundsReturnAdvance($refund_id)
    {
        $pathinfo = "/v3/refunds/{$refund_id}/return-advance";
        return $this->doRequest('GET', $pathinfo, '', true);
    }

    /**
     * 查询垫付回补结果(退款)
     * @param string $refund_id
     * @param array $data
     * @return array
     * @throws \WeChat\Exceptions\InvalidResponseException
     */
    public function refundsReturnAdvance($refund_id, $data)
    {
        $pathinfo = "/v3/refunds/{$refund_id}/return-advance";
        return $this->doRequest('POST', $pathinfo, json_encode($data, JSON_UNESCAPED_UNICODE), true);
    }

    /**
     * 查询二级商户账户实时余额API(余额查询)
     * @param string $sub_mchid
     * @return array
     * @throws \WeChat\Exceptions\InvalidResponseException
     */
    public function fundBalance($sub_mchid)
    {
        $pathinfo = "/v3/fund/balance/{$sub_mchid}";
        return $this->doRequest('GET', $pathinfo, '', true);
    }

    /**
     * 查询省份列表
     * @return array
     * @throws \WeChat\Exceptions\InvalidResponseException
     */
    public function provinces()
    {
        $pathinfo = "/v3/capital/capitallhh/areas/provinces";
        return $this->doRequest('GET', $pathinfo, '', true);
    }

    /**
     * 查询城市列表
     * @param int $code
     * @return array
     * @throws \WeChat\Exceptions\InvalidResponseException
     */
    public function cities($code)
    {
        $pathinfo = "/v3/capital/capitallhh/areas/provinces/{$code}/cities";
        return $this->doRequest('GET', $pathinfo, '', true);
    }

    /**
     * 查询支行列表
     * @param int $code
     * @param $city
     * @param $offset
     * @param $limit
     * @return array
     * @throws \WeChat\Exceptions\InvalidResponseException
     */
    public function branches($code, $city, $offset, $limit)
    {
        $pathinfo = "/v3/capital/capitallhh/banks/{$code}/branches?" . http_build_query(['city_code' => $city, 'offset' => $offset, 'limit' => $limit]);
        return $this->doRequest('GET', $pathinfo, '', true);
    }

    /**
     * 查询支持对公业务的银行列表
     * @param int $offset
     * @param int $limit
     * @return array
     * @throws \WeChat\Exceptions\InvalidResponseException
     */
    public function corporateBanking($offset, $limit)
    {
        $pathinfo = "/v3/capital/capitallhh/banks/corporate-banking?" . http_build_query(['offset' => $offset, 'limit' => $limit]);
        return $this->doRequest('GET', $pathinfo, '', true);
    }

    /**
     * 通过支付预订单ID获取支付参数
     * @param string $prepay_id 支付预订单ID
     * @param string $type 类型
     * @return array
     */
    public function getJsApiParameters($prepay_id, $type = 'jsapi')
    {
        // 支付参数签名
        $time = strval(time());
        $appid = $this->config['appid'];
        $nonceStr = Tools::createNoncestr();
        if ($type === 'app') {
            $sign = $this->signBuild(join("\n", [$appid, $time, $nonceStr, $prepay_id, '']));
            return ['partnerId' => $this->config['mch_id'], 'prepayId' => $prepay_id, 'package' => 'Sign=WXPay', 'nonceStr' => $nonceStr, 'timeStamp' => $time, 'sign' => $sign];
        } elseif ($type === 'jsapi') {
            $sign = $this->signBuild(join("\n", [$appid, $time, $nonceStr, "prepay_id={$prepay_id}", '']));
            return ['appId' => $appid, 'timestamp' => $time, 'timeStamp' => $time, 'nonceStr' => $nonceStr, 'package' => "prepay_id={$prepay_id}", 'signType' => 'RSA', 'paySign' => $sign];
        } else {
            return [];
        }
    }
}