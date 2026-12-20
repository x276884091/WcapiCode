<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | 客户服务 - 后台接口定制申请受理
// +----------------------------------------------------------------------
namespace app\clientserve\controller;

use app\clientserve\library\AdminTicket;

class Custom extends AdminTicket
{
    protected $type = 'custom';
}
