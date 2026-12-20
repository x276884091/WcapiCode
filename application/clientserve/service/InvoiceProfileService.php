<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | 客户服务 - 用户开票信息服务（多开票信息 CRUD）
// +----------------------------------------------------------------------
namespace app\clientserve\service;

use think\Db;

class InvoiceProfileService
{
    /**
     * 开票信息表名（不含前缀）
     */
    const TABLE = 'clientserve_invoice_profile';

    /**
     * 单用户最多可保存的开票信息条数
     */
    const MAX_PROFILES = 20;

    /**
     * 主体类型映射
     */
    public static function titleTypes()
    {
        return ['personal' => '个人', 'company' => '企业'];
    }

    public static function titleTypeText($value)
    {
        $map = self::titleTypes();
        return isset($map[$value]) ? $map[$value] : (string)$value;
    }

    /**
     * 当前用户全部开票信息（按创建顺序）
     */
    public static function listByUid($uid)
    {
        $uid = (int)$uid;
        if ($uid <= 0) {
            return [];
        }
        return Db::name(self::TABLE)->where('uid', $uid)->order('id', 'asc')->select();
    }

    /**
     * 当前用户开票信息条数
     */
    public static function countByUid($uid)
    {
        return (int)Db::name(self::TABLE)->where('uid', (int)$uid)->count();
    }

    /**
     * 按 id 取当前用户的单条开票信息（归属校验）
     */
    public static function findOwn($uid, $id)
    {
        $uid = (int)$uid;
        $id  = (int)$id;
        if ($uid <= 0 || $id <= 0) {
            return null;
        }
        return Db::name(self::TABLE)->where('id', $id)->where('uid', $uid)->find();
    }

    /**
     * 校验开票信息输入
     * @return array ['ok'=>bool,'msg'=>string,'data'=>array]
     */
    public static function validate($input)
    {
        $titleType = isset($input['title_type']) ? trim((string)$input['title_type']) : '';
        $titleName = isset($input['title_name']) ? trim((string)$input['title_name']) : '';

        if (!in_array($titleType, ['personal', 'company'], true)) {
            return ['ok' => false, 'msg' => '请选择主体类型', 'data' => []];
        }
        if ($titleName === '' || mb_strlen($titleName, 'UTF-8') > 150) {
            return ['ok' => false, 'msg' => '请填写主体全称（不超过 150 字）', 'data' => []];
        }

        $data = [
            'title_type'   => $titleType,
            'title_name'   => $titleName,
            'tax_no'       => '',
            'reg_addr'     => '',
            'reg_tel'      => '',
            'bank_name'    => '',
            'bank_account' => '',
        ];

        if ($titleType === 'company') {
            $taxNo       = isset($input['tax_no']) ? trim((string)$input['tax_no']) : '';
            $regAddr     = isset($input['reg_addr']) ? trim((string)$input['reg_addr']) : '';
            $regTel      = isset($input['reg_tel']) ? trim((string)$input['reg_tel']) : '';
            $bankName    = isset($input['bank_name']) ? trim((string)$input['bank_name']) : '';
            $bankAccount = isset($input['bank_account']) ? trim((string)$input['bank_account']) : '';

            if ($taxNo === '') {
                return ['ok' => false, 'msg' => '企业主体请填写纳税人识别号', 'data' => []];
            }
            if (!preg_match('/^[A-Za-z0-9]{15,20}$/', $taxNo)) {
                return ['ok' => false, 'msg' => '纳税人识别号需为 15~20 位字母或数字', 'data' => []];
            }
            if ($regAddr === '' || mb_strlen($regAddr, 'UTF-8') > 255) {
                return ['ok' => false, 'msg' => '请填写注册地址（不超过 255 字）', 'data' => []];
            }
            if ($regTel === '' || mb_strlen($regTel, 'UTF-8') > 50) {
                return ['ok' => false, 'msg' => '请填写注册电话（不超过 50 字）', 'data' => []];
            }
            if ($bankName === '' || mb_strlen($bankName, 'UTF-8') > 100) {
                return ['ok' => false, 'msg' => '请填写开户银行（不超过 100 字）', 'data' => []];
            }
            if ($bankAccount === '' || mb_strlen($bankAccount, 'UTF-8') > 50) {
                return ['ok' => false, 'msg' => '请填写银行账号（不超过 50 字）', 'data' => []];
            }

            $data['tax_no']       = $taxNo;
            $data['reg_addr']     = $regAddr;
            $data['reg_tel']      = $regTel;
            $data['bank_name']    = $bankName;
            $data['bank_account'] = $bankAccount;
        }

        return ['ok' => true, 'msg' => '', 'data' => $data];
    }

    /**
     * 新增或更新开票信息（$id > 0 为编辑，须归属当前用户）
     * @return array ['ok'=>bool,'msg'=>string,'id'=>int]
     */
    public static function save($uid, $id, array $input)
    {
        $uid = (int)$uid;
        $id  = (int)$id;
        if ($uid <= 0) {
            return ['ok' => false, 'msg' => '请先登录', 'id' => 0];
        }
        $check = self::validate($input);
        if (empty($check['ok'])) {
            return ['ok' => false, 'msg' => $check['msg'], 'id' => 0];
        }
        $now = time();

        if ($id > 0) {
            $row = self::findOwn($uid, $id);
            if (!$row) {
                return ['ok' => false, 'msg' => '开票信息不存在', 'id' => 0];
            }
            $data = $check['data'];
            $data['updatetime'] = $now;
            $saved = Db::name(self::TABLE)->where('id', $id)->where('uid', $uid)->update($data);
            if ($saved === false) {
                return ['ok' => false, 'msg' => '保存失败，请稍后重试', 'id' => 0];
            }
            return ['ok' => true, 'msg' => '开票信息已保存', 'id' => $id];
        }

        if (self::countByUid($uid) >= self::MAX_PROFILES) {
            return ['ok' => false, 'msg' => '最多可保存 ' . self::MAX_PROFILES . ' 条开票信息', 'id' => 0];
        }

        $data = $check['data'];
        $data['uid']        = $uid;
        $data['inputtime']  = $now;
        $data['updatetime'] = $now;
        $newId = Db::name(self::TABLE)->insertGetId($data);
        if (!$newId) {
            return ['ok' => false, 'msg' => '保存失败，请稍后重试', 'id' => 0];
        }
        return ['ok' => true, 'msg' => '开票信息已添加', 'id' => (int)$newId];
    }

    /**
     * 删除开票信息（归属校验）
     * @return array ['ok'=>bool,'msg'=>string]
     */
    public static function delete($uid, $id)
    {
        $uid = (int)$uid;
        $id  = (int)$id;
        if ($id <= 0) {
            return ['ok' => false, 'msg' => '参数错误'];
        }
        $row = self::findOwn($uid, $id);
        if (!$row) {
            return ['ok' => false, 'msg' => '开票信息不存在'];
        }
        Db::name(self::TABLE)->where('id', $id)->where('uid', $uid)->delete();
        return ['ok' => true, 'msg' => '删除成功'];
    }
}
