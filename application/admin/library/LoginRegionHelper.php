<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// +----------------------------------------------------------------------

namespace app\admin\library;

/**
 * 异地登录判定辅助工具
 *
 * 把 MemberLoginlog::parseIpLocation() 解析出的 region 归一化到
 * "省 + 地级市" 粒度，区县 / 街道级粒度差异不视为异地：
 *   "河南-安阳-汤阴县"  → "河南-安阳"
 *   "河南-安阳-林州市"  → "河南-安阳"
 *   "河南-安阳"         → "河南-安阳"
 *   "北京-朝阳区"       → "北京"      （直辖市仅取第一段）
 *   "香港"              → "香港"      （特区单段）
 *   ""、"未知"          → 同值返回   （跳过判定，避免误锁）
 */
class LoginRegionHelper
{
    /**
     * 直辖市 / 特别行政区 / 单段地区
     * （注意：parseIpLocation 已剥离"市 / 省 / 自治区 / 特别行政区"等后缀）
     */
    protected static $singleLevel = [
        '北京', '上海', '天津', '重庆',
        '香港', '澳门', '台湾',
    ];

    /**
     * 归一化 region 到"省+地级市"
     *
     * @param  string $region 形如 "河南-安阳-汤阴县"
     * @return string         形如 "河南-安阳"
     */
    public static function normalize($region)
    {
        $region = trim((string) $region);
        if ($region === '' || $region === '未知') {
            return $region;
        }

        $parts = array_values(array_filter(
            array_map('trim', explode('-', $region)),
            function ($v) { return $v !== ''; }
        ));
        if (empty($parts)) {
            return $region;
        }

        // 直辖市 / 特区 → 仅第一段
        if (in_array($parts[0], self::$singleLevel, true)) {
            return $parts[0];
        }

        // 普通省份 → 前两段（省 + 地级市）
        if (count($parts) >= 2) {
            return $parts[0] . '-' . $parts[1];
        }
        return $parts[0];
    }

    /**
     * 异地判定（按"省+地级市"粒度）
     * 任一为空或"未知"时返回 false，避免首次登录 / 解析失败被误判
     *
     * 当传入 $safeRegions（管理员在资料页设置的"安全地区"）非空时，改用"模糊匹配"语义：
     *   - newRegion 中包含 $safeRegions 列表中的任一项（子串命中）→ 视为安全地区，返回 false
     *   - 全部不命中 → 视为异地登录，返回 true
     * 这样可让管理员预先信任固定常用城市（多 IP/多省切换场景），不必每次异地都过邮箱码。
     *
     * @param  string             $oldRegion
     * @param  string             $newRegion
     * @param  string|array|null  $safeRegions  逗号分隔字符串或数组，留空则回退到旧的"省+地级市"对比
     * @return bool   true=异地
     */
    public static function isOffsite($oldRegion, $newRegion, $safeRegions = null)
    {
        $newRaw = trim((string) $newRegion);
        if ($newRaw === '' || $newRaw === '未知') {
            return false;
        }

        // 优先匹配 "安全地区" 白名单（管理员显式信任的城市/地区）
        $list = self::parseSafeRegions($safeRegions);
        if (!empty($list)) {
            foreach ($list as $kw) {
                if ($kw !== '' && mb_strpos($newRaw, $kw) !== false) {
                    return false; // 模糊命中 → 安全
                }
            }
            return true; // 设置了 safe_region 但都没命中 → 异地
        }

        // 未设置 safe_region：回退到旧的"省+地级市"对比逻辑
        $old = self::normalize($oldRegion);
        $new = self::normalize($newRegion);
        if ($old === '' || $new === '' || $old === '未知' || $new === '未知') {
            return false;
        }
        return $old !== $new;
    }

    /**
     * 解析 "安全地区" 字符串/数组为去空、去重后的关键词数组
     * 支持中英文逗号分隔；自动 trim
     *
     * @param  string|array|null $safeRegions
     * @return array
     */
    public static function parseSafeRegions($safeRegions)
    {
        if (is_array($safeRegions)) {
            $arr = $safeRegions;
        } else {
            $s = trim((string) $safeRegions);
            if ($s === '') {
                return [];
            }
            // 兼容中文逗号、顿号、分号
            $s   = str_replace(['，', '、', ';', '；'], ',', $s);
            $arr = explode(',', $s);
        }
        $list = [];
        foreach ($arr as $v) {
            $v = trim((string) $v);
            if ($v !== '' && !in_array($v, $list, true)) {
                $list[] = $v;
            }
        }
        return $list;
    }
}
