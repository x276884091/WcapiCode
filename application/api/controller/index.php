<?php
namespace app\api\controller;
use app\common\controller\Api;
use app\member\model\Member;
use think\facade\Hook;
use think\facade\Validate;

/*
 * @title 小程序请求获取openid
 * @controller api\Index\wxappapi
*/
class Index extends Api {
	public function wxappapi(){
		$data = $this->request->post();
		if($data['appid'] && $data['secret']){
			$this->success($data);
			$url = "https://api.weixin.qq.com/sns/jscode2session?appid=".$data['appid']."&secret=".$data['secret']."&js_code=".$data['code']."&grant_type=authorization_code";
			$ch = curl_init($url);
			curl_setopt($ch, CURLOPT_POST, 1);
			curl_setopt($ch, CURLOPT_POSTFIELDS);
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			// 发送请求并获取响应
			$response = curl_exec($ch);
			// 关闭 cURL 请求
			curl_close($ch);
			$openlink= json_decode($response,true);
			$this->success($data);
		}else{
			$this->error('缺少参数');
		}
	}
}
