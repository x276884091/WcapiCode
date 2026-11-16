<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 后台用户管理
// +----------------------------------------------------------------------
namespace app\admin\model;

use app\admin\service\User;
use think\Model;

class Adminlog extends Model
{
    protected $autoWriteTimestamp = true;
    protected $updateTime = false;

    /**
     * 记录日志
     * @param mixed $message 说明
     * @param  integer $status  状态
     */
    public function record($message, $status = 0)
    {
        // 登录、登出由独立的 yzn_admin_loginlog 记录，不再写入操作日志
        $url = request()->url();
        if (preg_match('#/admin/index/(login|logout)(\.html)?(\?|$)#i', $url)) {
            return true;
        }
        $data = array(
            'uid' => (int) User::instance()->isLogin(),
            'status' => $status,
            'info' => "提示语:{$message}",
            'get' => $url,
            'ip' => request()->ip(),
        );
        return $this->save($data) !== false ? true : false;
    }

}
