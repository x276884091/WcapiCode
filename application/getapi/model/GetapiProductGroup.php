<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | API接口组模型
// +----------------------------------------------------------------------
namespace app\getapi\model;

use think\Model;

class GetapiProductGroup extends Model
{
    protected $autoWriteTimestamp = true;

    protected $append = [
        'product_count',
    ];

    /**
     * 获取接口数量（逗号分隔的 jk_mark 计数）
     */
    public function getProductCountAttr($value, $data)
    {
        $ids = isset($data['product_ids']) ? trim($data['product_ids'], ',') : '';
        if ($ids === '') {
            return 0;
        }
        return count(array_filter(explode(',', $ids), 'strlen'));
    }
}
