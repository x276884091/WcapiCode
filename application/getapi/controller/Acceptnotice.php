<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 上游账单通知接收：只接受覆盖原始 body 的 v2 签名。
// | 永久拒绝返回 rejected；可重试故障返回非 2xx，绝不返回 skipped。
// +----------------------------------------------------------------------
namespace app\getapi\controller;

use app\common\controller\Api as ApiController;
use app\getapi\library\PostpaidProtocol;
use app\getapi\model\GetapiSetting;
use app\getapi\service\PostpaidSettleService;
use think\facade\Log;

class Acceptnotice extends ApiController
{
    const COST_PRICE_MODE = 'per_upstream_cost';

    /**
     * 接收 v2 成本账单并进入统一强事务结算。
     *
     * @return \think\Response
     */
    public function cost()
    {
        $rawBody = $this->readRawBody();
        $headers = [];
        foreach (['Version', 'Purpose', 'Timestamp', 'Nonce', 'Signature'] as $name) {
            $headers['x-postpaid-' . strtolower($name)] = (string) request()->header('X-Postpaid-' . $name, '');
        }

        try {
            $signed = PostpaidProtocol::validateHeaders($headers, time());
        } catch (\InvalidArgumentException $e) {
            return $this->rejected($e->getMessage(), 403);
        }
        if ($signed['purpose'] !== 'bill-notice') {
            return $this->rejected('invalid notice purpose', 403);
        }
        if (strtoupper((string) request()->method()) !== 'POST') {
            return $this->rejected('invalid notice method', 403);
        }

        try {
            list($path, $query) = $this->requestTarget();
            $appkey = (string) GetapiSetting::get('wcpython_appkey', '');
            if ($appkey === '' || !PostpaidProtocol::verify(
                $appkey, $signed['signature'], 'POST', $path, $query, $signed['purpose'],
                $signed['timestamp'], $signed['nonce'], $rawBody
            )) {
                return $this->rejected('signature verification failed', 403);
            }
        } catch (\InvalidArgumentException $e) {
            return $this->rejected($e->getMessage(), 403);
        } catch (\Throwable $e) {
            Log::error('acceptnotice/cost: signature verification error, error=' . $e->getMessage());
            return $this->retryable('signature verification unavailable');
        }

        $data = json_decode($rawBody, true);
        if (!is_array($data) || $data === [] || json_last_error() !== JSON_ERROR_NONE) {
            return $this->rejected('invalid JSON body', 400);
        }
        if (($data['protocol_version'] ?? '') !== PostpaidProtocol::VERSION
            || (int) ($data['origin_protocol_version'] ?? 2) !== 2) {
            return $this->rejected('unsupported body protocol version', 400);
        }
        try {
            $expectedHash = PostpaidProtocol::payloadHashFromJson($rawBody);
        } catch (\Throwable $e) {
            return $this->rejected('invalid canonical payload', 400);
        }
        $payloadHash = isset($data['payload_hash']) && is_string($data['payload_hash'])
            ? $data['payload_hash'] : '';
        if (!hash_equals($expectedHash, $payloadHash)) {
            return $this->rejected('payload hash mismatch', 403);
        }

        $jkMark = isset($data['jk_mark']) && is_scalar($data['jk_mark'])
            ? trim((string) $data['jk_mark']) : '';

        try {
            $result = PostpaidSettleService::settleV2([
                'origin_protocol_version' => (int) ($data['origin_protocol_version'] ?? 2),
                'bill_no' => $data['bill_no'] ?? '',
                'jk_mark' => $jkMark,
                'tracking_id' => $data['tracking_id'] ?? '',
                'product_id' => isset($data['product_id']) ? (int) $data['product_id'] : 0,
                'platform_uid' => (int) ($data['uid'] ?? 0),
                'upstream_task_id' => $data['upstream_task_id'] ?? '',
                'model_name' => $data['model_name'] ?? '',
                'upstream_cost' => $data['upstream_cost'] ?? '',
                'markup_ratio' => $data['markup_ratio'] ?? '',
                'charge_amount' => $data['charge_amount'] ?? '',
                'deduct_amount' => $data['deduct_amount'] ?? '',
                'payload_hash' => $payloadHash,
                'nonce' => $signed['nonce'],
                'purpose' => $signed['purpose'],
                'billing_items' => $data['billing_items'] ?? [],
                'usage_json' => $data['usage_json'] ?? [],
                'price_snapshot' => $data['price_snapshot'] ?? [],
                'settle_way' => 'notice',
                'settle_note' => 'v2 notice',
            ]);
        } catch (\InvalidArgumentException $e) {
            return $this->rejected($e->getMessage(), 422, $e->getCode());
        } catch (\Throwable $e) {
            Log::error('acceptnotice/cost: settlement unavailable, error=' . $e->getMessage());
            return $this->retryable('settlement unavailable');
        }

        if ($result['status'] === 'rejected') {
            return $this->rejected($result['message'], self::rejectHttpStatus($result['code'] ?? 400), $result['code'] ?? 400);
        }
        if ($result['status'] === 'retryable') {
            return $this->retryable($result['message'], $result['code'] ?? 500);
        }

        return $this->jsonResponse([
            'code' => 0,
            'status' => 'success',
            'bill_no' => $result['bill_no'],
            'deduct_amount' => $result['deduct_amount'],
            'request_id' => bin2hex(random_bytes(8)),
        ], 200);
    }

    /** 从 REQUEST_URI 提取实际 path，并保留 query 的重复键供协议拒绝。 */
    protected function requestTarget(): array
    {
        $uri = (string) request()->server('REQUEST_URI', '');
        $parts = parse_url($uri);
        if (!is_array($parts) || empty($parts['path']) || strpos($parts['path'], '?') !== false) {
            throw new \InvalidArgumentException('invalid request target');
        }
        $query = [];
        $rawQuery = isset($parts['query']) ? $parts['query'] : '';
        if ($rawQuery !== '') {
            foreach (explode('&', $rawQuery) as $pair) {
                $pieces = explode('=', $pair, 2);
                $query[] = [
                    rawurldecode($pieces[0]),
                    rawurldecode($pieces[1] ?? ''),
                ];
            }
        }
        return [$parts['path'], $query];
    }

    protected function readRawBody()
    {
        $body = file_get_contents('php://input');
        return $body === false ? '' : $body;
    }

    private static function rejectHttpStatus($code): int
    {
        $code = (int) $code;
        // 业务冲突码（nonce 重放/状态冲突）映射 HTTP 409，上游据此停止重试。
        if ($code === 40901) {
            return 409;
        }
        if ($code >= 401 && $code <= 499) {
            if ($code === 401) {
                return 401;
            }
            if ($code === 403 || $code === 409) {
                return $code;
            }
            return 422;
        }
        return $code === 404 ? 404 : 400;
    }

    protected function rejected($message, $httpStatus = 400, $code = null)
    {
        return $this->jsonResponse([
            'code' => $code === null ? $httpStatus : $code,
            'status' => 'rejected',
            'msg' => $message,
        ], $httpStatus);
    }

    protected function retryable($message, $code = 500)
    {
        return $this->jsonResponse([
            'code' => $code,
            'status' => 'retryable',
            'msg' => $message,
        ], 503);
    }

    protected function jsonResponse(array $body, $status)
    {
        $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return response($json === false ? '{"code":500,"status":"retryable"}' : $json, $status, [
            'Content-Type' => 'application/json; charset=utf-8',
        ]);
    }
}
