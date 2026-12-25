<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | Skill管理模块卸载脚本
// +----------------------------------------------------------------------
namespace app\skill\uninstall;

use think\Db;
use util\File;
use \sys\UninstallBase;

class Uninstall extends UninstallBase
{
    // 固定相关表（skill_version 为历史遗留表，卸载时一并清理；当前版本号由 skill_list.version 维护）
    private $modelTabList = array(
        'skill_list',
        'skill_classify',
        'skill_version',
    );

    // 卸载
    public function run()
    {
        if (request()->param('clear') == 1) {
            // 删除固定表
            if (!empty($this->modelTabList)) {
                foreach ($this->modelTabList as $tablename) {
                    if (!empty($tablename)) {
                        $tablename = config('database.prefix') . $tablename;
                        Db::execute("DROP TABLE IF EXISTS `{$tablename}`;");
                    }
                }
            }
            // 清除技能包文件目录（application/skill/script/，随数据一并清除）
            $scriptDir = APP_PATH . 'skill' . DS . 'script';
            if (is_dir($scriptDir)) {
                File::del_dir($scriptDir);
            }
        }
        // 删除路由文件
        $route_file = ROOT_PATH . 'route' . DIRECTORY_SEPARATOR . 'route_skill.php';
        if (file_exists($route_file)) {
            @unlink($route_file);
        }
        return true;
    }
}