<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 会员首页管理
// +----------------------------------------------------------------------
namespace app\member\controller;

use app\common\library\AccountGuard;
use app\common\library\Ems;
use app\common\library\NotifyHelper;
use app\common\library\OpPasswordHelper;
use app\member\model\Member as Member_Model;
use app\member\service\Blacklist;
use app\member\model\MemberLoginlog;
use think\facade\Session;
use think\facade\Cache;
use think\facade\Cookie;
use app\member\library\Token;
use think\facade\Hook;
use think\facade\Validate;
use think\Db; //如果有操作表要引入
use app\getapi\model\GetapiAppProduct;
use app\getapi\service\CountReportService;

class Index extends MemberBase {
	
    use NotifyHelper;
    use OpPasswordHelper;

    protected $noNeedLogin = ['login', 'register', 'logout', 'forget', 'disabled'];

    /**
     * 点数预警阈值默认值（与 yzn_member_ext.point_yjz 的列 DEFAULT 保持一致）
     * 用户尚未配置（member_ext 无记录或未填值）时按此值展示与判定
     * 修改时请同步：表列 DEFAULT、DianshuTZ::DEFAULT_YJZ
     */
    const POINT_YJZ_DEFAULT = 10;

    /**
     * 会员模型实例（供控制器各方法复用 allowField/save 等动态调用）
     * 显式声明避免 PHP 8.2+ 动态属性警告与 IDE 静态分析报错
     * @var Member_Model
     */
    protected $Member_Model;

    //初始化
    protected function initialize()
    {
        parent::initialize();
        $this->Member_Model = new Member_Model;

        $auth = $this->auth;
		// 设置上级ID
		if(isset($_GET['sj_uid']) && $_GET['sj_uid']) {
			Cookie::set('sj_uid',$_GET['sj_uid']);
		}
		//监听注册登录退出的事件
        Hook::add('user_login_successed', function ($user) use ($auth) {
            $expire = $this->request->post('keeplogin') ? 30 * 86400 : 0;
            Cookie::set('uid', $user->id, $expire);
            Cookie::set('token', $auth->getToken(), $expire);
			Cookie::delete('sj_uid');
        });
        Hook::add('user_register_successed', function ($user) use ($auth) {
            Cookie::set('uid', $user->id);
            Cookie::set('token', $auth->getToken());
			Cookie::delete('sj_uid');
        });
        Hook::add('user_delete_successed', function ($user) use ($auth) {
            Cookie::delete('uid');
            Cookie::delete('token');
			Cookie::delete('sj_uid');
        });
        Hook::add('user_logout_successed', function ($user) use ($auth) {
            Cookie::delete('uid');
            Cookie::delete('token');
            Cookie::delete('keeplogin');
			Cookie::delete('sj_uid');
        });
    }

    //会员中心首页（仪表盘，/member/ 默认分发即此页）
    public function index() {
        $seo = [
			'title' => "仪表盘 - ", //SEO标题
			'keyword' => "", //SEO关键词
			'description' => "", //SEO描述
		];

		$uid = $this->auth->id;

		// 账号信息实时直查（不缓存；绕开 Member 模型 last_login_time 格式化访问器，模板自行 date()）
		$me = Db::name('member')->where('id', $uid)
			->field('email,point,reg_time,last_login_time,last_login_ip,status,ischeck_shiming')
			->find();

		// 接口参数：三个开关 + key 是否已生成（无行按 Settings::appkey 同款默认：开关全开、key 未生成）
		$apiCfg = Db::name('member_api')->where('uid', $uid)
			->field('appkey,dep_key,api_enabled,appkey_enabled,dep_enabled,count_total,use_points')
			->find();
		if (!$apiCfg) {
			$apiCfg = ['appkey' => '', 'dep_key' => '', 'api_enabled' => 1, 'appkey_enabled' => 1, 'dep_enabled' => 1, 'count_total' => 0, 'use_points' => 0];
		}

		// 已添加接口数（沿用原口径：审核通过）
		$apiSubCount = GetapiAppProduct::where('uid', $uid)->where('audit_status', 1)->count();

		// 今日直查日志；昨日/近30日走日报、近一年走月报（带日期键缓存，凌晨空窗自动兜底）
		$todayStats = CountReportService::liveStats($uid, strtotime(date('Y-m-d')), time());
		$dashStats  = CountReportService::userDashboardStats($uid);

		$_W = $this->_W;
		$this->assign([
			'_W' => $_W, //全局变量
			'_G' => $this->request->param(), //URL地址中的参数
			'SEO' => $seo, //SEO标题
			'me'             => $me,
			'api_cfg'        => $apiCfg,
			'api_sub_count'  => $apiSubCount,
			'today_stats'    => $todayStats,
			'dash_stats'     => $dashStats,
		]);
		return $this->fetch('/index');
    }

