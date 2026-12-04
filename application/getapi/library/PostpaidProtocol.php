<?php
namespace app\getapi\library;

/**
 * 后付费 v2 协议：签名覆盖实际字节、RFC3986 query 与持久化 nonce 所需校验。
 */
class PostpaidProtocol
{
    const VERSION = 'v2';
    const PURPOSES = ['bill-notice', 'bill-pull', 'bill-ack'];

    public static function canonicalQuery(array $query)
    {
        $seen = [];
        $items = [];
        foreach ($query as $pair) {
            if (!is_array($pair) || count($pair) !== 2 || !is_string($pair[0]) || !is_string($pair[1])) {
                throw new \InvalidArgumentException('invalid query');
            }
            list($key, $value) = $pair;
            if (array_key_exists($key, $seen)) {
                throw new \InvalidArgumentException('duplicate query key');
            }
            $seen[$key] = true;
            $items[] = [$key, rawurlencode($key) . '=' . rawurlencode($value)];
        }
        usort($items, function ($a, $b) { return strcmp($a[0], $b[0]); });
        return implode('&', array_column($items, 1));
    }

    public static function canonicalPayload($method, $path, array $query, $purpose, $timestamp, $nonce, $body)
    {
        if (!is_string($body)) {
            throw new \InvalidArgumentException('body must be a string');
        }
        if (!is_string($method) || $method === '' || $method !== strtoupper($method)) {
            throw new \InvalidArgumentException('invalid method');
        }
        if (!is_string($path) || substr($path, 0, 1) !== '/' || strpos($path, '?') !== false) {
            throw new \InvalidArgumentException('invalid path');
        }
        if (!in_array($purpose, self::PURPOSES, true)) {
            throw new \InvalidArgumentException('invalid purpose');
        }
        if (!is_string($timestamp) || !preg_match('/^[0-9]{1,12}$/D', $timestamp)
            || !is_string($nonce) || !preg_match('/^[0-9a-f]{32}$/D', $nonce)) {
            throw new \InvalidArgumentException('invalid timestamp or nonce');
        }
        return implode("\n", [
            self::VERSION, $method, $path, self::canonicalQuery($query), $purpose,
            $timestamp, $nonce, hash('sha256', $body),
        ]);
    }

    public static function sign($key, $method, $path, array $query, $purpose, $timestamp, $nonce, $body)
    {
        if (!is_string($key) || $key === '') {
            throw new \InvalidArgumentException('main key is required');
        }
        return hash_hmac('sha256', self::canonicalPayload($method, $path, $query, $purpose, $timestamp, $nonce, $body), $key);
    }

    public static function verify($key, $signature, $method, $path, array $query, $purpose, $timestamp, $nonce, $body)
    {
        if (!is_string($signature) || !preg_match('/^[0-9a-f]{64}$/D', $signature)) {
            return false;
        }
        try {
            $expected = self::sign($key, $method, $path, $query, $purpose, $timestamp, $nonce, $body);
        } catch (\InvalidArgumentException $e) {
            return false;
        }
        return hash_equals($expected, $signature);
    }

    public static function validateHeaders(array $headers, $now)
    {
        $normalized = [];
        foreach ($headers as $key => $value) {
            $normalized[strtolower($key)] = (string) $value;
        }
        if (($normalized['x-postpaid-version'] ?? '') !== self::VERSION) {
            throw new \InvalidArgumentException('unsupported postpaid version');
        }
        $purpose = $normalized['x-postpaid-purpose'] ?? '';
        $timestamp = $normalized['x-postpaid-timestamp'] ?? '';
        $nonce = $normalized['x-postpaid-nonce'] ?? '';
        $signature = $normalized['x-postpaid-signature'] ?? '';
        if (!in_array($purpose, self::PURPOSES, true) || !preg_match('/^[0-9]{1,12}$/D', $timestamp)
            || !preg_match('/^[0-9a-f]{32}$/D', $nonce) || !preg_match('/^[0-9a-f]{64}$/D', $signature)) {
            throw new \InvalidArgumentException('invalid postpaid headers');
        }
        if (abs((int) $timestamp - (int) $now) > 300) {
            throw new \InvalidArgumentException('postpaid timestamp outside window');
        }
        return ['purpose' => $purpose, 'timestamp' => $timestamp, 'nonce' => $nonce, 'signature' => $signature];
    }

