<?php

namespace AliPay;
use WeChat\Contracts\BasicAliPay;

/**
 * 获取支付宝用户userid
 * Class OauthToken
 * @package AliPay
 */
class OauthToken extends BasicAliPay
{
    /**
     * OauthToken constructor.
     * @param array $options
     */
    public function __construct(array $options)
    {
        parent::__construct($options);
        $this->options->set('method', 'alipay.system.oauth.token');
    }

    /**
     * 创建数据操作
     * @param array $options
     * @return string
     */
    public function apply($options){
        return $this->getResult($options);
    }
}