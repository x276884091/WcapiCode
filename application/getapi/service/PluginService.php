<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 插件服务（PythonCode 后端代理实例化）
// | 所有 API 统一通过 Proxy 转发到 PythonCode 后端
// +----------------------------------------------------------------------
namespace app\getapi\service;

use app\getapi\library\Proxy;

class PluginService
{
    /**
     * 实例化 PythonCode 后端代理
     * @param string $jkMark  后端接口标识（jk_mark）
     * @return Proxy
     */
    public static function create($jkMark)
    {
        $instance = new Proxy();
        $instance->setApi($jkMark);

        return $instance;
    }
}
