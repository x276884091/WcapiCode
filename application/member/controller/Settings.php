<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 用户设置（API设置：主key / 副key 两把平权凭证 + 通用配置）
// +----------------------------------------------------------------------
namespace app\member\controller;

use app\common\library\NotifyHelper;
use app\common\library\OpPasswordHelper;
use think\Db;

class Settings extends MemberBase
{
    use NotifyHelper;
    use OpPasswordHelper;

    /**
     * API设置（主key / 副key / 通用配置 三 Tab）
     *
     * 两把 key 在 API 与 MCP 两个通道上权限等同，区别只在各自独立的开关与 IP 白名单：
     *   主key = appkey  / appkey_enabled / ip_whitelist*
     *   副key = dep_key / dep_enabled    / dep_ip_whitelist*
     *   账号级（两把共用）= api_enabled + adj_api_open，入口在「通用配置」Tab
     *
     *   GET                          展示
     *   POST（无 action）            首次生成主key
     *   POST action=reset_main_key   重置主key（校验操作密码）
     *   POST action=save_main        保存主key 专属配置
     *   POST action=generate_dep_key 生成副key
     *   POST action=reset_dep_key    重置副key（免操作密码，仅前端危险确认）
     *   POST action=save_dep         保存副key 专属配置
     *   POST action=save_common      保存账号级配置
     *   POST action=get_key          AJAX 取真实 key（which=main 校验操作密码，which=dep 免校验）
     *
     * 三个保存 action 刻意分开：各写自己的列，否则两个 Tab 的表单会互相覆盖对方的字段。
     */
    public function appkey()
    {
        $_W = $this->_W;
        $_G = $this->request->param();
        $_P = $this->request->post();
        $uid = $this->auth->id;
        $action = $_P['action'] ?? '';

        // 新生成主key（首次）
        if ($this->request->isPost() && $action === '') {
            $appkey_hs = $this->generateUniqueRandom('appkey', 48);
            $sql_tj = $this->upsertApiRow($uid, ['appkey' => $appkey_hs]);
            if ($sql_tj) {
                $this->success('主key 已生成', 'member/settings/appkey#main');
            } else {
                $this->error('主key 生成失败，请重试');
            }
        }

        // 重置主key（需操作密码）
        if ($this->request->isPost() && $action == 'reset_main_key') {
            $this->assertOpPassword($uid);
            $appkey_hs = $this->generateUniqueRandom('appkey', 48);
            $sql_tj = Db::name('member_api')->where('uid', $uid)->update(['appkey' => $appkey_hs]);
            if ($sql_tj) {
                $cz_time = date('Y-m-d H:i:s');
                $cz_ip   = $this->request->ip();
                $jcwzzt  = url('member/settings/appkey', '', true, true) . '#main';
                $this->emailtz([
                    'uid'      => $uid,
                    'username' => $this->auth->username,
                    'title'    => '主key重置通知-' . config('web_site_jc'),
                    'content'  => "您的主key（appkey）已重置。<br>操作时间：{$cz_time}<br>操作IP：{$cz_ip}<br>如非本人操作，请尽快登录后台查看并联系客服。<br><br><a href='{$jcwzzt}' target='_blank'>点我查看新主key</a>",
                ]);
                $this->gzhtz([
                    'uid'      => $uid,
                    'username' => $this->auth->username,
                    'event'    => '主key重置',
                    'title'    => '主key已重置',
                    'content'  => '如非本人请尽快处理',
                    'url'      => $jcwzzt,
                ]);
                $this->success('主key 重置成功', 'member/settings/appkey#main');
            } else {
                $this->error('主key 重置失败，请重试');
            }
        }

        // 保存主key 专属配置（调用开关 + IP 白名单）
        if ($this->request->isPost() && $action == 'save_main') {
            $this->upsertApiRow($uid, [
                'appkey_enabled'       => $this->request->post('appkey_enabled/d', 1) == 1 ? 1 : 0,
                'ip_whitelist_enabled' => $this->request->post('ip_whitelist_enabled/d', 0) == 1 ? 1 : 0,
                'ip_whitelist'         => $this->readWhitelist('ip_whitelist', '主key'),
            ]);
            $this->success('保存成功', 'member/settings/appkey#main');
        }

        // 保存副key 专属配置（调用开关 + IP 白名单）
        if ($this->request->isPost() && $action == 'save_dep') {
            $this->upsertApiRow($uid, [
                'dep_enabled'               => $this->request->post('dep_enabled/d', 1) == 1 ? 1 : 0,
                'dep_ip_whitelist_enabled'  => $this->request->post('dep_ip_whitelist_enabled/d', 0) == 1 ? 1 : 0,
                'dep_ip_whitelist'          => $this->readWhitelist('dep_ip_whitelist', '副key'),
            ]);
            $this->success('保存成功', 'member/settings/appkey#dep');
        }

        // 保存账号级配置（API 调用总开关 + 自动添加接口，两把 key 共用）
        if ($this->request->isPost() && $action == 'save_common') {
            $this->upsertApiRow($uid, [
                'api_enabled'  => $this->request->post('api_enabled/d', 1) == 1 ? 1 : 0,
                'adj_api_open' => $this->request->post('adj_api_open/d', 0) == 1 ? 1 : 0,
            ]);
            $this->success('保存成功', 'member/settings/appkey#common');
        }

        // ========== 副key 管理 ==========

        // 生成副key（首次，无需操作密码）
        if ($this->request->isPost() && $action == 'generate_dep_key') {
            $depKey = $this->generateUniqueRandom('dep_key', 48);
            $this->upsertApiRow($uid, ['dep_key' => $depKey]);
            $this->success('副key 已生成', 'member/settings/appkey#dep');
        }

        // 重置副key（免操作密码：副key 面向本地/手机等非固定 IP 设备，重置频次高，按用户口径不再卡密码）
        if ($this->request->isPost() && $action == 'reset_dep_key') {
            $depKey = $this->generateUniqueRandom('dep_key', 48);
            Db::name('member_api')->where('uid', $uid)->update(['dep_key' => $depKey]);
            $this->success('副key 已重置', 'member/settings/appkey#dep');
        }

        // 取真实 key（AJAX）
        // 页面源码不携带任何真实凭证：主key 仍需验证操作密码后才下发；
        // 副key 免校验（本接口只按当前登录 uid 查自表，不存在跨账号读取）。
        // 取回后由前端填进输入框并就地拼出 URL / JSON 配置。
        if ($this->request->isPost() && $action == 'get_key') {
            $which = $this->request->post('which', 'main');
            if ($which !== 'dep') {
                $this->assertOpPassword($uid);
            }
            $column = $which === 'dep' ? 'dep_key' : 'appkey';
            $value = Db::name('member_api')->where('uid', $uid)->value($column);
            $this->success('ok', null, ['key' => $value ? (string) $value : '']);
        }

        $dt = Db::name('member_api')->where('uid', $uid)->find();
        if (!$dt) {
            $dt = [
                'appkey' => '', 'appkey_enabled' => 1, 'api_enabled' => 1, 'adj_api_open' => 0,
                'ip_whitelist_enabled' => 0, 'ip_whitelist' => '',
                'dep_key' => '', 'dep_enabled' => 1,
                'dep_ip_whitelist_enabled' => 0, 'dep_ip_whitelist' => '',
            ];
        }

        // 隐藏态掩码（前4+逐位*+后4）：只下发掩码串，真实 key 仍走 get_key 按需下发
        $dt['appkey_mask'] = self::maskKey($dt['appkey'] ?? '');
        $dt['dep_key_mask'] = self::maskKey($dt['dep_key'] ?? '');

        $seo = [
            'title' => "API设置 - 用户中心 - ",
        ];
        $this->assign([
            '_W' => $_W,
            '_G' => $_G,
            'dt' => $dt,
            'SEO' => $seo,
        ]);
        return $this->fetch('/settings/appkey');
    }

