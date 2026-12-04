<?php
/**
 * 后付费双侧切换维护闸门。
 *
 * 只读取 runtime 下的持久标记，不修改 Nginx、crontab 或框架调度。
 * HTTP 仅拦截 /api 与 /mcp；所有 think CLI 在标记存在时立即退出。
 */
function postpaidCutoverPaused($rootPath)
{
    return is_file(rtrim($rootPath, '/\\') . '/runtime/postpaid_cutover.pause');
}

function postpaidCutoverBlocksApi($requestUri)
{
    $path = parse_url((string) $requestUri, PHP_URL_PATH);
    if (!is_string($path)) {
        return false;
    }
    return $path === '/api' || strpos($path, '/api/') === 0 || $path === '/mcp';
}

function postpaidCutoverGuard($rootPath, $requestUri = null, $isCli = null)
{
    if (!postpaidCutoverPaused($rootPath)) {
        return false;
    }
    $isCli = $isCli === null ? PHP_SAPI === 'cli' : (bool) $isCli;
    if ($isCli) {
        fwrite(STDERR, "RESULT: CUTOVER_PAUSED reason=postpaid_v2_switch\n");
        exit(3);
    }
    $requestUri = $requestUri === null ? ($_SERVER['REQUEST_URI'] ?? '/') : $requestUri;
    if (!postpaidCutoverBlocksApi($requestUri)) {
        return false;
    }
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    header('Retry-After: 60');
    header('Cache-Control: no-store');
    echo json_encode([
        'code' => 'CUTOVER_PAUSED',
        'msg' => '系统切换维护中，请稍后重试',
        'retry_after' => 60,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit;
}
