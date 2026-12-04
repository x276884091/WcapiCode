<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 后付费账单模型
// |
// | 表名按 TP 驼峰→snake 约定自动映射为 getapi_postpaid_bill；
// | 账单写入由 PostpaidSettleService 用 Db::name() 显式赋值 created_at/
// | settled_at（datetime），不走 TP 自动时间戳，故此处必须关闭。
// +----------------------------------------------------------------------
namespace app\getapi\model;

use think\Model;

class GetapiPostpaidBill extends Model
{
    protected $autoWriteTimestamp = false;
}
