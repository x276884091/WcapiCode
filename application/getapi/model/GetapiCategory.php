<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | API接口分类模型
// +----------------------------------------------------------------------
namespace app\getapi\model;

use think\Model;

class GetapiCategory extends Model
{
    protected $autoWriteTimestamp = true;

    protected $append = [
        'status_text',
    ];

    public static $statusMap = [
        0 => '下架',
        1 => '上架',
    ];

    public function getStatusTextAttr($value, $data)
    {
        $status = isset($data['status']) ? $data['status'] : 0;
        return isset(self::$statusMap[$status]) ? self::$statusMap[$status] : '未知';
    }

    public function products()
    {
        return $this->hasMany('GetapiProduct', 'category_id', 'id');
    }
}
