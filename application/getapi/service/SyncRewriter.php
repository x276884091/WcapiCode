<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 同步后改写器（只改技能包 manifest.json 与 SKILL.md name 行）
// |
// | 【改写范围（2026-11-21 用户定稿，2026-12-23 skill_mark 调整扩展）】改写技能包内的
// |   manifest.json（站点信息单一变量源：品牌站名/域名只存 site 段）与 SKILL.md 的
// |   name 行（対客安装标识前缀：上游 system_mark 前缀 → 本站 system_mark 前缀，
// |   见 attachSkillNamePairs）。数据表字段与其余包文件均已去品牌、不参与改写；
// |   故本类已删除 API 接口表 / skill 表的字段改写消费端，仅保留包文件改写。
// |   【为什么仍单独成类】替换对构建（配置读取/占位符展开/两阶段 pairs）是一份可复用能力，
// |   独立成类便于日后恢复表改写或其它消费方共用同一份 pairs，杜绝口径漂移。
// |
// | 【为什么是异步分批消费】同步链路只负责落库/落盘上游原文，改写由独立消费端
// |   按批执行（Web 前端轮询 Sync::syncRewrite、CLI while 循环 WcapiSync runRewrite），
// |   与项目既有「媒体本地化」（MediaLocalizer::localizeBatch）同一套异步模式：
// |   - 同步接口耗时与改写数据量解耦（要逐个打开包目录里的 manifest.json 比对）；
// |   - 单请求固定条数，数据增长只会多轮几批，不会拖垮请求；
// |   - 中断后可续跑，不丢任务（见下条状态驱动）。
// |
// | 【状态驱动，不建队列、不加标记列】选取条件只有一条：文件内仍含上游源串。
// |   改写完成后源串消失 → 自动不再命中，因此天然幂等、可反复执行，
// |   并且顺带把历史遗留的未改写数据刷正（无需一次性补数据脚本）。
// |   Cache 队列会被 TTL 过期丢任务，标记列要与 sync_media_hash 语义打架，都不用。
// |
// | 【总开关】rewrite_open=0 时 enabled() 为 false，三个消费端一律空转返回
// |   processed=0/remaining=0（不算错误、不算告警，属运营意愿），后端单点判定，
// |   不依赖前端是否传参。
// |
// | 【两阶段替换】沿用 2026-11-18 定稿的不变量，不得简化成一次 str_replace：
// |   ① strtr 单遍、最长键优先、不回扫已替换文本（规避裸域名是 scheme 域名子串、
// |      短串先命中留残尾两类误替换）；
// |   ② 前缀型站名（上游站名是本站站名的真前缀，如 网程聚合 ⊂ 网程聚合API）
// |      不入 strtr，改用 源串(?!本站剩余) 负向前瞻——strtr 分不清独立源串与
// |      本站站名内部的前缀，直接替换会把原文已有的本站站名叠加成「XX」。
// +----------------------------------------------------------------------
namespace app\getapi\service;

use app\getapi\model\GetapiSetting;
use app\skill\service\Package;
use think\Db;
use think\facade\Cache;
use think\facade\Log;

class SyncRewriter
{
    /** 改写目标文件名（2026-11-21 用户定稿：站点信息单一变量源，只改 manifest.json；
     *  2026-12-23 skill_mark 调整扩展 SKILL.md name 行改写，故改为文件清单；
     *  数据表字段与其余包文件不参与改写） */
    const REWRITE_FILES = ['manifest.json', 'SKILL.md'];

    /** 字段/文件每批处理条数钳制上限（Web 轮询与 CLI 循环共用同一口径） */
    const MAX_BATCH = 50;

    /** 本批默认条数 */
    const DEFAULT_BATCH = 20;

    /** 上游下发的改写兜底 meta（配置为空时回落，见 buildPairsFromMeta） */
    const META_KEY = 'skill_sync_meta';

    /** 批内 pairs 缓存，避免轮询/循环时反复读配置与拼正则 */
    private static $pairsCache = null;

    // ==================== 开关与配置读取 ====================

    /**
     * 同步后改写总开关
     * @return bool
     */
    public static function enabled()
    {
        return (int) GetapiSetting::get('rewrite_open', 1) === 1;
    }

