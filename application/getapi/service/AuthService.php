<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 鉴权服务（主key / 副key 两把平权凭证，API 与 MCP 共用同一入口）
// |
// | 凭证载体优先级（与上游 app/middleware/auth.py 逐条一致）：
// |   Authorization: Bearer <key>  >  query ?appkey=<key>
// | **只有这两种**（命中即止）。值可填主key（member_api.appkey）或副key（member_api.dep_key）
// | 任一把，权限等同，区别只在各自独立的调用开关与 IP 白名单。
// |
// | 已下线：pid + sign 静态签名（verifyBySign / makeSign / appkey_sign 判定 / 40102 / 40103）。
// | 该签名的输入只含 pid，不含业务参数、时间戳、nonce，既无防篡改也无防重放，
// | 安全等级与直接传 key 等价，反而是 form/JSON 双分支与 body 读取事故的根因。
// | 已废弃（2026-11-15 载体收敛）：X-AppKey 头与 POST form appkey。前者与 Bearer 语义重复，
// | 后者会把凭证与业务参数塞进同一命名空间；两者只带其一一律 40101。
// |
// | 本类是本站侧唯一的取 key 入口：Gateway.php（API）与 Mcp.php（MCP）都必须
// | 走 resolveKey() + checkKeyAccess()，不得各自另写一份 OR 查询——否则入口硬校验
// | 会在某个通道被遗漏（空串凭证可冒用账号）。
// +----------------------------------------------------------------------
namespace app\getapi\service;

use think\Db;

class AuthService
{
    /**
     * 凭证入口硬校验下限：主key = token_hex(16) 共 32 位，副key = token_urlsafe(36) 共 48 位。
     * 空串/短串/含空白字符必须在进 SQL 之前就被拒：MySQL 的 = 对空串成立，
     * 库里若残留空串凭证，POST ?appkey= 就能冒用该账号（只有 NULL 才不匹配）。
     */
    const MIN_KEY_LEN = 32;

    /**
     * 鉴权入口（API 通道）
     *
     * 不再接收请求参数：凭证只从 Authorization 头与 query 取，与业务参数彻底分离。
     * @return array 用户记录（member 表字段 + appkey/key_type/key_carrier）
     * @throws \Exception 40101 凭证无效或账号级拒绝 / 40104 该 key 已关闭 / 40106 IP 不在白名单
     */
    public static function verify()
    {
        $got    = self::extractKey();
        $rawKey = $got['key'];
        if ($rawKey === '') {
            throw new \Exception(
                '缺少调用凭证：请用 Authorization: Bearer 头携带主key/副key（也可改用 URL ?appkey= 参数）',
                40101
            );
        }
        return self::verifyByKey($rawKey, $got['carrier']);
    }

    /**
     * 按 key 原值鉴权（MCP 通道直接调本方法，载体由调用方自行解析）
     * @param string $rawKey  凭证原值
     * @param string $carrier 载体标记（bearer/query/mcp，仅用于可观测性）
     * @param bool   $ignoreAccountStatus 仅供 /authtool/account：账号被禁用时仍放行
     *                                    （否则 account_status=1 不可达）；其余判定不变
     * @return array 用户记录
     * @throws \Exception
     */
    public static function verifyByKey($rawKey, $carrier = '', $ignoreAccountStatus = false)
    {
        $row = self::resolveKey($rawKey);
        if (!$row) {
            throw new \Exception('调用凭证无效（主key 与副key 均可用于本通道）', 40101);
        }

        // 判定不通过直接抛异常，不再往下查 member
        self::checkKeyAccess($row, self::clientIp(), $ignoreAccountStatus);

        // member 行已由 resolveKey() 的 JOIN 一并取出（见其 field 白名单），不再单独查一次 member 表。
        // 键名与原 member 行保持一致，Authtool 等调用方按 isset 取值，不受影响。
        // ⚠ 下游新增读取的 member 字段，必须同步加进 resolveKey() 的 field，否则这里取不到。
        if (!isset($row['member_id']) || $row['member_id'] === null) {
            throw new \Exception('用户不存在或已禁用', 40101);
        }
        $member = [
            'id'           => (int) $row['uid'],
            'username'     => (string) $row['member_username'],
            'nickname'     => (string) $row['member_nickname'],
            'email'        => (string) $row['member_email'],
            'point'        => $row['member_point'],
            'status'       => (int) $row['member_status'],
            'adj_api_open' => isset($row['adj_api_open']) ? (int) $row['adj_api_open'] : 0,
        ];

        // appkey 字段语义 = 本次命中的那把 key 原值（可能是副key）。
        // 需要固定取主key 的场景（如账单通知验签）请用 main_appkey，不要依赖本字段。
        $member['appkey']      = $rawKey;
        $member['main_appkey'] = (string) $row['appkey'];
        $member['key_type']    = $row['key_type'];
        $member['key_carrier'] = $carrier;
        return $member;
    }