    /**
     * 仪表盘异步刷新（AJAX，30s 轮询 + 手动刷新）：今日统计 + 实时点数 + 累计总量 + 账号/接口参数动态字段
     * 昨日/近30日/近一年三卡不刷新（日报/月报口径，随 cron 更新）；
     * 最近调用记录由前端直接轮询现成 /getapi/console/bills?page=1&limit=10，此处不重复实现
     */
    public function dashLive()
    {
        if (!$this->request->isAjax()) {
            $this->error('非法请求');
        }
        $uid   = $this->auth->id;
        $today = CountReportService::liveStats($uid, strtotime(date('Y-m-d')), time());
        // 点数与账号动态字段每次实时取，绝不走缓存；累计总量读 member_api（cron 维护）
        $me = Db::name('member')->where('id', $uid)
            ->field('point,last_login_time,last_login_ip,status,ischeck_shiming')->find();
        $api = Db::name('member_api')->where('uid', $uid)
            ->field('appkey,dep_key,api_enabled,appkey_enabled,dep_enabled,count_total,use_points')->find();
        if (!$api) {
            $api = ['appkey' => '', 'dep_key' => '', 'api_enabled' => 1, 'appkey_enabled' => 1, 'dep_enabled' => 1, 'count_total' => 0, 'use_points' => 0];
        }
        return json(['code' => 1, 'msg' => 'ok', 'data' => [
            'today' => $today,
            'point' => (float) $me['point'],
            'time'  => date('H:i:s'),
            'total' => ['count_total' => (int) $api['count_total'], 'use_points' => (float) $api['use_points']],
            'until' => '截止：' . date('Y年-n月-j日', strtotime('-1 day')) . '-24点',
            'me'    => [
                'last_login_time' => (int) $me['last_login_time'],
                'last_login_ip'   => (string) $me['last_login_ip'],
                'status'          => (int) $me['status'],
                'ischeck_shiming' => (int) $me['ischeck_shiming'],
            ],
            'api'   => [
                'api_enabled'    => (int) $api['api_enabled'],
                'appkey_enabled' => (int) $api['appkey_enabled'],
                'dep_enabled'    => (int) $api['dep_enabled'],
                'appkey_empty'   => $api['appkey'] === '' || $api['appkey'] === null,
                'dep_key_empty'  => $api['dep_key'] === '' || $api['dep_key'] === null,
            ],
            'api_sub_count' => GetapiAppProduct::where('uid', $uid)->where('audit_status', 1)->count(),
        ]]);
    }

    //登录页面
    public function login() {
		
        $forward = $this->request->request('forward', '', 'trim'); //登陆前访问的URL
		// 优先使用 MemberBase 存入 session 的原访问URL
		if (!$forward) {
			$sessionForward = Session::get('login_referer');
			if ($sessionForward) {
				$forward = $sessionForward;
			}
		}
        if (!empty($this->auth->id)) {
			Session::delete('login_referer');
            $redirectUrl = $forward ? $forward : url('/member/index');
            $separator   = (strpos($redirectUrl, '?') !== false) ? '&' : '?';
            $this->success('您已经是登陆状态！', $redirectUrl . $separator . '_t=' . time());
        }
		
        if ($this->request->isPost()) {
            //登录验证
            $account    = $this->request->param('account');
            $password   = $this->request->param('password');
            $verify     = $this->request->param('verify');
            $token      = $this->request->param('__token__');

            // === IP 封禁检查 ===
            $clientIp = $this->request->ip();
            $ipKey    = md5($clientIp);
            $banCacheKey  = 'login_ban_' . $ipKey;
            $failCacheKey = 'login_fail_' . $ipKey;

            $banExpire = Cache::get($banCacheKey);
            if ($banExpire && time() < $banExpire) {
                $remaining = $banExpire - time();
                if ($remaining > 3600) {
                    $timeStr = ceil($remaining / 3600) . '小时';
                } else {
                    $timeStr = ceil($remaining / 60) . '分钟';
                }
                $this->error("您的IP已被临时封禁，请{$timeStr}后再试。若为本人操作建议找回密码后再登陆。", null, ['token' => $this->request->token()]);
            }
            // 封禁已过期则清理
            if ($banExpire && time() >= $banExpire) {
                Cache::rm($banCacheKey);
                Cache::rm($failCacheKey);
            }

            // 当前 IP 已有失败记录(>=1次)时才需要验证码，默认不需要
            $currentFailCount = (int)Cache::get($failCacheKey);
            $needVerify = ($currentFailCount >= 1);

            $rule = [
                'account|账户'  => 'require|length:3,30',
                'password|密码' => 'require|length:3,30',
                '__token__'   => 'require|token',
            ];
            $data = [
                'account'   => $account,
                'password'  => $password,
                '__token__' => $token,
            ];
            //验证码
            if ($needVerify && empty($verify)) {
                $this->error('验证码错误！', null, ['needVerify' => 1, 'token' => $this->request->token()]);
            }
            if ($needVerify && !captcha_check($verify)) {
                $this->error('验证码错误！', null, ['needVerify' => 1, 'token' => $this->request->token()]);
            }
            $result = $this->validate($data, $rule);
            if (true !== $result) {
                $this->error($result, null, ['token' => $this->request->token()]);
            }
            // 登录页已去掉「记住密码」选项：统一按长期登录处理（Token 默认 keeptime，约 300 天）
            $userInfo = $this->auth->loginLocal($account, $password);
            if ($userInfo) {
                // 登录成功：清除失败计数
                Cache::rm($failCacheKey);
                Cache::rm($banCacheKey);
				Session::delete('login_referer');
                // 跳转URL加时间戳，防止浏览器使用登录前缓存的页面（否则按钮状态不刷新）
                $redirectUrl = $forward ? $forward : url('/member/index');
                $separator   = (strpos($redirectUrl, '?') !== false) ? '&' : '?';
                $redirectUrl .= $separator . '_t=' . time();
                $this->success('登录成功！', $redirectUrl);
            } else {
                // === 禁用账号：不进入失败计数，统一提示并跳转禁用页 ===
                // 若该账号仍有登录态则先强制登出（清除全部 Token 与登录 Cookie）
                if ($this->auth->isDisabled()) {
                    $this->auth->forceLogoutDisabled();
                    $disabledUser = $this->auth->getDisabledUser();
                    if (AccountGuard::isJsonRequest()) {
                        throw new \think\exception\HttpResponseException(AccountGuard::json($disabledUser, 0));
                    }
                    throw new \think\exception\HttpResponseException(AccountGuard::html($disabledUser));
                }
                // === 登录失败：累加计数 + 阶梯封禁 ===
                $failCount = (int)Cache::get($failCacheKey);
                $failCount++;
                // 计数有效期24小时（最长封禁周期内保持）
                Cache::set($failCacheKey, $failCount, 86400);

                $errorMsg = $this->auth->getError() ?: '账号或者密码错误！';
                if ($failCount == 2) {
                    $errorMsg = '您已连续2次输入错误密码，连续3次输入错误密码您的IP将会封禁10分钟';
                } elseif ($failCount == 3) {
                    // 第3次：封禁10分钟
                    Cache::set($banCacheKey, time() + 600, 600);
                    $errorMsg = '您已连续3次输入错误密码，请10分钟后再试，连续4次输入错误密码您的IP将会被封禁24小时，若为本人操作建议找回密码后再登陆';
                } elseif ($failCount >= 4) {
                    // 第4次及以上：封禁24小时
                    Cache::set($banCacheKey, time() + 86400, 86400);
                    $errorMsg = '您已连续' . $failCount . '次输入错误密码，您的IP已被封禁24小时。若为本人操作建议找回密码后再登陆';
                }

                $this->error($errorMsg, null, ['needVerify' => 1, 'token' => $this->request->token()]);
            }
        } else {
            //判断来源
            $referer = $this->request->server('HTTP_REFERER');
            if (!$forward && (strtolower(parse_url($referer, PHP_URL_HOST)) == strtolower($this->request->host()))
                && !preg_match("/(index\/login|index\/register|index\/logout)/i", $referer)) {
                $forward = $referer;
            }
            $this->assign('forward', $forward);
			
			// 判断当前 IP 是否需要验证码（仅在失败过至少1次时显示）
			$ipKey = md5($this->request->ip());
			$failCountForView = (int)Cache::get('login_fail_' . $ipKey);
			$needVerifyView   = ($failCountForView >= 1);
			$this->assign('needVerify', $needVerifyView ? 1 : 0);
			
			$seo = [
				'title' => "登录 - ", //SEO标题
				'keyword' => "", //SEO关键词
				'description' => "", //SEO描述
			];
			$_W = $this->_W;
			$_G = $_G ?? $this->request->param();
			$this->assign([
				'_W' => $_W, //全局变量
				'_G' => $_G, //URL地址中的参数
				'SEO' => $seo, //SEO标题
			]);
            return $this->fetch('/login');
        }
    }

