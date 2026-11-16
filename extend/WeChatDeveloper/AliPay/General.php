<?php

namespace AliPay;
use WeChat\Contracts\BasicAliPay;

/**
 * 直付通结算/分账/解冻资金
 * Class FenZhzng
 * @package AliPay
 */
class General extends BasicAliPay {
	
	// 确认结算
	public function ddjiesuan($options = []) {
        $this->options->set('method', 'alipay.trade.settle.confirm');
        return $this->getResult($options);
    }
	
	// 发起分账
	public function ddfenzhang($options = []) {
        $this->options->set('method', 'alipay.trade.order.settle');
        return $this->getResult($options);
    }
	
	// 查询分账
	public function ddqueryfenzhang($options = []){
        $this->options->set('method', 'alipay.trade.order.settle.query');
        return $this->getResult($options);
    }
	
	// 分账剩余金额查询
	public function OrderOnsettleQuery($options = []){
        $this->options->set('method', 'alipay.trade.order.onsettle.query');
        return $this->getResult($options);
    }
	
	// 分账关系绑定
	public function RelationBind($options = []){
        $this->options->set('method', 'alipay.trade.royalty.relation.bind');
        return $this->getResult($options);
    }
	
	// 分账关系解除
	public function RelationUnbind($options = []){
        $this->options->set('method', 'alipay.trade.royalty.relation.unbind');
        return $this->getResult($options);
    }
	
	// 查询订单状态-交易信息查询
	public function TradeQuery($options = []){
        $this->options->set('method', 'alipay.trade.query');
        return $this->getResult($options);
    }
	
	// 通用
	public function general($method,$options){
        $this->options->set('method', $method);
        return $this->getResult($options);
    }
	
	public function apply($options) {
        return $this->getResult($options);
    }
}