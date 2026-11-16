<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | 地区/省市区数据相关全局函数（从 application/function.php 拆分而来）
// | 主要由 cms / member 模块及模板调用
// +----------------------------------------------------------------------

/*
* 隐藏敏感字符（数字/字母）
  $str = '123456789' ;
  $start = 显示前几个。
  $end = 显示几个。
*/
function Ycmgxxzf($str, $start='1', $end='1') {
	$length = strlen($str);
    $hideLength = $length - $start - $end;
    if ($hideLength > 0) {
        $hiddenStr = substr($str, 0, $start) . str_repeat('*', $hideLength) . substr($str, -$end);
        return $hiddenStr;
    } else {
        return $str;
    }
}

/*
* 隐藏敏感字符（汉字）
  $str = '张三丰' ;
  $start = 显示前几个。
  $end = 显示几个。
*/
function Ycmgxxhz($str, $start = '1', $end = null) {
    $length = mb_strlen($str, 'UTF-8');
    
    // 如果$end为空，则将其设置为0，表示不显示任何结尾字符
    if ($end === null) {
        $end = 0;
    }
    
    $hideLength = $length - $start - $end;
    
    // 如果需要隐藏的字符数大于0，则执行隐藏操作
    if ($hideLength > 0) {
        $hiddenStr = mb_substr($str, 0, $start, 'UTF-8') . str_repeat('*', $hideLength) . mb_substr($str, -$end, $end, 'UTF-8');
        return $hiddenStr;
    } else {
        // 如果不需要隐藏字符，则直接返回原字符串
        return $str;
    }
}
/**
 * 通过编码获取行政区名称
 * @param string $code 要查找的编码
 */
function getFindName($code='110101') {
	if($code){
		$adminDivisions = getAreaData();
		foreach ($adminDivisions as $name => $division) {
			if ($division['val'] == $code) {
				return $name; // 匹配到省级
			}
			if (!empty($division['items'])) {
				foreach ($division['items'] as $subName => $subDivision) {
					if (!is_array($subDivision)) {
						continue;
					}
					if ($subDivision['val'] == $code) {
						return $subName; // 匹配到市级
					}
					if (!empty($subDivision['items'])) {
						foreach ($subDivision['items'] as $districtName => $districtCode) {
							if ($districtCode == $code) {
								return $districtName; // 匹配到县区级
							}
						}
					}
				}
			}
		}
	}
    return '未知'; // 没有找到匹配的编码
}

// 省市区三级联动数据
function getAreaData(){
	// 改进 4.4：静态缓存，避免同一请求中多次 file_get_contents 读取省市区 JSON
	static $cache = null;
	if ($cache !== null) {
		return $cache;
	}
	$filePath = ROOT_PATH . 'public/default' . DS . 'ssqbm.json';
	$jsonData = file_get_contents($filePath);
	$cache = json_decode($jsonData, true);
	return $cache;
}
