<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 回调处理器基类
// | 提供公共工具方法：数据库访问、调试日志等
// +----------------------------------------------------------------------
namespace app\aimodule\service\handler;

use think\Db;

abstract class BaseCallbackHandler implements CallbackHandlerInterface
{


    /**
     * 写入调试日志到文件
     *
     * @param string $filename 日志文件名（相对于 runtime/log/）
     * @param string $msg      日志内容
     */
    protected function log($filename, $msg)
    {
        $path = ROOT_PATH . 'runtime/log/' . $filename;
        @file_put_contents($path, '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL, FILE_APPEND);
    }
}
