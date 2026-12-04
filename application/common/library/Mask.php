<?php

/**
 * 敏感信息脱敏工具
 * --------------------------------------------------------------------
 * 用途：会员中心等前台页面展示姓名 / 身份证号 / 手机号时只显示部分字符，
 *       其余用 * 代替，避免截图、录屏、旁人窥视造成个人信息泄露。
 *
 * 使用方式：
 *   use app\common\library\Mask;
 *
 *   $this->assign([
 *       'legalNameMasked' => Mask::name($record['legal_name']),
 *       'legalIdMasked'   => Mask::idNumber($record['legal_id']),
 *       'mobileMasked'    => Mask::mobile($record['mobile']),
 *   ]);
 *
 * 策略（已与产品确认）：
 *   - 姓名     保留首字，其余按“字符”替换（兼容中文复姓 / 英文名，不按字节切）
 *   - 身份证号 保留前 6 位（地区码）与后 4 位（含末位校验码 X），中间补 *，长度不变
 *   - 手机号   保留前 3 位与后 4 位，中间补 *，长度不变
 *   - 值过短无法同时保留前后段时全 *；空值 / null 返回空串（不输出 "null"）
 *
 * 注意：
 *   - 脱敏只用于“展示”，业务校验 / 短信发送 / 提交保存必须继续用完整值
 *   - 本类刻意不依赖框架，便于用裸 PHP 做单元测试
 */

namespace app\common\library;

class Mask
{
    /**
     * 姓名脱敏：保留首字，其余用 * 代替
     *
     * @param string|null $value 姓名
     * @return string
     */
    public static function name($value)
    {
        $value = (string)$value;
        $len   = mb_strlen($value, 'UTF-8');
        if ($len <= 1) {
            return $value;
        }
        return mb_substr($value, 0, 1, 'UTF-8') . str_repeat('*', $len - 1);
    }

    /**
     * 身份证号脱敏：保留前 6 后 4，中间用 * 补足，长度不变
     *
     * @param string|null $value 身份证号
     * @return string
     */
    public static function idNumber($value)
    {
        $value = (string)$value;
        $len   = strlen($value);
        if ($len === 0) {
            return '';
        }
        // 少于等于 10 位时前后段会重叠，无法保留有效信息，整体隐藏
        if ($len <= 10) {
            return str_repeat('*', $len);
        }
        return substr($value, 0, 6) . str_repeat('*', $len - 10) . substr($value, -4);
    }

    /**
     * 手机号脱敏：保留前 3 后 4，中间用 * 补足，长度不变
     *
     * @param string|null $value 手机号
     * @return string
     */
    public static function mobile($value)
    {
        $value = (string)$value;
        $len   = strlen($value);
        if ($len === 0) {
            return '';
        }
        // 少于等于 7 位时前后段会重叠，整体隐藏
        if ($len <= 7) {
            return str_repeat('*', $len);
        }
        return substr($value, 0, 3) . str_repeat('*', $len - 7) . substr($value, -4);
    }
}
