<?php

namespace AliPay;
use WeChat\Contracts\BasicAliPay;

/**
 * 商户进件
 * Class Jinjian
 * @package AliPay
 */
class Alipayp extends BasicAliPay {
	
	// 开启代商户签约、创建应用事务
	public function agentcreate($options = []) {
        $this->options->set('method', 'alipay.open.agent.create');
        return $this->getResult($options);
    }
	
	// 代签约当面付产品
	public function agentfacsign($options = []) {
        $this->options->set('method', 'alipay.open.agent.facetoface.sign');
        return $this->getResult($options);
    }
	
	// 代商户签约，提交信息确认接口
	public function agentcomconfirm($options = []) {
        $this->options->set('method', 'alipay.open.agent.commonsign.confirm');
        return $this->getResult($options);
    }
	
	// 提交代商户签约、创建应用事务
	public function agentconfirm($options = []) {
        $this->options->set('method', 'alipay.open.agent.confirm');
        return $this->getResult($options);
    }
	
	public function apply($options) {
        return $this->getResult($options);
    }
}