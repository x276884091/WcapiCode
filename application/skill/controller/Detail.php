<?php
// +----------------------------------------------------------------------
// | YznCMS [ WE CAN DO IT JUST THINK IT ]
// +----------------------------------------------------------------------
// | Copyright (c) 2016-2026 http://yzncms.com All rights reserved.
// +----------------------------------------------------------------------
// | 前台 - Skill 详情页 / 复制计数上报
// | 左右分栏：左【概述】【prompt】【文件】，右【下载/安装】+【相关推荐】
// | 复制机制沿用现状：页面 data-cmd 持完整载荷（登录+副key），剪贴板客户端写入，
// | /skill/{mark}/copy 仅同源校验+频控后计数，不在响应中回传 key
// +----------------------------------------------------------------------

namespace app\skill\controller;

use app\common\controller\Homebase;
use think\Db;
use app\skill\model\Skill;
use app\skill\model\Classify as ClassifyModel;
use app\skill\service\Package;
use app\skill\service\RateLimit;
use app\getapi\model\GetapiProduct as GetapiModel;

class Detail extends Homebase
{
    // 文件预览上限：超出拒预览（与上游侧 FILE_PREVIEW_MAX_BYTES 同口径）
    const FILE_PREVIEW_MAX = 524288;

    public function detail($mark = '')
    {
        $skill = Skill::where('mark', $mark)->where('status', 1)->find();
        if (!$skill) {
            $this->error404('Skill 未找到或已下架');
        }
        $skillMark = trim((string) ($skill['skill_mark'] ?? ''));
        if ($skillMark === '') {
            $this->error404('技能标识未配置，请联系管理员');
        }

        // 关联接口（related_apis 存 jk_mark 逗号分隔，仅上线接口）
        $relatedApis = [];
        if ($skill['related_apis'] !== '') {
            $marks = array_filter(array_map('trim', explode(',', $skill['related_apis'])));
            if ($marks) {
                $relatedApis = GetapiModel::where('jk_mark', 'in', $marks)->where('status', 1)->select();
            }
        }

        // 包内文件（扁平单版本，SKILL.md / scripts/ 位于 {mark}/ 根目录）：模板文件区已改主从浏览器
        // 懒加载 /skill/{mark}/file，不再消费 skillMd/scriptContent（hasSkillMd 仍用于安装/下载卡片门控），
        // 前两个赋值仅为兼容保留
        $skillMd       = Package::readFile($mark, 'SKILL.md');
        $scriptContent = Package::readFile($mark, 'scripts/main.py');
        $hasSkillMd    = $skillMd !== '';
        $hasScript     = $scriptContent !== '';

        // 副 key 状态：ok=已登录且有可用副key；nodep=登录但未生成；guest=未登录
        // 登录态走 Homebase 的 token 鉴权（$this->auth），cookie('member_id') 不存在
        $uid      = $this->auth->isLogin() ? (int) $this->auth->id : 0;
        $depKey   = '';
        $keyState = 'guest';
        if ($uid > 0) {
            // 副key存于 member_api.dep_key（用户列 uid），与 Settings/getapi 同源；不存在 ApiKey 模型
            $depKey = (string) Db::name('member_api')->where('uid', $uid)->value('dep_key');
            $keyState = $depKey !== '' ? 'ok' : 'nodep';
        }

        // 新提示词格式：请根据 {主域}/install/skillhub.md，安装 @{skill_mark}（対客安装标识）。
        // need_key=1 时追加 Key 行（接口域名已内置于技能包脚本，不再携带）；页面脱敏、data-cmd 完整（仅 ok 态含真 key）
        $guideUrl = 'https://' . config('web_site_xtym') . '/install/skillhub.md';
        $base     = '请根据 ' . $guideUrl . '，安装 @' . $skillMark . '。';
        $cmdMasked = $base;
        $cmdFull   = $base;
        if (intval($skill['need_key']) === 1) {
            $placeholder = '（获取副key后自动填充）';
            $maskedKey   = $keyState === 'ok' ? $this->maskKey($depKey) : $placeholder;
            $fullKey     = $keyState === 'ok' ? $depKey : $placeholder;
            $cmdMasked .= "\nAPI Key：" . $maskedKey;
            $cmdFull   .= "\nAPI Key：" . $fullKey;
        }

        // 兼容工具清单（目录与 /install/skillhub.md 指南同源）。2026-12-02：详情页右栏已去掉「兼容工具」墙，
        // 本变量仅供尚未跟上新版设计的安装镜像模板 application/skill/install/template/pc/skill/detail/detail.html 消费，勿当死代码删除
        $tools = [
            ['name' => 'QClaw',     'desc' => '当前环境 skills 目录放入 {skill_mark}/'],
            ['name' => 'AutoClaw',  'desc' => '当前环境 skills 目录放入 {skill_mark}/'],
            ['name' => 'workbuddy', 'desc' => '~/.workbuddy/skills/{skill_mark}/'],
            ['name' => '豆包工作', 'desc' => '%LOCALAPPDATA%/DoubaoWork/User Data/<profile>/.doubaowork/agent_mode/workspace/.user_skills/{skill_mark}/'],
            ['name' => 'Claude',    'desc' => '~/.claude/skills/{skill_mark}/'],
            ['name' => 'Codex',     'desc' => '~/.codex/skills/{skill_mark}/'],
            ['name' => 'Gemini',    'desc' => '~/.gemini/skills/{skill_mark}/'],
            ['name' => 'Qoder CN', 'desc' => '~/.qoder-cn/skills/{skill_mark}/'],
            ['name' => 'QoderWork CN', 'desc' => '~/.qoderworkcn/skills/{skill_mark}/'],
            ['name' => 'QoderWork', 'desc' => '~/.qoderwork/skills/{skill_mark}/'],
            ['name' => 'OpenClaw',  'desc' => '当前环境 skills 目录放入 {skill_mark}/'],
        ];
        // 占位符替换为対客安装标识，工具墙直接展示可用路径（目录名 = 包内 name = skill_mark）
        foreach ($tools as &$t) {
            $t['desc'] = str_replace('{skill_mark}', $skillMark, $t['desc']);
        }
        unset($t);

        // 当前版本号（真值在 skill_list.version，发布/同步工具写入）
        $skillVersion = trim((string) ($skill['version'] ?? ''));

        // 包文件清单（【文件】Tab 概览用）
        $files = Package::listFiles($mark);

        // 分类行
        $classifyRow = null;
        if ($skill['classify'] !== '') {
            $classifyRow = ClassifyModel::where('mark', $skill['classify'])->where('status', 1)->find();
        }

        // 相关推荐：标签重叠度优先，同分类次之，下载量兜底；最多 6 个
        $related = $this->relatedSkills($skill);

        // 浏览次数 +1
        Skill::where('id', $skill['id'])->setInc('view_count');

        $this->assign('skill', $skill);
        $this->assign('relatedApis', $relatedApis);
        $this->assign('hasSkillMd', $hasSkillMd);
        $this->assign('skillMd', (string) $skillMd);
        $this->assign('hasScript', $hasScript);
        $this->assign('scriptContent', (string) $scriptContent);
        $this->assign('keyState', $keyState);
        $this->assign('cmdMasked', $cmdMasked);
        $this->assign('cmdFull', $cmdFull);
        $this->assign('tools', $tools);
        $this->assign('skillVersion', $skillVersion);
        $this->assign('files', $files);
        $this->assign('classifyRow', $classifyRow);
        $this->assign('related', $related);
        // 公共头部 header_common 读 $SEO（title 后自动拼站点名，此处不重复带）
        $this->assign('SEO', [
            'title'       => $skill['seo_title'] ?: $skill['name'] . ' - Skill 详情',
            'keyword'     => $skill['seo_keywords'],
            'description' => $skill['seo_description'] ?: $skill['description'],
            'canonical_url' => 'https://' . config('web_site_xtym') . '/skill/' . $skill['mark'],
        ]);
        return $this->fetch();
    }

