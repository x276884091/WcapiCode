<?php
namespace app\member\controller;

use app\common\library\Mask;
use app\common\library\Sms;
use app\member\service\Blacklist;
use addons\wcjuiheapi\library\Facade;
use think\Db;
use util\Form;

/**
 * 实名认证（免费，身份证/营业执照 OCR + 手机三要素自动认证）
 */
class Realname extends MemberBase
{
    protected $noNeedLogin = [];

    protected function initialize()
    {
        parent::initialize();
    }

    /**
     * 实名认证页面
     */
    public function index()
    {
        $uid = $this->auth->id;
        $record = Db::name('member_realname')->where('uid', $uid)->find();

        // ischeck_shiming 快捷标志映射
        $statusMap = ['pass' => 9, 'submit' => 1, 'fail' => 4, 'not' => 0];
        $statusCode = isset($record['status']) && isset($statusMap[$record['status']])
            ? $statusMap[$record['status']] : 0;

        // 上传组件 HTML
        $legalPhotoHtml = Form::images('legal_photo', 'legal_photo', isset($record['legal_photo']) ? $record['legal_photo'] : '');
        $bodyPhotoHtml  = Form::images('body_photo', 'body_photo', isset($record['body_photo']) ? $record['body_photo'] : '');

        // 展示用脱敏值：已认证信息只给部分字符，完整值仅保留在 record 里供失败重填表单使用
        $legalNameMasked = Mask::name(isset($record['legal_name']) ? $record['legal_name'] : '');
        $legalIdMasked   = Mask::idNumber(isset($record['legal_id']) ? $record['legal_id'] : '');
        $mobileMasked    = Mask::mobile(isset($record['mobile']) ? $record['mobile'] : '');

        $this->assign('SEO', SEO('实名认证', '实名认证', '实名认证'));
        $this->assign([
            '_W'     => $this->_W,
            'record' => $record,
            'legalNameMasked' => $legalNameMasked,
            'legalIdMasked'   => $legalIdMasked,
            'mobileMasked'    => $mobileMasked,
            'statusCode' => $statusCode,
            'legalPhotoHtml' => $legalPhotoHtml,
            'bodyPhotoHtml'  => $bodyPhotoHtml,
        ]);
        return $this->fetch('/realname');
    }

    /**
     * 发送短信验证码
     */
    public function sms()
    {
        $mobile = $this->request->post('mobile', '');
        if (!preg_match('/^1\d{10}$/', $mobile)) {
            $this->error('手机号格式不正确');
        }
        if (Blacklist::isMobileBlocked($mobile)) {
            $this->error('该手机号已被列入黑名单，禁止使用');
        }
        $result = Sms::send($mobile, null, 'realname');
        if ($result) {
            $this->success('验证码已发送');
        } else {
            $this->error('验证码发送失败，请稍后重试');
        }
    }

    /**
     * OCR 识别（身份证/营业执照）
     */
    public function ocr()
    {
        $fileUrl   = $this->request->post('file_url', '');
        $bodyType  = $this->request->post('body_type', '0');
        $photoType = $this->request->post('photo_type', ''); // legal_photo 或 body_photo

        if (empty($fileUrl)) {
            $this->error('请先上传图片');
        }

        if ($bodyType == '1' && $photoType == 'body_photo') {
            // 营业执照 OCR
            $json = Facade::codeimg_yyzz($fileUrl);
            $res  = json_decode($json, true);
            if (!isset($res['code']) || $res['code'] != 0) {
                $this->error('营业执照识别失败：' . (isset($res['desc']) ? $res['desc'] : '未知错误'));
            }
            $this->success('识别成功', null, [
                'company_name' => isset($res['data']['company_name']) ? $res['data']['company_name'] : '',
                'credit_code'  => isset($res['data']['credit_code']) ? $res['data']['credit_code'] : '',
            ]);
        } else {
            // 身份证 OCR（正面）
            $json = Facade::codeimg_sfz($fileUrl, 'front');
            $res  = json_decode($json, true);
            if (!isset($res['code']) || $res['code'] != 0) {
                $this->error('身份证识别失败：' . (isset($res['desc']) ? $res['desc'] : '未知错误'));
            }
            $this->success('识别成功', null, [
                'name'      => isset($res['data']['name']) ? $res['data']['name'] : '',
                'id_number' => isset($res['data']['id_number']) ? $res['data']['id_number'] : '',
            ]);
        }
    }

