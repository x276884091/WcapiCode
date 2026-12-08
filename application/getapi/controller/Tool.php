<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 免鉴权公共 GET 元查询工具（/tool/* 命名空间）
// | 与 上游 app/tool/router.py 同构：不鉴权、不扣点、不转发上游，
// | 直读本地 yzn_getapi_product（apisync 已同步 api_field）。
// | 今后此类免鉴权 GET 查询一律放本控制器，不进 api/:api 网关分发。
// +----------------------------------------------------------------------
namespace app\getapi\controller;

use app\common\controller\Api as ApiController;
use app\getapi\library\ApiResponse;
use app\getapi\model\GetapiProduct;
use think\facade\Cache;

class Tool extends ApiController
{
    /**
     * 覆盖父类初始化：与 Gateway 一致，CORS/OPTIONS 由 Nginx 统一处理
     */
    protected function initialize()
    {
        $this->request->filter('trim');
    }

    /**
     * GET /tool/apiquery?jk_mark={接口标识}
     * 返回接口元信息（name/notice_api/mcp_enabled/status）与业务请求/响应
     * 参数文档（api_params/api_returns）。原 /tool/api_field 已废弃
     * （2026-11-19，由本端点取代，旧路由不再注册）。
     * notice_api=1 即任务类接口：提交响应固定 3 字段（task_id/serialnumber/task_msg），
     * api_returns 声明的是 taskresult 信封中 returns_data 的业务字段；
     * 同步接口 api_returns 即提交响应 data 字段（2026-11-19 异步响应改造，
     * 与 上游 app/tool/router.py 同构）。
     * required 递归归一为整数三态（0 选填 / 1 必填 / 2 条件必填，含 children）：
     * true/"true"/"1"→1、false/"false"→0、"2"→2、其余/无法识别→0；
     * api_params 项始终携带 required（缺失补 0），api_returns 仅在已有该键时归一、
     * 不强制补齐（响应字段必填性无实义）。与 上游 _norm_required 同映射
     * （2026-11-20 Skill 开发需求单 P1，机读契约兜底，不依赖库内数据已治理）。
     * status 统一映射 0/1（本侧 DB 即 1/0；仅启用接口可查，成功响应恒 1）。
     */
    public function apiQuery()
    {
        $jkMark = trim((string) $this->request->param('jk_mark', ''));
        if ($jkMark === '') {
            return ApiResponse::make(40003, '缺少 jk_mark 参数（接口标识）', null);
        }

        // 与 GatewayService::process 同一缓存键/TTL（产品行变更由其统一刷新）
        // 哨兵值区分「未缓存」与「已缓存为不存在(false)」：旧写法 if (!$product) 把 false
        // 当成未命中，错误标识每次都在打库，缓存等于摆设
        $ck = 'gw:product:' . $jkMark;
        $cached = Cache::get($ck, '__gw_miss__');
        if ($cached === '__gw_miss__') {
            $row = GetapiProduct::where('jk_mark', $jkMark)->where('status', 1)->find();
            $cached = $row ? $row->toArray() : false;
            Cache::set($ck, $cached, 300);
        }
        $product = $cached ?: null;
        if (!$product) {
            return ApiResponse::make(40404, '接口不存在或已下架', null);
        }

        $apiField = json_decode((string) (isset($product['api_field']) ? $product['api_field'] : ''), true);
        if (!is_array($apiField)) {
            $apiField = [];
        }

        return ApiResponse::make(0, '成功', [
            'jk_mark'     => $jkMark,
            'name'        => isset($product['name']) ? (string) $product['name'] : '',
            'notice_api'  => isset($product['notice_api']) ? (int) $product['notice_api'] : 0,
            'mcp_enabled' => isset($product['mcp_enabled']) ? (int) $product['mcp_enabled'] : 0,
            'api_params'  => $this->filterHidden(isset($apiField['params']) ? $apiField['params'] : [], true),
            'api_returns' => $this->filterHidden(isset($apiField['returns']) ? $apiField['returns'] : []),
            'status'      => 1, // 仅 status=1 可查，成功响应恒 1（与 上游 enabled→1 同口径）
        ]);
    }

    /**
     * required 归一为整数三态（0/1/2）。映射与 上游 _norm_required 逐字一致：
     * true/"true"/"1"→1；false/"false"→0；"2"→2；其余/无法识别→0。
     * 2=条件必填被运行时真实消费，不得压成 0/1 两态。
     */
    private function normRequired($value)
    {
        if ($value === true) {
            return 1;
        }
        if ($value === false) {
            return 0;
        }
        if (is_int($value) && in_array($value, [0, 1, 2], true)) {
            return $value;
        }
        if (is_string($value)) {
            if ($value === 'true' || $value === '1') {
                return 1;
            }
            if ($value === '2') {
                return 2;
            }
            if ($value === 'false') {
                return 0;
            }
        }
        return 0;
    }

    /**
     * 递归剔除 hidden 字段（含 children），去掉输出中的 hidden 键；
     * required 一律归一为整数三态；$fillRequired=true（api_params）时缺失补 0；
     * array_values 重建索引，保证 json_encode 输出数组而非对象
     */
    private function filterHidden($fields, $fillRequired = false)
    {
        if (!is_array($fields)) {
            return [];
        }
        $out = [];
        foreach ($fields as $f) {
            if (!is_array($f) || !empty($f['hidden'])) {
                continue;
            }
            unset($f['hidden']);
            if (array_key_exists('required', $f)) {
                $f['required'] = $this->normRequired($f['required']);
            } elseif ($fillRequired) {
                $f['required'] = 0;
            }
            if (isset($f['children']) && is_array($f['children'])) {
                $f['children'] = $this->filterHidden($f['children'], $fillRequired);
            }
            $out[] = $f;
        }
        return $out;
    }
}