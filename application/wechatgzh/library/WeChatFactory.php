<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: phpwc
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 公众号 SDK 工厂：基于 w7corp/easywechat (overtrue/wechat 4.x)
// | 通过 EasyWeChat\Factory::officialAccount 构造 OfficialAccount\Application。
// | 为保持调用方代码（Fans/Template 控制器）兼容，提供 tags() / user()
// | / template() 适配器，封装出与原 \WeChat\* 接口同名的方法。
// +----------------------------------------------------------------------
namespace app\wechatgzh\library;

use app\admin\model\Module as Module_Model;
use EasyWeChat\Factory;
use EasyWeChat\OfficialAccount\Application;

class WeChatFactory
{
    /** 模块标识 */
    const MODULE = 'wechatgzh';

    /** @var array|null 配置缓存 */
    protected static $options = null;

    /** @var Application|null EasyWeChat 公众号实例缓存 */
    protected static $app = null;

    /**
     * 读取并合并模块配置
     * 字段：appid / appsecret / token / encodingaeskey / serve_url / subscribe_reply
     */
    public static function getOptions($force = false)
    {
        if (!$force && self::$options !== null) {
            return self::$options;
        }
        $row = Module_Model::where(['module' => self::MODULE])->value('setting');
        $cfg = $row ? @unserialize($row) : [];
        if (!is_array($cfg)) {
            $cfg = [];
        }
        $defaultFile = APP_PATH . self::MODULE . DIRECTORY_SEPARATOR
            . 'install' . DIRECTORY_SEPARATOR . 'setting.php';
        if (is_file($defaultFile)) {
            $default = include $defaultFile;
            if (is_array($default)) {
                $cfg = array_merge($default, $cfg);
            }
        }
        $options = [
            'appid'          => isset($cfg['appid']) ? trim($cfg['appid']) : '',
            'appsecret'      => isset($cfg['appsecret']) ? trim($cfg['appsecret']) : '',
            'token'          => isset($cfg['token']) ? trim($cfg['token']) : '',
            'encodingaeskey' => isset($cfg['encodingaeskey']) ? trim($cfg['encodingaeskey']) : '',
            // 注：wccms / ThinkPHP 5.1 只定义了 ROOT_PATH / APP_PATH，未定义 RUNTIME_PATH
            'cache_path'     => ROOT_PATH . 'runtime' . DIRECTORY_SEPARATOR . 'wechatgzh' . DIRECTORY_SEPARATOR,
        ];
        $options['serve_url']       = isset($cfg['serve_url']) ? $cfg['serve_url'] : '';
        $options['subscribe_reply'] = isset($cfg['subscribe_reply']) ? $cfg['subscribe_reply'] : '';
        if (!is_dir($options['cache_path'])) {
            @mkdir($options['cache_path'], 0755, true);
        }
        self::$options = $options;
        return $options;
    }

    /** 重置内存缓存（管理员保存配置后调用） */
    public static function reset()
    {
        self::$options = null;
        self::$app     = null;
    }

    /** 校验关键配置是否完整 */
    public static function isReady()
    {
        $opt = self::getOptions();
        return !empty($opt['appid']) && !empty($opt['appsecret']) && !empty($opt['token']);
    }

    /**
     * 获取（或构造）EasyWeChat OfficialAccount\Application
     * @return Application
     */
    public static function app()
    {
        if (self::$app !== null) {
            return self::$app;
        }
        $opt = self::getOptions();
        $config = [
            'app_id'        => $opt['appid'],
            'secret'        => $opt['appsecret'],
            'token'         => $opt['token'],
            'aes_key'       => $opt['encodingaeskey'] ?: null,
            'response_type' => 'array',
            'http' => [
                'timeout'  => 10.0,
                'base_uri' => 'https://api.weixin.qq.com/',
            ],
            'log' => [
                'default'  => 'wechatgzh',
                'channels' => [
                    'wechatgzh' => [
                        'driver' => 'single',
                        'path'   => $opt['cache_path'] . 'easywechat.log',
                        'level'  => 'warning',
                    ],
                ],
            ],
        ];
        self::$app = Factory::officialAccount($config);
        return self::$app;
    }

    /** 标签管理适配器（兼容旧接口） */
    public static function tags()
    {
        return new TagsAdapter(self::app());
    }

    /** 粉丝管理适配器（兼容旧接口） */
    public static function user()
    {
        return new UserAdapter(self::app());
    }

    /** 模板消息适配器（兼容旧接口） */
    public static function template()
    {
        return new TemplateAdapter(self::app());
    }

    /** EasyWeChat 消息接收 Server\Guard */
    public static function server()
    {
        return self::app()->server;
    }
}

// ----------------------------------------------------------------------
// 兼容适配器：方法签名与返回结构对齐原 WeChatDeveloper 的 \WeChat\* 接口，
// 让 Fans/Template 等控制器无需改动即可平滑迁移到 EasyWeChat。
// ----------------------------------------------------------------------

/** 把 EasyWeChat 响应统一转为关联数组 */
function _wechatgzh_to_array($resp)
{
    if (is_array($resp)) {
        return $resp;
    }
    if (is_object($resp) && method_exists($resp, 'toArray')) {
        return $resp->toArray();
    }
    if (is_object($resp)) {
        return json_decode(json_encode($resp), true) ?: [];
    }
    if (is_string($resp)) {
        $decoded = json_decode($resp, true);
        return is_array($decoded) ? $decoded : [];
    }
    return [];
}

class TagsAdapter
{
    /** @var Application */
    private $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    /** 返回 ['tags' => [{id,name,count},...]] */
    public function getTags()
    {
        // EasyWeChat: TagClient::list() => ['tags' => [...]]
        return _wechatgzh_to_array($this->app->user_tag->list());
    }
}

class UserAdapter
{
    /** @var Application */
    private $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    /** 翻页获取 openid 列表：['total','count','data'=>['openid'=>[...]], 'next_openid'] */
    public function getUserList($nextOpenid = '')
    {
        return _wechatgzh_to_array($this->app->user->list($nextOpenid ?: null));
    }

    /** 批量获取用户信息：['user_info_list'=>[...]] */
    public function getBatchUserInfo(array $openids)
    {
        return _wechatgzh_to_array($this->app->user->select($openids));
    }

    /** 获取单个用户信息 */
    public function getUserInfo($openid)
    {
        return _wechatgzh_to_array($this->app->user->get($openid));
    }
}

class TemplateAdapter
{
    /** @var Application */
    private $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    /** 获取已添加的模板列表：['template_list'=>[...]] */
    public function getAllPrivateTemplate()
    {
        return _wechatgzh_to_array($this->app->template_message->getPrivateTemplates());
    }
}