    //禁用账号提示页（独立页面，展示「您的账号XXX，已被系统禁用」）
    public function disabled()
    {
        $username = $this->request->param('username', '', 'trim');
        throw new \think\exception\HttpResponseException(AccountGuard::html(['username' => $username]));
    }

    //注册页面
    public function register()
    {
        if (empty($this->memberConfig['allowregister'])) {
            $this->error("系统不允许新会员注册！");
        }
        $forward = $this->request->request('url', '', 'trim');
        if ($this->auth->id) {
            $this->success("您已经是登陆状态，无需注册！", $forward ? $forward : url("/member/index"));
        }
        if ($this->request->isPost()) {
            $extend             = [];
            $data               = $this->request->post();
			// 邀请人UID
			$sj_uid = Cookie::get('sj_uid');
			if (!$sj_uid) {
				$sj_uid = 1;
			}
            $extend['nickname'] = isset($data['nickname']) ? $data['nickname'] : "";
            //人机验证与邮箱验证码分开提示，避免用户误判为邮箱验证码错误
            if ($this->memberConfig['zcyzm']=='1') {
                $verify = $this->request->post('verify/s', '');
                if ($verify === '') {
                    $this->error('请先完成滑动验证！');
                    return false;
                }
                if (!captcha_check($verify)) {
                    $this->error('滑动验证已过期，请重新验证！');
                    return false;
                }
            }
            $rule = [
                'nickname|昵称'  => 'chsDash|length:3,20',
                'password|密码'  => 'require|length:3,20',
                'email|邮箱'     => 'require|unique:member|email',
                '__token__'    => 'require|token',
            ];
            if ($this->memberConfig['password_confirm']) {
                $rule['password|密码'] = "require|length:3,20|confirm";
            }
            if ($this->memberConfig['register_email_verify']) {
                $rule['captcha_email|邮箱验证码'] = "require|number|length:6";
            }
            $result = $this->validate($data, $rule);
            if (true !== $result) {
                $this->error($result, null, ['token' => $this->request->token()]);
            }
            if (Blacklist::isEmailBlocked($data['email'])) {
                $this->error('该邮箱已被列入黑名单，禁止注册！', null, ['token' => $this->request->token()]);
            }
            if (!empty($data['mobile']) && Blacklist::isMobileBlocked($data['mobile'])) {
                $this->error('该手机号已被列入黑名单，禁止注册！', null, ['token' => $this->request->token()]);
            }
            if ($this->memberConfig['register_email_verify']) {
                $result = Ems::check($data['email'], $data['captcha_email'], 'register');
                if (!$result) {
                    $this->error('邮箱验证码错误或已过期，请重新获取！');
                }
                $extend['ischeck_email'] = 1;
            }

            // 从邮箱前缀自动生成账号（不含@后缀），重复时递增数字
            $emailPrefix = explode('@', $data['email'])[0];
            // 仅保留字母、数字、下划线、横线（符合 alphaDash 规则）
            $emailPrefix = preg_replace('/[^a-zA-Z0-9_\-]/', '', $emailPrefix);
            if (empty($emailPrefix)) {
                $emailPrefix = 'user';
            }
            // 截断到 20 字符以内（预留递增后缀空间）
            $baseName = mb_substr($emailPrefix, 0, 16);
            $username = $baseName;
            $suffix = 1;
            while (Db::name('member')->where('username', $username)->find()) {
                $username = $baseName . '_' . $suffix;
                $suffix++;
            }
            $data['username'] = $username;

            if ($this->auth->userRegister($data['username'], $data['password'], $data['email'],$sj_uid, $extend)) {
                $redirectUrl = $forward ? $forward : url('/member/index');
                $separator   = (strpos($redirectUrl, '?') !== false) ? '&' : '?';
                $this->success('会员注册成功！', $redirectUrl . $separator . '_t=' . time());
            } else {
                $this->error($this->auth->getError() ?: '帐号注册失败！', null, ['token' => $this->request->token()]);
            }
        } else {
            //判断来源
            $referer = $this->request->server('HTTP_REFERER');
            if (!$forward && (strtolower(parse_url($referer, PHP_URL_HOST)) == strtolower($this->request->host()))
                && !preg_match("/(index\/login|index\/register|index\/logout)/i", $referer)) {
                $forward = $referer;
            }
            $this->assign('forward', $forward);
			$seo = [
				'title' => "注册账号 - ", //SEO标题
				'keyword' => "", //SEO关键词
				'description' => "", //SEO描述
			];
			$_W = $this->_W;
			$_G = $this->request->param();
			$this->assign([
				'_W' => $_W, //全局变量
				'_G' => $_G, //URL地址中的参数
				'SEO' => $seo, //SEO标题
			]);
            return $this->fetch('/register');
        }
    }