    /**
     * 读取配置值并展开占位符：值形如 {web_site_jc} 时取本站同名配置。
     * 允许运营在配置框里直接写占位符（多站点复用同一份默认值），也允许写实值。
     * @param string $name 配置项名（yzn_getapi_setting.name）
     * @return string
     */
    public static function resolve($name)
    {
        $v = trim((string) GetapiSetting::get($name, ''));
        if (preg_match('/^\{([A-Za-z0-9_]+)\}$/', $v, $m)) {
            $v = trim((string) self::configValue($m[1]));
        }
        return $v;
    }

    /**
     * 站点配置三级回退（同原 SkillSyncService::configValue / VariableResolver::getSiteJc）：
     * config → cache('Config') → Db config 表。
     * CLI（计划任务）场景后台 Config 行为不加载，直接 config() 取不到值，必须回退查库。
     * @param string $name
     * @return string
     */
    public static function configValue($name)
    {
        $v = (string) config($name);
        if ($v === '' && class_exists('libs\Cache_factory')) {
            $cfg = cache('Config');
            $v = is_array($cfg) ? (string) ($cfg[$name] ?? '') : '';
        }
        if ($v === '') {
            $v = (string) Db::name('config')->where('name', $name)->value('value');
        }
        return trim($v);
    }

    /**
     * 域名归一：去 scheme、去路径与末尾斜杠（配置框里填 https://x.com/ 也能用）
     * @param string $v
     * @return string
     */
    public static function normalizeDomain($v)
    {
        $v = trim((string) $v);
        $v = preg_replace('#^[a-zA-Z]+://#', '', $v);
        return trim($v, " /\t\n\r\0\x0B");
    }

    // ==================== 替换对构建 ====================

    /**
     * 构建替换对（批级调用一次，批内复用）
     * @param bool $fresh true 时绕过批内缓存（配置刚改过就要生效的场景）
     * @return array [
     *   'pairs'             => [源串 => 目标串]      交 strtr
     *   'prefix_patterns'   => [正则 => 目标串]      交 preg_replace（前缀型站名）
     *   'sources'           => [最短判定源串]        SQL LIKE 选取用（scheme 变体是裸域名的超集）
     *   'source_candidates' => [全部源串写法]        文件 strpos 预检用（含 https/http 变体）
     *   'warning'           => string               非空即 fail-loud
     * ]
     */
    public static function buildPairs($fresh = false)
    {
        if (!self::$pairsCache || $fresh) {
            self::$pairsCache = self::doBuildPairs();
        }
        return self::$pairsCache;
    }

    /**
     * 清批内缓存（后台保存改写配置后调用）
     */
    public static function flush()
    {
        self::$pairsCache = null;
    }

    private static function doBuildPairs()
    {
        $upSite   = self::resolve('rewrite_up_site_name');
        $localSite = self::resolve('rewrite_local_site_name');
        $upDomain = self::normalizeDomain(self::resolve('rewrite_up_domain'));
        $localDomain = self::normalizeDomain(self::resolve('rewrite_local_domain'));

        // 目标串兜底：配置框留空时退回站点配置默认值，与默认配置的 {web_site_jc}/{web_site_apiym} 同义
        if ($localSite === '') {
            $localSite = self::configValue('web_site_jc');
            if ($localSite === '') {
                $localSite = self::configValue('web_site_xtname');
            }
        }
        if ($localDomain === '') {
            $localDomain = self::configValue('web_site_apiym');
        }

        if ($upSite !== '' || $upDomain !== '') {
            $r = self::assemble($upSite, $localSite, $upDomain, $localDomain, '');
            if (!empty($r['pairs']) || !empty($r['prefix_patterns'])) {
                return self::attachSkillNamePairs($r);
            }
        }
        // 配置为空（尚未 INSERT 配置行 / 未填写）：回落上游下发 meta 的旧口径，
        // 保证改写不会因配置缺失而静默退化成「不改写」
        return self::attachSkillNamePairs(self::buildPairsFromMeta($localSite, $localDomain));
    }

