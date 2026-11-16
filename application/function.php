<?php
use GuzzleHttp\Client;
/*
版权所有：@网程科技（http://www.phpwc.com），QQ：276884091，微信：16638312565
*/

// 加载拆分后的全局函数文件（保持全局可调用）
include_once __DIR__ . '/common/area_helper.php';  // 地区/省市区数据
include_once __DIR__ . '/common/http_helper.php';  // HTTP 请求/签名

// 获取当前域名包含协议头
function Host_domain(){ 
	$request = Request::instance();
    $headers = $request->host(); //取得当前域名（www.abc.com）
	$serverPort = $_SERVER['SERVER_PORT']; //获取端口号（443）
	if($serverPort =='443'){
		return 'https://'.$headers;
	}else{
		return 'http://'.$headers;
	}
}

// 查询一个网页返回的状态码 checkUrlStatus() 已拆分至 application/common/http_helper.php

// Host_server()、extractBaseUrl()、extractDomain()、getDomainFromUrl()、Host_genyum() 已删除（全项无引用的遗留函数）

/*判断是否是手机浏览器
	$isMobile_overall = isMobile_overall(); //1=手机端，0=不是手机
*/
function isMobile_overall(){ 
  // 如果有HTTP_X_WAP_PROFILE则一定是移动设备
  if (isset ($_SERVER['HTTP_X_WAP_PROFILE'])){
    return true;
  }
  // 如果via信息含有wap则一定是移动设备,部分服务商会屏蔽该信息
  if (isset ($_SERVER['HTTP_VIA'])){ 
    // 找不到为flase,否则为true
    return stristr($_SERVER['HTTP_VIA'], "wap") ? true : false;
  } 
  // 脑残法，判断手机发送的客户端标志,兼容性有待提高
  if (isset ($_SERVER['HTTP_USER_AGENT'])){
    $clientkeywords = array ('nokia',
      'sony',
      'ericsson',
      'mot',
      'samsung',
      'htc',
      'sgh',
      'lg',
      'sharp',
      'sie-',
      'philips',
      'panasonic',
      'alcatel',
      'lenovo',
      'iphone',
      'ipod',
      'blackberry',
      'meizu',
      'android',
      'netfront',
      'symbian',
      'ucweb',
      'windowsce',
      'palm',
      'operamini',
      'operamobi',
      'openwave',
      'nexusone',
      'cldc',
      'midp',
      'wap',
      'mobile'
      ); 
    // 从HTTP_USER_AGENT中查找手机浏览器的关键字
    if (preg_match("/(" . implode('|', $clientkeywords) . ")/i", strtolower($_SERVER['HTTP_USER_AGENT']))){
      return true;
    } 
  }
  // 协议法，因为有可能不准确，放到最后判断
  if (isset ($_SERVER['HTTP_ACCEPT'])){ 
    // 如果只支持wml并且不支持html那一定是移动设备
    // 如果支持wml和html但是wml在html之前则是移动设备
    if ((strpos($_SERVER['HTTP_ACCEPT'], 'vnd.wap.wml') !== false) && (strpos($_SERVER['HTTP_ACCEPT'], 'text/html') === false || (strpos($_SERVER['HTTP_ACCEPT'], 'vnd.wap.wml') < strpos($_SERVER['HTTP_ACCEPT'], 'text/html')))){
      return true;
    }
  }
  return false;
}

/*判断是否微信端
	$is_weixin_visit = is_weixin_visit(); //1=微信端，0=不是微信
*/
function is_weixin_visit() {
	if (strpos($_SERVER['HTTP_USER_AGENT'] ?? '', 'MicroMessenger') !== false) {
		return true;
	}else{
		return false;
	}
}

// 判断是支付宝浏览器
function isAlipayClient() {
    if (strpos($_SERVER['HTTP_USER_AGENT'] ?? '', 'AlipayClient') !== false) {
        return true;
    }
    return false;
}

// 判断是QQ浏览器
function isQQBrowser() {
    if (strpos($_SERVER['HTTP_USER_AGENT'] ?? '', 'QQBrowser') !== false) {
        return true;
    }
    return false;
}

/*判断是安卓还是IOS
	$is_weixin_visit = is_weixin_visit(); //ios，android
*/
function is_ios_visit() {
	$agent = strtolower($_SERVER['HTTP_USER_AGENT'] ?? '');
	if(strpos($agent,'iphone') || strpos($agent,'ipad')){
		$isios ='ios';
	}else{
		$isios ='android';
	}
	return $isios;
}
// m_set() 已删除（全项无引用的遗留函数，模块参数统一由 basics_overall() 的 m_set 键提供）

