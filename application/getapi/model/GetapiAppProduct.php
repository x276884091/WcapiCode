<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 应用-接口申请关系模型
// +----------------------------------------------------------------------
namespace app\getapi\model;

use think\Model;

class GetapiAppProduct extends Model
{
    protected $autoWriteTimestamp = true;

    protected $append = [
        'audit_status_text',
    ];

    public static $auditStatusMap = [
        1 => '已生效',
        2 => '已失效',
    ];

    public function getAuditStatusTextAttr($value, $data)
    {
        $status = isset($data['audit_status']) ? $data['audit_status'] : 0;
        return isset(self::$auditStatusMap[$status]) ? self::$auditStatusMap[$status] : '未知';
    }

    public function product()
    {
        return $this->belongsTo('GetapiProduct', 'product_id', 'id');
    }
}
