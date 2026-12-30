<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 需鉴权的非接口类 GET 端点（/authtool/* 命名空间）
// | 与上游 app/authtool/router.py 逐字段同构：
// | - /authtool/account ：账户基本信息查询（技能包点数不足时引导充值）
// | - /authtool/apiquery：接口元信息 + 计费明细 + 参数/返回字段文档
// | - /authtool/apilist ：全部接口目录（供 MCP 连接器/技能包同步）
// |
// | 与免鉴权的 /tool（公共元查询）区分：/authtool 一律要求携带调用凭证
// | （主key / 副key 任一）。今后需要鉴权的非接口类 GET 一律放本控制器。
// |
// | 口径：
// | - 鉴权：复用 AuthService::extractKey() + verifyByKey()，与网关 _authenticate
// |   同一套（含账号级开关、key 级开关、IP 白名单）；失败按 40101/40104/40106 返回。
// |   唯一例外：account() 传 $ignoreAccountStatus=true——账号被禁用时仍允许查回自身
// |   账户（否则 account_status=1 不可达）；apiquery 与网关保持严格判定。
// | - 限流：按凭证（key）维度，各接口各自独立计数桶（authtool:acct: / authtool:apiq: / authtool:apilist:），
// |   窗口 60 秒内最多 60 次，超限 42901。
// |   用 Cache 计数（首次钉 TTL，与上游 INCR+首次 EXPIRE 的固定窗口同语义）。
// | - 不扣点、不写调用日志：/authtool/* 不进 api/:api 网关分发。
// +----------------------------------------------------------------------
namespace app\getapi\controller;

use app\common\controller\Api as ApiController;
use app\common\library\CacheConfig;
use app\getapi\library\ApiFieldFilter;
use app\getapi\library\ApiResponse;
use app\getapi\service\AuthService;
use app\getapi\service\GatewayService;
use think\Db;
use think\facade\Cache;

class Authtool extends ApiController
{
    /** 限流窗口（秒）与阈值：每 key 每分钟最多 60 次（两接口各自计数） */
    const RATE_WINDOW = 60;
    const RATE_LIMIT  = 60;

    /** 限流计数桶前缀：各接口互不串桶 */
    const RATE_PREFIX_ACCOUNT  = 'authtool:acct:';
    const RATE_PREFIX_APIQUERY = 'authtool:apiq:';
    const RATE_PREFIX_APILIST  = 'authtool:apilist:';
    const RATE_MSG = '查询过于频繁，每分钟限 60 次，请稍后再试';

    /** 全部接口目录缓存（秒）：仅缓存 data，响应 request_id 每次新生成 */
    const APILIST_CACHE_TTL = 300;

    /** 点数预警阈值默认值：必须与 DianshuTZ::DEFAULT_YJZ、member_ext.point_yjz 列 DEFAULT 一致 */
    const DEFAULT_YJZ = '10';

    /** 已识别的计费模式白名单（六种计费模式 + 按量后付费，与 yzn_getapi_product.price_mode 口径一致） */
    const PRICE_MODES = ['per_call', 'per_input_chars', 'per_image', 'per_page', 'per_second', 'per_size', 'per_upstream_cost'];

    /** 六种计费模式 → 对客描述（与上游 price_calc.PRICE_MODE_META 同口径） */
    const PRICE_MODE_META = [
        'per_call'        => ['mode_text' => '按次计费',         'unit' => 'call',      'unit_text' => '次',     'price_unit' => '元/次'],
        'per_input_chars' => ['mode_text' => '按输入字符数计费', 'unit' => '100_chars', 'unit_text' => '百字符', 'price_unit' => '元/百字符'],
        'per_image'       => ['mode_text' => '按张数计费',       'unit' => 'image',     'unit_text' => '张',     'price_unit' => '元/张'],
        'per_page'        => ['mode_text' => '按页数计费',       'unit' => 'page',      'unit_text' => '页',     'price_unit' => '元/页'],
        'per_second'      => ['mode_text' => '按时长计费',       'unit' => 'second',    'unit_text' => '秒',     'price_unit' => '元/秒'],
        'per_size'        => ['mode_text' => '按文件大小计费',   'unit' => '100kb',     'unit_text' => '100kb',  'price_unit' => '元/100kb'],
    ];

    /**
     * 覆盖父类初始化：与 Gateway/Tool 一致，CORS/OPTIONS 由 Nginx 统一处理
     */
    protected function initialize()
    {
        $this->request->filter('trim');
    }

    /**
     * GET /authtool/account
     * 携带调用凭证查询账户基本信息，返回 {uid, username, email, point,
     * point_warn_threshold, account_status, key_type, recharge_url}。
     */
    public function account()
    {
        $got    = AuthService::extractKey();
        $rawKey = $got['key'];
        if ($rawKey === '') {
            return ApiResponse::make(40101, '缺少调用凭证（请用 Authorization: Bearer 头或 ?appkey= 传递）', null);
        }

        // 鉴权：与网关同口径，但放宽账号状态这一道闸（account_status=1 需可达）；
        // 风控、API 总开关、key 级开关、IP 白名单判定不变。
        try {
            $member = AuthService::verifyByKey($rawKey, $got['carrier'], true);
        } catch (\Exception $e) {
            $code = (int) $e->getCode();
            if ($code < 40000) {
                $code = 40101;
            }
            return ApiResponse::make($code, $e->getMessage(), null);
        }

        if ($this->rateLimited($rawKey, self::RATE_PREFIX_ACCOUNT)) {
            return ApiResponse::make(42901, self::RATE_MSG, null);
        }

        $uid       = (int) $member['id'];
        $threshold = $this->pointWarnThreshold($uid);

        return ApiResponse::make(0, '成功', [
            'uid'                  => $uid,
            'username'             => (string) (isset($member['username']) ? $member['username'] : ''),
            'email'                => (string) (isset($member['email']) ? $member['email'] : ''),
            'point'                => (string) (isset($member['point']) ? $member['point'] : '0'),
            'point_warn_threshold' => $threshold,
            // 账户状态：0=账号正常，1=账号已被禁用（yzn_member.status 语义 1=正常/0=禁用，需反转）
            'account_status'       => ((int) (isset($member['status']) ? $member['status'] : 0) === 1) ? 0 : 1,
            'key_type'             => isset($member['key_type']) ? $member['key_type'] : 'main',
            'recharge_url'         => $this->rechargeUrl($uid),
        ]);
    }

    /**
     * GET /authtool/apiquery?jk_mark={接口标识}
     * 携带调用凭证查询接口元信息、计费明细与参数/返回字段文档。
     * 与上游 /authtool/apiquery 同构：
     * - 已下架接口也可查（status=0），接口不存在返回 40404；
     * - api_params/api_returns 与 /tool/apiquery 同一套字段过滤（复用 ApiFieldFilter）；
     * - bill_type / bill_time_price 覆盖六种计费模式（每次/每百字符/每张/每页/每秒/每100kb）
     *   与按量后付费 per_upstream_cost：
     *   per_upstream_cost 只透出 price_rules 的 label/text（剔除 unit_price 成本价与
     *   type 内部计量类型），且不透出 markup_ratio（加价倍数）。
     */
    public function apiQuery()
    {
        $got    = AuthService::extractKey();
        $rawKey = $got['key'];
        if ($rawKey === '') {
            return ApiResponse::make(40101, '缺少调用凭证（请用 Authorization: Bearer 头或 ?appkey= 传递）', null);
        }

        // 鉴权：与网关同口径（不放宽账号状态闸门），失败抛 40101/40104/40106
        try {
            AuthService::verifyByKey($rawKey, $got['carrier']);
        } catch (\Exception $e) {
            $code = (int) $e->getCode();
            if ($code < 40000) {
                $code = 40101;
            }
            return ApiResponse::make($code, $e->getMessage(), null);
        }

        if ($this->rateLimited($rawKey, self::RATE_PREFIX_APIQUERY)) {
            return ApiResponse::make(42901, self::RATE_MSG, null);
        }

        $jkMark = trim((string) $this->request->param('jk_mark', ''));
        if ($jkMark === '') {
            return ApiResponse::make(40003, '缺少 jk_mark 参数（接口标识）', null);
        }

        // 复用网关的公共解析入口（含已下架，仅本详情查询用；网关放行仍走 resolveProduct）
        $product = GatewayService::resolveProductAny($jkMark);
        if (!$product) {
            return ApiResponse::make(40404, '接口 ' . $jkMark . ' 不存在', null);
        }

        $apiField = json_decode((string) (isset($product['api_field']) ? $product['api_field'] : ''), true);
        if (!is_array($apiField)) {
            $apiField = [];
        }

        list($billType, $billTimePrice) = $this->billTimePrice($product);

        return ApiResponse::make(0, '成功', [
            'jk_mark'         => (isset($product['jk_mark']) && (string) $product['jk_mark'] !== '') ? (string) $product['jk_mark'] : $jkMark,
            'name'            => isset($product['name']) ? (string) $product['name'] : '',
            'notice_api'      => isset($product['notice_api']) ? (int) $product['notice_api'] : 0,
            'status'          => (isset($product['status']) && (int) $product['status'] === 1) ? 1 : 0,
            'mcp_enabled'     => isset($product['mcp_enabled']) ? (int) $product['mcp_enabled'] : 0,
            'bill_type'       => $billType,
            'bill_time_price' => $billTimePrice,
            'api_params'      => ApiFieldFilter::filterHidden(isset($apiField['params']) ? $apiField['params'] : [], true),
            'api_returns'     => ApiFieldFilter::filterHidden(isset($apiField['returns']) ? $apiField['returns'] : []),
        ]);
    }

    /**
     * GET /authtool/apilist[?mcp=1]
     * 携带调用凭证批量获取全部接口目录（仅上架且非内部接口；mcp=1 时只留开启 MCP 的接口）。
     * 与上游 /authtool/apilist 同构：
     * - 分类排序沿用站内既有口径 listorder DESC，接口按 id ASC；
     * - 分类缺失/未知统一归「其他」并排在末尾；
     * - api_params/api_returns 复用 ApiFieldFilter 过滤 hidden 并归一 required；
     * - 不返回计费字段（计费明细走 /authtool/apiquery）；
     * - 300s 目录缓存按 mcp 参数分桶，只缓存 data，response 每次新 request_id。
     */
    public function apiList()
    {
        $got    = AuthService::extractKey();
        $rawKey = $got['key'];
        if ($rawKey === '') {
            return ApiResponse::make(40101, '缺少调用凭证（请用 Authorization: Bearer 头或 ?appkey= 传递）', null);
        }

        try {
            AuthService::verifyByKey($rawKey, $got['carrier']);
        } catch (\Exception $e) {
            $code = (int) $e->getCode();
            if ($code < 40000) {
                $code = 40101;
            }
            return ApiResponse::make($code, $e->getMessage(), null);
        }

        if ($this->rateLimited($rawKey, self::RATE_PREFIX_APILIST)) {
            return ApiResponse::make(42901, self::RATE_MSG, null);
        }

        $mcpOnly  = trim((string) $this->request->param('mcp', '')) === '1';
        $cacheKey = 'authtool:apilist:catalog:' . ($mcpOnly ? 'mcp' : 'all');
        $data     = Cache::get($cacheKey);
        if (!is_array($data)) {
            $data = $this->buildApiListData($mcpOnly);
            Cache::set($cacheKey, $data, self::APILIST_CACHE_TTL);
        }

        return ApiResponse::make(0, '成功', $data);
    }

    /**
     * 构建全部接口目录：[{total, tools:[{jk_mark,name,category,description,
     * notice_api,status,mcp_enabled,api_params,api_returns}]}]。
     */
    private function buildApiListData($mcpOnly)
    {
        $cats    = Db::name('getapi_category')->field('id,name,listorder')->order('listorder desc,id asc')->select();
        $catName = [];
        $catIdx  = [];
        $idx     = 0;
        foreach ($cats as $cat) {
            $cid = (int) $cat['id'];
            $catName[$cid] = (isset($cat['name']) && (string) $cat['name'] !== '') ? (string) $cat['name'] : '其他';
            $catIdx[$cid]  = $idx++;
        }

        $query = Db::name('getapi_product')->where('status', 1);
        if ($mcpOnly) {
            $query->where('mcp_enabled', 1);
        }
        $rows = $query
            ->field('id,name,jk_mark,description,category_id,notice_api,mcp_enabled,api_field')
            ->order('id asc')
            ->select();

        $items = [];
        foreach ($rows as $row) {
            $cid = (int) (isset($row['category_id']) ? $row['category_id'] : 0);
            $apiField = json_decode((string) (isset($row['api_field']) ? $row['api_field'] : ''), true);
            if (!is_array($apiField)) {
                $apiField = [];
            }
            $items[] = [
                'order' => isset($catIdx[$cid]) ? $catIdx[$cid] : 999999,
                'id'    => (int) (isset($row['id']) ? $row['id'] : 0),
                'tool'  => [
                    'jk_mark'     => isset($row['jk_mark']) ? (string) $row['jk_mark'] : '',
                    'name'        => isset($row['name']) ? (string) $row['name'] : '',
                    'category'    => isset($catName[$cid]) ? $catName[$cid] : '其他',
                    'description' => isset($row['description']) ? (string) $row['description'] : '',
                    'notice_api'  => isset($row['notice_api']) ? (int) $row['notice_api'] : 0,
                    'status'      => 1,
                    'mcp_enabled' => isset($row['mcp_enabled']) ? (int) $row['mcp_enabled'] : 0,
                    'api_params'  => ApiFieldFilter::filterHidden(isset($apiField['params']) ? $apiField['params'] : [], true),
                    'api_returns' => ApiFieldFilter::filterHidden(isset($apiField['returns']) ? $apiField['returns'] : []),
                ],
            ];
        }

        usort($items, function ($a, $b) {
            if ($a['order'] === $b['order']) {
                return $a['id'] - $b['id'];
            }
            return $a['order'] - $b['order'];
        });

        $tools = [];
        foreach ($items as $item) {
            $tools[] = $item['tool'];
        }
        return ['total' => count($tools), 'tools' => $tools];
    }

    /**
     * 按 key 维度限流（固定窗口，从首次调用起算）；返回 true 表示已超限。
     * Redis 路径用 Lua 原子完成 INCR + 首次/无 TTL 补 EXPIRE（避免进程崩溃遗留永久键、
     * 以及并发时 set 覆写计数）；非 Redis 路径保持原 Cache 计数实现。
     */
    private function rateLimited($rawKey, $prefix)
    {
        $rateKey = $prefix . md5($rawKey);
        if (CacheConfig::redisEnabled()) {
            $lua = "local c = redis.call('INCR', KEYS[1]) "
                . "if c == 1 or redis.call('TTL', KEYS[1]) == -1 then "
                . "redis.call('EXPIRE', KEYS[1], ARGV[1]) end return c";
            $fullKey = CacheConfig::effective()['prefix'] . $rateKey;
            $cnt = (int) Cache::handler()->eval($lua, [$fullKey, self::RATE_WINDOW], 1);
        } else {
            $cnt = (int) Cache::inc($rateKey);
            if ($cnt === 1) {
                Cache::set($rateKey, 1, self::RATE_WINDOW);
            }
        }
        return $cnt > self::RATE_LIMIT;
    }

    /**
     * 构造计费类型与价格明细，统一 schema（与上游 _build_bill_time_price 对齐）：
     *   mode / mode_text / currency / unit / unit_text / price / price_text / charge_desc
     * 六种计费模式：
     * - per_call 按次计费（单价 yzn_getapi_product.price，元/次）
     * - per_input_chars 按输入字符数计费（元/百字符，不足 100 按 100 计）
     * - per_image 按张数计费（元/张，按 image_several 非空项数）
     * - per_page 按页数计费（元/页，file_id 文件页数，pdf/pptx）
     * - per_second 按时长计费（元/秒，file_id 音视频时长）
     * - per_size 按文件大小计费（元/100kb，不足 100kb 按 100kb 计）
     * 另有 per_upstream_cost 按量后付费（无固定单价；透出 price_des / price_rules（仅 label+text）/
     * prepay_point 预扣点数，不透出 markup_ratio）。
     * 未知/空 price_mode 回退 per_call；price<=0 视为免费接口。
     * @param array $product yzn_getapi_product 行（数组）
     * @return array [计费类型, 计费价格明细]
     */
    private function billTimePrice($product)
    {
        $rawMode = trim((string) (isset($product['price_mode']) ? $product['price_mode'] : ''));
        $mode    = in_array($rawMode, self::PRICE_MODES, true) ? $rawMode : 'per_call';

        if ($mode === 'per_upstream_cost') {
            return $this->upstreamCostPrice($product);
        }

        $meta  = self::PRICE_MODE_META[$mode];
        $price = $this->toAmount(isset($product['price']) ? $product['price'] : 0);

        $detail = [
            'mode'      => $mode,
            'mode_text' => $meta['mode_text'],
            'currency'  => 'CNY',
            'unit'      => $meta['unit'],
            'unit_text' => $meta['unit_text'],
        ];
        if ($mode === 'per_input_chars') {
            $detail['min_bill_chars'] = 100;
        }

        if ($price <= 0) {
            $detail['price']       = '0.0000';
            $detail['price_text']  = '免费';
            $detail['charge_desc'] = '免费接口，调用不扣点数';
            return [$mode, $detail];
        }

        $numText         = $this->trimPrice($price);
        $detail['price'] = $this->quantizePrice($price);
        $descMap = [
            'per_call'        => '每次调用扣除 ' . $numText . ' 元点数',
            'per_input_chars' => '按输入字符数计费：每 100 字符 ' . $numText . ' 元，不足 100 字符按 100 字符计（最低 ' . $numText . ' 元/次）',
            'per_image'       => '按张数计费：每张 ' . $numText . ' 元，按传入的图片数量计费',
            'per_page'        => '按页数计费：每页 ' . $numText . ' 元，按文件页数计费（支持 pdf/pptx）',
            'per_second'      => '按时长计费：每秒 ' . $numText . ' 元，按音视频时长（秒）计费',
            'per_size'        => '按文件大小计费：每 100kb ' . $numText . ' 元，不足 100kb 按 100kb 计',
        ];
        $detail['price_text']  = $numText . ' ' . $meta['price_unit'];
        $detail['charge_desc'] = $descMap[$mode];
        return [$mode, $detail];
    }

    /**
     * 按量后付费（per_upstream_cost）价格明细。
     * price_rules 来自同步的档位 JSON（含 label/text/type/unit_price）：
     * 仅透出 label 与 text —— unit_price 为未加价基础价（成本敏感）、type 为内部计量类型，
     * 两者一律不得出现在对客响应中。markup_ratio 同样不透出。
     */
    private function upstreamCostPrice($product)
    {
        $priceDes  = trim((string) (isset($product['price_des']) ? $product['price_des'] : ''));
        $prepay    = $this->toAmount(isset($product['prepay_point']) ? $product['prepay_point'] : 0);
        if ($prepay < 0) {
            $prepay = 0.0;
        }

        $rules = [];
        $rawRules = json_decode((string) (isset($product['price_rules']) ? $product['price_rules'] : ''), true);
        if (is_array($rawRules)) {
            foreach ($rawRules as $rule) {
                if (!is_array($rule)) {
                    continue;
                }
                $label = trim((string) (isset($rule['label']) ? $rule['label'] : ''));
                $text  = trim((string) (isset($rule['text']) ? $rule['text'] : ''));
                if ($label === '' && $text === '') {
                    continue;
                }
                $rules[] = ['label' => $label, 'text' => $text];
            }
        }

        $detail = [
            'mode'          => 'per_upstream_cost',
            'mode_text'     => '按量计费',
            'currency'      => 'CNY',
            'unit'          => 'usage',
            'unit_text'     => '按实际用量',
            'price'         => null,
            'price_text'    => '按量付费',
            'price_des'     => $priceDes,
            'price_rules'   => $rules,
            'prepay_point'  => $this->quantizePrice($prepay),
        ];
        if ($prepay > 0) {
            $p = $this->trimPrice($prepay);
            $detail['charge_desc'] = '按实际用量计费：调用前预扣 ' . $p . ' 元点数，完成后按实际用量结算多退少补；各档位单价见 price_rules';
        } else {
            $detail['charge_desc'] = '按实际用量计费：当前未配置预扣点数，暂不可调用';
        }
        return ['per_upstream_cost', $detail];
    }

    /** 健壮转金额（null/空串/非数值按 0 处理） */
    private function toAmount($value)
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return 0.0;
        }
        return (float) $value;
    }

    /** 金额统一 4 位小数字符串，如 0.0500 */
    private function quantizePrice($value)
    {
        return number_format((float) $value, 4, '.', '');
    }

    /** 金额展示用：4 位小数去尾零，如 0.05 / 1 */
    private function trimPrice($value)
    {
        $text = rtrim(rtrim($this->quantizePrice($value), '0'), '.');
        return $text === '' ? '0' : $text;
    }

    /**
     * 点数预警阈值：读 member_ext.point_yjz（0=不预警），无记录回退默认 10。
     * 以字符串返回，与上游 point_warn_threshold 字段同类型。
     */
    private function pointWarnThreshold($uid)
    {
        $yjz = Db::name('member_ext')->where('uid', $uid)->value('point_yjz');
        if ($yjz === null || $yjz === false) {
            return self::DEFAULT_YJZ;
        }
        return (string) floatval($yjz);
    }

    /**
     * 本站充值链接：https://{web_site_xtym}/paypoint?uid={uid}
     * 域名取站点配置（空回退 www.phpwc.com，与 DianshuTZ 同口径），剥离可能存在的协议前缀。
     */
    private function rechargeUrl($uid)
    {
        $domain = trim((string) config('web_site_xtym'));
        if ($domain === '') {
            $domain = 'www.phpwc.com';
        }
        $domain = preg_replace('#^https?://#i', '', $domain);
        return 'https://' . $domain . '/paypoint?uid=' . $uid;
    }
}
