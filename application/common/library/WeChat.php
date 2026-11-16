<?php

namespace app\common\library;
use think\facade\Request;
use think\Db; //如果有操作表要引入

class WeChat {

    // 生成微信jssdk  wx.config 参数
    public static function wxJssdk($appid,$appsecret){
        include "../extend/WeChatDeveloper/include.php";
        $wxgzhset = [
            'appid' => $appid,
            'appsecret' => $appsecret,
        ];
        // 实例接口
        $wechat = new \WeChat\Script($wxgzhset);
        // 执行操作
        $wxjs_ticket = $wechat->getTicket('jsapi',$appid);
        //$wxjs_url = "https://pay.example.com/";
        $request = Request::instance();
        $wxjs_url = $request->url(true);
        $wxjs_set = $wechat->getJsSign($wxjs_url, $appid, $wxjs_ticket,'');

        return $wxjs_set;
    }

    /*
        微信用户授权
        $scope = snsapi_base=静默授权，snsapi_userinfo=需用户同意
        $redirect_url = 授权后回调地址，跳转地址
    */
    public static function weixin_oauth($appid,$appsecret,$scope,$redirect_url) {
        include "../extend/WeChatDeveloper/include.php";
        $config = [
            'appid' => $appid,
            'appsecret' => $appsecret,
        ];
        $wechat = new \WeChat\Oauth($config);
        // 执行操作
        $result = $wechat->getOauthRedirect($redirect_url,'',$scope);
        //echo '<pre>';Print_r($result); echo '</pre>';exit();
        return $result;
    }

    /*
        获取微信openid
        $code = $_GET['code']，在用户授权后回调地址中获取，然后再传参到这里获取openid
    */
    public static function wx_openid($appid,$appsecret,$code) {
        include "../extend/WeChatDeveloper/include.php";
        $config = [
            'appid' => $appid,
            'appsecret' => $appsecret,
        ];
        $wechat = new \WeChat\Oauth($config);
        // 执行操作
        $result = $wechat->getOauthAccessToken($code);
        $wx_openid = $result['openid'];
        return $wx_openid;
    }

}