    /**
     * 取凭证：Authorization: Bearer 优先，没有才回落 query ?appkey=（命中即止）
     *
     * 只读 Header 与 $_GET，**不读请求体**：不支持 JSON body 或 POST form 里放 appkey，
     * 那会把凭证与业务参数塞进同一命名空间，后续接口新增同名参数就冲突
     * （上游侧同样不支持，且其鉴权中间件已升级为全路径永不读 body）。
     *
     * ⚠ 不能从 Gateway::call() 合并后的 $params 取值：那份数组同时承载业务参数，
     *   且 post 覆盖 get，无法区分凭证到底来自 query 还是 form。
     *
     * @return array ['key' => string, 'carrier' => string]
     */
    public static function extractKey()
    {
        $req = request();

        // 1. Authorization: Bearer <key>（行业事实标准，第三方客户端与 Postman 开箱可用）
        $auth = (string) $req->header('authorization', '');
        if ($auth !== '' && stripos($auth, 'Bearer ') === 0) {
            $key = trim(substr($auth, 7));
            if ($key !== '') {
                return ['key' => $key, 'carrier' => 'bearer'];
            }
        }

        // 2. query ?appkey=<key>（支持但不推荐：key 会进 URL 与访问日志）
        $queryKey = trim((string) $req->get('appkey', ''));
        if ($queryKey !== '') {
            return ['key' => $queryKey, 'carrier' => 'query'];
        }

        return ['key' => '', 'carrier' => ''];
    }

    /**
     * 统一取 key 入口：非空/长度/空白校验 -> SQL（两列 OR）
     *
     * 与上游 app/member/db/api_key.py::resolve_key() 同构。
     * 刻意不加缓存：本站侧本来就没有鉴权缓存，两列均已建索引，
     * 单次索引查询的代价远小于"用户关了 key 却还能用满 TTL"的风险。
     *
     * @param string $rawKey
     * @return array|null member_api 行 + member_* 摘要 + key_type(main|dep)；无效返回 null
     *
     * 一次 JOIN 取回鉴权所需的 member 字段，替代原先 verifyByKey() 里再查一次 member 表：
     * 鉴权路径因此从 2 条 SQL 降为 1 条。新增字段必须加进下方 field，否则 verifyByKey() 取不到。
     */
    public static function resolveKey($rawKey)
    {
        if (!is_string($rawKey) || $rawKey === '') {
            return null;
        }
        if (strlen($rawKey) < self::MIN_KEY_LEN) {
            return null;
        }
        // 含任意空白字符即拒（不做 strip：strip 会把 " key " 悄悄变成有效凭证）
        if (preg_match('/\s/', $rawKey)) {
            return null;
        }

        $row = Db::name('member_api')->alias('ma')
            ->join('member m', 'm.id = ma.uid', 'LEFT')
            ->where(function ($query) use ($rawKey) {
                $query->where('ma.appkey', $rawKey)->whereOr('ma.dep_key', $rawKey);
            })
            ->field('ma.*, m.id AS member_id, m.username AS member_username, m.nickname AS member_nickname,'
                . ' m.email AS member_email, m.point AS member_point, m.status AS member_status')
            ->find();

        if (!$row) {
            return null;
        }

        // 列值为 NULL 时 OR 天然不匹配，故命中即非空；仍显式判一次防脏数据
        $row['key_type'] = ((string) $row['appkey'] === $rawKey) ? 'main' : 'dep';
        return $row;
    }

