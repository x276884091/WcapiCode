<?php

namespace app\pay\library;

use think\Db;

/**
 * 资金收入/支出日志（yzn_pay_fund_log）
 *
 * notes 统一格式：事件:货币名称:增加/减少 数量，附加说明
 * 示例：在线充值:点数:增加 10，订单号：123456
 */
class FundLog
{
    const TYPE_POINT = 'point';         // 点数
    const TYPE_AMOUNT = 'amount';       // 余额
    const TYPE_POINTCARD = 'pointcard'; // 积分

    const CATEGORY_ADD = 'add';
    const CATEGORY_REDUCE = 'reduce';

    /**
     * 货币类型中文名
     *
     * @param string $type
     * @return string
     */
    public static function typeName($type)
    {
        $map = [
            self::TYPE_POINT     => '点数',
            self::TYPE_AMOUNT    => '余额',
            self::TYPE_POINTCARD => '积分',
        ];
        return isset($map[$type]) ? $map[$type] : '';
    }

    /**
     * 收支方向中文名
     *
     * @param string $category
     * @return string
     */
    public static function categoryName($category)
    {
        $map = [
            self::CATEGORY_ADD    => '增加',
            self::CATEGORY_REDUCE => '减少',
        ];
        return isset($map[$category]) ? $map[$category] : '';
    }

    /**
     * 旧 pay_account/pay_spend 的 type 映射为新货币类型
     * 1金钱(余额) / 2点数 / 3佣金(积分)
     *
     * @param int $type
     * @return string
     */
    public static function typeFromLegacy($type)
    {
        $map = [
            1 => self::TYPE_AMOUNT,
            2 => self::TYPE_POINT,
            3 => self::TYPE_POINTCARD,
        ];
        $type = (int) $type;
        return isset($map[$type]) ? $map[$type] : '';
    }

    /**
     * notes 展示用数量：保留 4 位小数后去掉尾零（10.0000 => 10，1.5000 => 1.5）
     *
     * @param float|string $number
     * @return string
     */
    public static function normalizeNumber($number)
    {
        $text = number_format((float) $number, 4, '.', '');
        if (strpos($text, '.') !== false) {
            $text = rtrim(rtrim($text, '0'), '.');
        }
        if ($text === '' || $text === '-0') {
            $text = '0';
        }
        return $text;
    }

    /**
     * 入库用数量：固定 4 位小数
     *
     * @param float|string $number
     * @return string
     */
    public static function formatNumber($number)
    {
        return number_format((float) $number, 4, '.', '');
    }

    /**
     * 生成 notes
     *
     * @param string $event      事件，如 在线充值
     * @param string $moneyType  point/amount/pointcard
     * @param string $category   add/reduce
     * @param float  $number     数量
     * @param string $extra      附加说明，如 订单号：123456
     * @return string
     */
    public static function buildNotes($event, $moneyType, $category, $number, $extra = '')
    {
        $notes = trim((string) $event) . ':' . self::typeName($moneyType) . ':' . self::categoryName($category) . ' ' . self::normalizeNumber($number);
        $extra = trim((string) $extra);
        if ($extra !== '') {
            $notes .= '，' . $extra;
        }
        return mb_substr($notes, 0, 500, 'UTF-8');
    }

    /**
     * 写入一条资金日志（不自行开启事务，调用方负责事务一致性）
     *
     * @param int    $uid
     * @param string $moneyType
     * @param float  $number
     * @param string $category
     * @param string $event
     * @param string $extra
     * @param int|null $time
     * @return void
     */
    public static function write($uid, $moneyType, $number, $category, $event, $extra = '', $time = null)
    {
        if (self::typeName($moneyType) === '') {
            throw new \InvalidArgumentException('资金日志货币类型错误：' . $moneyType);
        }
        if (self::categoryName($category) === '') {
            throw new \InvalidArgumentException('资金日志收支方向错误：' . $category);
        }
        if (!is_numeric($number) || !is_finite((float) $number) || (float) $number <= 0) {
            throw new \InvalidArgumentException('资金日志数量必须大于 0');
        }
        $time = $time === null ? time() : (int) $time;
        $result = Db::name('pay_fund_log')->strict(false)->insert([
            'uid'          => (int) $uid,
            'money_type'   => $moneyType,
            'money_number' => self::formatNumber($number),
            'category'     => $category,
            'notes'        => self::buildNotes($event, $moneyType, $category, $number, $extra),
            'inputtime'    => $time,
            'updatetime'   => $time,
        ]);
        if (!$result) {
            throw new \RuntimeException('资金日志写入失败');
        }
    }

    /**
     * 从 notes 中提取事件（首个冒号前内容）
     *
     * @param string $notes
     * @return string
     */
    public static function eventOf($notes)
    {
        $notes = (string) $notes;
        $pos = strpos($notes, ':');
        return $pos === false ? $notes : substr($notes, 0, $pos);
    }

    /**
     * 从 notes 中提取订单号（订单号：xxx，... 或结尾）
     *
     * @param string $notes
     * @return string
     */
    public static function extractOrderNo($notes)
    {
        if (preg_match('/订单号：([^，,]+)/u', (string) $notes, $match)) {
            return trim($match[1]);
        }
        return '';
    }

    /**
     * 判断指定事件的订单是否已有入账流水（用于充值幂等）
     *
     * @param int    $uid
     * @param string $event
     * @param string $orderNo
     * @return bool
     */
    public static function existsOrder($uid, $event, $orderNo)
    {
        $event   = (string) $event;
        $orderNo = trim((string) $orderNo);
        if ($event === '' || $orderNo === '') {
            return false;
        }
        $pattern = addcslashes($event, '%_\\') . ':%订单号：' . addcslashes($orderNo, '%_\\') . '%';
        $notesList = Db::name('pay_fund_log')
            ->where('uid', (int) $uid)
            ->where('category', self::CATEGORY_ADD)
            ->where('notes', 'like', $pattern)
            ->column('notes');
        foreach ($notesList as $notes) {
            if (self::eventOf($notes) === $event && self::extractOrderNo($notes) === $orderNo) {
                return true;
            }
        }
        return false;
    }
}
