<?php 

namespace app\common\library;
use think\facade\Request;
use think\facade\Validate;
use app\common\library\Altoken;
use think\facade\Cookie;
use think\facade\Session;
use cznet\IpLocation;
use think\Db; //如果有操作表要引入

class General {
	
	/* 生成访客的唯一身份ID */
    /* public function UuidGenerate(){
		$request = Request::instance();
		$user_agent = $request->header('user-agent'); // 获取访客浏览器参数
		$real_ip = real_ip(); // 获取访客IP地址
		if($real_ip && $user_agent){
			$data['user_agent'] = $user_agent;
			$data['user_ip'] = $real_ip;
			$ipimplode = implode('.', array_slice(explode('.',$real_ip),0,3));
			$data['user_ipd'] = $ipimplode;
			$data['uuid'] = md5($ipimplode.$user_agent);
		}else{
			$data['user_agent'] = null;
			$data['user_ip'] = null;
			$data['user_ipd'] = null;
			$data['uuid'] = null;
		}
		return $data;
    } */
}