    /**
     * 由「上游串 + 本站串」组装替换对（配置口径与 meta 口径共用，两条路径不各写一份）
     * @param string $upSite 上游站名（空则不改站名）
     * @param string $localSite 本站站名（目标串，空则不改站名）
     * @param string $upDomain 上游域名（裸域名，已归一；空则不改域名）
     * @param string $localDomain 本站域名（目标串，裸域名）
     * @param string $emptyWarning 两侧都凑不出替换对时的告警文案
     * @return array
     */
    private static function assemble($upSite, $localSite, $upDomain, $localDomain, $emptyWarning = '')
    {
        $pairs = [];
        $prefixPatterns = [];
        $sources = [];
        $candidates = [];

        // ---- 域名：scheme 变体与非 scheme 变体都要改，长键先命中 ----
        if ($upDomain !== '' && $localDomain !== '' && $upDomain !== $localDomain) {
            $pairs['https://' . $upDomain] = 'https://' . $localDomain;
            $pairs['http://' . $upDomain]  = 'http://' . $localDomain;
            $pairs[$upDomain]              = $localDomain;
            $sources[] = $upDomain;   // 裸域名是两种 scheme 写法的子串，LIKE 一条即可覆盖
            $candidates[] = 'https://' . $upDomain;
            $candidates[] = 'http://' . $upDomain;
            $candidates[] = $upDomain;
            if (strpos($localDomain, $upDomain) !== false) {
                // 只提示不阻断：不会改错数据（strtr 不回扫），但「已改写」判定会长期失真，
                // 每轮同步都把这些行重复选中，表现为改写条数一直不减
                $warn = '上游接口域名与本站接口域名互为子串（' . $upDomain . ' ⊂ ' . $localDomain . '），改写后仍会命中源串，建议两侧都填完整主机名';
                Log::warning('SyncRewriter: ' . $warn);
                return self::result($pairs, $prefixPatterns, $sources, $candidates, $warn);
            }
        }

        // ---- 站名：前缀型走负向前瞻，其余走 strtr ----
        if ($upSite !== '' && $localSite !== '' && $upSite !== $localSite) {
            if (strpos($localSite, $upSite) === 0) {
                $rest = substr($localSite, strlen($upSite));
                $prefixPatterns['/' . preg_quote($upSite, '/') . '(?!' . preg_quote($rest, '/') . ')/u'] = $localSite;
            } else {
                $pairs[$upSite] = $localSite;
            }
            $sources[] = $upSite;
            $candidates[] = $upSite;
        }

        if (empty($pairs) && empty($prefixPatterns)) {
            return self::result([], [], [], [], $emptyWarning);
        }
        // strtr 单遍替换按「最长键优先」，这里显式按键长降序排，让顺序可读且与实现一致
        uksort($pairs, function ($a, $b) {
            return strlen($b) <=> strlen($a);
        });
        return self::result($pairs, $prefixPatterns, $sources, $candidates, '');
    }

    /**
     * 対客安装标识前缀对（2026-12-23 skill_mark 调整）：
     * 包内 SKILL.md 的 name 行（上游打包时已改写为 {上游 system_mark}-{mark}，
     * 形如 `name: {上游 system_mark}-xxx`）须改写为本站前缀 `name: {本站 system_mark}-xxx`，
     * 使包内 name 与本站安装指令/対客标识一致（Agent 判重靠它）。
     * 源串取上游 /api-sync/skills 下发的 meta.system_mark，目标串取本站 system_mark 配置；
     * 任一为空即 warning fail-loud（凑不出前缀对时包内 name 保持上游前缀，
     * 与本站指令不符会立刻暴露，不产生「看似正常」的兜底态）；前缀相同无需改写。
     * @param array $r doBuildPairs / buildPairsFromMeta 的结果
     * @return array 附加 name 前缀对后的结果
     */
    private static function attachSkillNamePairs(array $r)
    {
        // meta 由 SkillSyncService 用 think\facade\Cache 写入（与 CMS 的 cache() 不是同一存储），读侧必须同源
        $meta    = Cache::get(self::META_KEY);
        $upSm    = is_array($meta) ? trim((string) ($meta['system_mark'] ?? '')) : '';
        $localSm = self::configValue('system_mark');
        if ($upSm === '' || $localSm === '' || !preg_match('/^[a-z][a-z0-9]*$/', $upSm) || !preg_match('/^[a-z][a-z0-9]*$/', $localSm)) {
            if ($upSm === '') {
                $why = '未取到 网程聚合数据（www.phpwc.cn）同步 meta 的 system_mark';
            } elseif (!preg_match('/^[a-z][a-z0-9]*$/', $upSm)) {
                $why = '上游 meta 的 system_mark 格式非法';
            } elseif ($localSm === '') {
                $why = '本站 system_mark 未配置';
            } else {
                $why = '本站 system_mark 格式非法（仅允许小写字母/数字且以小写字母开头）';
            }
            $r['warning'] = $r['warning'] === ''
                ? '対客安装标识改写无法构建前缀对：' . $why
                : $r['warning'] . '；対客安装标识改写无法构建前缀对：' . $why;
            return $r;
        }
        if ($upSm === $localSm) {
            return $r;
        }
        // 锚定 name 行首（/m 修饰符），改写后不再含源前缀，天然幂等
        $r['prefix_patterns']['/^name:\s*' . preg_quote($upSm, '/') . '-/m'] = 'name: ' . $localSm . '-';
        // 文件选取预检候选串：SKILL.md 只含 name 前缀串（无站点名/域名）时也要能被选中
        $r['source_candidates'][] = 'name: ' . $upSm . '-';
        return $r;
    }

