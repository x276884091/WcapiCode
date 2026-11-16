<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 支付API接口控制器
// +----------------------------------------------------------------------
namespace app\pay\controller;

use app\common\controller\Homebase;
use app\pay\library\Service;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use think\facade\Session;
use think\Response;
use Yansongda\Pay\Pay;

class Api extends HomeBase
{
    /**
     * 微信支付
     * @return string
     */
    public function wechat()
    {
        $config    = Service::getConfig('wechat');
        $isWechat  = stripos($this->request->server('HTTP_USER_AGENT'), 'MicroMessenger') !== false;
        $orderData = Session::get("wechatorderdata");
        if ($isWechat) {
            $type = 'jsapi';
            $this->assign("orderData", $orderData);
        } else {
            //发起PC支付(Native支付)
            $data = [
                'body'         => $orderData['body'],
                'code_url'     => $orderData['code_url'],
                'out_trade_no' => $orderData['out_trade_no'],
                'return_url'   => $orderData['return_url'],
                'total_fee'    => $orderData['total_fee'],
            ];
            //检测订单状态
            if ($this->request->isPost()) {
                $pay    = Pay::wechat($config);
                $result = $pay->find($orderData['out_trade_no']);
                if ($result['return_code'] == 'SUCCESS' && $result['result_code'] == 'SUCCESS') {
                    $this->success('', url('pay/index/income'), ['trade_state' => $result['trade_state']]);
                } else {
                    $this->error("查询失败");
                }
            }
            $type = 'pc';
            $this->assign("data", $data);
        }
        $this->assign("type", $type);
        return $this->fetch('/wechat');
    }

    /**
     * 支付宝支付
     * @return string
     */
    public function alipay()
    {
        $config    = Service::getConfig('alipay');
        $orderData = Session::get("alipayorderdata");
        $data      = [
            'body'         => $orderData['body'],
            'qr_code'      => $orderData['qr_code'],
            'out_trade_no' => $orderData['out_trade_no'],
            'return_url'   => $orderData['return_url'],
            'total_fee'    => $orderData['total_fee'],
        ];
        //检测订单状态
        if ($this->request->isPost()) {
            $pay    = Pay::alipay($config);
            $result = $pay->find($orderData['out_trade_no']);
            if (in_array($result['trade_status'], ['TRADE_SUCCESS', 'TRADE_FINISHED'])) {
                $this->success('', url('pay/index/income'), ['trade_status' => $result['trade_status']]);
            } else {
                $this->error("查询失败");
            }
        }
        $this->assign("data", $data);
        return $this->fetch('/alipay');
    }

    /**
     * 生成二维码
     * @return Response
     */
    public function qrcode()
    {
        $text   = $this->request->get('text', 'hello world');
        $qrCode = new QrCode($text);
        $rs     = $qrCode
            ->setWriterByName('png')
            ->setMargin(10)
            ->setEncoding('UTF-8')
            ->setSize(250)
            /*->setLogoPath(__DIR__ . '/../assets/symfony.png')
        ->setLogoWidth(150)*/
            ->setErrorCorrectionLevel(ErrorCorrectionLevel::HIGH) //纠错级别
            ->setForegroundColor(['r' => 0, 'g' => 0, 'b' => 0])
            ->setBackgroundColor(['r' => 255, 'g' => 255, 'b' => 255])
            ->setValidateResult(false);
        return new Response($qrCode->writeString(), 200, ['Content-Type' => $qrCode->getContentType()]);
    }

}
