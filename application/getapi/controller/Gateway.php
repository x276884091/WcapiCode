<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 对外API网关（调用入口）
// +----------------------------------------------------------------------
namespace app\getapi\controller;

use app\common\controller\Api as ApiController;
use app\getapi\library\ApiResponse;
use app\getapi\service\GatewayService;

class Gateway extends ApiController
{
    /**
     * 覆盖父类初始化：API 网关不走 PHP 层 CORS（由 Nginx 统一处理）
     */
    protected function initialize()
    {
        // 仅保留 trim，并跳过 check_cors_request()
        // 2026-11-26 去掉 strip_tags,htmlspecialchars：网关是透传型 API，业务参数应原样交上游。
        // 旧过滤器经 Request::input() 的 array_walk_recursive 作用于每个参数值，导致
        // `&` 变 `&amp;`、`<x>` 被整段吞掉（getapi 侧无任何 htmlspecialchars_decode 还原），
        // 带 URL 或正文的入参被静默改写且按字符计费口径失真。
        // 输出侧安全由展示点各自转义：getapi/view/calllog/{index,detail}.html、
        // templates/tabler/pc/getapi/console/bill_detail.html。
        $this->request->filter('trim');
    }

    /**
     * API 调用入口 POST /api/{jk_mark}
     */
    public function call()
    {
        // 【D4 修复】体积闸必须在 param()/post() 之前：param() 会触发 body 解析
        // （php://input 常驻 + json_decode + trim 过滤链，
        // 约 4 份 body 拷贝），大 body 在解析阶段就会打穿 memory_limit，后置闸门没机会执行
        $cap = self::uploadCapBytes();
        $postMax = self::iniBytes('post_max_size');
        $contentLength = isset($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
        $contentType = isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '';
        $isJson = stripos($contentType, 'json') !== false;

        // D2 判别：请求体超过 post_max_size 时 PHP 会整体丢弃 $_POST/$_FILES，
        // 若不在此拦截会误报「缺少 input_file 参数」误导调用方
        if ($postMax > 0 && $contentLength > $postMax && empty($_POST) && empty($_FILES)) {
            return ApiResponse::make(40002, '请求体超过站点接收上限（当前 ' . round($postMax / 1048576) . 'MB），请减小文件后重试', null);
        }

        // 原始 body 闸（不解析 body，只看 CONTENT_LENGTH）：
        // JSON 通道独立闸 cap/2：解析链峰值≈ 4×body ≈ 16/3×文件，比 multipart 放大更狠，
        // 取 cap/2（=memory/12）留足框架余量；环境调大后自适应，超大文件引导走 multipart
        // 非 JSON 闸 cap*4/3：multipart 合法最大 body≈cap，此闸只拦明显超量请求，
        // 精确拦截由后续 getSize()/解码长度校验完成
        if ($cap > 0 && $contentLength > 0) {
            if ($isJson) {
                $jsonFileMax = intdiv($cap, 2);
                if ($contentLength > intdiv($jsonFileMax * 4, 3) + 1048576) {
                    return ApiResponse::make(40002, '文件超过网关接收上限（JSON 通道当前约 ' . round($jsonFileMax / 1048576) . 'MB），请减小文件或改用 multipart/form-data 上传', null);
                }
            } elseif ($contentLength > intdiv($cap * 4, 3) + 1048576) {
                return ApiResponse::make(40002, '文件超过网关接收上限（当前约 ' . round($cap / 1048576) . 'MB），请减小文件后重试', null);
            }
        }

        $jkMark = $this->request->param('api', '');
        if (!$jkMark) {
            return ApiResponse::make(40001, '缺少接口标识', null);
        }

        // 合并 GET + POST 参数，剔除 URL 重写产生的 s 参数和路由变量 api（不参与验签）
        $params = array_merge($this->request->get(), $this->request->post());
        unset($params['s'], $params['api']);

        // JSON 通道精确校验：fileupload 直传 input_file（data URI）时按解码后体积比对 cap/2
        //（与上方原始 body 闸同口径，兜住 CONTENT_LENGTH 缺失/不准的场景）
        if ($jkMark === 'fileupload' && $cap > 0
            && isset($params['input_file']) && is_string($params['input_file'])
            && intdiv(strlen($params['input_file']) * 3, 4) > intdiv($cap, 2)) {
            return ApiResponse::make(40002, '文件超过网关接收上限（JSON 通道当前约 ' . round(intdiv($cap, 2) / 1048576) . 'MB），请减小文件或改用 multipart/form-data 上传', null);
        }

        // 文件上传处理：将 $_FILES 中的文件读取并 base64 编码注入 $params
        // fileupload 接口：注入 input_file（data URI），PythonCode 侧自行解析 MIME/扩展名
        // 其他接口：注入 file（data URI 格式），PythonCode 侧 resolve_file_param 自动识别
        $uploadedFile = $this->request->file('input_file');
        if ($uploadedFile && $uploadedFile->isValid()) {
            // 读入内存前按硬上限拦截，超限可读拒绝而非 502
            if ($cap > 0 && $uploadedFile->getSize() > $cap) {
                return ApiResponse::make(40002, '文件超过网关接收上限（当前约 ' . round($cap / 1048576) . 'MB），请减小文件后重试', null);
            }
            $realPath = $uploadedFile->getRealPath();
            if ($realPath && is_file($realPath)) {
                $fileContent = file_get_contents($realPath);
                $fileMime = $uploadedFile->getInfo('type') ?: 'application/octet-stream';
                $dataUri = 'data:' . $fileMime . ';base64,' . base64_encode($fileContent);
                unset($fileContent); // 及时释放原始文件内容，减少一份大字符串拷贝

                if ($jkMark === 'fileupload') {
                    // fileupload 接口：统一参数面 input_file（2026-11-16 改造，旧 file_base64/file_ext 不再受理）
                    $params['input_file'] = $dataUri;
                } else {
                    // 其他接口：注入统一 file 参数（data URI 格式）
                    $params['file'] = $dataUri;
                }
            }
        }

        $result = GatewayService::handle($jkMark, $params, 'developer');

        return ApiResponse::make(
            $result['code'],
            $result['desc'],
            $result['data'],
            isset($result['request_id']) ? $result['request_id'] : ''
        );
    }

    /**
     * 解析 php.ini 容量配置为字节数（支持 K/M/G 后缀）；-1/空=不限制，返回 -1
     */
    private static function iniBytes($name)
    {
        $val = trim((string) ini_get($name));
        if ($val === '' || $val === '-1') {
            return -1;
        }
        $num = (int) $val;
        $unit = strtolower(substr($val, -1));
        if ($unit === 'g') {
            $num *= 1024 * 1024 * 1024;
        } elseif ($unit === 'm') {
            $num *= 1024 * 1024;
        } elseif ($unit === 'k') {
            $num *= 1024;
        }
        return $num;
    }

    /**
     * 网关上传硬上限（字节）：min(post_max_size, upload_max_filesize, memory_limit/6)
     * 逐项跳过不限制（-1）的配置；全部不限制时返回 0（不设限）
     * /6 对应 multipart 链路文件→base64→data URI→JSON body 约 5 份拷贝 + 框架开销；
     * JSON 通道另有独立闸 cap/2（解析链放大更狠，见 call() 内注释）
     */
    private static function uploadCapBytes()
    {
        $candidates = [];
        $postMax = self::iniBytes('post_max_size');
        if ($postMax > 0) {
            $candidates[] = $postMax;
        }
        $uploadMax = self::iniBytes('upload_max_filesize');
        if ($uploadMax > 0) {
            $candidates[] = $uploadMax;
        }
        $memLimit = self::iniBytes('memory_limit');
        if ($memLimit > 0) {
            $candidates[] = intdiv($memLimit, 6);
        }
        return $candidates ? min($candidates) : 0;
    }
}
