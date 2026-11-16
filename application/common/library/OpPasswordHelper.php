<?php
/**
 * 操作密码校验 trait
 * --------------------------------------------------------------------
 * 用途：订单退款、重置 API 密钥等危险操作的二次校验
 *
 * 使用方式：
 *   use app\common\library\OpPasswordHelper;
 *
 *   class XxxController extends ...
 *   {
 *       use OpPasswordHelper;
 *
 *       public function refund()
 *       {
 *           $opPwd    = $this->request->post('op_password');
 *           $userinfo = Member_Model::get($this->auth->id);
 *           $err      = $this->checkOpPassword($opPwd, $userinfo);
 *           if ($err !== true) {
 *               $this->error($err);
 *           }
 *           // ... 后续危险操作
 *       }
 *   }
 *
 * 策略（已与产品确认）：
 *   - 未设置操作密码（兼容旧账号）→ 跳过校验，直接放行
 *   - 已设置且输入为空    → 提示"请输入操作密码"
 *   - 已设置且格式不合法  → 提示"操作密码必须是6位纯数字"
 *   - 已设置且校验不通过  → 提示"操作密码错误"
 *
 * 加密算法：encrypt_password($pwd, $salt) 与登录密码一致（md5(pwd + salt)）
 *
 * 通知建议：业务方在校验通过执行危险操作后，可再追加一次 emailtz/gzhtz 记录该次危险操作。
 */

namespace app\common\library;

trait OpPasswordHelper
{
    /**
     * 校验操作密码
     *
     * @param string|null  $input    用户输入的操作密码
     * @param object|array $userinfo 商户记录（必须含 op_password / op_encrypt 字段）
     * @return true|string           通过返回 true；未通过返回错误文案（业务侧自行 $this->error($err)）
     */
    protected function checkOpPassword($input, $userinfo)
    {
        if (empty($userinfo)) {
            return '用户信息不存在';
        }
        // 兼容数组 / 对象 两种形态
        if (is_array($userinfo)) {
            $opPwd = isset($userinfo['op_password']) ? (string)$userinfo['op_password'] : '';
            $opEnc = isset($userinfo['op_encrypt'])  ? (string)$userinfo['op_encrypt']  : '';
        } else {
            $opPwd = isset($userinfo->op_password) ? (string)$userinfo->op_password : '';
            $opEnc = isset($userinfo->op_encrypt)  ? (string)$userinfo->op_encrypt  : '';
        }

        // 未设置操作密码：跳过校验（兼容旧账号策略）
        if ($opPwd === '') {
            return true;
        }

        $input = (string)$input;
        if ($input === '') {
            return '请输入操作密码';
        }
        if (!preg_match('/^\d{6}$/', $input)) {
            return '操作密码必须是6位纯数字';
        }
        if (encrypt_password($input, $opEnc) !== $opPwd) {
            return '操作密码错误';
        }
        return true;
    }


}
