<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | 微信公众号绑定（B 方案：带参临时二维码 + 公众号 Serve 事件回调 + 前端轮询）
// |
// | 新接口（依赖登录）：
// |   create_bind_qr  POST  生成绑定二维码，scene = bind_uid:{uid}:{rand}
// |   check_bind      GET   轮询是否已绑定 + 已关注（取自 member_ext.tz_openid 与 wechatgzh_fans）
// |
// | 兼容旧接口（免登）：
// |   wx_openid / wx_mctz  保留原 OAuth 网页授权链路（推荐改用 B 方案）
// +----------------------------------------------------------------------
namespace app\member\controller;

use app\wechatgzh\library\WeChatFactory;
use think\Db;
use think\facade\Cache;
use think\facade\Session;

class Wxoauth extends MemberBase
{
    // 旧的 OAuth 回调与 H5 回跳必须免登录（公众号侧无法带 token 回来）
    // userinfo_auth / userinfo_callback 为公众号会话点击的引导链接入口，同样需免登
    protected $noNeedLogin = ['wx_openid', 'wx_mctz', 'userinfo_auth', 'userinfo_callback'];

    // ==================== B 方案：带参临时二维码 ====================

    /**
     * 生成微信公众号绑定二维码
     * 返回 JSON：{ code, qr_url, scene, expire }
     */
    public function create_bind_qr()
    {
        $uid = $this->auth->id;
        if (!$uid) {
            return json(['code' => 1, 'msg' => '请先登录']);
        }
        if (!WeChatFactory::isReady()) {
            return json(['code' => 1, 'msg' => '公众号未配置 AppID/AppSecret']);
        }
        // 16 字节随机串，scene_str 总长仍在 64 字节内
        $rand  = function_exists('random_bytes')
            ? bin2hex(random_bytes(8))
            : md5(uniqid('', true));
        $scene = 'bind_uid:' . $uid . ':' . substr($rand, 0, 16);
        try {
            $resp = WeChatFactory::app()->qrcode->temporary($scene, 600);
            if (empty($resp['ticket'])) {
                return json(['code' => 1, 'msg' => '生成二维码失败：' . json_encode($resp, JSON_UNESCAPED_UNICODE)]);
            }
            // scene -> uid 的关联，Serve 回调时按此校验
            Cache::set('wx_bind:' . $scene, $uid, 700);
            // 记录当前会话期待的 scene，便于后续 check_bind 兜底
            Session::set('wx_bind_scene', $scene);

            $qr_url = 'https://mp.weixin.qq.com/cgi-bin/showqrcode?ticket=' . urlencode($resp['ticket']);
            return json([
                'code'   => 0,
                'qr_url' => $qr_url,
                'scene'  => $scene,
                'expire' => 600,
            ]);
        } catch (\Exception $e) {
            return json(['code' => 1, 'msg' => '生成二维码异常：' . $e->getMessage()]);
        }
    }

    /**
     * 轮询当前用户绑定状态
     * 参数：scene（可选）— 如传入且服务器侧存在 wx_bind_done:{scene} 标记，
     *       则表示本次扫码已被后台处理（无论 openid 是否变化）
     * 返回 JSON：{ code, bound, subscribed, openid, nickname, headimgurl, done }
     *   bound      = member_ext.tz_openid 是否已写入
     *   subscribed = wechatgzh_fans.subscribe 是否=1
     *   done       = 本次 scene 是否已完成（仅在传入 scene 时有意义）
     */
    public function check_bind()
    {
        $uid = $this->auth->id;
        if (!$uid) {
            return json(['code' => 1, 'msg' => '请先登录']);
        }
        // 本次扫码完成标记（优先于 openid 对比）
        $scene = (string) $this->request->param('scene', '');
        $done  = 0;
        if ($scene !== '') {
            $doneOpenid = Cache::get('wx_bind_done:' . $scene);
            if ($doneOpenid) {
                $done = 1;
            }
        }
        $ext = Db::name('member_ext')->field('tz_openid')->where('uid', $uid)->find();
        $openid = (!empty($ext['tz_openid'])) ? $ext['tz_openid'] : '';
        if ($openid === '') {
            return json(['code' => 0, 'bound' => 0, 'subscribed' => 0, 'done' => $done]);
        }
        $fans = Db::name('wechatgzh_fans')
            ->field('openid,nickname,headimgurl,unionid,subscribe')
            ->where('openid', $openid)
            ->find();
        return json([
            'code'       => 0,
            'bound'      => 1,
            'subscribed' => $fans ? intval($fans['subscribe']) : 0,
            'done'       => $done,
            'openid'     => $openid,
            'nickname'   => $fans ? (string) $fans['nickname']   : '',
            'headimgurl' => $fans ? (string) $fans['headimgurl'] : '',
            'unionid'    => $fans ? (string) $fans['unionid']    : '',
        ]);
    }

