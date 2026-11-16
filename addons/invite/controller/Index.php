<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 会员推广管理
// +----------------------------------------------------------------------
namespace addons\invite\Controller;

use addons\invite\library\InviteCode;
use addons\invite\model\Invite;
use app\member\controller\MemberBase;
use think\facade\Cookie;

class Index extends MemberBase
{
    //无需登录的方法,同时也就不需要鉴权了
    protected $noNeedLogin = ['index'];

    //推广首页
    public function init()
    {
        $limit = $this->request->param('limit/d', 10);
        $page  = $this->request->param('page/d', 1);
        if ($this->request->isAjax()) {
            $count = Invite::where(['uid' => $this->auth->id])
                ->order('id DESC')
                ->count();

            $data = Invite::with('invited')
                ->where(['uid' => $this->auth->id])
                ->order('id DESC')
                ->page($page, $limit)
                ->select();
            $result = ["code" => 0, 'count' => $count, 'data' => $data];
            return json($result);
        } else {
            $config   = get_addon_config('invite');
            $userCode = InviteCode::encryptCode($this->auth->id);
            $this->assign('config', $config);
            $this->assign('userCode', $userCode);
            return $this->fetch();
        }

    }

    public function index()
    {
        $id = $this->request->param('userCode/s');
        if ($id) {
            Cookie::set("userCode", $id);
        }
        return $this->fetch();
    }
}
