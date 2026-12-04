<?php
// +----------------------------------------------------------------------
// | 网程CMS [ 网程科技（http://www.phpwc.cn） ]
// +----------------------------------------------------------------------
// | Copyright (c) 2018 http://phpwc.cn All rights reserved.
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | [ 应用入口文件 ]
// +----------------------------------------------------------------------

namespace think;

if (version_compare(PHP_VERSION, '7.0.0', '<')) {
    header("Content-type: text/html; charset=utf-8");
    die('PHP 7.0.0 及以上版本系统才可运行~ ');
}

define('IF_PUBLIC', true);
define('ROOT_PATH', __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR);
define('APP_PATH', ROOT_PATH . 'application' . DIRECTORY_SEPARATOR);

// 未安装时引导至在线安装器（安装完成后生成 config/install.lock）
if (!is_file(ROOT_PATH . 'config' . DIRECTORY_SEPARATOR . 'install.lock')) {
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    header('Location: ' . $base . '/install.php');
    exit;
}

// 双侧切换期间仅暂停 API 与 MCP；标记不存在时零行为变化。
require APP_PATH . 'common' . DIRECTORY_SEPARATOR . 'postpaid_cutover.php';
postpaidCutoverGuard(ROOT_PATH);

// 加载基础文件
require ROOT_PATH . 'thinkphp' . DIRECTORY_SEPARATOR . 'base.php';
// 执行应用并响应
Container::get('app')->run()->send();

/*如果你的服务器不支持域名绑定目录
1.请将index.php放置根目录
2.注释上面代码define('IF_PUBLIC', true);
3.改成define('ROOT_PATH', __DIR__ . DIRECTORY_SEPARATOR);
 */
