<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 统一订单号生成器（替代 GetNow/GetSyt/GetNumberSerial）
// +----------------------------------------------------------------------
namespace util;

class OrderNo
{
    /**
     * 生成唯一订单号
     * 格式: {prefix}{timestamp}{id}{random4}{checksum2}
     * @param string $prefix 订单号前缀（如 DP/PT/QT/TX/Z 等）
     * @param int|string $id 可选关联ID（嵌入订单号中增加唯一性）
     * @return string
     */
    public static function generate($prefix = 'DH', $id = '')
    {
        $time = time();
        $random = str_pad(mt_rand(0, 9999), 4, '0', STR_PAD_LEFT);
        $main = $prefix . $time . $id . $random;

        // 校验码：各位数字求和取模
        $len = strlen($main);
        $sum = 0;
        for ($i = 0; $i < $len; $i++) {
            $sum += (int) $main[$i];
        }
        $checksum = str_pad((100 - $sum % 100) % 100, 2, '0', STR_PAD_LEFT);

        return $main . $checksum;
    }
}
