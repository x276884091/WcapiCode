<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: phpwc
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 公众号参数设置（保存于 yzn_module.setting）
// +----------------------------------------------------------------------
namespace app\wechatgzh\controller;

use app\admin\model\Module as Module_Model;
use app\common\controller\Adminbase;
use app\wechatgzh\library\WeChatFactory;

class Setting extends Adminbase
{
    /**
     * 默认入口（菜单 wechatgzh/setting/index）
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
            $setting['appid']           = isset($setting['appid']) ? trim($setting['appid']) : '';
            $setting['appsecret']       = isset($setting['appsecret']) ? trim($setting['appsecret']) : '';
            $setting['serve_url']       = isset($setting['serve_url']) ? trim($setting['serve_url']) : '';
            $setting['token']           = isset($setting['token']) ? trim($setting['token']) : '';
            $setting['encodingaeskey']  = isset($setting['encodingaeskey']) ? trim($setting['encodingaeskey']) : '';
            $setting['subscribe_reply'] = isset($setting['subscribe_reply']) ? $setting['subscribe_reply'] : '';
            $setting['bind_catids']     = isset($setting['bind_catids']) ? trim($setting['bind_catids']) : '';

            // 简单校验
            if ($setting['appid'] === '' || $setting['appsecret'] === '' || $setting['token'] === '') {
                $this->error('AppID、AppSecret、Token 必填！');
            }
            if ($setting['encodingaeskey'] !== '' && strlen($setting['encodingaeskey']) !== 43) {
                $this->error('EncodingAESKey 长度必须为 43 位！');
            }

            // 合并已有配置（防御性保留，避免表单未含字段被覆盖）
            $row = Module_Model::where(['module' => 'wechatgzh'])->value('setting');
            $existing = $row ? @unserialize($row) : [];
            if (!is_array($existing)) {
                $existing = [];
            }
            $merged = array_merge($existing, $setting);

            $data['setting'] = serialize($merged);
            if (Module_Model::update($data, ['module' => 'wechatgzh'])) {
                WeChatFactory::reset();
                cache('Wechatgzh_Config', null);
                $this->success('保存成功！');
            } else {
                $this->error('保存失败！');
            }
        } else {
            $row     = Module_Model::where(['module' => 'wechatgzh'])->value('setting');
            $setting = $row ? @unserialize($row) : [];
            if (!is_array($setting)) {
                $setting = [];
            }
            // 默认值兜底（从 install/setting.php）
            $defaultFile = APP_PATH . 'wechatgzh/install/setting.php';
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
