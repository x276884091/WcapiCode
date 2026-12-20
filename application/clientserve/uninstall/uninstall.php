<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | 客户服务模块卸载脚本
// +----------------------------------------------------------------------
namespace app\clientserve\uninstall;

use think\Db;
use util\File;
use \sys\UninstallBase;

class Uninstall extends UninstallBase
{
    private $modelTabList = array(
        'clientserve_custom',
        'clientserve_feedback',
        'clientserve_invoice',
        'clientserve_cooperation',
        'clientserve_invoice_profile',
    );

    // 卸载
    public function run()
    {
        if (request()->param('clear') == 1) {
            foreach ($this->modelTabList as $tablename) {
                $tablename = config('database.prefix') . $tablename;
                Db::execute("DROP TABLE IF EXISTS `{$tablename}`;");
            }
            $uploadDir = ROOT_PATH . 'public' . DS . 'uploads' . DS . 'clientserve';
            if (is_dir($uploadDir)) {
                File::del_dir($uploadDir);
            }
        }
        // 删除路由文件
        $route_file = ROOT_PATH . 'route' . DIRECTORY_SEPARATOR . 'route_clientserve.php';
        if (file_exists($route_file)) {
            @unlink($route_file);
        }
        return true;
    }
}
