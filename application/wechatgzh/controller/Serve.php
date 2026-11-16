<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// +----------------------------------------------------------------------
// | Author: phpwc
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 公众号消息接入：URL = /wechatgzh/serve
// | 1. GET：微信服务器配置 echostr 校验（自行计算签名，避免框架输出污染）
// | 2. POST：基于 EasyWeChat Server\Guard 的 push() + serve() 模式
// +----------------------------------------------------------------------
namespace app\wechatgzh\controller;

use app\wechatgzh\library\WeChatFactory;
use app\wechatgzh\model\Fans as Fans_Model;
use app\wechatgzh\model\Reply as Reply_Model;
use EasyWeChat\Kernel\Messages\Image;
use EasyWeChat\Kernel\Messages\News;
use EasyWeChat\Kernel\Messages\NewsItem;
use EasyWeChat\Kernel\Messages\Voice;
use think\Controller;

class Serve extends Controller
{
    /**
     * 微信回调入口
     */
    public function index()
    {
        try {
            if (!WeChatFactory::isReady()) {
                echo 'wechatgzh not configured';
                exit;
            }

            // ============ GET：URL 校验 ============
            // 自行计算 signature，避免依赖 SDK 内部 ob_clean()，绕过框架输出污染
            if ($_SERVER['REQUEST_METHOD'] === 'GET') {
                $opt       = WeChatFactory::getOptions();
                $signature = $this->request->param('signature', '');
                $timestamp = $this->request->param('timestamp', '');
                $nonce     = $this->request->param('nonce', '');
                $echostr   = $this->request->param('echostr', '');
                $tmp       = [$opt['token'], $timestamp, $nonce];
                sort($tmp, SORT_STRING);
                $sign      = sha1(implode('', $tmp));
                while (ob_get_level() > 0) { @ob_end_clean(); }
                \think\facade\Log::write(sprintf(
                    '[wechatgzh][verify] token=%s | signature=%s | local=%s | timestamp=%s | nonce=%s | echostr=%s | match=%s',
                    $opt['token'], $signature, $sign, $timestamp, $nonce, $echostr,
                    ($sign === $signature ? 'YES' : 'NO')
                ), 'info');
                if ($sign === $signature) {
                    echo $echostr;
                } else {
                    echo 'verify token fail';
                }
                exit;
            }

            // ============ POST：消息/事件分发 ============
            $server = WeChatFactory::server();
            $server->push(function ($message) {
                return $this->dispatchMessage($message);
            });

            // EasyWeChat\Kernel\ServerGuard::serve() 返回 Symfony Response
            $response = $server->serve();
            while (ob_get_level() > 0) { @ob_end_clean(); }
            $response->send();
            exit;
        } catch (\Throwable $e) {
            \think\facade\Log::error('[wechatgzh][serve] ' . $e->getMessage());
            while (ob_get_level() > 0) { @ob_end_clean(); }
            if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'GET') {
                echo 'verify token fail: ' . $e->getMessage();
                exit;
            }
            // POST：返回 success 避免微信重复推送
            echo 'success';
            exit;
        }
    }

    /**
     * 消息分发（push 回调）
     * @param array|object $message EasyWeChat 透传的消息数组（response_type=array）
     * @return string|\EasyWeChat\Kernel\Messages\Message
     */
    protected function dispatchMessage($message)
    {
        $msg     = is_array($message) ? $message : (array) $message;
        $msgType = strtolower(isset($msg['MsgType']) ? $msg['MsgType'] : '');
        $openid  = isset($msg['FromUserName']) ? (string) $msg['FromUserName'] : '';

        // 事件
        if ($msgType === 'event') {
            $event = strtolower(isset($msg['Event']) ? $msg['Event'] : '');
            switch ($event) {
                case 'subscribe':
                    return $this->onSubscribe($openid, $msg);
                case 'unsubscribe':
                    $this->onUnsubscribe($openid);
                    return '';
                case 'scan':
                    return $this->onScan($openid, $msg);
            }
            return '';
        }

        // 文本：关键词匹配
        if ($msgType === 'text') {
            $content = isset($msg['Content']) ? (string) $msg['Content'] : '';
            $hit     = (new Reply_Model)->matchKeyword($content);
            return $hit ? $this->buildReply($hit) : '';
        }

        // 其它消息暂不处理
        return '';
    }

    /**
     * 关注事件：写入粉丝 + 拉取详细信息 + 回复
     */
    protected function onSubscribe($openid, array $data)
    {
        $fans = new Fans_Model;
        $now  = time();
        $row  = [
            'openid'          => $openid,
            'subscribe'       => 1,
            'subscribe_time'  => $now,
            'subscribe_scene' => 'event_subscribe',
            'updatetime'      => $now,
        ];
        if (!empty($data['EventKey'])) {
            // 关注扫码事件 EventKey = qrscene_xxx
            $row['subscribe_scene'] = (string) $data['EventKey'];
        }
        $exist = $fans->where('openid', $openid)->find();
        if ($exist) {
            $fans->where('openid', $openid)->update($row);
        } else {
            $row['inputtime'] = $now;
            $fans->insert($row);
        }

        // 同步拉取详细信息（公众号回包 5 秒内）
        try {
            $detail = WeChatFactory::user()->getUserInfo($openid);
            if (!empty($detail['openid'])) {
                $fans->where('openid', $openid)->update([
                    'unionid'        => isset($detail['unionid']) ? $detail['unionid'] : '',
                    'nickname'       => isset($detail['nickname']) ? $detail['nickname'] : '',
                    'sex'            => isset($detail['sex']) ? intval($detail['sex']) : 0,
                    'country'        => isset($detail['country']) ? $detail['country'] : '',
                    'province'       => isset($detail['province']) ? $detail['province'] : '',
                    'city'           => isset($detail['city']) ? $detail['city'] : '',
                    'headimgurl'     => isset($detail['headimgurl']) ? $detail['headimgurl'] : '',
                    'subscribe_time' => isset($detail['subscribe_time']) ? intval($detail['subscribe_time']) : time(),
                    'remark'         => isset($detail['remark']) ? $detail['remark'] : '',
                    'tagid_list'     => !empty($detail['tagid_list']) ? ',' . implode(',', $detail['tagid_list']) . ',' : '',
                ]);
            }
        } catch (\Throwable $e) {
            // 拉取失败不影响关注回复
            \think\facade\Log::warning('[wechatgzh][subscribe.getUserInfo] ' . $e->getMessage());
        }

        // [B 方案] 带参二维码：scene 形如 bind_uid:UID:RAND（subscribe 事件 EventKey=qrscene_xxx）
        // 绑定成功后返回引导文案，覆盖普通订阅回复，引导用户完成 snsapi_userinfo 授权
        if (!empty($data['EventKey'])) {
            $bindReply = $this->handleBindScene($openid, (string) $data['EventKey']);
            if ($bindReply !== '') {
                return $bindReply;
            }
        }

        // 关注回复：优先 Reply 表 type=subscribe，其次 setting.subscribe_reply
        $hit = (new Reply_Model)->getSubscribeReply();
        if ($hit) {
            return $this->buildReply($hit);
        }
        $opt = WeChatFactory::getOptions();
        if (!empty($opt['subscribe_reply'])) {
            return (string) $opt['subscribe_reply'];
        }
        return '';
    }

    /**
     * 取关事件
     */
    protected function onUnsubscribe($openid)
    {
        (new Fans_Model)->where('openid', $openid)->update([
            'subscribe'  => 0,
            'updatetime' => time(),
        ]);
    }

    /**
     * 已关注用户扫描带参二维码
     * SCAN 事件 EventKey 不带 qrscene_ 前缀
     */
    protected function onScan($openid, array $data)
    {
        $eventKey = isset($data['EventKey']) ? (string) $data['EventKey'] : '';
        \think\facade\Log::info('[wechatgzh][scan] openid=' . $openid . ' scene=' . $eventKey);

        // 已关注用户本地粉丝表可能尚未同步，按需补一次详情
        $fans  = new Fans_Model;
        $exist = $fans->where('openid', $openid)->find();
        $needFetchDetail = false;
        if (!$exist) {
            $now = time();
            $fans->insert([
                'openid'         => $openid,
                'subscribe'      => 1,
                'subscribe_time' => $now,
                'inputtime'      => $now,
                'updatetime'     => $now,
            ]);
            $needFetchDetail = true;
        } elseif (empty($exist['nickname'])) {
            // 记录存在但昵称为空（例如先前批量同步粉丝列表只写了 openid），补拉一次
            $needFetchDetail = true;
        }
        if ($needFetchDetail) {
            try {
                $detail = WeChatFactory::user()->getUserInfo($openid);
                if (!empty($detail['openid'])) {
                    $patch = [
                        'unionid'    => isset($detail['unionid']) ? $detail['unionid'] : '',
                        'nickname'   => isset($detail['nickname']) ? $detail['nickname'] : '',
                        'sex'        => isset($detail['sex']) ? intval($detail['sex']) : 0,
                        'country'    => isset($detail['country']) ? $detail['country'] : '',
                        'province'   => isset($detail['province']) ? $detail['province'] : '',
                        'city'       => isset($detail['city']) ? $detail['city'] : '',
                        'headimgurl' => isset($detail['headimgurl']) ? $detail['headimgurl'] : '',
                        'remark'     => isset($detail['remark']) ? $detail['remark'] : '',
                        'tagid_list' => !empty($detail['tagid_list']) ? ',' . implode(',', $detail['tagid_list']) . ',' : '',
                        'updatetime' => time(),
                    ];
                    if (!empty($detail['subscribe_time'])) {
                        $patch['subscribe_time'] = intval($detail['subscribe_time']);
                    }
                    $fans->where('openid', $openid)->update($patch);
                }
            } catch (\Throwable $e) {
                \think\facade\Log::warning('[wechatgzh][scan.getUserInfo] ' . $e->getMessage());
            }
        }

        // [B 方案] 解析 scene，命中 bind_uid:* 则写入 member_ext.tz_openid
        // 绑定成功后返回引导文案，让公众号给用户回一条 snsapi_userinfo 授权链接
        if ($eventKey !== '') {
            $bindReply = $this->handleBindScene($openid, $eventKey);
            if ($bindReply !== '') {
                return $bindReply;
            }
        }
        return '';
    }

    /**
     * [B 方案] 解析 scene 并完成绑定
     *   - subscribe 事件传入的 EventKey 带 qrscene_ 前缀，此处统一剥离
     *   - scene 形如 bind_uid:UID:RAND，与 Cache(wx_bind:{scene}) 中的 uid 比对
     *   - 校验通过后写入 member_ext.tz_openid（同一 openid 不重复写）
     *   - 绑定成功后返回一条带 a 链接的文本消息，引导用户完成 snsapi_userinfo 授权
     *     以补齐昵称/头像（受 2021-11-17 微信平台限制：cgi-bin/user/info 无昵称头像）
     *
     * @return string 引导回复内容（绑定成功）或 ''（非绑定 scene/失败）
     */
    protected function handleBindScene($openid, $eventKey)
    {
        $scene = $eventKey;
        if (strpos($scene, 'qrscene_') === 0) {
            $scene = substr($scene, 8);
        }
        if (strpos($scene, 'bind_uid:') !== 0) {
            return '';
        }
        $parts = explode(':', $scene);
        if (count($parts) < 3) {
            return '';
        }
        $uid = intval($parts[1]);
        if ($uid <= 0) {
            return '';
        }
        $cachedUid = \think\facade\Cache::get('wx_bind:' . $scene);
        if ($cachedUid && intval($cachedUid) !== $uid) {
            \think\facade\Log::warning('[wechatgzh][bind] scene/uid mismatch: scene=' . $scene . ' cached=' . $cachedUid);
            return '';
        }
        try {
            $ext = \think\Db::name('member_ext')->field('tz_openid')->where('uid', $uid)->find();
            if (!$ext) {
                // ext 记录不存在则新建
                \think\Db::name('member_ext')->insert(['uid' => $uid, 'tz_openid' => $openid]);
            } elseif ($ext['tz_openid'] !== $openid) {
                \think\Db::name('member_ext')->where('uid', $uid)->update(['tz_openid' => $openid]);
            }
            // 无论 openid 是否变化，均写入本次 scene 的“完成”标记，
            // 供 PC 端轮询“本次扫码是否被后台处理”——避免用同一微信重复
            // 绑定（openid 不变）时前端永远等不到 openid 变化 → 弹层不关闭
            \think\facade\Cache::set('wx_bind_done:' . $scene, $openid, 600);
            \think\facade\Cache::rm('wx_bind:' . $scene);
            \think\facade\Log::info('[wechatgzh][bind] success uid=' . $uid . ' openid=' . $openid);
        } catch (\Throwable $e) {
            \think\facade\Log::error('[wechatgzh][bind] ' . $e->getMessage());
            return '';
        }

        // 构造 snsapi_userinfo 引导链接：随机 token 关联 openid，30 分钟有效
        try {
            $token = function_exists('random_bytes')
                ? bin2hex(random_bytes(16))
                : md5(uniqid('', true) . mt_rand());
            \think\facade\Cache::set('wx_userinfo_token:' . $token, $openid, 1800);
            $domain  = $this->request->domain();
            $authUrl = $domain . '/member/wxoauth/userinfo_auth?t=' . $token;
            return '您正在绑定微信公众号通知，<a href="' . $authUrl . '">点此继续完成绑定</a>！';
        } catch (\Throwable $e) {
            \think\facade\Log::warning('[wechatgzh][bind] build authUrl fail: ' . $e->getMessage());
            return '';
        }
    }

    /**
     * 根据 Reply 配置构造 EasyWeChat 回复对象
     * @return string|\EasyWeChat\Kernel\Messages\Message
     */
    protected function buildReply(array $hit)
    {
        $type    = isset($hit['reply_type']) ? $hit['reply_type'] : 'text';
        $content = isset($hit['content']) ? (string) $hit['content'] : '';
        switch ($type) {
            case 'news':
                $articles = json_decode($content, true);
                if (is_array($articles) && !empty($articles)) {
                    $items = [];
                    foreach ($articles as $a) {
                        $items[] = new NewsItem([
                            'title'       => isset($a['title']) ? $a['title'] : '',
                            'description' => isset($a['description']) ? $a['description'] : '',
                            'url'         => isset($a['url']) ? $a['url'] : '',
                            'image'       => isset($a['image']) ? $a['image'] : '',
                        ]);
                    }
                    return new News($items);
                }
                return $content;
            case 'image':
                // content 存的应是 media_id
                return new Image($content);
            case 'voice':
                return new Voice($content);
            case 'text':
            default:
                return $content;
        }
    }
}
