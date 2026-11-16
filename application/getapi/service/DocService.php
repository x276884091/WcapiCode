<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 文档服务
// | JSON 文件导入已废弃（2026-09），文档直接维护在数据库中：
// |   - PhpCode 侧：yzn_getapi_product.api_field 字段
// |   - PythonCode 侧：apicontrol_list.api_field 字段
// | 本类仅保留调用示例生成方法（phpExample/curlExample/pythonExample）
// |
// | 【示例形态】凭证走 Authorization: Bearer 头（也可改用 URL ?appkey=），业务参数走 JSON body。
// |   X-AppKey 头已废弃（2026-11-15 载体收敛），不再作为等价写法写进示例。
// |   旧形态是 http_build_query 的 form 并把 pid/sign 追加进业务参数，已随静态签名下线删除：
// |   那份示例正是存量 form+sign 调用的源头。也不再把登录者真实凭证注入示例，
// |   一律用 YOUR_APPKEY 占位符，避免密钥落进 HTML 与浏览器缓存。
// |   业务参数必须是 JSON：下游入参是 Pydantic body 模型，发 form 会得到 40002。
// +----------------------------------------------------------------------
namespace app\getapi\service;

class DocService
{
    /**
     * 生成 PHP 调用示例代码
     * @param string $jkMark 接口标识
     * @param array  $params 业务参数定义（name/desc）
     * @param string $domain 接口域名
     */
    public static function phpExample($jkMark, $params = [], $domain = '')
    {
        $domain = $domain ?: 'your-domain.com';
        $paramsStr = '';
        foreach ($params as $p) {
            $name = isset($p['name']) ? $p['name'] : 'param';
            $paramsStr .= "    '{$name}' => '', // " . (isset($p['desc']) ? $p['desc'] : '') . "\n";
        }
        return <<<PHP
<?php
\$appkey = 'YOUR_APPKEY';  // 主key 或副key 任一把，用户中心-API设置获取

\$params = [
{$paramsStr}];

\$ch = curl_init();
curl_setopt(\$ch, CURLOPT_URL, "https://{$domain}/api/{$jkMark}");
curl_setopt(\$ch, CURLOPT_POST, true);
curl_setopt(\$ch, CURLOPT_POSTFIELDS, json_encode(\$params, JSON_UNESCAPED_UNICODE));
curl_setopt(\$ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt(\$ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'Authorization: Bearer ' . \$appkey,  // 也可改用 URL ?appkey=（不推荐，key 会进访问日志）
]);
\$response = curl_exec(\$ch);
curl_close(\$ch);
echo \$response;
PHP;
    }

    /**
     * 生成 curl 调用示例
     */
    public static function curlExample($jkMark, $params = [], $domain = '')
    {
        $domain = $domain ?: 'your-domain.com';
        $body = [];
        foreach ($params as $p) {
            $name = isset($p['name']) ? $p['name'] : 'param';
            $body[$name] = '';
        }
        $json = json_encode($body, JSON_UNESCAPED_UNICODE);
        return "curl -X POST 'https://{$domain}/api/{$jkMark}' \\\n" .
               "  -H 'Authorization: Bearer YOUR_APPKEY' \\\n" .
               "  -H 'Content-Type: application/json' \\\n" .
               "  -d '{$json}'";
    }

    /**
     * 生成 Python 调用示例
     */
    public static function pythonExample($jkMark, $params = [], $domain = '')
    {
        $domain = $domain ?: 'your-domain.com';
        $paramsStr = '';
        foreach ($params as $p) {
            $name = isset($p['name']) ? $p['name'] : 'param';
            $paramsStr .= "    '{$name}': '',  # " . (isset($p['desc']) ? $p['desc'] : '') . "\n";
        }
        return <<<PYTHON
import requests

appkey = 'YOUR_APPKEY'  # 主key 或副key 任一把，用户中心-API设置获取

params = {
{$paramsStr}}

resp = requests.post(
    'https://{$domain}/api/{$jkMark}',
    json=params,
    headers={'Authorization': 'Bearer ' + appkey},  # 也可改用 params={'appkey': appkey}（不推荐）
    timeout=30,
)
print(resp.json())
PYTHON;
    }
}