    /**
     * 相关推荐：候选池 60，按 标签重叠*2 + 同分类 计分排序取 6
     */
    protected function relatedSkills($skill)
    {
        $tags  = $skill['tags_arr'];
        $cands = Skill::where('status', 1)
            ->where('id', '<>', $skill['id'])
            ->order('download_count desc, id desc')
            ->limit(60)
            ->select();
        $scored = [];
        foreach ($cands as $c) {
            $overlap  = count(array_intersect($tags, $c['tags_arr']));
            $same     = ($skill['classify'] !== '' && $c['classify'] === $skill['classify']) ? 1 : 0;
            $scored[] = ['row' => $c, 'score' => $overlap * 2 + $same];
        }
        usort($scored, function ($a, $b) {
            if ($a['score'] !== $b['score']) {
                return $b['score'] - $a['score'];
            }
            return intval($b['row']['download_count']) - intval($a['row']['download_count']);
        });
        return array_slice(array_column($scored, 'row'), 0, 6);
    }

    /**
     * 包内文件预览（JSON）：仅允许包 listFiles 清单内的文本文件，
     * 清单外/隐藏文件/二进制/超上限拒绝。频控 IP+mark 60 次/分（点选多个文件属正常浏览）。
     * 响应 data: {path, size, truncated, content}（与上游侧 /skill/{mark}/file 同契约）
     */
    public function file($mark = '')
    {
        $skill = Skill::where('mark', $mark)->where('status', 1)->find();
        if (!$skill) {
            return json(['code' => 1, 'desc' => 'Skill 未找到或已下架']);
        }
        $rel = str_replace('\\', '/', trim((string) $this->request->get('path', '')));
        if ($rel === '' || strpos($rel, '/') === 0) {
            return json(['code' => 1, 'desc' => '文件路径非法']);
        }
        // 逐段拒空段 / . / .. / 隐藏段（任一段以 . 开头）
        foreach (explode('/', $rel) as $seg) {
            if ($seg === '' || $seg === '.' || $seg === '..' || $seg[0] === '.') {
                return json(['code' => 1, 'desc' => '文件路径非法']);
            }
        }
        if (!RateLimit::check('file', $mark)) {
            return json(['code' => 1, 'desc' => '预览过于频繁，请稍后再试']);
        }
        // 白名单 = 包文件清单（与【文件】Tab 同源）：清单外文件一律不可探
        $entry = null;
        foreach (Package::listFiles($mark) as $f) {
            if ($f['rel'] === $rel) {
                $entry = $f;
                break;
            }
        }
        if ($entry === null) {
            return json(['code' => 1, 'desc' => '文件不在技能包清单中']);
        }
        if ($entry['size'] > self::FILE_PREVIEW_MAX) {
            return json(['code' => 1, 'desc' => '文件超过预览大小上限（512KB），请下载 zip 查看']);
        }
        $raw = Package::readFile($mark, $rel);
        if (strpos(substr($raw, 0, 8192), "\x00") !== false) {
            return json(['code' => 1, 'desc' => '二进制文件暂不支持在线预览，请下载 zip 查看']);
        }
        $truncated = strlen($raw) > self::FILE_PREVIEW_MAX;
        $content = $truncated ? substr($raw, 0, self::FILE_PREVIEW_MAX) : $raw;
        // 非 UTF-8 字节（GBK 等）转码兼容前端 JSON，与 Python 侧 errors=replace 同旨
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'GBK');
        }
        return json(['code' => 0, 'desc' => 'ok', 'data' => [
            'path'      => $rel,
            'size'      => $entry['size'],
            'truncated' => $truncated,
            'content'   => $content,
        ]]);
    }

    /**
     * 复制计数上报（fire-and-forget）：仅计数，不回传 key
     * 闸门：Referer/Origin 同源（CSRF）+ 频控 30 次/分钟；登录态不强制（游客复制占位指令也计数）
     */
    public function copy($mark = '')
    {
        if (!$this->request->isPost()) {
            return json(['code' => 1, 'desc' => '非法请求']);
        }
        $ref    = (string) $this->request->server('HTTP_REFERER', '');
        $origin = (string) $this->request->server('HTTP_ORIGIN', '');
        $host   = (string) $this->request->host();
        $sameOrigin = function ($url) use ($host) {
            if ($url === '') {
                return false;
            }
            $h = parse_url($url, PHP_URL_HOST);
            return $h !== null && strcasecmp($h, $host) === 0;
        };
        if (!$sameOrigin($origin) && !$sameOrigin($ref)) {
            return json(['code' => 1, 'desc' => '来源校验失败']);
        }
        if (!preg_match('/^[a-z][a-z0-9-]*$/', $mark)) {
            return json(['code' => 1, 'desc' => '参数非法']);
        }
        $uid = $this->auth->isLogin() ? (int) $this->auth->id : 0;
        if (!RateLimit::check('copy', $uid > 0 ? (string) $uid : $this->request->ip())) {
            return json(['code' => 1, 'desc' => '操作过于频繁，请稍后再试']);
        }
        $skill = Skill::where('mark', $mark)->where('status', 1)->find();
        if (!$skill) {
            return json(['code' => 1, 'desc' => 'Skill 未找到或已下架']);
        }
        Skill::where('id', $skill['id'])->setInc('copy_count');
        return json(['code' => 0, 'desc' => 'ok']);
    }

    /**
     * Key 脱敏：保留前4后4，中间 ****
     */
    protected function maskKey($key)
    {
        $key = (string) $key;
        if (strlen($key) <= 8) {
            return '****';
        }
        return substr($key, 0, 4) . '****' . substr($key, -4);
    }
}