    /**
     * /member/apikey 短链路由入口（语义同 appkey()）
     * 单独动作是为了让路由 target 与长链 member/settings/appkey 不同，避免 TP5.1 hasDefinedRoute 把原长链判 404
     */
    public function appkeyAlias()
    {
        return $this->appkey();
    }

    /**
     * 校验操作密码（不通过直接 $this->error 中断）
     * @param int $uid
     * @return void
     */
    protected function assertOpPassword($uid)
    {
        $user = Db::name('member')->where('id', $uid)->find();
        $err = $this->checkOpPassword($this->request->post('op_password'), $user);
        if ($err !== true) {
            $this->error($err);
        }
    }

    /**
     * member_api 行不存在则插入、存在则更新（只写传入的列）
     * @param int   $uid
     * @param array $data
     * @return int 受影响行数
     */
    protected function upsertApiRow($uid, array $data)
    {
        $exists = Db::name('member_api')->where('uid', $uid)->find();
        if ($exists) {
            return Db::name('member_api')->where('uid', $uid)->update($data);
        }
        return Db::name('member_api')->insert(array_merge(['uid' => $uid], $data));
    }

    /**
     * 读取并校验 IP 白名单（支持精确 IP 与 CIDR，双栈）
     *
     * 【旧行为】用 filter_var($ip, FILTER_VALIDATE_IP) 逐行校验，它不接受 CIDR，
     * 用户填 10.0.0.0/8 会被判为格式错误。现改用与鉴权同一份 ip_in_list 解析器。
     * @param string $field POST 字段名
     * @param string $label 错误文案里的归属（主key / 副key）
     * @return string|null 规范化后的文本；空则 null（列保持可空，绝不写空串）
     */
    protected function readWhitelist($field, $label)
    {
        $text = trim((string) $this->request->post($field, ''));
        if ($text === '') {
            return null;
        }
        $bad = ip_whitelist_invalid_lines($text);
        if ($bad) {
            $show = implode('、', array_slice($bad, 0, 5));
            $more = count($bad) > 5 ? ' 等' . count($bad) . '行' : '';
            $this->error($label . ' IP白名单格式错误：' . $show . $more . '（每行一个 IP 或 CIDR 网段）');
        }
        $lines = array_filter(array_map('trim', preg_split('/[\r\n]+/', $text)));
        return implode("\n", $lines);
    }

    /**
     * 隐藏态展示掩码：前4位 + 中间逐位 * + 后4位（如 3e60****5b9c）
     * 长度不足 9 时整体打码，避免首尾重叠泄露；空串返回空串。
     * @param string $key
     * @return string
     */
    protected static function maskKey($key)
    {
        $key = (string) $key;
        $len = strlen($key);
        if ($len === 0) {
            return '';
        }
        if ($len <= 8) {
            return str_repeat('*', $len);
        }
        return substr($key, 0, 4) . str_repeat('*', $len - 8) . substr($key, -4);
    }

    /**
     * 生成唯一随机小写 hex 字符串（主/副key 同规则；UNIQUE 索引 + 碰撞重试，最多 3 次）
     * @param string $column 字段名（appkey / dep_key）
     * @param int    $length 随机字符串长度
     * @return string
     * @throws \Exception
     */
    protected function generateUniqueRandom($column, $length)
    {
        for ($i = 0; $i < 3; $i++) {
            $value = bin2hex(random_bytes((int) ($length / 2)));
            $exists = Db::name('member_api')->where($column, $value)->find();
            if (!$exists) {
                return $value;
            }
        }
        throw new \Exception("{$column} 生成失败，请重试");
    }
}