    public static function canonicalJson($value)
    {
        $json = json_encode(self::normalizeRecursive($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS);
        if ($json === false) {
            throw new \InvalidArgumentException('invalid canonical json');
        }
        return $json;
    }

    /** 非整数数值统一为十进制字符串，消除 Python/PHP 科学计数法差异。 */
    private static function normalizeRecursive($value)
    {
        if (is_float($value)) {
            if (!is_finite($value)) {
                throw new \InvalidArgumentException('invalid canonical json');
            }
            // MySQL JSON 会把 3.0 归一成 3；整数浮点数必须 canonical 为整数，
            // 否则同一报文在持久化前后会算出不同 payload_hash。
            if ($value == floor($value)) {
                if ($value < PHP_INT_MIN || $value >= 9223372036854775808.0) {
                    throw new \InvalidArgumentException('canonical JSON integer exceeds signed 64-bit range');
                }
                return (int) $value;
            }
            $text = strtolower((string) json_encode($value));
            if (strpos($text, 'e') !== false) {
                list($mantissa, $exponent) = explode('e', $text);
                $negative = strpos($mantissa, '-') === 0;
                $mantissa = ltrim($mantissa, '-');
                list($whole, $fraction) = array_pad(explode('.', $mantissa, 2), 2, '');
                $digits = $whole . $fraction;
                $point = strlen($whole) + (int) $exponent;
                if ($point <= 0) {
                    $text = '0.' . str_repeat('0', -$point) . $digits;
                } elseif ($point >= strlen($digits)) {
                    $text = $digits . str_repeat('0', $point - strlen($digits));
                } else {
                    $text = substr($digits, 0, $point) . '.' . substr($digits, $point);
                }
                if ($negative) {
                    $text = '-' . $text;
                }
            }
            if (strpos($text, '.') !== false) {
                $text = rtrim(rtrim($text, '0'), '.');
            }
            return $text === '-0' ? '0' : $text;
        }
        if ($value instanceof \stdClass || is_array($value)) {
            $isObject = $value instanceof \stdClass
                || (count($value) > 0 && array_keys($value) !== range(0, count($value) - 1));
            $result = is_array($value) ? $value : get_object_vars($value);
            foreach ($result as $key => $item) {
                $result[$key] = self::normalizeRecursive($item);
            }
            if ($isObject) {
                ksort($result, SORT_STRING);
                return (object) $result;
            }
            return $result;
        }
        return $value;
    }

    public static function payloadHash(array $body)
    {
        unset($body['payload_hash']);
        return hash('sha256', self::canonicalJson($body));
    }

    /** 从原始 JSON 计算哈希，保留空对象 {} 与空数组 [] 的类型差异。 */
    public static function payloadHashFromJson(string $json)
    {
        $body = json_decode($json);
        if (!is_object($body) && !is_array($body)) {
            throw new \InvalidArgumentException('invalid JSON body');
        }
        $bigIntBody = json_decode($json, false, 512, JSON_BIGINT_AS_STRING);
        self::assertNoOversizedIntegers($body, $bigIntBody);
        if (is_object($body)) {
            unset($body->payload_hash);
        } else {
            unset($body['payload_hash']);
        }
        return hash('sha256', self::canonicalJson($body));
    }

    /** PHP 7.4 ??????? 64 ?? JSON ???? float?????????????? */
    private static function assertNoOversizedIntegers($normal, $bigInt)
    {
        if (is_float($normal) && is_string($bigInt)) {
            throw new \InvalidArgumentException('canonical JSON integer exceeds signed 64-bit range');
        }
        if ($normal instanceof \stdClass && $bigInt instanceof \stdClass) {
            $normalValues = get_object_vars($normal);
            $bigIntValues = get_object_vars($bigInt);
            foreach ($normalValues as $key => $value) {
                self::assertNoOversizedIntegers($value, $bigIntValues[$key]);
            }
            return;
        }
        if (is_array($normal) && is_array($bigInt)) {
            foreach ($normal as $key => $value) {
                self::assertNoOversizedIntegers($value, $bigInt[$key]);
            }
        }
    }
}
