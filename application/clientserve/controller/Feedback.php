<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | 客户服务 - 后台问题反馈受理
// +----------------------------------------------------------------------
namespace app\clientserve\controller;

use app\clientserve\library\AdminTicket;

class Feedback extends AdminTicket
{
    protected $type = 'feedback';
}
