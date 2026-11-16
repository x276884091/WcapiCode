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

use addons\invite\model\InviteCode as InviteCodeModel;
use app\addons\util\Adminaddon;
use util\Random;

class Admin extends Adminaddon
{

    protected function initialize()
    {
        parent::initialize();
        $this->modelClass = new InviteCodeModel;
    }

    public function add()
    {
        if ($this->request->isPost()) {
            $data = $this->request->post();
            $rule = [
                'prefix|前缀'         => 'alphaDash',
                'max|使用次数'          => 'require|number|>=:1',
                'expired_time|失效时间' => 'require|date',
                'num|生成数量'          => 'require|number|>=:1',

            ];
            $result = $this->validate($data, $rule);
            if (true !== $result) {
                $this->error($result);
            }
            try {
                for ($i = 1; $i <= $data['num']; $i++) {
                    $data['code'] = $data['prefix'] . date('yd') . Random::alnum(12, '~@#$%^&*(){}[]|') . date('s');
                    $this->modelClass->isUpdate(false)->allowField(['code', 'max', 'expired_time', 'status'])->save($data);
                }
            } catch (\Exception $ex) {
                $this->error($ex->getMessage());
            }
            $this->success("邀请码生成成功！");
        } else {
            return $this->fetch();
        }
    }
}