    /**
     * 个人资料
     */
    public function profile(){
		
		if ($this->request->isPost()) {
			// 获取要提交的数据
			$data = $this->request->post();
			//验证数据合法性
			$rule = [
				'nickname|昵称' => 'chsDash|length:3,20',
			];
			$result = $this->validate($data, $rule);
			if (true !== $result) {
				$this->error($result);
			}
			$userinfo = Member_Model::get($this->auth->id);
			if (empty($userinfo)) {
				$this->error('该会员不存在！');
			}
			if (!empty($data)) {
				// 仅允许保存账号设置相关字段
				$this->Member_Model->allowField(['nickname', 'avatar'])->save($data, ["id" => $this->auth->id]);
			}
			$this->success("提交成功！");
		}
		
		// 微信绑定
		$weixin_login = Db::name('sync_login')->where('type', "weixin")->where('uid', $this->auth->id)->find();
		// QQ绑定
		$qq_login = Db::name('sync_login')->where('type', "qq")->where('uid', $this->auth->id)->find();

		// [B 方案] 公众号绑定状态：从 ext 表 tz_openid 反查 wechatgzh_fans
		$extInfo = Db::name('member_ext')->where('uid', $this->auth->id)->find();
		$gzh_fans = null;
		$gzh_subscribed = 0;
		if (!empty($extInfo['tz_openid'])) {
			$gzh_fans = Db::name('wechatgzh_fans')
				->field('openid,nickname,headimgurl,subscribe')
				->where('openid', $extInfo['tz_openid'])
				->find();
			$gzh_subscribed = ($gzh_fans && intval($gzh_fans['subscribe']) === 1) ? 1 : 0;
		}
		// 公众号是否配置就绪（未配置则不展示扫码关注入口）
		$gzh_ready = class_exists('\\app\\wechatgzh\\library\\WeChatFactory') ? \app\wechatgzh\library\WeChatFactory::isReady() : false;

		$seo = [
			'title' => "资料设置 - ", //SEO标题
			'keyword' => "", //SEO关键词
			'description' => "", //SEO描述
		];
		$_W = $this->_W;
		$_G = $this->request->param();
		$this->assign([
			'_W' => $_W, //全局变量
			'_G' => $_G, //URL地址中的参数
			'SEO' => $seo, //SEO标题
			'weixin_login' => $weixin_login,
			'qq_login' => $qq_login,
			'userinfo' => $userinfo,
			'gzh_fans' => $gzh_fans,
			'gzh_subscribed' => $gzh_subscribed,
			'gzh_ready' => $gzh_ready,
		]);
		return $this->fetch('/profile');
    }

