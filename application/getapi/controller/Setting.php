<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 模块设置（后台）
// +----------------------------------------------------------------------
namespace app\getapi\controller;

use app\common\controller\Adminbase;
use app\getapi\model\GetapiSetting as SettingModel;

class Setting extends Adminbase
{
    /**
     * 无需鉴权的方法（但需登录）：明文查看 AppKey
     */
    protected $noNeedRight = ['revealAppkey'];

    /**
     * 设置首页（分组 Tab）
     */
    public function index()
    {
        if ($this->request->isPost()) {
            // 参考 member/setting 标准做法：用 setting/a 读取数组
            $setting = $this->request->post('setting/a');
            if (is_array($setting)) {
                // 掩码回显值（含 *）不是用户新输入，直接剔除，避免加密后覆盖真实密钥
                if (isset($setting['wcpython_appkey']) && strpos((string) $setting['wcpython_appkey'], '*') !== false) {
                    unset($setting['wcpython_appkey']);
                }
                SettingModel::saveAll2($setting);
            }
            $this->success('保存成功');
        }
        // 读取所有设置（同 transfer 模块：一次加载全部，模板硬编码表单）
        $list = SettingModel::order('listorder asc')->select();
        $setting = [];
        foreach ($list as $item) {
            // password 类型回显掩码值（前4****后4），保存时原样回传则不覆盖真实值
            $setting[$item['name']] = ($item['type'] === 'password' && $item['value'] !== '')
                ? $this->maskValue(SettingModel::decrypt($item['value']))
                : $item['value'];
        }
        $this->assign([
            'setting' => $setting,
        ]);
        return $this->fetch();
    }

    /**
     * 查看 AppKey 明文（需后台登录态，由页面「显示全部」按钮调用）
     */
    public function revealAppkey()
    {
        $all   = SettingModel::column('value', 'name');
        $value = isset($all['wcpython_appkey']) ? (string) $all['wcpython_appkey'] : '';
        $this->success('', null, ['appkey' => $value !== '' ? SettingModel::decrypt($value) : '']);
    }

    /**
     * 敏感值掩码：保留首尾各 4 位，中间以 * 代替
     * @param string $value 明文
     * @return string
     */
    private function maskValue($value)
    {
        $len = mb_strlen($value, 'UTF-8');
        if ($len <= 4) {
            return mb_substr($value, 0, 1, 'UTF-8') . str_repeat('*', $len - 1);
        }
        if ($len <= 8) {
            return mb_substr($value, 0, 4, 'UTF-8') . str_repeat('*', $len - 4);
        }
        return mb_substr($value, 0, 4, 'UTF-8') . str_repeat('*', $len - 8) . mb_substr($value, -4, null, 'UTF-8');
    }

    /**
     * 静态方法：读取设置（供其他模块调用）
     */
    public static function get($key, $default = null)
    {
        return SettingModel::get($key, $default);
    }
}
