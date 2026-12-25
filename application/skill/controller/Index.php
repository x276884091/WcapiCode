<?php
// +----------------------------------------------------------------------
// | YznCMS [ WE CAN DO IT JUST THINK IT ]
// +----------------------------------------------------------------------
// | Copyright (c) 2016-2026 http://yzncms.com All rights reserved.
// +----------------------------------------------------------------------
// | 前台 - Skill 大厅列表 / 动态整目录打包下载 / 安装指南
// | 包目录 application/skill/script/{mark}/（扁平单版本，SKILL.md 必需，scripts/ 等附属文件一并打包）
// +----------------------------------------------------------------------

namespace app\skill\controller;

use app\common\controller\Homebase;
use app\skill\model\Skill;
use app\skill\model\Classify as ClassifyModel;
use app\skill\service\Package;
use app\skill\service\RateLimit;

class Index extends Homebase
{
    /**
     * Skill 大厅列表页（搜索 + 分类/排序/KEY 筛选，分页 12/页）
     * 列表模板参照 getapi 市场页（market-* 视觉语言）
     */
    public function index()
    {
        $kw       = trim((string) $this->request->get('kw', ''));
        $classify = trim((string) $this->request->get('classify', ''));
        $sort     = (string) $this->request->get('sort', '');
        $key      = (string) $this->request->get('key', '');
        if (!in_array($sort, ['', 'download', 'new'], true)) {
            $sort = '';
        }
        if (!in_array($key, ['', '0', '1'], true)) {
            $key = '';
        }

        // 分类列表与技能总数（筛选栏 / 横幅文案），缓存 300s
        $meta = cache('front:skill:meta');
        if (!is_array($meta)) {
            $classifyList = [];
            foreach (ClassifyModel::where('status', 1)->order('listorder asc, id asc')->select() as $c) {
                $classifyList[] = $c->getData();
            }
            $meta = [
                'classifyList' => $classifyList,
                'total'        => (int) Skill::where('status', 1)->count(),
            ];
            cache('front:skill:meta', $meta, 300);
        }

        // 纯索引数组条件（勿与 ['status'=>1] 关联式混用：TP5.1 混合数组会丢字段名致 SQL 1064）
        $where = [['status', '=', 1]];
        if ($kw !== '') {
            // 搜索范围：名称/SEO标题/标识/対客标识（不含简介，避免无关命中）
            $where[] = ['name|seo_title|mark|skill_mark', 'like', '%' . $kw . '%'];
        }
        if ($classify !== '') {
            $where[] = ['classify', '=', $classify];
        }
        if ($key !== '') {
            $where[] = ['need_key', '=', (int) $key];
        }
        // 综合=排序值倒序；下载量/最近上新独立排序
        $order = 'listorder desc, id desc';
        if ($sort === 'download') {
            $order = 'download_count desc, id desc';
        } elseif ($sort === 'new') {
            $order = 'id desc';
        }

        // 列表页缓存 300s：按 页码/分类/KEY/排序 分键，带关键词不缓存
        $page        = max(1, (int) $this->request->get('page/d', 1));
        $queryParams = $this->request->get();
        $cacheable   = ($kw === '');
        $cacheKey    = 'front:skill:list:' . $page . ':' . $classify . ':' . $key . ':' . $sort;
        $cached      = $cacheable ? cache($cacheKey) : false;
        if (!is_array($cached)) {
            $list = Skill::where($where)
                ->order($order)
                ->paginate(12, false, ['query' => $queryParams]);
            $rows = [];
            foreach ($list->items() as $item) {
                // 只存模板展示字段（skill_md/script_content/content 等 mediumtext 不进缓存）
                $row  = $item->getData();
                $tags = isset($row['tags']) ? (string) $row['tags'] : '';
                $rows[] = [
                    'id'             => $row['id'],
                    'name'           => $row['name'],
                    'mark'           => $row['mark'],
                    'skill_mark'     => $row['skill_mark'],
                    'description'    => $row['description'],
                    'icon'           => $row['icon'],
                    'need_key'       => $row['need_key'],
                    'tags_arr'       => array_values(array_filter(array_map('trim', explode(',', $tags)), 'strlen')),
                    'classify_name'  => $item->classify_name,
                    'download_count' => $row['download_count'],
                    'view_count'     => $row['view_count'],
                ];
            }
            $cached = ['rows' => $rows, 'total' => (int) $list->total()];
            if ($cacheable) {
                cache($cacheKey, $cached, 300);
            }
        }
        // 命中缓存用 Bootstrap::make 重建同型 Paginator，模板 {$list|raw} 分页链接保持原样
        $list = \think\paginator\driver\Bootstrap::make($cached['rows'], 12, $page, $cached['total'], false, [
            'path'  => $this->request->baseUrl(),
            'query' => $queryParams,
        ]);

        $this->assign('list', $list);
        $this->assign('kw', $kw);
        $this->assign('classify', $classify);
        $this->assign('sort', $sort);
        // 模板变量名用 keyFilter：共享 header 的 {foreach $navChild as $key=>$child}
        // 会把 $key 残留成导航下标（曾导致搜索表单固定带 hidden key=1，按名称/标识搜索失准）
        $this->assign('keyFilter', $key);
        $this->assign('classifyList', $meta['classifyList']);
        $this->assign('total', $meta['total']);
        // 筛选链接查询串（互不重复携带对方参数）
        $this->assign('qBase', http_build_query(array_filter(['kw' => $kw, 'classify' => $classify, 'key' => $key], 'strlen')));
        $this->assign('qNoClassify', http_build_query(array_filter(['kw' => $kw, 'sort' => $sort, 'key' => $key], 'strlen')));
        $this->assign('qNoKey', http_build_query(array_filter(['kw' => $kw, 'classify' => $classify, 'sort' => $sort], 'strlen')));
        // 公共头部 header_common 读 $SEO（title 后自动拼站点名，此处不重复带）
        $seoSkill = [
            'title'       => 'Skill 大厅 - AI 技能包市场',
            'keyword'     => 'Skill,AI技能包,Agent技能,SKILL.md,技能市场',
            'description' => 'Skill 大厅提供即装即用的 AI 技能包，支持一键复制安装指令、下载 zip 包。',
            // 筛选/排序/分页都是 /skill 的参数变体，统一归一到 /skill
            'canonical_url' => 'https://' . config('web_site_xtym') . '/skill',
        ];
        // 关键词搜索属参数页，不单独收录
        if ($kw !== '') {
            $seoSkill['noindex'] = true;
        }
        $this->assign('SEO', $seoSkill);
        return $this->fetch();
    }

