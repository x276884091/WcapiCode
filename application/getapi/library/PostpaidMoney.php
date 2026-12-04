<?php
namespace app\getapi\library;

/**
 * 后付费整数定点金额。禁止 float，统一 HALF_UP 且只舍入一次。
 */
class PostpaidMoney
{
    const MAX_MICROS = 99999999999999;
    const MAX_RATIO_SCALED = 9999999999;

    public static function parseMicros($value)
    {
        if (!is_string($value) || !preg_match('/^\d+(?:\.\d{1,6})?$/D', $value)) {
            throw new \InvalidArgumentException('invalid micros');
        }
        $parts = explode('.', $value, 2);
        $result = (int) $parts[0] * 1000000 + (int) str_pad($parts[1] ?? '', 6, '0');
        if ($result > self::MAX_MICROS) {
            throw new \InvalidArgumentException('micros out of range');
        }
        return $result;
    }

    public static function formatMicros($value)
    {
        self::assertUnsignedInt($value, self::MAX_MICROS);
        return intdiv($value, 1000000) . '.' . str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public static function parseRatio($value)
    {
        if (!is_string($value) || !preg_match('/^\d+(?:\.\d{1,4})?$/D', $value)) {
            throw new \InvalidArgumentException('invalid ratio');
        }
        $parts = explode('.', $value, 2);
        $result = (int) $parts[0] * 10000 + (int) str_pad($parts[1] ?? '', 4, '0');
        if ($result > self::MAX_RATIO_SCALED) {
            throw new \InvalidArgumentException('ratio out of range');
        }
        return $result;
    }

    public static function formatRatio($value)
    {
        self::assertUnsignedInt($value, self::MAX_RATIO_SCALED);
        return intdiv($value, 10000) . '.' . str_pad((string) ($value % 10000), 4, '0', STR_PAD_LEFT);
    }

    public static function chargeMicros($costMicros, $ratioScaled)
    {
        self::assertUnsignedInt($costMicros, self::MAX_MICROS);
        self::assertUnsignedInt($ratioScaled, self::MAX_RATIO_SCALED);
        if ($ratioScaled > 0 && $costMicros > intdiv(self::MAX_MICROS * 10000 + 4999, $ratioScaled)) {
            throw new \InvalidArgumentException('charge out of range');
        }
        $result = intdiv($costMicros * $ratioScaled + 5000, 10000);
        if ($result > self::MAX_MICROS) {
            throw new \InvalidArgumentException('charge out of range');
        }
        return $result;
    }

    public static function deduct1e4($chargeMicros)
    {
        self::assertUnsignedInt($chargeMicros, self::MAX_MICROS);
        return intdiv($chargeMicros + 50, 100);
    }

    public static function parseDeduct($value)
    {
        if (!is_string($value) || !preg_match('/^\d+(?:\.\d{1,4})?$/D', $value)) {
            throw new \InvalidArgumentException('invalid deduct amount');
        }
        $parts = explode('.', $value, 2);
        $result = (int) $parts[0] * 10000 + (int) str_pad($parts[1] ?? '', 4, '0');
        if ($result > self::MAX_MICROS) {
            throw new \InvalidArgumentException('deduct amount out of range');
        }
        return $result;
    }

    public static function formatDeduct($value)
    {
        self::assertUnsignedInt($value, self::MAX_MICROS);
        return intdiv($value, 10000) . '.' . str_pad((string) ($value % 10000), 4, '0', STR_PAD_LEFT);
    }

    /** 会员余额允许为负；仍以 1e4 整数保存，禁止 float 参与扣费。 */
    public static function parsePoint($value)
    {
        if (!is_string($value) || !preg_match('/^-?\d+(?:\.\d{1,4})?$/D', $value)) {
            throw new \InvalidArgumentException('invalid member point');
        }
        $negative = substr($value, 0, 1) === '-';
        $unsigned = $negative ? substr($value, 1) : $value;
        $parts = explode('.', $unsigned, 2);
        $result = (int) $parts[0] * 10000 + (int) str_pad($parts[1] ?? '', 4, '0');
        if ($result > PHP_INT_MAX) {
            throw new \InvalidArgumentException('member point out of range');
        }
        return $negative ? -$result : $result;
    }

    public static function formatPoint($value)
    {
        if (!is_int($value)) {
            throw new \InvalidArgumentException('member point out of range');
        }
        $negative = $value < 0;
        $absolute = $negative ? -$value : $value;
        $text = intdiv($absolute, 10000) . '.' . str_pad((string) ($absolute % 10000), 4, '0', STR_PAD_LEFT);
        return $negative ? '-' . $text : $text;
    }

    private static function assertUnsignedInt($value, $maximum)
    {
        if (!is_int($value) || $value < 0 || $value > $maximum) {
            throw new \InvalidArgumentException('amount out of range');
        }
    }
}
