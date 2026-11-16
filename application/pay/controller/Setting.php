<?php
namespace app\pay\controller;

use app\admin\model\Module as Module_Model;
use app\common\controller\Adminbase;
use app\pay\library\PayConfig;

/**
 * 支付模块参数设置（保存于 yzn_module.setting）
 */
class Setting extends Adminbase
{
    /**
     * 默认入口
     */
    public function index()
    {
        return $this->setting();
    }

    /**
     * 参数设置
     */
    public function setting()
    {
        if ($this->request->isPost()) {
            $setting = $this->request->post('setting/a');
            // 字段裁剪与默认值
            $setting['epay_domain']      = isset($setting['epay_domain']) ? trim($setting['epay_domain']) : '';
            $setting['epay_pid']         = isset($setting['epay_pid']) ? trim($setting['epay_pid']) : '';
            $setting['epay_key']         = isset($setting['epay_key']) ? trim($setting['epay_key']) : '';
            $setting['epay_type']        = isset($setting['epay_type']) ? trim($setting['epay_type']) : 'mapi';
            // 基础设置：充值返佣开关/比例（百分比 %，原存于 member 模块，已迁入 pay 模块）
            $setting['cz_proportion']    = isset($setting['cz_proportion']) ? intval($setting['cz_proportion']) : 0;
            $setting['sy_proportion']    = isset($setting['sy_proportion']) ? trim($setting['sy_proportion']) : '';
            // checkbox：支持支付方式（数组转逗号分隔字符串）
            $paytypes = isset($setting['support_paytypes']) ? $setting['support_paytypes'] : '';
            $setting['support_paytypes'] = is_array($paytypes) ? implode(',', $paytypes) : trim($paytypes);

            // 支持的货币配置已废弃（项目仅支持点数充值），从提交数据中剔除

            // 简单校验
            if ($setting['epay_domain'] === '' || $setting['epay_pid'] === '' || $setting['epay_key'] === '') {
                $this->error('接口域名、商户PID、商户密钥 必填！');
            }

            // 合并已有配置（防御性保留，避免表单未含字段被覆盖）
            $row = Module_Model::where(['module' => 'pay'])->value('setting');
            $existing = $row ? @unserialize($row) : [];
            if (!is_array($existing)) {
                $existing = [];
            }
            $merged = array_merge($existing, $setting);
            unset($merged['support_currency']); // 废弃字段不保留

            $data['setting'] = serialize($merged);
            if (Module_Model::update($data, ['module' => 'pay'])) {
                PayConfig::reset();
                cache('Pay_Module_Config', null);
                $this->success('保存成功！');
            } else {
                $this->error('保存失败！');
            }
        } else {
            $row     = Module_Model::where(['module' => 'pay'])->value('setting');
            $setting = $row ? @unserialize($row) : [];
            if (!is_array($setting)) {
                $setting = [];
            }
            // 默认值兜底
            $defaultFile = APP_PATH . 'pay/install/setting.php';
            if (is_file($defaultFile)) {
                $default = include $defaultFile;
                if (is_array($default)) {
                    $setting = array_merge($default, $setting);
                }
            }
            $this->assign('setting', $setting);
            return $this->fetch();
        }
    }
}
