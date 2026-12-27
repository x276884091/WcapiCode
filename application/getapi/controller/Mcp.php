<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | MCP (Model Context Protocol) Server 端点
// | 传输协议: Stateless Streamable HTTP (POST /mcp)
// |           GET /mcp 不提供 SSE 流，返回 405（本服务器无服务端主动推送）
// | 认证方式: ?token=xxx 优先，回退两种等价 Header（Authorization: Bearer / token:）
// |           值可填主key（appkey）或副key（dep_key）任一把，两把在本通道权限等同
// |           X-AppKey 头已于 2026-11-15 废弃，本通道不再识别它
// | 协议版本: 2025-06-18
// | 每个 API 接口自动映射为一个 MCP Tool
// +----------------------------------------------------------------------
namespace app\getapi\controller;

use app\common\controller\Api as ApiController;
use app\getapi\library\ApiResponse;
use app\getapi\model\GetapiProduct;
use app\getapi\service\AuthService;
use app\getapi\service\GatewayService;
use think\Response;

class Mcp extends ApiController
{
    /**
     * MCP JSON-RPC 端点 (POST /mcp)
     * 支持全部 MCP JSON-RPC 方法：initialize, ping, tools/list, tools/call
     */
    public function rpc()
    {
        // CORS preflight: 父类 check_cors_request() 已发送 CORS 头，返回 204
        if ($this->request->isOptions()) {
            return Response::create('', 'html', 204);
        }

        // 先解析 JSON-RPC 请求（确保错误响应能携带正确的 id）
        $body = file_get_contents('php://input');
        $jsonRpc = json_decode($body, true);

        if (!$jsonRpc || !isset($jsonRpc['method'])) {
            return $this->rpcError(null, -32600, 'Invalid JSON-RPC request');
        }

        $id     = isset($jsonRpc['id']) ? $jsonRpc['id'] : null;
        $method = $jsonRpc['method'];
        $params = isset($jsonRpc['params']) ? $jsonRpc['params'] : [];

        // 通知消息（无 id）：静默成功，不返回响应
        if ($id === null) {
            return Response::create('', 'html', 202);
        }

        // MCP 凭证鉴权：仅 tools/call 需要认证（initialize/tools/list 属于握手阶段）
        $member = null;
        if ($method === 'tools/call') {
            try {
                $member = $this->authKey();
            } catch (\Exception $e) {
                // 与上游 app/mcp/auth.py 同口径：
                // 40101（凭证无效 / 账号级拒绝）-> 401 + WWW-Authenticate
                // 40104（该 key 已关闭）/ 40106（IP 不在白名单）-> 403
                $status  = ((int) $e->getCode() === 40101) ? 401 : 403;
                $headers = ($status === 401) ? ['WWW-Authenticate' => 'Bearer'] : [];
                return $this->rpcError($id, -32000, $e->getMessage(), $status, $headers);
            }
        }

        try {
            switch ($method) {
                case 'initialize':
                    return $this->rpcSuccess($id, $this->handleInitialize());

                case 'ping':
                    return $this->rpcSuccess($id, new \stdClass());

                case 'tools/list':
                    return $this->rpcSuccess($id, ['tools' => $this->buildToolsList()]);

                case 'tools/call':
                    $result = $this->handleToolCall($params, $member);
                    return $this->rpcSuccess($id, $result);

                default:
                    return $this->rpcError($id, -32601, "Method not found: {$method}");
            }
        } catch (\Exception $e) {
            return $this->rpcError($id, -32603, $e->getMessage());
        }
    }

    /**
     * GET /mcp — 无状态工具服务器不提供 SSE 流（无服务端主动推送）
     * 按 Streamable HTTP 规范返回 405 Method Not Allowed
     */
    public function methodNotAllowed()
    {
        return Response::create(
            'Method Not Allowed. This MCP server is stateless; use POST /mcp for JSON-RPC requests.',
            'html',
            405
        )->header(['Allow' => 'POST, OPTIONS']);
    }

    // ================================================================
    //  MCP 方法实现
    // ================================================================

    /**
     * initialize — 返回服务器能力
     */
    protected function handleInitialize()
    {
        return [
            'protocolVersion' => '2025-06-18',
            'capabilities'    => ['tools' => new \stdClass()],
            'serverInfo'      => [
                'name'    => 'WcApi',
                'version' => '1.0.0',
            ],
        ];
    }