    /**
     * 提交实名认证
     */
    public function submit()
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式错误');
        }

        $uid = $this->auth->id;
        $username = $this->auth->username;

        // 查当前记录
        $record = Db::name('member_realname')->where('uid', $uid)->find();

        // 已通过或已提交不允许重复提交
        if ($record && in_array($record['status'], ['pass', 'submit'])) {
            $this->error('当前状态不允许重新提交');
        }

        // 收集参数
        $bodyType    = intval($this->request->post('body_type', 0));
        $bodyName    = trim($this->request->post('body_name', ''));
        $bodyId      = trim($this->request->post('body_id', ''));
        $bodyPhoto   = trim($this->request->post('body_photo', ''));
        $legalName   = trim($this->request->post('legal_name', ''));
        $legalId     = trim($this->request->post('legal_id', ''));
        $legalPhoto  = trim($this->request->post('legal_photo', ''));
        $mobile      = trim($this->request->post('mobile', ''));
        $smsCode     = trim($this->request->post('sms_code', ''));

        // 校验必填
        if (empty($legalName)) {
            $this->error('请填写姓名');
        }
        if (!preg_match('/^\d{17}[\dXx]$/', $legalId)) {
            $this->error('身份证号格式不正确');
        }
        if (!preg_match('/^1\d{10}$/', $mobile)) {
            $this->error('手机号格式不正确');
        }
        if (empty($smsCode)) {
            $this->error('请填写短信验证码');
        }

        // 黑名单校验：手机号 / 身份证号码 / 企业识别号
        if (Blacklist::isMobileBlocked($mobile)) {
            $this->error('该手机号已被列入黑名单，禁止提交');
        }
        if (Blacklist::isIdCardBlocked($legalId)) {
            $this->error('该身份证号码已被列入黑名单，禁止提交');
        }
        if (!empty($bodyId) && Blacklist::isLicenseCodeBlocked($bodyId)) {
            $this->error('该企业识别号已被列入黑名单，禁止提交');
        }

        // 校验短信验证码
        if (!Sms::check($mobile, $smsCode, 'realname')) {
            $this->error('短信验证码错误或已过期');
        }

        // 企业主体额外校验
        if ($bodyType == 1) {
            if (empty($bodyName)) {
                $this->error('请填写企业名称');
            }
            if (empty($bodyId)) {
                $this->error('请填写统一社会信用代码');
            }
        }

        $now = time();
        $data = [
            'uid'         => $uid,
            'username'    => $username,
            'body_type'   => $bodyType,
            'body_name'   => $bodyName,
            'body_id'     => $bodyId,
            'body_photo'  => $bodyPhoto,
            'legal_name'  => $legalName,
            'legal_id'    => $legalId,
            'legal_photo' => $legalPhoto,
            'mobile'      => $mobile,
            'status'      => 'submit',
            'status_msg'  => '',
            'updated_at'  => $now,
        ];

        // 落库
        if ($record && $record['id']) {
            Db::name('member_realname')->where('id', $record['id'])->update($data);
        } else {
            $data['created_at'] = $now;
            Db::name('member_realname')->insertGetId($data);
        }

        // 调用三要素验证
        $verifyJson = Facade::verifyrealname($legalName, $legalId, $mobile);
        $verifyRes  = json_decode($verifyJson, true);

        $aurealnameResult = $verifyJson; // 完整结果存库

        if (isset($verifyRes['code']) && $verifyRes['code'] == 0
            && isset($verifyRes['data']['result']) && $verifyRes['data']['result'] === '0') {
            // 认证通过
            Db::name('member_realname')->where('uid', $uid)->update([
                'status'             => 'pass',
                'status_msg'         => '',
                'aurealname_result'  => $aurealnameResult,
                'updated_at'         => $now,
            ]);
            Db::name('member')->where('id', $uid)->update(['ischeck_shiming' => 9]);

            // 回填 member.mobile（原为空时）
            $memberMobile = Db::name('member')->where('id', $uid)->value('mobile');
            if (empty($memberMobile)) {
                Db::name('member')->where('id', $uid)->update(['mobile' => $mobile]);
            }

            $this->success('实名认证通过', '/member/realname/index');
        } else {
            // 认证失败
            $failMsg = '三要素验证未通过';
            if (isset($verifyRes['data']['desc']) && $verifyRes['data']['desc']) {
                $failMsg = $verifyRes['data']['desc'];
            } elseif (isset($verifyRes['desc']) && $verifyRes['desc']) {
                $failMsg = $verifyRes['desc'];
            }
            Db::name('member_realname')->where('uid', $uid)->update([
                'status'             => 'fail',
                'status_msg'         => $failMsg,
                'aurealname_result'  => $aurealnameResult,
                'updated_at'         => $now,
            ]);
            Db::name('member')->where('id', $uid)->update(['ischeck_shiming' => 4]);
            $this->error('实名认证未通过：' . $failMsg);
        }
    }
}
