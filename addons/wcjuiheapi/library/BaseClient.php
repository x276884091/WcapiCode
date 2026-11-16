<?php

namespace addons\wcjuiheapi\library;

/**
 * 网程聚合API基础客户端
 * 封装通用的 curl 请求逻辑和 AppKey 鉴权
 *
 * 鉴权方式：Authorization: Bearer 头携带 key（可填主key 或副key 任一把），业务参数不参与鉴权
 * 请求方式：POST JSON（application/json），凭证走 Header 不进 body
 * 请求地址：{host}/api/{jk_mark}，host 只需填域名（如 https://www.phpwc.cn），/api/ 前缀由代码自动拼接
 * 响应格式：{code:0, desc:"success", data:{...}, request_id:"..."}，code=0 为成功
 *
 * 【已下线】pid + sign 静态签名（md5("pid=" + pid + appkey)）。签名输入只含 pid，
 * 既无防篡改也无防重放，安全等级与直接传 key 等价，故整体取消。
 * 构造参数 $pid 保留（防历史调用传参报错），但不再参与任何请求；插件配置项 pid 已移除。
 *
 * 【已废弃】X-AppKey 头（2026-11-15 载体收敛），改发 Authorization: Bearer。
 * 【已修正】业务参数由 http_build_query 的 form 改为 JSON。PythonCode 全部业务路由的
 *   入参是 Pydantic body 模型（req: ApiRequest），只解析 JSON；发 form 会在业务层得到
 *   40002「参数 body: Input should be a valid dictionary」——鉴权通过也照样调不通。
 *   生产实测取证见 PythonCode/_linshi/out_form_body_probe.txt。空参数须发 {} 而非 []。
 */
class BaseClient
{
    /**
     * 用户ID（已废弃：仅保留构造参数位，不再发送给接口）
     * @var string
     */
    protected $pid = '';

    /**
     * AppKey（主key 或副key，本客户端唯一凭证）
     * @var string
     */
    protected $appkey = '';

    /**
     * 接口域名（仅域名，不含 /api 路径）
     * @var string
     */
    protected $host = 'http://127.0.0.1:8900';

    public function __construct($pid = '', $appkey = '', $host = '')
    {
        $this->pid    = $pid;
        $this->appkey = $appkey;
        if (!empty($host)) {
            $this->host = $host;
        }
    }

    /**
     * 调用API接口
     * @param string $jkMark    接口CODE，如 idimage
     * @param array  $bizParams 业务参数
     * @return string JSON字符串
     */
    protected function callApi($jkMark, $bizParams = [])
    {
        if ($this->appkey === '') {
            return json_encode(['code' => -1, 'desc' => '未配置 AppKey，请在后台「插件管理-网程聚合API-设置」中填写'], JSON_UNESCAPED_UNICODE);
        }

        // 业务参数原样发送：凭证走 Authorization: Bearer 头，不再往 body 里塞 pid/sign
        $params = $bizParams;

        // 拼接完整请求地址：host 只填域名，/api/ 前缀统一在此拼接
        $url = rtrim($this->host, '/') . '/api/' . $jkMark;

        // 业务参数必须 JSON：下游是 Pydantic body 模型，form 编码会被判 40002。
        // 空参数发 {}（json_encode([]) 会得到 []，同样过不了 body 模型校验）。
        $jsonBody = !empty($params) ? $params : new \stdClass();

        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($jsonBody, JSON_UNESCAPED_UNICODE),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            // 头名只能用连字符：Nginx 默认丢弃含下划线的请求头
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $this->appkey,
                'Content-Type: application/json',
            ],
        ]);
        $output = curl_exec($curl);
        $error  = curl_error($curl);
        curl_close($curl);

        // 网络错误时返回统一错误结构，调用方按 code!=0 处理
        if ($error) {
            return json_encode(['code' => -1, 'desc' => 'cURL错误: ' . $error], JSON_UNESCAPED_UNICODE);
        }
        return $output;
    }

    /**
     * 处理图片URL：相对路径自动补全域名
     * @param string $imgurl
     * @return string
     */
    protected function normalizeImageUrl($imgurl)
    {
        if (filter_var($imgurl, FILTER_VALIDATE_URL)) {
            return $imgurl;
        }
        return Host_domain() . $imgurl;
    }
}
