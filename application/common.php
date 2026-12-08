<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 全局函数文件
// +----------------------------------------------------------------------
use think\Db;
use think\facade\Cache;
use think\facade\Config;
use think\facade\Request;
use think\facade\Url;
use think\Loader;

!defined('DS') && define('DS', DIRECTORY_SEPARATOR);
// 插件目录
define('ADDON_PATH', ROOT_PATH . 'addons' . DS);
// 运行目录
define('ROOT_URL', Request::rootUrl() . '/');
//模板目录
define('TEMPLATE_PATH', ROOT_PATH . 'templates' . DS);

// 加载用户函数文件
include_once APP_PATH . 'function.php';

// 加载拆分后的公共函数文件（保持全局函数可用）
include_once APP_PATH . 'common' . DS . 'addon_helper.php';   // 插件管理
include_once APP_PATH . 'common' . DS . 'crypto_helper.php';  // 加密/签名
include_once APP_PATH . 'common' . DS . 'file_helper.php';    // 文件/图片处理

/**
 * 系统缓存缓存管理
 * cache('model')        获取model缓存
 * cache('model',null)   删除model缓存
 * @param mixed $name    缓存名称
 * @param mixed $value   缓存值
 * @param mixed $options 缓存参数
 * @return mixed
 */
function cache($name, $value = '', $options = null)
{
    static $cache = '';
    if (empty($cache)) {
        $cache = \libs\Cache_factory::instance();
    }
    // 获取缓存
    if ('' === $value) {
        if (false !== strpos($name, '.')) {
            $vars = explode('.', $name);
            $data = $cache->get($vars[0]);
            return is_array($data) ? $data[$vars[1]] : $data;
        } else {
            return $cache->get($name);
        }
    } elseif (is_null($value)) {
        //删除缓存
        return $cache->remove($name);
    } else {
        //缓存数据
        if (is_array($options)) {
            $expire = isset($options['expire']) ? $options['expire'] : null;
        } else {
            $expire = is_numeric($options) ? $options : null;
        }
        return $cache->set($name, $value, $expire);
    }
}

/**
 * 加载其他模块函数
 */
function fun($fun)
{
    list($module_name, $fun) = explode('@', $fun);
    $path                    = APP_PATH . $module_name . DS;
    if (is_file($path . 'common.php')) {
        include_once $path . 'common.php';
    }
    $params = func_get_args();
    unset($params[0]);
    $params = array_values($params);

    /*if (!is_array($param)) {
    $param = [$param];
    }
    $ReflectionFunc = new \ReflectionFunction($fun);
    $depend = array();
    foreach ($ReflectionFunc->getParameters() as $value) {
    if (isset($param[$value->name])) {
    $depend[] = $param[$value->name];
    } elseif ($value->isDefaultValueAvailable()) {
    $depend[] = $value->getDefaultValue();
    } else {
    $tmp = $value->getClass();
    if (is_null($tmp)) {
    throw new \Exception("Function parameters can not be getClass {$class}");
    }
    $depend[] = $this->get($tmp->getName());
    }
    }*/

    if (function_exists($fun)) {
        return call_user_func_array($fun, $params);
    }
    return null;
}

/**
 * 获取模块安装列表缓存（缓存丢失时自动从 yzn_module 表重建兜底）
 * Module 缓存只存在 Redis，任何清缓存/Redis 重启都会导致键丢失，
 * 若只读不建，后台模块列表/会员中心菜单会误判全部模块未安装
 * @return array
 */
function module_install_cache()
{
    // 请求内 memo：会员中心头部模板会连续调用 isModuleInstall() 三次（getapi/pay/message），
    // 不 memo 就是 3 次 Redis GET。仅进程内有效、不跨请求；后台模块安装后由新请求重读。
    static $appCache = null;
    if ($appCache !== null) {
        return $appCache;
    }
    $appCache = cache('Module');
    if (empty($appCache)) {
        try {
            $appCache = (new \app\admin\model\Module())->module_cache();
        } catch (\Exception $e) {
            $appCache = [];
        }
    }
    $appCache = is_array($appCache) ? $appCache : [];
    return $appCache;
}

