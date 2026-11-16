<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 支付模块模型
// +----------------------------------------------------------------------
namespace app\pay\model;

use \think\Model;

class Payment extends Model
{
    protected $name = 'pay_payment';

    public function getConfigAttr($value)
    {
        return unserialize($value);
    }

    //支付配置缓存
    public function pay_cache()
    {
        $data = $this->where('status', 1)->select();
        if ($data) {
            $data = $data->toArray();
        } else {
            return;
        }
        $Cache = array();
        foreach ($data as $v) {
            $Cache[$v['name']] = $v;
        }
        cache("Pay_Config", $Cache);
        return $data;
    }

}