    /**
     * 通知设置（独立页）
     *   GET  渲染表单
     *   POST 保存 tz_mobile / tz_email / point_yjz（tz_openid 走 /member/wxoauth/ 的 AJAX 接口）
     */
    public function tongzhi()
    {
        if ($this->request->isPost()) {
            $data = $this->request->post();
            // 仅允许保存通知相关字段，避免被恶意提交注入其他字段
            // 支持单字段独立保存（tz_mobile / tz_email / point_yjz 各自的[确定]按钮 AJAX 提交）
            $save = [];
            $rule = [];
            if (array_key_exists('tz_mobile', $data)) {
                $save['tz_mobile'] = trim($data['tz_mobile']);
                $rule['tz_mobile|通知手机号'] = 'require|mobile';
            }
            if (array_key_exists('tz_email', $data)) {
                $save['tz_email'] = trim($data['tz_email']);
                // 邮箱允许留空，仅在非空时校验格式
                if ($save['tz_email'] !== '') {
                    $rule['tz_email|通知邮箱'] = 'email';
                }
            }
            if (array_key_exists('point_yjz', $data)) {
                $raw = trim((string)$data['point_yjz']);
                // 空串按 0 处理（=关闭预警）；非空必须为数值
                if ($raw === '') {
                    $save['point_yjz'] = 0;
                } else {
                    if (!is_numeric($raw)) {
                        $this->error('点数预警阈值必须为数值！');
                    }
                    $val = floatval($raw);
                    if ($val < 0) {
                        $this->error('点数预警阈值不能为负数！');
                    }
                    $save['point_yjz'] = round($val, 4);
                }
            }
            if (empty($save)) {
                $this->error('未提交任何字段！');
            }
            $result = $this->validate($save, $rule);
            if (true !== $result) {
                $this->error($result);
            }
            if (isset($save['tz_mobile']) && Blacklist::isMobileBlocked($save['tz_mobile'])) {
                $this->error('该手机号已被列入黑名单，禁止使用！');
            }
            if (isset($save['tz_email']) && $save['tz_email'] !== '' && Blacklist::isEmailBlocked($save['tz_email'])) {
                $this->error('该邮箱已被列入黑名单，禁止使用！');
            }
            // 保存到 ext 表（不存在则自动创建）
            $uid = $this->auth->id;
            $exists = Db::name('member_ext')->where('uid', $uid)->find();
            if ($exists) {
                Db::name('member_ext')->where('uid', $uid)->update($save);
            } else {
                $save['uid'] = $uid;
                Db::name('member_ext')->insert($save);
            }
            $this->success('保存成功！');
        }

        $userinfo = Member_Model::get($this->auth->id);
        // 转纯数组：tz_* / point_yjz 存在 member_ext 表，Model 对象严格模式下赋值后再读取会抛“属性不存在”
        $userinfo = is_object($userinfo) ? $userinfo->toArray() : (array)$userinfo;
        // 从 ext 表读取通知字段
        $extInfo = Db::name('member_ext')->where('uid', $this->auth->id)->find();
        if ($extInfo) {
            $userinfo['tz_mobile']  = $extInfo['tz_mobile'];
            $userinfo['tz_email']   = $extInfo['tz_email'];
            $userinfo['tz_openid']  = $extInfo['tz_openid'];
            $userinfo['point_yjz']  = isset($extInfo['point_yjz']) ? floatval($extInfo['point_yjz']) : self::POINT_YJZ_DEFAULT;
        } else {
            $userinfo['tz_mobile']  = '';
            $userinfo['tz_email']   = '';
            $userinfo['tz_openid']  = '';
            $userinfo['point_yjz']  = self::POINT_YJZ_DEFAULT;
        }
        // [B 方案] 公众号绑定状态：从 ext 表 tz_openid 反查 wechatgzh_fans
        $gzh_fans = null;
        if (!empty($userinfo['tz_openid'])) {
            $gzh_fans = Db::name('wechatgzh_fans')
                ->field('openid,nickname,headimgurl,subscribe')
                ->where('openid', $userinfo['tz_openid'])
                ->find();
        }

        $seo = [
            'title'       => "通知设置 - ",
            'keyword'     => "",
            'description' => "",
        ];
        $_W = $this->_W;
        $_G = $_G ?? $this->request->param();
        $this->assign([
            '_W'       => $_W,
            '_G'       => $_G,
            'SEO'      => $seo,
            'userinfo' => $userinfo,
            'gzh_fans' => $gzh_fans,
        ]);
        // 注意：Homebase::fetch() 会在渲染前用 auth->getUser()（Member 模型）重新覆盖视图变量 userinfo，
        // 导致上面 assign 的数组失效、模板读 tz_openid 报“类属性不存在”。
        // 故必须把 userinfo / gzh_fans 作为 fetch 第二参数传入（view 层 array_merge 优先级最高）。
        return $this->fetch('/tongzhi', [
            'userinfo' => $userinfo,
            'gzh_fans' => $gzh_fans,
        ]);
    }
	
