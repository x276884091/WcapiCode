<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 模块安装脚本抽象类
// +----------------------------------------------------------------------

namespace sys;

abstract class InstallBase
{

    //错误信息
    protected $error = '';

    /**
     * 安装开始执行
     * @return boolean
     */
    public function run()
    {
        return true;
    }

    /**
     * 安装完回调
     * @return boolean
     */
    public function end()
    {
        return true;
    }

    /**
     * 获取错误
     * @return string
     */
    public function getError()
    {
        return $this->error;
    }

}