    // ==================== B 方案延伸：snsapi_userinfo 补齐昵称头像 ====================
    //
    // 背景：2021-11-17 微信平台限制 cgi-bin/user/info 不再返回昵称/头像，
    //       仅“走过 snsapi_userinfo 授权”的粉丝可拿到真实信息。
    // 流程：公众号会话“点此继续完成绑定”链接
    //       → userinfo_auth（本站跳转，scope=snsapi_userinfo）
    //       → 微信授权页→ userinfo_callback?code=xxx&state=xxx
    //       → 代码换 access_token → /sns/userinfo 拿昵称头像 → 写 wechatgzh_fans

    /**
     * 入口：接受临时 token，构造 snsapi_userinfo 授权跳转
     * GET /member/wxoauth/userinfo_auth?t=TOKEN
     */
    public function userinfo_auth()
    {
        $t = (string) $this->request->param('t', '');
        if ($t === '') {
            return '参数缺失';
        }
        $openid = Cache::get('wx_userinfo_token:' . $t);
        if (!$openid) {
            return '链接已失效，请重新打开公众号扫码绑定';
        }
        $opt = \app\wechatgzh\library\WeChatFactory::getOptions();
        if (empty($opt['appid'])) {
            return '公众号未配置';
        }
        // state 起双重作用：服务器侧回调校验 + 避免 CSRF
        // 仅传 token，回调里重新从 Cache 取 openid，与微信返回的 openid 应一致
        $callback = $this->request->domain() . '/member/wxoauth/userinfo_callback';
        $url      = 'https://open.weixin.qq.com/connect/oauth2/authorize'
            . '?appid=' . urlencode($opt['appid'])
            . '&redirect_uri=' . urlencode($callback)
            . '&response_type=code'
            . '&scope=snsapi_userinfo'
            . '&state=' . urlencode($t)
            . '#wechat_redirect';
        header('Location: ' . $url);
        exit;
    }

