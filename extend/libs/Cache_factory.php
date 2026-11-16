<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 全局缓存类
// +----------------------------------------------------------------------
namespace libs;

use think\Db;
use think\facade\Cache;
use think\facade\Log;

class Cache_factory
{
    protected static $instance = null;

    // 最近一次操作的错误信息
    protected $error = '';

    /**
     * @param 缓存实例化
     * @return static
     */
    public static function instance($options = [])
    {
        if (is_null(self::$instance)) {
            self::$instance = new self($options);
        }
        return self::$instance;
    }

    /**
     * 获取缓存
     * @param type $name 缓存名称
     * @return null
     */
    public function get($name)
    {
        $cache = Cache::get($name);
        if (!empty($cache)) {
            return $cache;
        } else {
            //尝试生成缓存
            return $this->runUpdate($name);
        }
        return null;
    }

    /**
     * 写入缓存
     * @param string $name 缓存变量名
     * @param type $value 存储数据
     * @param type $expire 有效时间（秒）
     * @return boolean
     */
    public function set($name, $value, $expire = null)
    {
        return Cache::set($name, $value, $expire);
    }

    /**
     * 删除缓存
     * @param string $name 缓存变量名
     * @return boolean
     */
    public function remove($name)
    {
        return Cache::rm($name, null);
    }

    /**
     * 更新缓存
     * @param type $name 缓存key
     * @return boolean
     */
    public function runUpdate($name)
    {
        if (empty($name)) {
            return false;
        }
        //查询缓存key
        $cacheList = Db::name('cache')->where(array('key' => $name))->order(array('id' => 'DESC'))->select();
        if (empty($cacheList)) {
            return false;
        }
        foreach ($cacheList as $config) {
            if (empty($config)) {
                $this->error = '没有可需要更新的缓存信息！';
                return false;
            }
            $mo = '';
            if (empty($config['module'])) {
                $mo = "common/{$config['model']}";
            } else {
                $mo = "{$config['module']}/{$config['model']}";
            }
            // 单个配方重建失败（模块未安装/缺表等）只记日志不上抛，
            // 否则异常会沿 cache() 炸穿任意读取方页面（含 app_init 阶段致全站不可用）
            try {
                $model = model($mo);
                if ($config['action']) {
                    $action = $config['action'];
                    $model->$action(); //执行方法
                }
            } catch (\Throwable $e) {
                Log::error('[Cache_factory] 缓存重建失败: key=' . $name
                    . ' target=' . $mo . '/' . ($config['action'] ?: '')
                    . ' error=' . $e->getMessage());
                continue;
            }
        }
        //再次加载
        return Cache::get($name);
    }

}
