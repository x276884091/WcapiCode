<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// +----------------------------------------------------------------------
// | Author: phpwc
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 公众号自定义菜单管理
// | 保存：menu_buttons JSON 字段写入 yzn_wechatgzh_menu 独立表
// | 接口：
// |   index    GET  入口页面，渲染已保存草稿
// |   save     POST 保存草稿（不发布）
// |   publish  POST 保存草稿 + 调微信 cgi-bin/menu/create 发布
// |   pull     GET  从微信拉取当前已发布菜单（cgi-bin/get_current_selfmenu_info）
// |   remove   POST 删除微信端菜单（cgi-bin/menu/delete）
// +----------------------------------------------------------------------
namespace app\wechatgzh\controller;

use app\admin\model\Module as Module_Model;
use app\common\controller\Adminbase;
use app\wechatgzh\library\WeChatFactory;
use think\Db;

class Menu extends Adminbase
{
    /** 菜单表名 */
    const MENU_TABLE = 'wechatgzh_menu';

    /**
     * 入口
     */
    public function index()
    {
        $setting = $this->readSetting();
        $buttons = $this->readButtons();
        $this->assign('buttonsJson', json_encode($buttons, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->assign('isReady', WeChatFactory::isReady());
        $gzhName = '';
        if (!empty($setting['name'])) {
            $gzhName = $setting['name'];
        }
        $this->assign('gzhNameJson', json_encode($gzhName, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $this->fetch();
    }

    /**
     * 保存草稿（仅落库，不调微信接口）
     */
    public function save()
    {
        if (!$this->request->isPost()) {
            $this->error('请使用 POST');
        }
        $buttons = $this->parseButtons();
        if (is_string($buttons)) {
            $this->error($buttons); // 错误信息
        }
        $this->writeButtons($buttons);
        $this->success('草稿已保存');
    }

    /**
     * 保存 + 发布到微信
     */
    public function publish()
    {
        if (!$this->request->isPost()) {
            $this->error('请使用 POST');
        }
        if (!WeChatFactory::isReady()) {
            $this->error('请先在「参数设置」中填写 AppID/AppSecret/Token');
        }
        $buttons = $this->parseButtons();
        if (is_string($buttons)) {
            $this->error($buttons);
        }
        if (empty($buttons)) {
            $this->error('至少需要一个一级菜单');
        }
        try {
            $app = WeChatFactory::app();
            // EasyWeChat 4.x: $app->menu->create($buttons)
            $resp = $app->menu->create($buttons);
            $resp = is_array($resp) ? $resp : (array) $resp;
            if (isset($resp['errcode']) && intval($resp['errcode']) !== 0) {
                $this->error('微信返回失败：' . (isset($resp['errmsg']) ? $resp['errmsg'] : 'errcode=' . $resp['errcode']));
            }
            // 微信返回成功才写草稿
            $this->writeButtons($buttons);
            $this->success('已发布到微信，约 24 小时内对未关注者生效，关注者重新进入公众号即可生效');
        } catch (\think\exception\HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->error('发布失败：' . $e->getMessage());
        }
    }

    /**
     * 从微信拉取当前已发布菜单（用作初始化或重置草稿）
     * 接口：cgi-bin/get_current_selfmenu_info
     * 注意：不能名为 fetch，会与 think\Controller::fetch() 冲突。
     */
    public function pull()
    {
        if (!WeChatFactory::isReady()) {
            return json(['code' => 1, 'msg' => '请先在「参数设置」中填写参数']);
        }
        try {
            $app  = WeChatFactory::app();
            $resp = $app->menu->list();
            $resp = is_array($resp) ? $resp : (array) $resp;
            // 未发布过菜单时微信返回 errcode=46003（menu no exist），
            // 这种情况视为「空菜单」不报错。
            if (isset($resp['errcode']) && intval($resp['errcode']) === 46003) {
                return json([
                    'code'    => 0,
                    'is_open' => 0,
                    'buttons' => [],
                ]);
            }
            if (isset($resp['errcode']) && intval($resp['errcode']) !== 0) {
                return json(['code' => 1, 'msg' => isset($resp['errmsg']) ? $resp['errmsg'] : 'errcode=' . $resp['errcode']]);
            }
            // get_current_selfmenu_info 返回结构：
            // { is_menu_open:1, selfmenu_info: { button: [...] } }
            $buttons = [];
            if (isset($resp['selfmenu_info']['button']) && is_array($resp['selfmenu_info']['button'])) {
                $buttons = $this->normalizeFetched($resp['selfmenu_info']['button']);
            }
            return json([
                'code'    => 0,
                'is_open' => isset($resp['is_menu_open']) ? intval($resp['is_menu_open']) : 0,
                'buttons' => $buttons,
            ]);
        } catch (\Exception $e) {
            return json(['code' => 1, 'msg' => $e->getMessage()]);
        }
    }

    /**
     * 删除微信端菜单
     */
    public function remove()
    {
        if (!$this->request->isPost()) {
            $this->error('请使用 POST');
        }
        if (!WeChatFactory::isReady()) {
            $this->error('请先在「参数设置」中填写参数');
        }
        try {
            $app  = WeChatFactory::app();
            $resp = $app->menu->delete();
            $resp = is_array($resp) ? $resp : (array) $resp;
            if (isset($resp['errcode']) && intval($resp['errcode']) !== 0) {
                $this->error('微信返回失败：' . (isset($resp['errmsg']) ? $resp['errmsg'] : 'errcode=' . $resp['errcode']));
            }
            $this->success('已删除微信端菜单');
        } catch (\think\exception\HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->error('删除失败：' . $e->getMessage());
        }
    }

    // -------------------------------------------------------------- helpers

    /**
     * 读取 yzn_module.setting（已反序列化，仅用于获取公众号名称等参数）
     */
    protected function readSetting()
    {
        $row = Module_Model::where(['module' => 'wechatgzh'])->value('setting');
        $s   = $row ? @unserialize($row) : [];
        return is_array($s) ? $s : [];
    }

    /**
     * 从独立表读取菜单草稿
     */
    protected function readButtons()
    {
        $row = Db::name(self::MENU_TABLE)->where('id', 1)->value('buttons');
        if (empty($row)) {
            return [];
        }
        $arr = json_decode($row, true);
        return is_array($arr) ? $arr : [];
    }

    /**
     * 写回菜单草稿到独立表
     */
    protected function writeButtons(array $buttons)
    {
        $data = [
            'buttons'    => json_encode($buttons, JSON_UNESCAPED_UNICODE),
            'updatetime' => time(),
        ];
        $exists = Db::name(self::MENU_TABLE)->where('id', 1)->find();
        if ($exists) {
            Db::name(self::MENU_TABLE)->where('id', 1)->update($data);
        } else {
            $data['id'] = 1;
            $data['inputtime'] = time();
            Db::name(self::MENU_TABLE)->insert($data);
        }
    }

    /**
     * 解析前端提交的 buttons（JSON 字符串），同时做合法性校验
     * @return array|string 成功返回 buttons 数组，失败返回错误信息字符串
     */
    protected function parseButtons()
    {
        $raw = $this->request->post('buttons', '');
        if ($raw === '' || $raw === null) {
            return [];
        }
        $arr = json_decode($raw, true);
        if (!is_array($arr)) {
            return '菜单数据格式错误';
        }
        if (count($arr) > 3) {
            return '最多 3 个一级菜单';
        }
        $clean = [];
        foreach ($arr as $idx => $b) {
            $err = $this->validateButton($b, true, '一级菜单#' . ($idx + 1));
            if ($err !== true) {
                return $err;
            }
            $item = $this->normalizeButton($b, true);
            if (!empty($b['sub_button']) && is_array($b['sub_button'])) {
                if (count($b['sub_button']) > 5) {
                    return '一级菜单#' . ($idx + 1) . ' 的子菜单最多 5 个';
                }
                $subs = [];
                foreach ($b['sub_button'] as $j => $sb) {
                    $err = $this->validateButton($sb, false, '一级菜单#' . ($idx + 1) . ' 子菜单#' . ($j + 1));
                    if ($err !== true) {
                        return $err;
                    }
                    $subs[] = $this->normalizeButton($sb, false);
                }
                // 有子菜单时，一级菜单不能带跳转字段（按微信规范处理）
                $item = ['name' => $item['name'], 'sub_button' => $subs];
            }
            $clean[] = $item;
        }
        return $clean;
    }

    /**
     * 校验一个按钮
     * @return true|string
     */
    protected function validateButton($b, $isTop, $label)
    {
        if (empty($b['name'])) {
            return $label . ' 名称不能为空';
        }
        $nameLen = mb_strlen($b['name'], 'UTF-8');
        if ($isTop && $nameLen > 4) {
            return $label . ' 名称不能超过 4 个字';
        }
        if (!$isTop && $nameLen > 8) {
            return $label . ' 名称不能超过 8 个字';
        }
        // 顶级菜单有子菜单时，type 可以为空
        if ($isTop && !empty($b['sub_button']) && is_array($b['sub_button'])) {
            return true;
        }
        $type = isset($b['type']) ? $b['type'] : '';
        if ($type === '') {
            return $label . ' 必须选择跳转方式';
        }
        switch ($type) {
            case 'view':
                if (empty($b['url'])) {
                    return $label . ' 跳转网页需要填写 URL';
                }
                if (!preg_match('#^https?://#i', $b['url'])) {
                    return $label . ' URL 必须以 http:// 或 https:// 开头';
                }
                break;
            case 'click':
            case 'scancode_push':
            case 'scancode_waitmsg':
            case 'pic_sysphoto':
            case 'pic_photo_or_album':
            case 'pic_weixin':
            case 'location_select':
                if (empty($b['key'])) {
                    return $label . ' 需要填写 KEY（事件标识）';
                }
                if (strlen($b['key']) > 128) {
                    return $label . ' KEY 长度不能超过 128 字节';
                }
                break;
            case 'miniprogram':
                if (empty($b['url']) || empty($b['appid']) || empty($b['pagepath'])) {
                    return $label . ' 小程序需要填写 URL（备用网页）/ AppID / 页面路径';
                }
                break;
            default:
                return $label . ' 跳转方式无效：' . $type;
        }
        return true;
    }

    /**
     * 取出按钮的合法字段（剔除空值，按 type 决定要哪些字段）
     */
    protected function normalizeButton($b, $isTop)
    {
        $type = isset($b['type']) ? $b['type'] : '';
        $out  = ['name' => $b['name']];
        if ($type === '') {
            return $out;
        }
        $out['type'] = $type;
        switch ($type) {
            case 'view':
                $out['url'] = $b['url'];
                break;
            case 'miniprogram':
                $out['url']      = $b['url'];
                $out['appid']    = $b['appid'];
                $out['pagepath'] = $b['pagepath'];
                break;
            default:
                $out['key'] = $b['key'];
        }
        return $out;
    }

    /**
     * 把微信 selfmenu_info 的奇怪结构标准化成草稿 buttons
     * selfmenu_info 子菜单格式：{ list: { button: [...] } }
     */
    protected function normalizeFetched(array $buttons)
    {
        $out = [];
        foreach ($buttons as $b) {
            $item = ['name' => isset($b['name']) ? $b['name'] : ''];
            if (isset($b['sub_button']['list']) && is_array($b['sub_button']['list'])) {
                $subs = [];
                foreach ($b['sub_button']['list'] as $sb) {
                    $subs[] = $this->extractFetched($sb);
                }
                $item['sub_button'] = $subs;
            } else {
                $item = array_merge($item, $this->extractFetched($b, false));
            }
            $out[] = $item;
        }
        return $out;
    }

    /**
     * 提取 selfmenu_info 中单个按钮的可用字段
     */
    protected function extractFetched($b, $withName = true)
    {
        $out = $withName ? ['name' => isset($b['name']) ? $b['name'] : ''] : [];
        $type = isset($b['type']) ? $b['type'] : '';
        if ($type === '') {
            return $out;
        }
        $out['type'] = $type;
        if ($type === 'view') {
            $out['url'] = isset($b['url']) ? $b['url'] : '';
        } elseif ($type === 'miniprogram') {
            $out['url']      = isset($b['url']) ? $b['url'] : '';
            $out['appid']    = isset($b['appid']) ? $b['appid'] : '';
            $out['pagepath'] = isset($b['pagepath']) ? $b['pagepath'] : '';
        } else {
            $out['key'] = isset($b['key']) ? $b['key'] : '';
        }
        return $out;
    }
}
