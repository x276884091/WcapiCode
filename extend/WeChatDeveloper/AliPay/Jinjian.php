<?php

namespace AliPay;
use WeChat\Contracts\BasicAliPay;

/**
 * 商户进件
 * Class Jinjian
 * @package AliPay
 */
class Jinjian extends BasicAliPay
{
	
	// 直付通二级商户快速创建
	public function quickcreate($options = [])
    {
        $this->options->set('method', 'ant.merchant.expand.indirect.zft.quickcreate');
        return $this->getResult($options);
    }
	
	// 直付通/服务商二级商户标准进件
	public function simplecreate($options = [])
    {
        $this->options->set('method', 'ant.merchant.expand.indirect.zft.simplecreate');
        return $this->getResult($options);
    }
	
	// 进件查询
	public function query($options = [])
    {
        $this->options->set('method', 'ant.merchant.expand.indirect.zftorder.query');
        return $this->getResult($options);
    }
	
	// 商户作废
	public function ShDelete($options = [])
    {
        $this->options->set('method', 'ant.merchant.expand.indirect.zft.delete');
        return $this->getResult($options);
    }
	
	// 商户结算查询
	public function Queryjscx($options = []){
        $this->options->set('method', 'alipay.trade.settle.receivables.query');
        return $this->getResult($options);
    }

	// 处理消费者投诉
	public function ComplaintProcess($options = []){
        $this->options->set('method', 'alipay.security.risk.complaint.process.finish');
        return $this->getResult($options);
    }
	
	// 下载对账单
	public function Dzddownloadurl($options = []){
        $this->options->set('method', 'alipay.data.dataservice.bill.downloadurl.query');
        return $this->getResult($options);
    }
	
	// 待结算资金查询
	public function Cxreceivables($options = []){
        $this->options->set('method', 'alipay.trade.settle.receivables.query');
        return $this->getResult($options);
    }
	
	// 批量结算商户资金
	public function Batchsettle($options = []){
        $this->options->set('method', 'alipay.trade.batch.settle');
        return $this->getResult($options);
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