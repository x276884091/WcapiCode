<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 卸载脚本
// +----------------------------------------------------------------------
namespace app\member\uninstall;

use sys\UninstallBase;
use think\Db;

class Uninstall extends UninstallBase
{
    //固定相关表
    private $modelTabList = array(
        'member',
        'member_group',
        'member_content',
    );

    //卸载
    public function run()
    {
        if (request()->param('clear') == 1) {
            //删除对应模型数据表
            if (!empty($this->modelTabList)) {
                foreach ($this->modelTabList as $tablename) {
                    //删除固定表
                    if (!empty($tablename)) {
                        $tablename = config('database.prefix') . $tablename;
                        Db::execute("DROP TABLE IF EXISTS `{$tablename}`;");
                    }
                }
            }
        }
        return true;
    }

}
