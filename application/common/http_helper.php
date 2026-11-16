<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | HTTP 请求/签名相关全局函数（从 application/function.php 拆分而来）
// +----------------------------------------------------------------------
use GuzzleHttp\Client;

// 查询一个网页返回的状态码
function checkUrlStatus($url, $timeout = 5) {
	try {
		// 验证URL格式
		if (filter_var($url, FILTER_VALIDATE_URL) === false) {
			$code =  901;
		}else{
			$client = new Client();
			$response = $client->request('GET', $url, [
				'http_errors' => false, // 不抛出HTTP异常
				'timeout' => $timeout // 5秒超时
			]);			
			$statusCode = $response->getStatusCode();
			if ($statusCode) {
				$code =  $statusCode;
			} else {
				$code =  902;
			}
		}
	} catch (\Exception $e) {
		$code =  903;
	}
	return $code;
}

// 请求外部资源(单URL不带参数版)
function getHttpResponse($url,$timeout = 10,$post = false){
	$ch = curl_init($url);
	curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
	curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
	curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
	$httpheader[] = "Accept: */*";
	$httpheader[] = "Accept-Language: zh-CN,zh;q=0.8";
	$httpheader[] = "Connection: close";
	curl_setopt($ch, CURLOPT_HTTPHEADER, $httpheader);
	curl_setopt($ch, CURLOPT_HEADER, false);
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
	curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true); // 添加这行以支持重定向
	if($post){
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
	}
	$response = curl_exec($ch);
	if (curl_errno($ch)) {
        $error_message = curl_error($ch);
        curl_close($ch); // 关闭cURL会话
        return "cURL Error: " . $error_message;
    }
	curl_close($ch);
	return $response;
}

// 请求外部资源(URL+参数，内部使用)
function httpPost($url, array $data){
	$ch = curl_init();
	curl_setopt($ch, CURLOPT_URL, $url);
	curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
	curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
	curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
	curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
	curl_setopt($ch, CURLOPT_AUTOREFERER, 1);
	curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-type:application/x-www-form-urlencoded;charset=UTF-8'));
	curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
	$result = curl_exec($ch);
	$errno = curl_errno($ch);
	if($errno){
		throw new Exception ('Curl Error ' . $errno . ': ' . curl_error($ch));
	}
	curl_close($ch);
	return $result;
}

// curl函数（即将废弃）
function requestUrl($url, $data = null, $method = 'POST', $headers = [], $options = []) {
    // 初始化 cURL 资源
    $ch = curl_init();
    // 设置 URL
    curl_setopt($ch, CURLOPT_URL, $url);
    // 设置请求方法
    if ($method == 'GET') {
        curl_setopt($ch, CURLOPT_HTTPGET, true);
    } elseif ($method == 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        // 如果是 POST 请求，设置数据
        if (!empty($data)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        }
    }
    // 设置头信息
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    // 其他可选配置（例如超时、SSL验证等）
    if (!empty($options)) {
        curl_setopt_array($ch, $options);
    }
    // 执行请求并获取响应
    $response = curl_exec($ch);
	$result = json_decode($response, true);
    // 检查是否有错误发生
    if (curl_errno($ch)) {
        $error_message = curl_error($ch);
        // 关闭 cURL 资源
        curl_close($ch);
        return ["error" => true, "message" => $error_message];
    } else {
        // 关闭 cURL 资源
        curl_close($ch);
		// 返回信息
        return $response;
    }
}

// 通用curl函数(返回json格式)
function requestUrljson($url, $postData = null) {
    $ch = curl_init(); // 初始化 cURL 资源
   // 设置 URL
   curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    if (!empty($postData)) {
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
    }
    $response = curl_exec($ch);
    if (curl_errno($ch)) {
        //echo 'Error:' . curl_error($ch);
    }
    curl_close($ch);
    return $response;
}

// 通用签名函数
function makePlatformSign($param,$secretkey){
	ksort($param);
	reset($param);
	$signstr = '';
			
	foreach($param as $k => $v){
		if($k != "sign" && $k != "sign_type" && $v!=''){
			$signstr .= $k.'='.$v.'&';
		}
	}	
	$signstr = substr($signstr,0,-1);
	$signstr .= $secretkey;
	$sign = md5($signstr);
	return $sign;
}
