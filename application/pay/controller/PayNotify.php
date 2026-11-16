<?php
namespace app\pay\controller;

use think\Controller;
use think\Db;
use think\facade\Log;
use EpaySdk\EpayClass;
use app\common\library\PayHandlerRegistry;
use app\pay\library\PayConfig;

/**
 * 平台统一收款回调控制器
 * 处理异步通知和同步跳转
 */
class PayNotify extends Controller
{
    // 回调接口无需登录和鉴权
    protected $noNeedLogin = ['*'];
    protected $noNeedRight = ['*'];

    /**
     * 异步回调入口
     * URL: /pay/pay_notify/handle
     */
    public function handle()
    {
        $input = input();
        $outTradeNo = input('out_trade_no');

        if (empty($outTradeNo)) {
            Log::error('[PayNotify] 异步回调缺少 out_trade_no');
            echo 'fail';
            exit;
        }

        // 获取商户密钥用于验签（原 apay_member_sh 表已随 apay 模块卸载，改从 pay 模块参数设置读取）
        $pid = input('pid');
        $secretkey = PayConfig::get('epay_key');
        if (empty($secretkey)) {
            Log::error("[PayNotify] 商户密钥未配置（pay模块参数设置 epay_key）, pid={$pid}");
            echo 'fail';
            exit;
        }

        $config = ['key' => $secretkey];
        $epay = new EpayClass($config);
        $verifyResult = $epay->verifyNotify();

        if (!$verifyResult) {
            Log::error("[PayNotify] 验签失败, out_trade_no={$outTradeNo}");
            echo 'fail';
            exit;
        }

        // 查询订单
        $xtOrder = Db::name('xt_order')->where('out_trade_no', $outTradeNo)->find();
        if (!$xtOrder) {
            Log::error("[PayNotify] 订单不存在, out_trade_no={$outTradeNo}");
            echo 'fail';
            exit;
        }

        // 防止重复处理
        if ($xtOrder['status'] == 1) {
            echo 'success';
            exit;
        }

        // 校验金额（转为分比较，避免浮点精度问题）
        $orderAmountFen = intval($xtOrder['amount'] * 100);
        $notifyAmountFen = intval($input['money'] * 100);
        if ($orderAmountFen !== $notifyAmountFen) {
            Log::error("[PayNotify] 金额不一致, 订单={$orderAmountFen}分, 通知={$notifyAmountFen}分, out_trade_no={$outTradeNo}");
            echo 'fail';
            exit;
        }

        // 更新订单支付状态
        $updateData = [
            'trade_no'       => $input['trade_no'] ?? '',
            'orderid_wx_al'  => $input['orderid_wx_al'] ?? '',
            'updatetime'     => time(),
            'pay_status'     => 1,
        ];
        Db::name('xt_order')->where('out_trade_no', $outTradeNo)->update($updateData);

        // 分发到业务处理器
        $event = $xtOrder['event'];
        $handler = PayHandlerRegistry::resolve($event);
        if ($handler) {
            try {
                // 重新查询最新订单数据传给 handler
                $freshOrder = Db::name('xt_order')->where('out_trade_no', $outTradeNo)->find();
                $handler->onPaid($freshOrder);
            } catch (\Exception $e) {
                Log::error("[PayNotify] Handler处理异常, event={$event}, error=" . $e->getMessage());
            }
        } else {
            Log::warning("[PayNotify] 未找到事件处理器, event={$event}, out_trade_no={$outTradeNo}");
        }

        echo 'success';
        exit;
    }

    /**
     * 同步跳转入口
     * URL: /pay/pay_notify/callback
     */
    public function callback()
    {
        $outTradeNo = input('out_trade_no');
        if (empty($outTradeNo)) {
            echo '参数错误';
            exit;
        }

        $returnUrl = Db::name('xt_order')
            ->where('out_trade_no', $outTradeNo)
            ->value('return_url');

        if (empty($returnUrl)) {
            echo '订单不存在';
            exit;
        }

        // 透传 out_trade_no 给业务层 return_url，业务层据此校验订单状态并显示结果
        // 否则业务层只看到 /pay/addmoney/pay/uid/1（无单号）会回到表单分支，无法跳转结果页
        $sep = (strpos($returnUrl, '?') !== false) ? '&' : '?';
        $returnUrl .= $sep . 'out_trade_no=' . urlencode($outTradeNo);

        header('Location: ' . $returnUrl);
        exit;
    }
}