    /**
     * 更改密码
     */
    public function changepwd() {
		
        if ($this->request->isPost()) {
            $oldPassword   = $this->request->post("oldpassword");
            $newPassword   = $this->request->post("newpassword");
            $renewPassword = $this->request->post("renewpassword");
            // 验证数据
            $data = [
                'oldpassword'   => $oldPassword,
                'newpassword'   => $newPassword,
                'renewpassword' => $renewPassword,
            ];
            $rule = [
                'oldpassword|旧密码'    => 'require|length:6,30',
                'newpassword|新密码'    => 'require|length:6,30',
                'renewpassword|确认密码' => 'require|length:6,30|confirm:newpassword',
            ];
            $result = $this->validate($data, $rule);
            if (true !== $result) {
                $this->error($result);
            }
            $res = $this->auth->changepwd($newPassword, $oldPassword);
            if (!$res) {
                $this->error($this->auth->getError());
            }
            // 入表通知（带 IP 和时间，由 MsgNotification 统一发送）
            $cp_time  = date('Y-m-d H:i:s');
            $cp_ip    = $this->request->ip();
            $login_url = url('member/index/login', '', true, true);
            $this->emailtz([
                'uid'      => $this->auth->id,
                'username' => $this->auth->username,
                'title'    => '密码修改通知-'.config('web_site_jc'),
                'content'  => "您的账号密码已修改。<br>操作时间：{$cp_time}<br>操作IP：{$cp_ip}<br>如非本人操作，请立即联系客服冻结账号。<br><br><a href='{$login_url}' target='_blank'>点我前往登录</a>",
            ]);
            $this->gzhtz([
                'uid'      => $this->auth->id,
                'username' => $this->auth->username,
                'event'    => '密码修改',
                'title'    => '账号密码已修改',
                'content'  => '如非本人请立即处理',
                'url'      => $login_url,
            ]);
            $this->success('密码修改成，下次登陆请使用新密码！','/member/index/login');
        }
		$seo = [
			'title' => "重置密码 - ", //SEO标题
			'keyword' => "", //SEO关键词
			'description' => "", //SEO描述
		];
		$_W = $this->_W;
		$_G = $this->request->param();
		$this->assign([
			'_W' => $_W, //全局变量
			'_G' => $_G, //URL地址中的参数
			'SEO' => $seo, //SEO标题
		]);
		return $this->fetch('/changepwd');
    }

    /**
     * 设置操作密码（首次设置，无需旧密码）
     * 用途：订单退款、重置 API 密钥等危险操作的二次校验
     * 已设置后调此接口会被拒绝，需走 resetoppwd （邮箱验证码）
     */
    public function setoppwd()
    {
        if ($this->request->isPost()) {
            $newpwd   = (string)$this->request->post('newpwd');
            $renewpwd = (string)$this->request->post('renewpwd');

            if (!preg_match('/^\d{6}$/', $newpwd)) {
                $this->error('操作密码必须是6位纯数字');
            }
            if ($newpwd !== $renewpwd) {
                $this->error('两次输入的操作密码不一致');
            }

            $userinfo = Member_Model::get($this->auth->id);
            if (empty($userinfo)) {
                $this->error('该会员不存在！');
            }
            // 首次设置专用：已设置过请走「重置」（需邮箱验证码）
            // 必须 op_password 和 op_encrypt 同时非空才算“已设置”（防脏数据误判）
            if (!empty($userinfo->op_password) && !empty($userinfo->op_encrypt)) {
                $this->error('您已设置过操作密码，如需修改请使用「重置」');
            }

            $pwd                 = encrypt_password($newpwd);
            $userinfo->op_password = $pwd['password'];
            $userinfo->op_encrypt  = $pwd['encrypt'];
            $userinfo->save();

            // 入表通知（邮件 + 公众号）
            $op_time = date('Y-m-d H:i:s');
            $op_ip   = $this->request->ip();
            $url     = url('member/index/profile', [], true, true);
            $this->emailtz([
                'uid'      => $this->auth->id,
                'username' => $this->auth->username,
                'title'    => '操作密码设置通知-' . config('web_site_jc'),
                'content'  => "您已成功设置账号操作密码。<br>操作时间：{$op_time}<br>操作 IP：{$op_ip}<br>如非本人操作请立即重置或联系客服。<br><br><a href='{$url}' target='_blank'>点我前往账号管理</a>",
            ]);
            $this->gzhtz([
                'uid'      => $this->auth->id,
                'username' => $this->auth->username,
                'event'    => '操作密码设置',
                'title'    => '操作密码已设置',
                'content'  => '如非本人请立即重置',
                'url'      => $url,
            ]);

            $this->success('操作密码设置成功');
        }
        return $this->fetch('/setoppwd');
    }

