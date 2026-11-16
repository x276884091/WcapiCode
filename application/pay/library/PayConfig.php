<?php
namespace app\pay\library;

use app\admin\model\Module as Module_Model;

/**
 * 支付模块配置读取工具
 * 配置存储于 yzn_module.setting（module='pay'），序列化数组
 * 字段：epay_domain / epay_pid / epay_key / epay_type / support_paytypes
 */
class PayConfig
{
    /** @var array|null 内存缓存 */
    protected static $config = null;

    /**
     * 获取全部配置（带默认值兜底）
     * @param bool $force 强制重读
     * @return array
     */
    public static function getAll($force = false)
    {
        if (!$force && self::$config !== null) {
            return self::$config;
        }
        $row = Module_Model::where(['module' => 'pay'])->value('setting');
        $cfg = $row ? @unserialize($row) : [];
        if (!is_array($cfg)) {
            $cfg = [];
        }
        // 默认值兜底
        $defaultFile = APP_PATH . 'pay' . DIRECTORY_SEPARATOR
            . 'install' . DIRECTORY_SEPARATOR . 'setting.php';
        if (is_file($defaultFile)) {
            $default = include $defaultFile;
            if (is_array($default)) {
                $cfg = array_merge($default, $cfg);
            }
        }
        self::$config = $cfg;
        return $cfg;
    }

    /**
     * 获取单个配置项
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public static function get($key, $default = '')
    {
        $cfg = self::getAll();
        return isset($cfg[$key]) ? $cfg[$key] : $default;
    }

    /**
     * 获取易支付网关配置（epay_domain + epay_pid + epay_key）
     * @return array {apiurl, pid, key}
     */
    public static function epayConfig()
    {
        $cfg = self::getAll();
        $domain = isset($cfg['epay_domain']) ? rtrim(trim($cfg['epay_domain']), '/') . '/' : '';
        return [
            'apiurl' => $domain,
            'pid'    => isset($cfg['epay_pid']) ? trim($cfg['epay_pid']) : '',
            'key'    => isset($cfg['epay_key']) ? trim($cfg['epay_key']) : '',
        ];
    }

    /**
     * 重置内存缓存（管理员保存配置后调用）
     */
    public static function reset()
    {
        self::$config = null;
    }
}