    /**
     * 按命中的 key_type 选对应配置做判定，API 与 MCP 共用同一份规则
     *
     * 判定顺序与上游 check_key_access() 一致：
     *   账号级（member.status -> api_enabled）-> key 级开关 -> key 级 IP 白名单
     * 差异一处：本站的 member_api 无 risk_status 列（实测确认），故无风控判定；
     * 该列只存在于上游，两侧账号级口径以各自实际列为准。
     *
     * @param array  $row      resolveKey() 的返回值
     * @param string $clientIp 客户端 IP
     * @param bool   $ignoreAccountStatus 仅供 /authtool/account：跳过「用户状态」这一道
     *                                    账号状态闸（其余账号级/开关/IP 白名单判定不变），
     *                                    网关与 MCP 不得传 true
     * @return void 通过则静默返回
     * @throws \Exception 40101 / 40104 / 40106
     */
    public static function checkKeyAccess($row, $clientIp = '', $ignoreAccountStatus = false)
    {
        $keyType = isset($row['key_type']) ? $row['key_type'] : 'main';
        $isMain  = $keyType === 'main';
        $label   = $isMain ? '主key' : '副key';

        // 1. 账号级：用户状态（仅 /authtool/account 放宽）
        if (!$ignoreAccountStatus && (!isset($row['member_status']) || (int) $row['member_status'] !== 1)) {
            throw new \Exception('用户不存在或已禁用', 40101);
        }

        // 2. 账号级：API 调用总开关（两把 key 共用，入口在用户中心「通用配置」）
        if (isset($row['api_enabled']) && (int) $row['api_enabled'] === 0) {
            throw new \Exception('API 调用已关闭，请在用户中心「通用配置」中开启', 40101);
        }

        // 3. key 级开关：主key 与副key 各自独立，关一把不影响另一把
        $enabledField = $isMain ? 'appkey_enabled' : 'dep_enabled';
        if (isset($row[$enabledField]) && (int) $row[$enabledField] === 0) {
            throw new \Exception("{$label}调用已关闭，请在用户中心「{$label}」中开启", 40104);
        }

        // 4. key 级 IP 白名单（支持 CIDR）。开关开启而列表为空 = 全拒，
        //    旧实现在这里放行（!empty($whiteList) 才校验），等于开关形同虚设。
        $wlEnabledField = $isMain ? 'ip_whitelist_enabled' : 'dep_ip_whitelist_enabled';
        $wlTextField    = $isMain ? 'ip_whitelist' : 'dep_ip_whitelist';
        if (!empty($row[$wlEnabledField])) {
            $whitelist = isset($row[$wlTextField]) ? $row[$wlTextField] : '';
            if (!ip_in_list($clientIp, $whitelist)) {
                throw new \Exception("IP {$clientIp} 不在{$label}的白名单内", 40106);
            }
        }
    }

    /**
     * 客户端真实 IP —— 与上游侧口径逐字一致：
     *   X-Real-IP > X-Forwarded-For 最后一段 > REMOTE_ADDR
     *
     * 不用 request()->ip()：ThinkPHP 取 XFF 的**首段**，而首段是客户端可自行伪造的，
     * 且与上游的末段口径不一致 —— 同一份白名单会出现"走 API 放行、走 MCP 被拒"。
     * 末段是最近一跳代理追加的，在本站 Nginx 前置的部署下才是可信值。
     *
     * @return string
     */
    public static function clientIp()
    {
        $req = request();

        $realIp = trim((string) $req->header('x-real-ip', ''));
        if ($realIp !== '') {
            return $realIp;
        }

        $xff = trim((string) $req->header('x-forwarded-for', ''));
        if ($xff !== '') {
            $parts = explode(',', $xff);
            $last  = trim(end($parts));
            if ($last !== '') {
                return $last;
            }
        }

        return (string) $req->ip();
    }
}