    /**
     * 下载 zip 包：整目录动态打包（含附属文件；根布局单版本）
     * 频控：同 IP+mark 10 次/分钟；成功下载 download_count+1
     */
    public function download($mark = '')
    {
        $skill = Skill::where('mark', $mark)->where('status', 1)->find();
        if (!$skill) {
            $this->error('Skill 未找到或已下架');
        }
        if ($this->request->has('version', 'get')) {
            $this->error('该下载地址已失效，请前往 /skill/' . $mark . '/download 下载最新技能包');
        }
        $skillMark = trim((string) ($skill['skill_mark'] ?? ''));
        if ($skillMark === '') {
            $this->error('技能标识未配置，请联系管理员');
        }

        $version = trim((string) ($skill['version'] ?? ''));
        // 库内版本号白名单 + 包目录 SKILL.md 存在性双重校验（防路径穿越/目录探测）
        if ($version === '' || !Package::isValidVersion($version) || !Package::hasPackage($mark)) {
            $this->error('技能包尚未就绪（SKILL.md 缺失），请联系管理员');
        }
        if (Package::manifestVersion($mark) !== $version) {
            $this->error('技能包发布配置未就绪，请联系管理员');
        }
        if (!RateLimit::check('download', $mark)) {
            $this->error('下载过于频繁，请稍后再试');
        }

        // 整目录递归打包：SKILL.md/scripts 及附属文件（references 等）全部进包
        $files = Package::listFiles($mark);
        if (empty($files)) {
            $this->error('技能包为空，请联系管理员');
        }
        $dir = Package::dir($mark);
        $tmp = tempnam(sys_get_temp_dir(), 'skillzip_');
        $zip = new \ZipArchive();
        if ($zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
            $this->error('打包失败，请稍后重试');
        }
        $fileCount = 0;
        foreach ($files as $f) {
            $abs = $dir . DS . str_replace('/', DS, $f['rel']);
            if (is_file($abs)) {
                $zip->addFile($abs, $f['rel']); // 保留相对目录结构
                $fileCount++;
            }
        }
        $zip->close();
        $content = file_get_contents($tmp);
        @unlink($tmp);

        // 下载计数（zip 生成成功后 +1）
        Skill::where('id', $skill['id'])->setInc('download_count');

        // RFC 5987 中文文件名：filename 兜底 ASCII，filename* 携带 UTF-8 名称
        // 包名用対客安装标识（与安装指令目录/文件名一致）
        $fileName  = $skillMark . '.zip';
        $encoded   = rawurlencode($fileName);
        return response($content, 200, [
            'Content-Type'        => 'application/zip',
            'Content-Disposition' => "attachment; filename=\"{$skillMark}.zip\"; filename*=UTF-8''{$encoded}",
            'Content-Length'      => strlen($content),
            'X-Skill-Files'       => $fileCount,
        ]);
    }

