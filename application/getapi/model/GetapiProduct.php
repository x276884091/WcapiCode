<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | API接口模型
// +----------------------------------------------------------------------
namespace app\getapi\model;

use think\Model;

class GetapiProduct extends Model
{
    protected $autoWriteTimestamp = true;

    protected $append = [
        'status_text',
        'category_name',
    ];

    public static $statusMap = [
        0 => '下架',
        1 => '上架',
    ];

    // 所有 API 统一通过 wcpython 通道转发，不再支持 aliyun/juheshuju

    public function getStatusTextAttr($value, $data)
    {
        $status = isset($data['status']) ? $data['status'] : 0;
        return isset(self::$statusMap[$status]) ? self::$statusMap[$status] : '未知';
    }

    public function getCategoryNameAttr($value, $data)
    {
        $categoryId = isset($data['category_id']) ? $data['category_id'] : 0;
        if (!$categoryId) return '';
        $cat = GetapiCategory::get($categoryId);
        return $cat ? $cat['name'] : '';
    }

    /**
     * 是否异步响应接口（虚拟属性）：notice_api=1 即任务类接口（异步响应），否则同步。
     */
    public function getIsAsyncAttr($value, $data)
    {
        return (isset($data['notice_api']) && (int) $data['notice_api'] === 1) ? 1 : 0;
    }

    public function category()
    {
        return $this->belongsTo('GetapiCategory', 'category_id', 'id');
    }
}