    /**
     * 回调：代码换 access_token → /sns/userinfo 拿昵称头像
     * GET /member/wxoauth/userinfo_callback?code=xxx&state=TOKEN
     */
    public function userinfo_callback()
    {
        $code  = (string) $this->request->param('code', '');
        $state = (string) $this->request->param('state', '');
        if ($code === '' || $state === '') {
            return $this->renderUserinfoResult(false, '授权参数缺失');
        }
        $expectOpenid = Cache::get('wx_userinfo_token:' . $state);
        if (!$expectOpenid) {
            return $this->renderUserinfoResult(false, '链接已失效，请重新扫码绑定');
        }
        $opt = \app\wechatgzh\library\WeChatFactory::getOptions();
        if (empty($opt['appid']) || empty($opt['appsecret'])) {
            return $this->renderUserinfoResult(false, '公众号未配置');
        }
        try {
            // 1、code 换 OAuth access_token
            $tokenUrl = 'https://api.weixin.qq.com/sns/oauth2/access_token'
                . '?appid=' . urlencode($opt['appid'])
                . '&secret=' . urlencode($opt['appsecret'])
                . '&code=' . urlencode($code)
                . '&grant_type=authorization_code';
            $tokenResp = $this->httpGetJson($tokenUrl);
            if (empty($tokenResp['access_token']) || empty($tokenResp['openid'])) {
                \think\facade\Log::warning('[wxoauth][userinfo] token fail: ' . json_encode($tokenResp, JSON_UNESCAPED_UNICODE));
                return $this->renderUserinfoResult(false, '授权失败，请重试');
            }
            $openid = (string) $tokenResp['openid'];
            if ($openid !== (string) $expectOpenid) {
                \think\facade\Log::warning('[wxoauth][userinfo] openid mismatch: expect=' . $expectOpenid . ' got=' . $openid);
                return $this->renderUserinfoResult(false, '授权账号与绑定账号不一致，请使用正确的微信扫码绑定');
            }
            // 2、拉 snsapi_userinfo 详情
            $infoUrl = 'https://api.weixin.qq.com/sns/userinfo'
                . '?access_token=' . urlencode($tokenResp['access_token'])
                . '&openid=' . urlencode($openid)
                . '&lang=zh_CN';
            $info = $this->httpGetJson($infoUrl);
            if (empty($info['openid'])) {
                \think\facade\Log::warning('[wxoauth][userinfo] userinfo fail: ' . json_encode($info, JSON_UNESCAPED_UNICODE));
                return $this->renderUserinfoResult(false, '获取用户信息失败，请重试');
            }
            // 3、写入 wechatgzh_fans（只在非空时覆盖，避免被表后续同步冲掉）
            $now   = time();
            $patch = [
                'updatetime' => $now,
            ];
            $assignIfNotEmpty = function ($key, $val) use (&$patch) {
                if ($val !== '' && $val !== null) {
                    $patch[$key] = $val;
                }
            };
            $assignIfNotEmpty('nickname',   isset($info['nickname']) ? (string) $info['nickname'] : '');
            $assignIfNotEmpty('headimgurl', isset($info['headimgurl']) ? (string) $info['headimgurl'] : '');
            $assignIfNotEmpty('country',    isset($info['country']) ? (string) $info['country'] : '');
            $assignIfNotEmpty('province',   isset($info['province']) ? (string) $info['province'] : '');
            $assignIfNotEmpty('city',       isset($info['city']) ? (string) $info['city'] : '');
            $assignIfNotEmpty('unionid',    isset($info['unionid']) ? (string) $info['unionid'] : '');
            if (isset($info['sex'])) {
                $patch['sex'] = intval($info['sex']);
            }

            $exist = Db::name('wechatgzh_fans')->where('openid', $openid)->find();
            if ($exist) {
                Db::name('wechatgzh_fans')->where('openid', $openid)->update($patch);
            } else {
                $patch['openid']         = $openid;
                $patch['subscribe']      = 1;
                $patch['subscribe_time'] = $now;
                $patch['inputtime']      = $now;
                Db::name('wechatgzh_fans')->insert($patch);
            }

            // 4、一次性 token 用后即清
            Cache::rm('wx_userinfo_token:' . $state);
            \think\facade\Log::info('[wxoauth][userinfo] success openid=' . $openid . ' nickname=' . (isset($info['nickname']) ? $info['nickname'] : ''));
            return $this->renderUserinfoResult(true, '绑定完成，昵称与头像已同步。您可以关闭本页面。');
        } catch (\Exception $e) {
            \think\facade\Log::error('[wxoauth][userinfo] ' . $e->getMessage());
            return $this->renderUserinfoResult(false, '授权异常：' . $e->getMessage());
        }
    }