    /**
     * 旧口径兜底：源串取上游 /api-sync/skills 下发的 meta
     * （site_name_variants 已按长度降序、api_domain 取上游 basic.site_domain），
     * 目标串仍取本站配置。仅在【同步改写配置】留空时生效。
     * @return array
     */
    private static function buildPairsFromMeta($localSite, $localDomain)
    {
        // meta 由 SkillSyncService 用 think\facade\Cache 写入（与 CMS 的 cache() 不是同一存储），读侧必须同源
        $meta = Cache::get(self::META_KEY);
        if (!is_array($meta)) {
            $meta = [];
        }
        $upDomain = self::normalizeDomain((string) ($meta['api_domain'] ?? ''));
        $variants = isset($meta['site_name_variants']) && is_array($meta['site_name_variants'])
            ? $meta['site_name_variants'] : [];
        $upSite = '';
        foreach ($variants as $v) {
            $v = trim((string) $v);
            if ($v !== '') {
                $upSite = $v;   // meta 已最长优先，取第一个非空即最长串
                break;
            }
        }
        $warning = $upSite === '' && $upDomain === ''
            ? '【同步改写配置】未填写上游站名/域名，且未取到 网程聚合数据（www.phpwc.cn）同步 meta，本轮不改写，请到 getapi 模块配置页填写后重新同步'
            : '';
        $r = self::assemble($upSite, (string) $localSite, $upDomain, (string) $localDomain, $warning);
        if ($upSite !== '' && $localSite !== '' && $upSite !== $localSite) {
            // meta 可能还带了更短的其它变体（如「网程聚合」），一并纳入独立站名改写
            foreach ($variants as $v) {
                $v = trim((string) $v);
                if ($v === '' || $v === $upSite || $v === $localSite || isset($r['pairs'][$v])) {
                    continue;
                }
                if (strpos($localSite, $v) === 0) {
                    $rest = substr($localSite, strlen($v));
                    $r['prefix_patterns']['/' . preg_quote($v, '/') . '(?!' . preg_quote($rest, '/') . ')/u'] = $localSite;
                } else {
                    $r['pairs'][$v] = $localSite;
                }
                $r['sources'][] = $v;
                $r['source_candidates'][] = $v;
            }
            uksort($r['pairs'], function ($a, $b) {
                return strlen($b) <=> strlen($a);
            });
        }
        return $r;
    }

    private static function result($pairs, $prefixPatterns, $sources, $candidates, $warning)
    {
        return [
            'pairs'             => $pairs,
            'prefix_patterns'   => $prefixPatterns,
            'sources'           => array_values(array_unique($sources)),
            'source_candidates' => array_values(array_unique($candidates)),
            'warning'           => (string) $warning,
        ];
    }

    // ==================== 文本改写 ====================

    /**
     * 两阶段替换：① strtr 单遍（最长键优先、不回扫）② 前缀型站名负向前瞻
     * @param string $text
     * @param array $ctx buildPairs() 结果
     * @return string
     */
    public static function apply($text, array $ctx)
    {
        if ($text === '' || $text === null) {
            return (string) $text;
        }
        $new = $text;
        if (!empty($ctx['pairs'])) {
            $new = strtr($new, $ctx['pairs']);
        }
        if (!empty($ctx['prefix_patterns'])) {
            $new = preg_replace(array_keys($ctx['prefix_patterns']), array_values($ctx['prefix_patterns']), $new);
        }
        return (string) $new;
    }

    /**
     * 文本/文件内容是否仍含上游源串（strpos 预检，未命中不必进正则）
     * @param string $text
     * @param array $candidates source_candidates
     * @return bool
     */
    public static function hasSource($text, array $candidates)
    {
        if ($text === '' || $text === null) {
            return false;
        }
        foreach ($candidates as $c) {
            if ($c !== '' && strpos((string) $text, $c) !== false) {
                return true;
            }
        }
        return false;
    }

