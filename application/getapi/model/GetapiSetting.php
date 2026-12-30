<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | API平台设置模型
// +----------------------------------------------------------------------
namespace app\getapi\model;

use think\Model;
use think\Db;

class GetapiSetting extends Model
{
    protected $autoWriteTimestamp = true;

    /**
     * 请求内 memo：一次调用里 Proxy 要读地址/密钥/超时/重试 4 项设置，
     * 不 memo 就是 4 次 Redis GET。仅进程内有效，不跨请求，保存时同步清空。
     * @var array|null
     */
    protected static $allMemo = null;

    /**
     * 读取所有设置（带缓存，键名由 config/cache.php 前缀统一派生）
     * @return array
     */
    public static function getAll()
    {
        if (self::$allMemo !== null) {
            return self::$allMemo;
        }
        $cacheKey = 'getapi_setting_all';
        $cache    = cache($cacheKey);
        if ($cache !== false && $cache !== null) {
            self::$allMemo = $cache;
            return $cache;
        }
        $list = self::column('value,type', 'name');
        $data = [];
        foreach ($list as $name => $row) {
            $data[$name] = ($row['type'] === 'password' && $row['value'] !== '')
                ? self::decrypt($row['value'])
                : $row['value'];
        }
        cache($cacheKey, $data, 3600);
        self::$allMemo = $data;
        return $data;
    }

    /**
     * 读取单个设置值
     * @param string $name
     * @param mixed  $default
     * @return mixed
     */
    public static function get($name, $default = null)
    {
        $all = self::getAll();
        return isset($all[$name]) ? $all[$name] : $default;
    }

    /**
     * 读取逗号分隔的列表型设置（如「同步排除」的接口/Skill 标识）
     * 约定英文逗号分隔；实际也兼容中文逗号、换行与空白（多行文本框容易混入），
     * 去空去重且保持原顺序，返回纯标识数组。
     * @param string $name 设置名
     * @return array
     */
    public static function getCommaList($name)
    {
        $raw = (string) self::get($name, '');
        if ($raw === '') {
            return [];
        }
        $list = [];
        foreach ((array) preg_split('/[,，\s]+/u', $raw) as $item) {
            $item = trim($item);
            if ($item !== '' && !in_array($item, $list, true)) {
                $list[] = $item;
            }
        }
        return $list;
    }

    /**
     * 保存设置（自动加密 password 类型，清空缓存）
     * password 类型约定：空值保留原值；掩码回显值（如前4****后4）需由调用方自行剔除，
     * 本方法不识别掩码，直接传入会把掩码加密后覆盖真实密钥
     * @param array $post
     * @return bool
     */
    public static function saveAll2($post)
    {
        foreach ($post as $name => $value) {
            $row = self::where('name', $name)->find();
            if (!$row) {
                continue;
            }
            // password 类型：空值保留原值，非空加密存储
            if ($row['type'] === 'password') {
                if ($value === '' || $value === null) {
                    continue;
                }
                $value = self::encrypt($value);
            }
            $row->save(['value' => $value]);
        }
        cache('getapi_setting_all', null);
        // 同步清空请求内 memo，避免同一请求保存后仍读到旧值
        self::$allMemo = null;
        return true;
    }

    /**
     * AES-256-CBC 加密
     */
    public static function encrypt($data)
    {
        $key = config('app.data_auth_key');
        $key = substr(md5($key), 0, 32);
        $iv  = substr(md5($key . 'iv'), 0, 16);
        return base64_encode(openssl_encrypt($data, 'AES-256-CBC', $key, 0, $iv));
    }

    /**
     * AES-256-CBC 解密
     */
    public static function decrypt($data)
    {
        $key = config('app.data_auth_key');
        $key = substr(md5($key), 0, 32);
        $iv  = substr(md5($key . 'iv'), 0, 16);
        $decrypted = openssl_decrypt(base64_decode($data), 'AES-256-CBC', $key, 0, $iv);
        return $decrypted !== false ? $decrypted : '';
    }
}
