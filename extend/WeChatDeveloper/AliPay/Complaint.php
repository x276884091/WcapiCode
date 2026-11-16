<?php

namespace AliPay;
use WeChat\Contracts\BasicAliPay;

/**
 * 投诉查询
 * Class Complaint
 * @package AliPay
 */
class Complaint extends BasicAliPay
{
	
    public function __construct(array $options)
    {
        parent::__construct($options);
        $this->options->set('method', 'alipay.security.risk.complaint.info.batchquery');
    }

    /**
     * 创建数据操作
     * @param array $options
     * @return string
     */
    public function apply($options) {
        return $this->getResult($options);
    }
}