<?php

/*
本模块版权所有：@网程科技（http://www.phpwc.com），QQ：276884091，微信：16638312565
/index/Curl/curl
*/

namespace app\cms\controller; // 命名空间
use app\cms\model\Cms as Cms_Model;
use GuzzleHttp\Client;

class Curl extends Cmsbase {
	
	public function set() {
		if ($this->request->isPost()) {
			$url = $this->request->post('url'); //获取提交的值
			//echo '<pre>';Print_r($url_pj); echo '</pre>';exit();
			if($url){
				//header("Location:".$url_pj);
				$this->index($url);
			}
		}else{
			return $this->fetch();
		}
	}
	
	// api接口对外文档
	public function index($url) {
		//echo '<pre>';Print_r($url); echo '</pre>';exit();
        $client = new Client();
        try {
            // 发送GET请求获取网页内容
            $response = $client->request('GET', $url);
            $html = $response->getBody()->getContents();

            // 创建DOMDocument对象
            $dom = new \DOMDocument();
            
            // 加载HTML内容
            @$dom->loadHTML($html);
            
            // 查找<title>标签
            $title = $dom->getElementsByTagName('title')->item(0);
            
            // 如果找到<title>标签，则获取其内容
			echo '<pre>';Print_r($title); echo '</pre>';exit();
			exit();
        } catch (\Exception $e) {
			echo "请求失败: " . $e->getMessage();
            echo '<pre>';Print_r($url); echo '</pre>';exit();
			exit();
        }
		return $this->fetch();
	}
}