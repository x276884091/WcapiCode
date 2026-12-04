<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: fastadmin: https://www.fastadmin.net/
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 收藏插件
// +----------------------------------------------------------------------
namespace addons\favorite;

use sys\Addons;
use sys\ThemeTemplateService;

class Favorite extends Addons
{
    //安装
    public function install()
    {
        //前台模板（Tabler）
        $installdir = ADDON_PATH . "favorite" . DIRECTORY_SEPARATOR . "install" . DIRECTORY_SEPARATOR;
        ThemeTemplateService::install($installdir, TEMPLATE_PATH);
        return true;
    }

    //卸载
    public function uninstall()
    {
        ThemeTemplateService::uninstall(TEMPLATE_PATH, ['addons/favorite']);
        return true;
    }

    /**
     * 会员中心边栏后
     * @return mixed
     * @throws \Exception
     */
    public function userSidenavAfter()
    {
        //return $this->fetch('user_sidenav_after');
    }

}