    /**
     * tools/list — 从 getapi_product 表动态生成工具列表
     */
    protected function buildToolsList()
    {
        $products = GetapiProduct::where('status', 1)
            ->where('mcp_enabled', 1)
            ->field('name,jk_mark,description,api_field')
            ->select();

        $tools = [];
        foreach ($products as $p) {
            $doc = [];
            if ($p['api_field']) {
                $doc = json_decode($p['api_field'], true);
                if (!is_array($doc)) $doc = [];
            }

            $tools[] = [
                'name'        => $p['jk_mark'],
                'title'       => $p['name'],
                'description' => $this->buildToolDescription($p, $doc),
                'inputSchema' => $this->buildInputSchema($doc),
            ];
        }

        return $tools;
    }

    /**
     * tools/call — 调用指定工具（映射到 GatewayService::handleTrusted）
     */
    protected function handleToolCall($params, $member = null)
    {
        $toolName  = isset($params['name']) ? $params['name'] : '';
        $arguments = isset($params['arguments']) ? $params['arguments'] : [];

        if (!$toolName) {
            throw new \Exception('Missing tool name');
        }

        $product = GetapiProduct::where('jk_mark', $toolName)
            ->where('status', 1)->find();
        if (!$product) {
            throw new \Exception("Tool not found: {$toolName}");
        }

        // mcp_enabled 白名单校验：与 tools/list 的过滤口径必须一致。
        // 【旧行为】该位只在 tools/list 里生效，tools/call 只按 status=1 放行，
        // 导致「不支持MCP调用」的接口虽不出现在列表里，却仍可被直接调用并扣费——
        // 后台勾选项的语义（能否被 AI 客户端调用）与实际行为不符。
        // 该值由上游 apicontrol_list.mcp_enabled 经 /api-sync/products 同步而来。
        if (isset($product['mcp_enabled']) && (int) $product['mcp_enabled'] !== 1) {
            throw new \Exception("Tool not available via MCP: {$toolName}（该接口未开启MCP调用支持）");
        }

        // 使用 rpc() 入口已认证的 member，兜底再走一次统一鉴权
        if (!$member) {
            $member = $this->authKey();
        }

        // 通过受信通道调用（鉴权已在 authKey 完成，保留计费/日志）
        $result = GatewayService::handleTrusted(
            $member['id'],
            $toolName,
            $arguments,
            'developer'
        );

        // 将网关响应转为 MCP content 格式：完整四键信封（与上游同口径）
        $code      = isset($result['code']) ? $result['code'] : -1;
        $desc      = isset($result['desc']) ? (string) $result['desc'] : '';
        $data      = isset($result['data']) ? $result['data'] : null;
        $requestId = isset($result['request_id']) ? (string) $result['request_id'] : '';
        if ($requestId === '') {
            $requestId = ApiResponse::genRequestId();
        }
        $envelope = [
            'code'       => $code,
            'desc'       => $desc,
            'data'       => $data,
            'request_id' => $requestId,
        ];
        $text = json_encode($envelope, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($text === false) {
            $text = json_encode($envelope, JSON_UNESCAPED_UNICODE);
        }

        return [
            'content' => [
                ['type' => 'text', 'text' => $text],
            ],
            'isError' => ((int) $code !== 0),
        ];
    }

    // ================================================================
    //  认证
    // ================================================================

    /**
     * MCP 凭证鉴权 —— 走与 API 通道完全相同的统一入口
     *
     * 【旧行为】自己写一份 where('mcp_token', $token)->where('mcp_enabled', 1)，
     * 造成三个问题：① 主key 连不上 MCP；② mcp_enabled 这个“是否已生成”标记
     * 成了空串凭证的隐式防线；③ 长度校验（>=8）与白名单规则与 API 侧不一致。
     * 现在全部收敛到 AuthService：resolveKey（入口硬校验 + 两列 OR）
     * + checkKeyAccess（按 key_type 选开关与白名单）。
     *
     * @return array 用户记录（含 id=uid、key_type、appkey=本次命中的 key 原值）
     * @throws \Exception 40101 / 40104 / 40106
     */
    protected function authKey()
    {
        $token = $this->extractToken();
        if ($token === '') {
            throw new \Exception(
                'Authentication required. Use ?token=xxx, Authorization: Bearer {key}, or a token header',
                40101
            );
        }
        return AuthService::verifyByKey($token, 'mcp');
    }

    /**
     * 提取 MCP 凭证：?token= 优先，回退两种等价 Header（命中即止）
     *
     * 与上游 app/mcp/auth.py::_extract_token() 逐条对齐：
     *   1. Query ?token=xxx（MCP 客户端粘贴 URL 的标准形态）
     *   2. Authorization: Bearer {key}
     *   3. token: {key}（兼容豆包等只允许配置自定义 Header 的客户端，故保留）
     *
     * X-AppKey 头已废弃，不再识别（与 API 通道口径一致）。
     * 参数名 token 保持不变（MCP 连接参数名不随 dep_ 改名而变）。
     * 只读 $_GET 不读请求体：MCP 请求体是 JSON-RPC 业务报文，不得承载凭证。
     * 不在这里做长度校验：统一交给 resolveKey，否则两个通道会各持一套规则。
     *
     * @return string
     */
    protected function extractToken()
    {
        $token = trim((string) $this->request->get('token', ''));
        if ($token !== '') {
            return $token;
        }

        $auth = (string) $this->request->header('authorization', '');
        if ($auth !== '' && stripos($auth, 'Bearer ') === 0) {
            $bearer = trim(substr($auth, 7));
            if ($bearer !== '') {
                return $bearer;
            }
        }

        $custom = trim((string) $this->request->header('token', ''));
        if ($custom !== '') {
            return $custom;
        }

        return '';
    }

    // ================================================================
    //  Schema 构建辅助
    // ================================================================

    /**
     * 构建工具描述（接口简介 + 文档描述）
     */
    protected function buildToolDescription($product, $doc)
    {
        $desc = $product['description'] ?: $product['name'];
        if (isset($doc['desc']) && $doc['desc']) {
            $desc .= "\n" . $doc['desc'];
        }
        return $desc;
    }

    /**
     * 从 doc.params 构建 JSON Schema（MCP inputSchema）
     * 支持扩展字段：enum, format, pattern, min, max
     */
    protected function buildInputSchema($doc)
    {
        $params     = isset($doc['params']) ? $doc['params'] : [];
        $properties = new \stdClass();
        $required   = [];

        foreach ($params as $p) {
            $name = isset($p['name']) ? $p['name'] : '';
            if ($name === '') continue;

            $prop = ['type' => isset($p['type']) ? $p['type'] : 'string'];

            if (isset($p['desc'])) {
                $prop['description'] = $p['desc'];
            }
            // 扩展字段：向后兼容，有则传递
            if (isset($p['enum']))    $prop['enum']    = $p['enum'];
            if (isset($p['format']))  $prop['format']  = $p['format'];
            if (isset($p['pattern'])) $prop['pattern'] = $p['pattern'];
            if (isset($p['min']))     $prop['minimum'] = $p['min'];
            if (isset($p['max']))     $prop['maximum'] = $p['max'];
            if (isset($p['default'])) $prop['default'] = $p['default'];

            $properties->$name = $prop;

            if (isset($p['required']) && $p['required']) {
                $required[] = $name;
            }
        }

        $schema = [
            'type'       => 'object',
            'properties' => $properties,
        ];
        if (!empty($required)) {
            $schema['required'] = $required;
        }

        return $schema;
    }

    // ================================================================
    //  JSON-RPC 响应构造
    // ================================================================

    protected function rpcSuccess($id, $result)
    {
        return json([
            'jsonrpc' => '2.0',
            'id'      => $id,
            'result'  => $result,
        ]);
    }

    /**
     * JSON-RPC 错误响应
     * @param int   $httpStatus HTTP 状态码（鉴权失败用 401/403，协议错误仍用 200）
     * @param array $headers    附加响应头（如 WWW-Authenticate）
     */
    protected function rpcError($id, $code, $message, $httpStatus = 200, $headers = [])
    {
        return json([
            'jsonrpc' => '2.0',
            'id'      => $id,
            'error'   => ['code' => $code, 'message' => $message],
        ], $httpStatus, $headers);
    }
}