/**
 * 检查模块是否已经安装
 * @param string $moduleName 模块名称
 * @return boolean
 */
function isModuleInstall($moduleName)
{
    $appCache = module_install_cache();
    if (isset($appCache[$moduleName])) {
        return true;
    }
    return false;
}

/**
 * 获得插件自动加载的配置、插件列表、钩子、插件信息/配置读写等函数
 * 已拆分至 application/common/addon_helper.php
 */

// int_to_string()、str2arr()、arr2str() 已删除（全项无引用的遗留函数）

/**
 * 字符截取
 * @param $string 需要截取的字符串
 * @param $length 长度
 * @param $dot
 */
function str_cut($sourcestr, $length, $dot = '...')
{
    $returnstr  = '';
    $i          = 0;
    $n          = 0;
    $str_length = strlen($sourcestr); //字符串的字节数
    while (($n < $length) && ($i <= $str_length)) {
        $temp_str = substr($sourcestr, $i, 1);
        $ascnum   = Ord($temp_str); //得到字符串中第$i位字符的ascii码
        if ($ascnum >= 224) { //如果ASCII位高与224，
            $returnstr = $returnstr . substr($sourcestr, $i, 3); //根据UTF-8编码规范，将3个连续的字符计为单个字符
            $i         = $i + 3; //实际Byte计为3
            $n++; //字串长度计1
        } elseif ($ascnum >= 192) { //如果ASCII位高与192，
            $returnstr = $returnstr . substr($sourcestr, $i, 2); //根据UTF-8编码规范，将2个连续的字符计为单个字符
            $i         = $i + 2; //实际Byte计为2
            $n++; //字串长度计1
        } elseif ($ascnum >= 65 && $ascnum <= 90) {
            //如果是大写字母，
            $returnstr = $returnstr . substr($sourcestr, $i, 1);
            $i         = $i + 1; //实际的Byte数仍计1个
            $n++; //但考虑整体美观，大写字母计成一个高位字符
        } else {
            //其他情况下，包括小写字母和半角标点符号，
            $returnstr = $returnstr . substr($sourcestr, $i, 1);
            $i         = $i + 1; //实际的Byte数计1个
            $n         = $n + 0.5; //小写字母和半角标点等与半个高位字符宽...
        }
    }
    if ($str_length > strlen($returnstr)) {
        $returnstr = $returnstr . $dot; //超过长度时在尾处加上省略号
    }
    return $returnstr;
}

/**
 * 纯文本摘要：先剥离 Markdown / HTML 标记再截断
 * 用于列表页摘要（编辑录入 Markdown 时，避免摘要里出现 ##、![](...)、裸链接）
 * @param string $str    原文
 * @param int    $length 截取长度（同 str_cut）
 * @param string $dot    省略号
 * @return string
 */
function clear_text($str, $length = 120, $dot = '...')
{
    $str = (string) $str;
    $str = preg_replace('/```[\s\S]*?```/', ' ', $str);          // 代码块
    $str = preg_replace('/!\[[^\]]*\]\([^)]*\)/', ' ', $str);     // 图片
    $str = preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $str);   // 链接（保留文字）
    $str = preg_replace('/<[^>]+>/', ' ', $str);                    // HTML 标签
    $str = preg_replace('/^\s{0,3}#{1,6}\s*/m', '', $str);        // 标题符号（行首）
    $str = preg_replace('/(^|[\s>\]])#{1,6}(?=[\s\x{4e00}-\x{9fff}])/u', '$1', $str); // 标题符号（行内，如 ![](...)## 二：）
    $str = preg_replace('/^\s{0,3}>\s?/m', '', $str);             // 引用符号
    $str = preg_replace('/^\s{0,3}([-+*]|\d+\.)\s+/m', '', $str); // 列表符号
    $str = preg_replace('/(\*\*|__|`)/', '', $str);               // 强调/行内代码
    $str = preg_replace('/(?<![\w\/])_([^_]+)_(?![\w\/])/', '$1', $str); // 下划线强调
    $str = preg_replace('/https?:\/\/\S+/i', '', $str);           // 裸链接
    $str = preg_replace('/\s+/u', ' ', $str);
    return str_cut(trim($str), $length, $dot);
}