    /**
     * 简易 HTTP GET + JSON 解析。避免引入额外依赖，与其他 OAuth 逻辑保持一致鲁棒。
     */
    protected function httpGetJson($url)
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
            $body = curl_exec($ch);
            curl_close($ch);
        } else {
            $body = @file_get_contents($url);
        }
        if (!$body) {
            return [];
        }
        $arr = json_decode($body, true);
        return is_array($arr) ? $arr : [];
    }

    /**
     * 输出一个极简的结果页（不依赖模板，避免需要额外视图文件）
     */
    protected function renderUserinfoResult($ok, $msg)
    {
        $icon  = $ok ? '✓' : '!';
        $color = $ok ? '#1AAD19' : '#E54D42';
        $title = $ok ? '绑定成功' : '绑定失败';
        $html = '<!doctype html><html><head><meta charset="utf-8" />'
            . '<meta name="viewport" content="width=device-width,initial-scale=1,user-scalable=no" />'
            . '<title>' . $title . '</title></head>'
            . '<body style="margin:0;font-family:-apple-system,BlinkMacSystemFont,\'PingFang SC\',\'Microsoft YaHei\',sans-serif;background:#f5f5f5;">'
            . '<div style="max-width:480px;margin:60px auto;background:#fff;border-radius:8px;padding:40px 24px;text-align:center;box-shadow:0 2px 8px rgba(0,0,0,.06);">'
            . '<div style="width:64px;height:64px;line-height:64px;margin:0 auto 20px;border-radius:50%;background:' . $color . ';color:#fff;font-size:32px;font-weight:bold;">' . $icon . '</div>'
            . '<div style="font-size:18px;color:#333;margin-bottom:12px;">' . $title . '</div>'
            . '<div style="font-size:14px;color:#666;line-height:1.6;">' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</div>'
            . '</div></body></html>';
        return $html;
    }

    // ==================== 旧 OAuth 网页授权（保留兼容，免登录） ====================

    /**
     * @deprecated 推荐改用 create_bind_qr + check_bind（B 方案）
     * 仅在微信内置浏览器中可用；PC 扫码会跳出微信、无法回调。
     */
    public function wx_openid()
    {
        include "../extend/WeChatDeveloper/include.php";
        $config = [
            'appid'     => config('wxgzh_appid'),
            'appsecret' => config('wxgzh_appsecret'),
        ];
        $wechat = new \WeChat\Oauth($config);
        if (!isset($_GET['code'])) {
            $redirect_url = url("member/wxoauth/wx_openid", '', true, true) . "?" . http_build_query($_GET);
            $scope        = "snsapi_base";
            $result       = $wechat->getOauthRedirect($redirect_url, '', $scope);
            header("Location:" . $result);
        } else {
            $result      = $wechat->getOauthAccessToken($_GET['code']);
            $ht_url      = $_GET['ht_url'];
            $mergedArray = array_merge($_GET, [
                "code"   => "1",
                "openid" => $result['openid'],
            ]);
            $ht_url = $ht_url . "?" . http_build_query($mergedArray);
            header("Location:" . $ht_url);
        }
    }

    /**
     * @deprecated 旧 H5 授权回跳页（与 wx_openid 配套）
     */
    public function wx_mctz()
    {
        if (!empty($_GET['openid']) && !empty($_GET['uid'])) {
            $uid = (int)$_GET['uid'];
            $ext = Db::name('member_ext')->field('tz_openid')->where('uid', $uid)->find();
            $currentOpenid = !empty($ext['tz_openid']) ? $ext['tz_openid'] : '';
            if ($currentOpenid !== $_GET['openid']) {
                if ($ext) {
                    Db::name('member_ext')->where('uid', $uid)->update(['tz_openid' => $_GET['openid']]);
                } else {
                    Db::name('member_ext')->insert(['uid' => $uid, 'tz_openid' => $_GET['openid']]);
                }
            }
            $member = Db::name('member')->where('id', $uid)->find();
            $this->assign([
                'SEO'    => ['title' => "绑定公众号 - "],
                'member' => $member,
            ]);
        } else {
            $this->error('微信openid获取失败');
        }
        $module = $this->request->module();
        if ($this->request->isMobile()) {
            $this->view->config('view_path', TEMPLATE_PATH . 'default/wap/' . $module . DIRECTORY_SEPARATOR);
        } else {
            $this->view->config('view_path', TEMPLATE_PATH . 'default/wap/' . $module . DIRECTORY_SEPARATOR);
        }
        return $this->fetch('/wx_mctz');
    }
}
