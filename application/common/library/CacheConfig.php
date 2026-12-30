<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 缓存配置解析（唯一真源）：复刻 think\Cache::init() 的 complex 选节规则
// | - type=complex 时 default.type 只用于选子节，实际生效的是该子节整段；
// |   故 config/cache.php 的 redis 段才是真源，default 仅保留 type 选择器。
// | - 运行时禁止再手写 config('cache.default.*') / config('cache.type')，
// |   一律通过本类读取，避免与框架实际生效配置不同源。
// +----------------------------------------------------------------------
namespace app\common\library;

class CacheConfig
{
    /** 与 think\cache\driver\Redis 默认值一致；type 缺失按 file 处理 */
    protected static $defaults = [
        'type'       => 'file',
        'host'       => '127.0.0.1',
        'port'       => 6379,
        'password'   => '',
        'select'     => 0,
        'timeout'    => 0,
        'expire'     => 0,
        'persistent' => false,
        'prefix'     => '',
    ];

    /**
     * 复刻 think\Cache::init()：complex 时用 default.type 选子节，子节缺失回退 default
     * @param array $config 完整 cache 配置数组
     * @return array 实际生效的驱动配置
     */
    public static function resolve(array $config)
    {
        if (isset($config['type']) && 'complex' == $config['type']) {
            $default = isset($config['default']) && is_array($config['default']) ? $config['default'] : [];
            $type    = isset($default['type']) ? $default['type'] : '';
            if ('' !== $type && isset($config[$type]) && is_array($config[$type])) {
                return $config[$type];
            }
            return $default;
        }
        return $config;
    }

    /**
     * 当前实际生效的缓存驱动配置（含驱动默认值）
     * @param array|null $config 不传时读取 config('cache.')
     * @return array
     */
    public static function effective($config = null)
    {
        if (null === $config) {
            $config = config('cache.');
        }
        if (!is_array($config)) {
            $config = [];
        }
        return array_merge(self::$defaults, self::resolve($config));
    }

    /**
     * 驱动类型归一化：框架 Loader::factory 用 ucwords 解析驱动名，
     * 'Redis' 仍会加载 think\cache\driver\Redis（clear()=flushDB），判定不得严格比较小写
     * @param mixed $type
     * @return string
     */
    protected static function normalizeType($type)
    {
        return strtolower(trim((string) $type));
    }

    /**
     * 是否启用了 Redis 缓存（默认文件缓存时返回 false）
     * @param array|null $config 不传时读取 config('cache.')
     * @return bool
     */
    public static function redisEnabled($config = null)
    {
        $options = self::effective($config);
        return 'redis' === self::normalizeType($options['type']) && extension_loaded('redis');
    }

    /**
     * 允许执行清缓存（flushDB）的 Redis 库号白名单（config/cache.php flush_allowed_select）
     * @param array|null $config
     * @return int[]
     */
    public static function flushAllowedSelects($config = null)
    {
        if (null === $config) {
            $config = config('cache.');
        }
        if (!is_array($config) || !isset($config['flush_allowed_select']) || !is_array($config['flush_allowed_select'])) {
            return [];
        }
        return array_map('intval', $config['flush_allowed_select']);
    }

    /**
     * 清缓存（Cache::clear 等价 flushDB，不看 prefix）前置校验
     * @param array|null $config
     * @return string 空串=允许；非空=拒绝原因
     */
    public static function flushSafetyError($config = null)
    {
        if (null === $config) {
            $config = config('cache.');
        }
        if (!is_array($config)) {
            $config = [];
        }
        $options = array_merge(self::$defaults, self::resolve($config));
        $type    = self::normalizeType($options['type']);
        if ('redis' !== $type) {
            // 仅文件缓存明确放行；其他驱动（memcache 等 clear()=flush_all）行为不受 prefix/白名单约束，fail-closed
            if ('file' === $type) {
                return '';
            }
            return '未知缓存驱动 ' . (is_scalar($options['type']) ? (string) $options['type'] : gettype($options['type']))
                . '（config/cache.php 实际生效的缓存节点 type），已拒绝清缓存；如确需清理请先人工确认驱动行为';
        }
        $prefix = trim((string) $options['prefix']);
        $select = (int) $options['select'];
        if ('' === $prefix) {
            return '缓存前缀为空（config/cache.php 实际生效的缓存节点 prefix），已拒绝清缓存以免清空整库';
        }
        if ($select <= 0) {
            return '缓存库号为 db' . $select . '（config/cache.php 实际生效的缓存节点 select），已拒绝清缓存；请改用独立非 0 库号，并把该库号加入 flush_allowed_select';
        }
        if (!in_array($select, self::flushAllowedSelects($config), true)) {
            return '缓存库号 db' . $select . ' 不在清缓存白名单（config/cache.php flush_allowed_select）中，已拒绝清缓存以免误清 token/session/队列等其他业务库';
        }
        return '';
    }
}
