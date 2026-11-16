<?php

namespace addons\wcjuiheapi\library;

/**
 * 手机三要素验证（姓名+身份证号+手机号）
 * 接口标识：mobile3verify（对齐 PythonCode 路由）
 *
 * 响应 data 字段：result（"0"=一致 "1"=不一致 "2"=库无或销户）/ desc / order_no
 */
class Mobile3Verify extends BaseClient
{
    protected $jkMark = 'mobile3verify';

    /**
     * 姓名+身份证号+手机号 三要素验证
     * @param string $name   姓名
     * @param string $idcard 身份证号码（18位）
     * @param string $mobile 手机号码（11位）
     * @return string JSON字符串
     */
    public function verify($name, $idcard, $mobile)
    {
        return $this->callApi($this->jkMark, [
            'name'   => $name,
            'idcard' => $idcard,
            'mobile' => $mobile,
        ]);
    }
}