    /**
     * 重置操作密码（邮箱验证码验证）
     */
    public function resetoppwd()
    {
        if ($this->request->isPost()) {
            $captcha  = (string)$this->request->post('captcha');
            $newpwd   = (string)$this->request->post('newpwd');
            $renewpwd = (string)$this->request->post('renewpwd');

            if ($captcha === '') {
                $this->error('请输入邮箱验证码');
            }
            if (!preg_match('/^\d{6}$/', $newpwd)) {
                $this->error('操作密码必须是6位纯数字');
            }
            if ($newpwd !== $renewpwd) {
                $this->error('两次输入的操作密码不一致');
            }

            $userinfo = Member_Model::get($this->auth->id);
            if (empty($userinfo)) {
                $this->error('该会员不存在！');
            }
            if (empty($userinfo->email) || (int)$userinfo->ischeck_email !== 1) {
                $this->error('请先绑定并激活安全邮箱后再重置操作密码');
            }
            if (Blacklist::isEmailBlocked($userinfo->email)) {
                $this->error('该邮箱已被列入黑名单，禁止操作！');
            }
            $result = Ems::check($userinfo->email, $captcha, 'resetoppwd');
            if (!$result) {
                $this->error('邮箱验证码错误或已过期');
            }

            $pwd                 = encrypt_password($newpwd);
            $userinfo->op_password = $pwd['password'];
            $userinfo->op_encrypt  = $pwd['encrypt'];
            $userinfo->save();
            Ems::flush($userinfo->email, 'resetoppwd');

            // 入表通知（邮件 + 公众号）
            $op_time = date('Y-m-d H:i:s');
            $op_ip   = $this->request->ip();
            $url     = url('member/index/profile', [], true, true);
            $this->emailtz([
                'uid'      => $this->auth->id,
                'username' => $this->auth->username,
                'title'    => '操作密码重置通知-' . config('web_site_jc'),
                'content'  => "您已成功重置账号操作密码。<br>操作时间：{$op_time}<br>操作 IP：{$op_ip}<br>如非本人操作请立即联系客服冻结账号。<br><br><a href='{$url}' target='_blank'>点我前往账号管理</a>",
            ]);
            $this->gzhtz([
                'uid'      => $this->auth->id,
                'username' => $this->auth->username,
                'event'    => '操作密码重置',
                'title'    => '操作密码已重置',
                'content'  => '如非本人请立即联系客服',
                'url'      => $url,
            ]);

            $this->success('操作密码重置成功');
        }
        return $this->fetch('/resetoppwd');
    }

    /**
     * 验证操作密码（AJAX 接口，供前端在打开敏感弹层前校验）
     * 成功返回 code=1，失败返回 code=0 + msg
     */
    public function verifyOpPassword()
    {
        if (!$this->request->isPost()) {
            $this->error('非法请求');
        }
        $userinfo = Member_Model::get($this->auth->id);
        $op_password = $this->request->post('op_password');
        $err = $this->checkOpPassword($op_password, $userinfo);
        if ($err !== true) {
            $this->error($err);
        }
        $this->success('验证通过');
    }

    /**
     * 修改邮箱
     */
    public function changeemail()
    {
        if ($this->request->isPost()) {
            $email   = $this->request->post('email');
            $captcha = $this->request->param('captcha');
            if (!$email || !$captcha) {
                $this->error('参数不得为空！');
            }
            if (!Validate::is($email, "email")) {
                $this->error('邮箱格式不正确！');
            }
            if (Blacklist::isEmailBlocked($email)) {
                $this->error('该邮箱已被列入黑名单，禁止使用！');
            }
            if ($this->Member_Model->where('email', $email)->where('id', '<>', $this->auth->id)->find()) {
                $this->error('邮箱已占用');
            }
            $result = Ems::check($email, $captcha, 'changeemail');
            if (!$result) {
                $this->error('验证码错误！');
            }
            //只修改邮箱
            $this->Member_Model->allowField(['ischeck_email', 'email'])->save(['email' => $email, 'ischeck_email' => 1], ['id' => $this->auth->id]);
            Ems::flush($email, 'changeemail');
            $this->success();
        } else {
            return $this->fetch('/changeemail');
        }

    }
	
	 /**
     * 激活邮箱
     */
    public function actemail()
    {
        if ($this->request->isPost()) {
            $email   = $this->request->post('email');
            $captcha = $this->request->param('captcha');
            if (!$email || !$captcha) {
                $this->error('参数不得为空！');
            }
            if (!Validate::is($email, "email")) {
                $this->error('邮箱格式不正确！');
            }
            if (Blacklist::isEmailBlocked($email)) {
                $this->error('该邮箱已被列入黑名单，禁止使用！');
            }
            if ($this->Member_Model->where('email', $email)->where('id', '<>', $this->auth->id)->find()) {
                $this->error('邮箱已占用');
            }
            $result = Ems::check($email, $captcha, 'actemail');
            if (!$result) {
                $this->error('验证码错误！');
            }
            //只修改邮箱
            $this->Member_Model->allowField(['ischeck_email', 'email'])->save(['email' => $email, 'ischeck_email' => 1], ['id' => $this->auth->id]);
            Ems::flush($email, 'actemail');
            $this->success();
        } else {
            return $this->fetch('/changeemail');
        }
    }