// 全局变量
function basics_overall() {
	// 判断手机
	if (isMobile_overall()){
		$ismobile = 'wap';
	}else{
		$ismobile = 'pc';
	}
	
	// 站点
	$q_set = \think\facade\config::get('app.'); //获取全局站点设置
	
	// 模块相关
	$module = (request()->module()); //获取模块标识
	$controller = (request()->controller()); //获取控制器名称
	$action = (request()->action()); //获取当前页面名称

	// 获取当前模块参数
	$m_set = [];
	if ($module) {
		$m_set_cx = db('module')->where('module',$module)->find();
		$m_set = $m_set_cx ? @unserialize($m_set_cx['setting']) : [];
		if (!is_array($m_set)) $m_set = [];
	}

	// 输出变量
	$deta = ([
		'q_set' => $q_set, //当前站点设置参数
		'ismobile' => $ismobile, //判断是否运行在移动设备
		'module' => $module, //当前模块标识
		'controller' => strtolower($controller), //当前控制器名称
		'action' => $action, //当前方法（页面）名称
		'm_set' => $m_set, //当前模块设置参数
        'set' => $q_set, //当前站点设置参数
        'issj' => isMobile_overall(), //判断是否手机端
        'iswx' => is_weixin_visit(), //判断是否运行在微信端
        'iszfb' => isAlipayClient(), //判断是否运行在支付宝
        'isqq' => isQQBrowser(), //判断是否运行在QQAPP
        'isios' => is_ios_visit(), //判断是否运行在安卓端还是苹果端
        'domain' => Host_domain(), //获取当前域名
		'c_time' => time(), //当前时间戳
		'g_time' => date('Y-m-d h:i:s', time()), //当前时间
	]);
	
	return $deta;
}


// GetNow/GetSyt/GetNumberSerial 已废弃，统一使用 \util\OrderNo::generate($prefix, $id)
// hs_sjszm/hs_sjs 已废弃，统一使用 \util\Random::alnum($len)

/*
生成动态二维码
$scsjs = getQrcode(http://pay.phpwc.com);
*/
function getQrcode($url,$size='8'){
	header('content-type:image/png');
	require_once '../extend/phpqrcode/phpqrcode.php';
	//设置参数
	$url = $url; //网址或者是文本内容
	//$url = "http://www.baidu.com"; //网址或者是文本内容
	$Level = "L"; //二维码纠错级别：L、M、Q、H (推荐:L)
	$size = $size; //二维码大小：1到10,(推荐:6)
	$bkdx = "2"; //二维码边框大小(推荐:2)
	$object = new \QRcode();
	ob_start(); // 在服务器打开一个缓冲区来保存所有的输出
	// 生成二维码
	$qrcodeimgb = $object->png($url,false, $Level,$size,$bkdx);
	$imageString = base64_encode(ob_get_contents());
	ob_end_clean(); //清除缓冲区的内容，并将缓冲区关闭，但不会输出内容
	return "data:image/jpg;base64,".$imageString;
}

/** 生成二维码并保存 **/
function codeImg($content,$directory='qrcode',$name ='0',$sendHeader=true) {
	// 设置二维码保存路径
	$pathname = APP_PATH . '/../public/'.$directory.'/'; //文件位置
	if (!is_dir($pathname)) {
		mkdir($pathname);
	}
	$filename = $pathname . $name;
	
	if ($sendHeader) {
		header('content-type:image/png');
	}
	require_once '../extend/phpqrcode/phpqrcode.php';
	//设置参数
	$Level = "L"; //二维码纠错级别：L、M、Q、H (推荐:L)
	$size = "10"; //二维码大小：1到10,(推荐:6)
	$bkdx = "2"; //二维码边框大小(推荐:2)
	$object = new \QRcode();
	ob_start(); // 在服务器打开一个缓冲区来保存所有的输出

	// 生成二维码
	$qrcodeimgb = $object->png($content,$filename, $Level,$size,$bkdx);
	return '/'.$directory. $name;
}

// resizeImageFromUrl() 已删除（全项无引用的遗留函数，唯一"调用"仅存在于注释示例中）

// mergeImages() 已删除（全项无引用的遗留函数）

// getHttpResponse()、httpPost()、requestUrl()、requestUrljson()、makePlatformSign() 已拆分至 application/common/http_helper.php


// real_ip() 已废弃，统一使用 request()->ip()

// chineseToNumber() 已删除（全项无引用的遗留函数）

// Ycmgxxzf()、Ycmgxxhz()、getFindName()、getAreaData() 已拆分至 application/common/area_helper.php

// getFindShengBm()、getFindShiBm()、getFindquBm()、getBankAreaData() 已删除（全项无引用的遗留函数）

// addOrAppendQueryParameter() 已删除（全项无引用的遗留函数，唯一"调用"仅存在于注释示例中）

// uuidCreate()、json_data() 已删除（全项无引用的遗留函数）

// webpage() 已删除（全项无引用的遗留函数）

// 评论 SSR 服务函数
include_once __DIR__ . '/common/comment_service.php';