    // ==================== 异步消费端：技能包文件（manifest.json + SKILL.md name 行）====================

    /**
     * 技能包改写批次（改写目标：manifest.json + SKILL.md name 行；数据表字段与其余包文件不参与改写）
     * 只扫本地已存在的包目录里的目标文件；未命中源串的文件不读写（省 IO）。
     * @param int $limit 本批处理文件数
     * @return array ['processed' => int, 'remaining' => int, 'warning' => string]
     */
    public static function runPackageFileBatch($limit = self::DEFAULT_BATCH)
    {
        if (!self::enabled()) {
            return ['processed' => 0, 'remaining' => 0, 'warning' => ''];
        }
        $ctx = self::buildPairs();
        if (empty($ctx['pairs']) && empty($ctx['prefix_patterns'])) {
            return ['processed' => 0, 'remaining' => 0, 'warning' => $ctx['warning']];
        }
        $limit = self::clampBatch($limit);

        $files = self::pendingPackageFiles($ctx, $limit);
        $processed = 0;
        $failed    = 0;
        foreach ($files as $file) {
            $content = @file_get_contents($file);
            if ($content === false || $content === '') {
                continue;
            }
            $new = self::apply($content, $ctx);
            if ($new === $content) {
                continue;
            }
            if (@file_put_contents($file, $new) === false) {
                $failed++;
                Log::error('SyncRewriter: 写入改写结果失败 ' . $file);
                continue;
            }
            $processed++;
        }
        return [
            'processed' => $processed,
            // 取满 limit 即认为还有，省掉一次重复扫盘
            'remaining' => count($files) >= $limit ? $limit : $failed,
            'warning'   => $ctx['warning'],
        ];
    }

    /**
     * 待改写文件数（供前端/CLI 判断是否需要启文件改写轮询）
     * @param int $cap 计数上限，超过即返回该值（只需知道「有没有」，不需要精确值）
     * @return int
     */
    public static function countPendingFiles($cap = 100)
    {
        if (!self::enabled()) {
            return 0;
        }
        $ctx = self::buildPairs();
        if (empty($ctx['source_candidates'])) {
            return 0;
        }
        return count(self::pendingPackageFiles($ctx, $cap));
    }

    /**
     * 收集待改写文件绝对路径（最多 $cap 个）
     * @param array $ctx
     * @param int   $cap
     * @return array
     */
    private static function pendingPackageFiles(array $ctx, $cap)
    {
        $out = [];
        foreach (self::skillMarks() as $mark) {
            $dir = Package::dir($mark);
            foreach (Package::listFiles($mark) as $f) {
                // 只挑包目录根层的 manifest.json / SKILL.md，其余文件一律不碰
                $rel = (string) $f['rel'];
                if (strpos($rel, '/') !== false || !in_array($rel, self::REWRITE_FILES, true)) {
                    continue;
                }
                $abs = $dir . DS . str_replace('/', DS, $rel);
                if (!is_file($abs)) {
                    continue;
                }
                $content = @file_get_contents($abs);
                if ($content === false || !self::hasSource($content, $ctx['source_candidates'])) {
                    continue;
                }
                $out[] = $abs;
                if (count($out) >= $cap) {
                    return $out;
                }
            }
        }
        return $out;
    }

    /**
     * 本地技能包 mark 目录清单（目录名即 mark，已过白名单正则）
     * @return array
     */
    private static function skillMarks()
    {
        $base = Package::baseDir();
        if (!is_dir($base)) {
            return [];
        }
        $marks = [];
        foreach (scandir($base) as $name) {
            if ($name === '.' || $name === '..' || !is_dir($base . $name)) {
                continue;
            }
            if (preg_match('/^[a-z][a-z0-9-]*$/', $name) === 1) {
                $marks[] = $name;
            }
        }
        return $marks;
    }

    /**
     * 批大小钳制（1~50）
     * @param int $limit
     * @return int
     */
    public static function clampBatch($limit)
    {
        $limit = (int) $limit;
        if ($limit < 1) {
            $limit = 1;
        }
        if ($limit > self::MAX_BATCH) {
            $limit = self::MAX_BATCH;
        }
        return $limit;
    }
}