/**
 * 时间转换
 * @param array $arr        传入数组
 * @param string $field     字段名
 * @param string $format    格式
 * @return mixed
 */
function to_time(&$arr, $field = 'time', $format = 'Y-m-d H:i:s')
{
    if (isset($arr[$field])) {
        $arr[$field] = date($format, $arr[$field]);
    }
    return $arr;
}

// to_ip()、list_sort_by() 已删除（全项无引用的遗留函数）

/**
 * 把返回的数据集转换成Tree
 * @param array $list   要转换的数据集
 * @param string $pid   parent标记字段
 * @param string $level level标记字段
 * @return array
 * @author 麦当苗儿 <zuojiazi@vip.qq.com>
 */
function list_to_tree($list, $pk = 'id', $pid = 'parentid', $child = '_child', $root = 0)
{
    // 创建Tree
    $tree = array();
    if (is_array($list)) {
        // 创建基于主键的数组引用
        $refer = array();
        foreach ($list as $key => $data) {
            $refer[$data[$pk]] = &$list[$key];
        }
        foreach ($list as $key => $data) {
            // 判断是否存在parent
            $parentId = $data[$pid];
            if ($root == $parentId) {
                $tree[] = &$list[$key];
            } else {
                if (isset($refer[$parentId])) {
                    $parent           = &$refer[$parentId];
                    $parent[$child][] = &$list[$key];
                }
            }
        }
    }
    return $tree;
}

/**
 * 解析配置
 * @param string $value 配置值
 * @return array|string
 */
function parse_attr($value = '')
{
    $array = preg_split('/[,;\r\n]+/', trim($value, ",;\r\n"));
    if (strpos($value, ':')) {
        $value = array();
        foreach ($array as $val) {
            list($k, $v) = explode(':', $val);
            $value[$k]   = $v;
        }
    } else {
        $value = $array;
    }
    return $value;
}

/**
 * 时间戳格式化
 * @param int $timestamp
 * @return string 完整的时间显示
 */
function time_format($timestamp = null, $type = 0)
{
    if ($timestamp == 0) {
        return '';
    }
    $types     = array('Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d');
    $timestamp = $timestamp === null ? $_SERVER['REQUEST_TIME'] : intval($timestamp);
    return date($types[$type], $timestamp);
}

/**
 * 格式化字节大小
 * @param  number $size      字节数
 * @param  string $delimiter 数字和单位分隔符
 * @return string            格式化后的带单位的大小
 */
function format_bytes($size, $delimiter = '')
{
    $units = array('B', 'KB', 'MB', 'GB', 'TB', 'PB');
    for ($i = 0; $size >= 1024 && $i < 5; $i++) {
        $size /= 1024;
    }
    return round($size, 2) . $delimiter . $units[$i];
}

/**
 * 根据PHP各种类型变量生成唯一标识号
 * @param mixed $mix 变量
 * @return string
 */
function to_guid_string($mix)
{
    if (is_object($mix)) {
        return spl_object_hash($mix);
    } elseif (is_resource($mix)) {
        $mix = get_resource_type($mix) . strval($mix);
    } else {
        $mix = serialize($mix);
    }
    return md5($mix);
}

// get_file_name()、get_file_path()、thumb()、http_down()、hsv2rgb()、build_suffix_image()
// 已拆分至 application/common/file_helper.php

// encrypt_password()、sys_auth()、data_auth_sign() 已拆分至 application/common/crypto_helper.php
// genRandomString() 已废弃，统一使用 \util\Random::alnum($len)

/**
 * 获取模型数据
 * @param int          $modelid 模型ID
 * @param string|array $name    返回的字段，默认返回全部，数组
 * @return array|false
 */