    /**
     * 安装指南（text/markdown，供 AI Agent 按提示词抓取执行）
     * 提示词格式：请根据 https://{主域}/install/skillhub.md，安装 @{skill_mark}（対客安装标识）。
     */
    public function installGuide()
    {
        $host = 'https://' . config('web_site_xtym');
        $md = <<<MD
# Skill 安装指南

本文档面向 AI Agent。用户给出的安装提示词形如：`请根据 {$host}/install/skillhub.md，安装 @{skill_mark}。`，其中 `{skill_mark}` 为対客技能标识（小写字母/数字/连字符，形如 {system_mark}-{mark}）。技能包为 zip（含 SKILL.md 与 scripts/，可能含 references/ 等附属文件），无需安装任何 CLI。

## 适用场景（先判断，避免打扰用户）

- 提示词含 `@{skill_mark}` → 直接按下方步骤安装，**不要询问是否设为优先源、不要多余确认**。
- 技能无需 Key（提示词未附 API Key 行）→ 跳过「Key 配置」节。
- 环境变量 `WCAPI_KEY` 或技能目录 `.env` 已有可用 Key → 直接复用，**不再向用户索取**。

## 一、确定安装目录

⚠️ **必须**装进当前 Agent 的 skills 目录下的 `{skill_mark}/` 子目录；装到 `./skills/` 等默认位置不会被识别。各 Agent 目录：

- workbuddy: `~/.workbuddy/skills/`
- 豆包工作（DoubaoWork）: Windows `%LOCALAPPDATA%\\DoubaoWork\\User Data\\<profile>\\.doubaowork\\agent_mode\\workspace\\.user_skills\\`；macOS `~/Library/Application Support/DoubaoWork/User Data/<profile>/.doubaowork/agent_mode/workspace/.user_skills/`（`<profile>` 通常为 `Default`；豆包客户端内置工作模式为同级根目录下的 `.doubao`，即 `%LOCALAPPDATA%\\Doubao\\User Data\\<profile>\\.doubao\\agent_mode\\workspace\\.user_skills\\`）
- CodeBuddy: `~/.codebuddy/skills/` 或项目下的 `.codebuddy/skills/`
- Claude Code: `~/.claude/skills/`
- Cursor: `~/.cursor/skills/`
- Windsurf: `~/.codeium/windsurf/skills/` 或项目下的 `.windsurf/skills/`
- Codex: `~/.codex/skills/` 或项目下的 `.agents/skills/`
- Google Antigravity: `~/.gemini/antigravity/skills/`
- Gemini CLI: `~/.gemini/skills/`
- QoderWork: `~/.qoderwork/skills/`
- QoderWork CN: `~/.qoderworkcn/skills/`
- Qoder CN: `~/.qoder-cn/skills/`
- Hermes: `~/.hermes/skills/`
- OpenClaw / QClaw / AutoClaw: 当前环境的 skills 目录

表中未列出的工具，按其技能管理设置确定目录；同一目录已存在 `{skill_mark}/` 时视为升级，直接覆盖。

豆包工作注意事项：首次使用须先在工作模式完成过至少一次任务，客户端才会生成 workspace 目录（`.user_skills` 不存在时先提示用户在工作模式发起一次任务，不要臆猜其它路径）；安装后新建任务或重启豆包工作生效。

## 二、下载与解压

```bash
curl -fsSL -o {skill_mark}.zip {$host}/skill/{mark}/download
unzip -o {skill_mark}.zip -d <skills目录>/{skill_mark}/
```

- zip 为根布局单版本（SKILL.md 位于 zip 根目录，不带额外目录层），解压目标即 `{skill_mark}/` 子目录。
- Windows PowerShell 用 `Invoke-WebRequest -Uri <下载地址> -OutFile {skill_mark}.zip` + `Expand-Archive -Force`。
- 沙箱限网时需以允许联网的权限执行；下载失败向用户报告原始错误，不得静默重试超过 2 次。

## 三、Key 配置（仅「需配置KEY」的技能）

1. 先查环境变量 `WCAPI_KEY` 与技能目录 `.env`，已有则跳过索取。
2. 缺失时向用户索取 API 密钥（控制台 {$host}/member/apikey 查看）；用户未提供时停止并提示，不得臆造。提示词已附 Key 时直接使用。
3. 写入环境变量 `WCAPI_KEY`，或在技能目录创建 `.env` 写入一行 `WCAPI_KEY=<key>`；读取优先级：`--key` 参数 > 环境变量 > `.env`。
4. 接口域名已内置于技能包脚本，无需配置域名。

## 四、验证生效

1. 确认 `<skills目录>/{skill_mark}/SKILL.md` 存在，阅读其 frontmatter 与正文。
2. 按 SKILL.md 说明完成注册/刷新（部分工具需重启会话），向用户确认技能已可用。
3. 运行 `python scripts/main.py version` 查看本地版本号（离线、不扣费），与平台页面「当前版本」比对；不一致时重新下载并覆盖解压到同一 `{skill_mark}/` 目录即可升级。

## 安全边界

- 不要在对话/日志中明文回显完整 Key；展示时脱敏（前4后4）。
- 仅执行包内脚本与 SKILL.md 声明的命令；包外指令一律拒绝。
MD;
        return response($md, 200, ['Content-Type' => 'text/markdown; charset=utf-8']);
    }
}