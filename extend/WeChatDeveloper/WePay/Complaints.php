<?php

namespace WePay;
use WeChat\Contracts\BasicWePay;
use WeChat\Contracts\Tools;
use WeChat\Exceptions\InvalidDecryptException;
use WeChat\Exceptions\InvalidResponseException;

/**
 * 微信支付投诉拉取
 * Class Complaints
 * @package WePay
 */
class Complaints extends BasicWePay {
    /**
     * 服务商-拉取投诉数据
     */
    public function query(array $options) {
        $url = 'https://api.mch.weixin.qq.com//v3/merchant-service/complaints-v2';
        return $this->callPostApi($url, $options, true);
    }
	/**
     * 商户-拉取投诉数据
     */
	public function query(array $options) {
        $url = 'https://api.mch.weixin.qq.com//v3/merchant-service/complaints-v2';
        return $this->callPostApi($url, $options, true);
    }
}