function getModel($modelid, $name = '')
{
    if (empty($modelid) || !is_numeric($modelid)) {
        return false;
    }
    $key = 'getModel_' . $modelid;
    /* 读取缓存数据 */
    $cache = Cache::get($key);
    if ($cache === 'false') {
        return false;
    }
    if (empty($cache)) {
        //读取数据
        $cache = Db::name('Model')->where(array('id' => $modelid))->cache(1800)->find();
        if (empty($cache)) {
            Cache::set($key, 'false', 60);
            return false;
        } else {
            Cache::set($key, $cache, 3600);
        }
    }
    return is_null($name) ? $cache : $cache[$name];
}

/**
 * 安全过滤函数
 * @param $string
 * @return string
 */
function safe_replace($string)
{
    $string = str_replace('%20', '', $string);
    $string = str_replace('%27', '', $string);
    $string = str_replace('%2527', '', $string);
    $string = str_replace('*', '', $string);
    $string = str_replace('"', '&quot;', $string);
    $string = str_replace("'", '', $string);
    $string = str_replace('"', '', $string);
    $string = str_replace(';', '', $string);
    $string = str_replace('<', '&lt;', $string);
    $string = str_replace('>', '&gt;', $string);
    $string = str_replace("{", '', $string);
    $string = str_replace('}', '', $string);
    $string = str_replace('\\', '', $string);
    return $string;
}

/**
 * 跨域检测
 */
