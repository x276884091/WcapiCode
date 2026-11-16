<?php
namespace app\pay\controller;
use think\Controller;
use think\facade\Cookie;
use EpaySdk\EpayClass;
use think\Db;
use think\facade\Log;
use app\common\library\PayHandlerRegistry;
use app\pay\library\PayConfig;

/**
 * 易支付网关封装（保留 pay 方法供兼容，回调逻辑已迁移至 PayNotify）
 * 新业务请使用 PayService::create() 发起支付
 */
class Epay {

	/**
	 * 发起支付（页面跳转方式）
	 * @deprecated 请使用 PayService::create() 代替
	 */
	public function pay($order) {
		if (!isset($order)) {
			echo "系统出错了，订单不存在！";exit();
		}
		if (!$order['pid']) {
			$order['pid']='1';
		}
		// 原 apay_member_sh 表已随 apay 模块卸载，改用 pay 模块参数设置
		$epayConf = PayConfig::epayConfig();
		$config = [
			'apiurl' => $epayConf['apiurl'],
			'pid' => $epayConf['pid'],
			'key' => $epayConf['key'],
		];
		$epay = new EpayClass($config);
		
		$pid = $config['pid'];
		$amount = number_format($order['amount'],2, '.', '');	
		$parameter['pid'] =  $config['pid'];
		$parameter['type'] = isset($order['pay_type']) ? $order['pay_type'] : 'wxpay'; 
		if($order['out_trade_no']) {
			$parameter['out_trade_no'] =  $order['out_trade_no'];
		}else{
			$out_trade_no = \util\OrderNo::generate('XT', $order['id']);
		}
		// 异步回调地址（指向新的统一回调）
		$parameter['notify_url'] = url("pay/pay_notify/handle", '', true, true);
		// 同步跳转地址（指向新的统一回调）
		$parameter['return_url'] = url("pay/pay_notify/callback",'', true, true);
		$parameter['name'] = isset($order['description']) ? $order['description'] : $out_trade_no;
		$parameter['money'] =  $amount;
		if($order['username']) {
			$parameter['buyer_id'] = $order['username'];
		}
		$parameter = $epay->pagePay($parameter);
		echo $parameter;
	}
	
	/**
	 * 同步跳转（保留兼容旧订单）
	 */
	public function callback() {
		$out_trade_no = input("out_trade_no");
		$tzurl = Db::name('xt_order')->where("out_trade_no",$out_trade_no)->value('return_url');
		header('Location:'.$tzurl);
	}
	
	/**
	 * 异步验证（保留兼容旧订单，新订单由 PayNotify::handle 处理）
	 */
	public function notify() {
		$input = input();
		$out_trade_no = input("out_trade_no");
		// 商户密钥改从 pay 模块参数设置读取（apay_member_sh 表已随 apay 模块卸载）
		$config['key'] = PayConfig::get('epay_key');
		$epay = new EpayClass($config);
		$verify_result = $epay->verifyNotify();
        if($verify_result){
			$xt_order = Db::name('xt_order')->where("out_trade_no",$out_trade_no)->find();
			if (!$xt_order) {
				echo 'fail';exit;
			}
			// 防重复
			if ($xt_order['status'] == 1) {
				echo 'success';exit;
			}
			$dd_amount = $xt_order['amount'];
			$dd_amount_f = $dd_amount * 1 * 100;
			$tz_amount_f = $input['money'] * 1 * 100;
			if ($dd_amount_f == $tz_amount_f){	
				// 更新订单支付状态
				$xt_order_sz = [
					'trade_no' => $input['trade_no'],
					'orderid_wx_al' => $input['orderid_wx_al'],
					'updatetime' => time(),
					'pay_status' => 1,
				];
				Db::name('xt_order')->where("out_trade_no",$out_trade_no)->update($xt_order_sz);
				
				// 通过注册表分发到业务处理器
				$event = $xt_order['event'];
				$handler = PayHandlerRegistry::resolve($event);
				if ($handler) {
					try {
						$freshOrder = Db::name('xt_order')->where("out_trade_no",$out_trade_no)->find();
						$handler->onPaid($freshOrder);
					} catch (\Exception $e) {
						Log::error("[Epay::notify] Handler异常, event={$event}, error=" . $e->getMessage());
					}
				}
			}
			echo ('success');exit();
        }
	}
}