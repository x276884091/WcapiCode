<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 短信息钩子
// +----------------------------------------------------------------------
namespace app\message\behavior;

use sys\Hooks as _Hooks;

class Hooks extends _Hooks
{

    //或者run方法
    public function userSidenavAfter($content)
    {
        //return $this->fetch('userSidenavAfter');

    }

}