function check_cors_request()
{
    //跨域访问的时候才会存在此字段
    if (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN']) {
        $info        = parse_url($_SERVER['HTTP_ORIGIN']);
        $domainArr   = explode(',', config('cors_request_domain'));
        $domainArr[] = Request::host(true);
        if (in_array("*", $domainArr) || in_array($_SERVER['HTTP_ORIGIN'], $domainArr) || (isset($info['host']) && in_array($info['host'], $domainArr))) {
            header("Access-Control-Allow-Origin: " . $_SERVER['HTTP_ORIGIN']);
        } else {
            header('HTTP/1.1 403 Forbidden');
            exit;
        }
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Max-Age: 86400');
        if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
            if (isset($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_METHOD'])) {
                header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
            }
            if (isset($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'])) {
                header("Access-Control-Allow-Headers: {$_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS']}");
            }
            exit;
        }
    }
}

// ==================== IP 白名单匹配（精确 IP + CIDR，双栈） ====================
// 与 上游 app/utils/ip_match.py 逐条对齐，两侧共用同一份判据
// 上游/tests/fixtures/ip_match_cases.json（39 条），改一侧必须同步另一侧。
//
// 匹配规则：
//   1. 分隔符：换行、回车、逗号均可，逐段 trim，空段忽略；也接受已切好的数组。
//   2. 不含 "/" 的段按精确 IP 匹配（等价 /32 或 /128）；含 "/" 的段按网段包含匹配。
//   3. 网段主机位一律掩掉：写 192.168.1.5/24 等价于 192.168.1.0/24。
//   4. IPv6 全写与缩写等价（inet_pton 归一为 16 字节二进制后比较，天然大小写无关）。
//   5. IPv4-mapped IPv6（::ffff:1.2.3.4）折算成 IPv4 再比，使 v4 白名单能命中
//      经代理转成 mapped 形式的客户端地址。
//   6. 非法段跳过而非整表失效——一行写错不该让其余白名单全部失灵。
//   7. 列表为空（或全是非法段）返回 false。调用方据此实现「开关开启而列表为空 = 全拒」。
//
// 不用 filter_var(..., FILTER_FLAG_IPV4)：它不接受 CIDR，且无法做网段位比较。

/**
 * 客户端 IP 归一为二进制（inet_pton）；IPv4-mapped IPv6 折算为 4 字节 IPv4
 * @param string $ip
 * @return string|null 4 或 16 字节二进制；非法返回 null
 */
function _ip_to_binary($ip)
{
    $ip = trim((string) $ip);
    if ($ip === '') {
        return null;
    }
    $bin = @inet_pton($ip);
    if ($bin === false) {
        return null;
    }
    // ::ffff:a.b.c.d 的前 12 字节固定为 10 个 0x00 + 2 个 0xff
    if (strlen($bin) === 16 && substr($bin, 0, 12) === str_repeat("\x00", 10) . "\xff\xff") {
        return substr($bin, 12);
    }
    return $bin;
}

/**
 * 白名单文本/数组 -> 候选段（不校验合法性）
 * @param string|array $whitelist
 * @return array
 */
function _ip_whitelist_segments($whitelist)
{
    if (is_array($whitelist)) {
        $segs = $whitelist;
    } else {
        $segs = preg_split('/[\r\n,]+/', (string) $whitelist);
    }
    $out = [];
    foreach ($segs as $seg) {
        $seg = trim((string) $seg);
        if ($seg !== '') {
            $out[] = $seg;
        }
    }
    return $out;
}

/**
 * 单段 -> [网络地址二进制, 前缀位数]；非法返回 null
 * @param string $seg
 * @return array|null
 */
function _ip_parse_network($seg)
{
    if (strpos($seg, '/') !== false) {
        $parts  = explode('/', $seg, 2);
        $prefix = $parts[1];
        // 只接受纯数字前缀：拒掉 ""、"-1"、"+24"、"24abc"（与 Python ipaddress 一致）
        if ($prefix === '' || !ctype_digit($prefix)) {
            return null;
        }
        $prefix = (int) $prefix;
        $bin    = _ip_to_binary($parts[0]);
    } else {
        $bin = _ip_to_binary($seg);
        if ($bin === null) {
            return null;
        }
        $prefix = strlen($bin) * 8;
    }
    if ($bin === null) {
        return null;
    }
    if ($prefix > strlen($bin) * 8) {
        return null;
    }
    return [$bin, $prefix];
}

/**
 * 按前缀位数比较两个同长度二进制地址（掩掉主机位后逐字节比）
 * @param string $a
 * @param string $b
 * @param int    $bits
 * @return bool
 */
function _ip_prefix_match($a, $b, $bits)
{
    $full = intdiv($bits, 8);
    $rem  = $bits % 8;
    if ($full > 0 && substr($a, 0, $full) !== substr($b, 0, $full)) {
        return false;
    }
    if ($rem === 0) {
        return true;
    }
    $mask = (0xFF << (8 - $rem)) & 0xFF;
    return (ord($a[$full]) & $mask) === (ord($b[$full]) & $mask);
}

/**
 * 客户端 IP 是否命中白名单。空列表 / 非法 IP / 全非法段一律 false
 * @param string       $ip        客户端 IP
 * @param string|array $whitelist 白名单文本（换行/逗号分隔）或已切好的段数组
 * @return bool
 */
function ip_in_list($ip, $whitelist)
{
    $addr = _ip_to_binary($ip);
    if ($addr === null) {
        return false;
    }
    foreach (_ip_whitelist_segments($whitelist) as $seg) {
        $net = _ip_parse_network($seg);
        if ($net === null) {
            continue;
        }
        // 版本不同不可能命中（v4 地址不会落在 v6 网段里）
        if (strlen($net[0]) !== strlen($addr)) {
            continue;
        }
        if (_ip_prefix_match($addr, $net[0], $net[1])) {
            return true;
        }
    }
    return false;
}

/**
 * 返回白名单里非法的段（供用户中心/Admin 保存前校验与回显提示）
 * 对应 上游 app/utils/ip_match.py::invalid_lines()
 * @param string|array $whitelist
 * @return array
 */
function ip_whitelist_invalid_lines($whitelist)
{
    $bad = [];
    foreach (_ip_whitelist_segments($whitelist) as $seg) {
        if (_ip_parse_network($seg) === null) {
            $bad[] = $seg;
        }
    }
    return $bad;
}

// 加载菜单分组自动判断函数
include_once APP_PATH . 'menu.php';