    /**
     *忘记密码
     */
    public function forget() {
		if (!empty($this->auth->id)) {
            $this->success("您已经是登陆状态！", "index");
        }
        if ($this->request->isPost()) {
            $email       = $this->request->param("email");
            $newpassword = $this->request->param("newpassword");
            $captcha     = $this->request->param("captcha");

            // 人机验证（与注册一致，防止脚本暴力尝试找回密码）
            if (isset($this->memberConfig['zcyzm']) && $this->memberConfig['zcyzm'] == '1') {
                $verify = $this->request->post('verify/s', '');
                if ($verify === '') {
                    $this->error('请先完成滑动验证！');
                }
                if (!captcha_check($verify)) {
                    $this->error('滑动验证已过期，请重新验证！');
                }
            }

            // 验证数据（仅支持邮箱找回，邮箱验证码已提供CSRF防护，无需__token__）
            $data = [
                'email'       => $email,
                'captcha'     => $captcha,
                'newpassword' => $newpassword,
            ];
            $rule = [
                'email|邮箱'        => 'require|email',
                'captcha|验证码'     => 'require|number|length:6',
                'newpassword|新密码' => 'require|length:6,30',
            ];
            $result = $this->validate($data, $rule);
            if (true !== $result) {
                $this->error($result);
            }

            $user = $this->Member_Model->where('email', $email)->find();
            if (!$user) {
                $this->error('用户不存在！');
            }
            if (Blacklist::isEmailBlocked($email)) {
                $this->error('该邮箱已被列入黑名单，禁止找回密码！');
            }
            $result = Ems::check($email, $captcha, 'resetpwd');
            if (!$result) {
                $this->error('邮箱验证码错误或已过期，请重新获取！');
            }
			
			// 修改密码
			$passwordinfo = encrypt_password($newpassword);
			$data         = array(
                "password" => $passwordinfo['password'],
                "encrypt"  => $passwordinfo['encrypt'],
            );
			$res = $user->save($data);
            if (!$res) {
                $this->error($this->auth->getError());
            }

            // === 密码重置：一次性消费邮箱验证码，防止重放 ===
            Ems::flush($email, 'resetpwd');

            // === 密码重置：清除该用户所有旧 Token，防止旧会话继续有效 ===
            Token::clear($user->id);

            // === 找回密码成功：解除当前 IP 的登录封禁 ===
            $clientIp = $this->request->ip();
            $ipKey    = md5($clientIp);
            Cache::rm('login_ban_' . $ipKey);
            Cache::rm('login_fail_' . $ipKey);

            $this->success('密码重置成功，请使用新密码登录！','login');

        } else {
			$seo = [
				'title' => "找回密码 - ", //SEO标题
				'keyword' => "", //SEO关键词
				'description' => "", //SEO描述
			];
			$_W = $this->_W;
			$_G = $this->request->param();
			$this->assign([
				'_W' => $_W, //全局变量
				'_G' => $_G, //URL地址中的参数
				'SEO' => $seo, //SEO标题
			]);
            return $this->fetch('/forget');
        }

    }

    //手动退出登录
    public function logout()
    {
        $this->auth->logout();
        $this->success('注销成功！', url("index/login"));
    }
	
	// 帐号信息
    public function membermy() {
		$_W = $this->_W;
		$_G = $this->request->param(); 
		include_once ROOT_PATH."application/{$_W['module']}/controller/{$_W['controller']}/{$_W['action']}.php";
		return $this->fetch('/membermy'); //模版文件
    }
	
	// 资料设置（联系人/地区等）
    public function ext() {
		$_W = $this->_W;
		$_G = $this->request->param();
		include_once ROOT_PATH."application/{$_W['module']}/controller/{$_W['controller']}/ext.php";
		return $this->fetch('/ext');
    }

	// 提现设置
    public function tixian() {
		$_W = $this->_W;
		$_G = $this->request->param();
		include_once ROOT_PATH."application/{$_W['module']}/controller/{$_W['controller']}/tixian.php";
		return $this->fetch('/tixian');
    }
	
	// 登录日志
    public function loginlog() {
		if (empty($this->auth->id)) {
            $this->redirect(url('login'));
        }
		if ($this->request->isAjax()) {
            $page  = $this->request->param('page/d', 1);
            $limit = $this->request->param('limit/d', 15);
            $list  = MemberLoginlog::where('uid', $this->auth->id)
                ->order('login_time', 'desc')
                ->page($page, $limit)
                ->select();
            $total = MemberLoginlog::where('uid', $this->auth->id)->count();
            // 格式化时间
            foreach ($list as &$item) {
                $item['login_time_str'] = date('Y-m-d H:i:s', $item['login_time']);
            }
            return json(['code' => 0, 'count' => $total, 'data' => $list]);
        }
		$seo = [
			'title' => "登录日志 - ",
			'keyword' => "",
			'description' => "",
		];
		// 统计30天内经常登录的城市
		$thirtyDaysAgo = time() - 30 * 86400;
		$regions = MemberLoginlog::where('uid', $this->auth->id)
			->where('login_time', '>=', $thirtyDaysAgo)
			->where('region', '<>', '')
			->column('region');
		$cityCount = [];
		foreach ($regions as $region) {
			// region格式如"河南-安阳-林州"或"北京-北京"，取第二段作为城市
			$parts = explode('-', $region);
			$city = isset($parts[1]) && !empty($parts[1]) ? $parts[1] : $parts[0];
			// 去掉末尾多余字符，确保显示干净
			$city = rtrim($city, '-');
			if (!empty($city) && $city != '未知') {
				$cityCount[$city] = isset($cityCount[$city]) ? $cityCount[$city] + 1 : 1;
			}
		}
		arsort($cityCount);
		$topCities = array_slice(array_keys($cityCount), 0, 2);
		$this->assign('topCities', $topCities);
		$_W = $this->_W;
		$this->assign([
			'_W' => $_W,
			'_G' => $_G ?? $this->request->param(),
			'SEO' => $seo,
		]);
        return $this->fetch('/loginlog');
    }
	
}
