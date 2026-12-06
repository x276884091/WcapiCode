<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | Skill 同步服务（从上游 /api-sync 拉取 Skill 两表 + 技能包并落库落盘）
// | 【为什么抽出来】后台手动同步（Sync 控制器）与计划任务（WcapiSync 命令）
// |   共用同一套同步逻辑，业务实现只此一份（同 ProductSyncService 口径）。
// | 约定：方法不依赖 request、不返回 HTTP 响应；失败抛 \Exception，成功返回统计数组。
// |
// | 同步语义（全量 / 增量由入参 $incremental 决定，两表口径一致）：
// |   - 全量：按 mark 全部 upsert（含停用行）；上游 /api-sync/skills 只下发
// |     below_sync=0（支持代理站点同步）的 Skill，故「本地有而 payload 无」即上游设为
// |     below_sync=1 或已删除 → 删除本地行并清理技能包目录（口径同 ProductSyncService；
// |     排除名单内视为“不托管”不删，计划任务全量另有删除占比护栏）；
// |   - 增量：新 mark 照常插入，已有行仅当上游 update_time 晚于本地 update_time 才更新，
// |     其余跳过（省掉无谓的全列 UPDATE）；上游行没带 update_time 时退化为全量 upsert，
// |     宁多改不漏改；本地 update_time 记的是「同步时刻」，因此比较语义是
// |     「远端是否在我上次同步之后又改过」；
// |   - download_count/view_count/copy_count 三列完全不参与同步（用户定稿）：
// |     Py payload 已剔除，新增行走表默认值 0，更新时不触碰，两侧各自统计各自的。
// |
// | 包同步（本类只做 IO 重的下载段，改写段已剥离合并到 SyncRewriter）：
// |   syncSkills 把待处理 mark 队列与（仅作兼容兜底的）meta 写入 Cache
// |   （skill_sync_pending / skill_sync_meta），syncPackagesBatch 每批消费 N 个：
// |   下载 zip → 安全解压 → 镜像版本集合。文本改写（站点名/域名，含 manifest.json）
// |   不再在这里做，而是由 SyncRewriter::runPackageFileBatch 异步分批消费，
// |   依据「文件内仍含上游源串」选取，天然幂等且顺带刷正历史未改写数据。
// |   队列判定：全量 = 所有有包的 mark（重下原包，兼作失败重试入口）；
// |   增量 = 只把「远端最高版本在本地缺 SKILL.md」的 mark 入队，以本地落盘事实为准
// |   而非时间戳，避免「表更新过但包没下全」的漏同步。
// +----------------------------------------------------------------------
namespace app\skill\service;

use app\getapi\library\PythonSyncClient;
use app\getapi\model\GetapiSetting;
use app\getapi\service\SyncRewriter;
use think\Db;
use think\facade\Cache;
use think\facade\Log;
use util\File;

class SkillSyncService
{
    /** 待处理包队列（mark 列表）与改写 meta 的缓存键 */
    const PENDING_KEY = 'skill_sync_pending';
    const META_KEY    = 'skill_sync_meta';

    /** 队列/meta 缓存有效期（秒）：独立「Skill 全量同步」卡片会重建队列，1 天足够消费 */
    const QUEUE_TTL = 86400;

    /**
     * 同步 Skill 分类：按 mark upsert（含停用行；空数据是合法初始态，不抛错）
     * @param bool $incremental true = 增量（已有行仅在上游 update_time 更新时才写）
     * @return array ['added' => int, 'updated' => int, 'skipped' => int]
     * @throws \Exception 拉取失败
     */
    public static function syncClassifies($incremental = false)
    {
        $result = PythonSyncClient::get('skill-classifies');
        if ($result === false) {
            throw new \Exception('调用 网程聚合数据（www.phpwc.cn）Skill 分类同步接口失败');
        }
        $rows = $result['data'] ?? [];

        $added = 0;
        $updated = 0;
        $skipped = 0;
        $now = time();

        foreach ($rows as $row) {
            $mark = (string) ($row['mark'] ?? '');
            if (!self::isValidMark($mark)) continue;

            $existing = Db::name('skill_classify')->where('mark', $mark)->find();
            if ($existing && self::skipUnchanged($incremental, $existing, $row)) {
                $skipped++;
                continue;
            }
            $data = [
                'name'        => (string) ($row['name'] ?? ''),
                'icon'        => (string) ($row['icon'] ?? ''),
                'listorder'   => intval($row['listorder'] ?? 0),
                'status'      => intval($row['status'] ?? 1),
                'update_time' => $now,
            ];

            if ($existing) {
                Db::name('skill_classify')->where('id', $existing['id'])->update($data);
                $updated++;
            } else {
                $data['mark'] = $mark;
                $ct = intval($row['create_time'] ?? 0);
                $data['create_time'] = $ct > 0 ? $ct : $now;
                Db::name('skill_classify')->insert($data);
                $added++;
            }
        }

        return ['added' => $added, 'updated' => $updated, 'skipped' => $skipped];
    }

    /**
     * 同步 Skill 列表：按 mark upsert 全字段（除 id 与三计数列），
     * 并把需要下载包的 mark 写入待处理队列；Py 下发的 meta 仍写缓存，
     * 但只作 SyncRewriter 配置为空时的兼容兜底，本类不再据它改写文件。
     * 全量同步额外删除「上游不再下发」的本地 Skill 行（below_sync=1 或上游已删除），
     * 与 ProductSyncService::syncProductsFull 同口径；增量只新增/更新，不删除。
     * @param bool $incremental true = 增量（表行按 update_time 跳过，包按本地缺版本跳过）
     * @param bool $guardDelete 是否启用删除护栏（仅计划任务全量传 true，手动不拦）
     * @return array ['added' => int, 'updated' => int, 'skipped' => int, 'excluded' => int,
     *               'deleted' => int, 'delete_guarded' => bool, 'pending_packages' => int]
     * @throws \Exception 拉取失败
     */
    public static function syncSkills($incremental = false, $guardDelete = false)
    {
        $result = PythonSyncClient::get('skills', [], 60);
        if ($result === false) {
            throw new \Exception('调用 网程聚合数据（www.phpwc.cn）Skill 同步接口失败');
        }
        $rows = $result['data'] ?? [];
        $meta = $result['meta'] ?? [];

        $added = 0;
        $updated = 0;
        $skipped = 0;
        $excluded = 0;
        $pending = [];
        $pyMarks = [];
        $now = time();
        // 同步排除（后台「同步排除」配置）：命中的 Skill 不写表、不入包队列；
        // 全量删除时也把排除名单算作「上游托管中」而保留，即排除 = 冻结本地现状
        $excludeMap = array_flip(GetapiSetting::getCommaList('sync_exclude_skills'));

        foreach ($rows as $row) {
            $mark = (string) ($row['mark'] ?? '');
            if (!self::isValidMark($mark)) continue;
            if (isset($excludeMap[$mark])) { $excluded++; continue; }
            $pyMarks[] = $mark;

            // 包队列判定与表是否更新无关：增量下表行可能跳过，但本地包目录可能从未下全
            // （上次下载失败 / 本地目录被清理），故先算包再决定是否继续处理表行。
            $versions = $row['package_versions'] ?? [];
            $versions = is_array($versions) ? $versions : [];
            $existing = Db::name('skill_list')->where('mark', $mark)->find();

            if ($existing && self::skipUnchanged($incremental, $existing, $row)) {
                $skipped++;
                if ($incremental ? self::packageIncomplete($mark, $versions) : !empty($versions)) {
                    $pending[] = $mark;
                }
                continue;
            }

            // 同步字段清单与 skill.sql 逐列核对：全列除 id / download_count / view_count /
            // copy_count / create_time / update_time（时间口径见类注释；废弃列原样透传）
            $data = [
                'name'            => (string) ($row['name'] ?? ''),
                'description'     => (string) ($row['description'] ?? ''),
                'icon'            => (string) ($row['icon'] ?? ''),
                'need_key'        => intval($row['need_key'] ?? 0),
                'tags'            => (string) ($row['tags'] ?? ''),
                'classify'        => (string) ($row['classify'] ?? ''),
                'cover_image'     => (string) ($row['cover_image'] ?? ''),
                'skill_md'        => (string) ($row['skill_md'] ?? ''),
                'script_content'  => (string) ($row['script_content'] ?? ''),
                'content'         => (string) ($row['content'] ?? ''),
                'related_apis'    => (string) ($row['related_apis'] ?? ''),
                'seo_title'       => (string) ($row['seo_title'] ?? ''),
                'seo_keywords'    => (string) ($row['seo_keywords'] ?? ''),
                'seo_description' => (string) ($row['seo_description'] ?? ''),
                'status'          => intval($row['status'] ?? 1),
                'listorder'       => intval($row['listorder'] ?? 0),
                'update_time'     => $now,
            ];

            if ($existing) {
                Db::name('skill_list')->where('id', $existing['id'])->update($data);
                $updated++;
            } else {
                $data['mark'] = $mark;
                $ct = intval($row['create_time'] ?? 0);
                $data['create_time'] = $ct > 0 ? $ct : $now;
                Db::name('skill_list')->insert($data);
                $added++;
            }

            // 有有效版本包的才进下载队列（无包 skill 只同步表行）；
            // 增量下只看本地缺不缺，全量下一律重下（兼作刷正历史数据与失败重试入口）
            if (!empty($versions)) {
                if (!$incremental || self::packageIncomplete($mark, $versions)) {
                    $pending[] = $mark;
                }
            }
        }

        // 全量：删除上游不再下发的本地 Skill（below_sync=1 或上游已删除）；增量只增改不删。
        // payload 为空（上游数据异常 / 接口变更）时绝不动本地数据，防一次异常清空全部 Skill。
        $deleted = 0;
        $deleteGuarded = false;
        if (!$incremental && !empty($pyMarks)) {
            $purged = self::purgeLocalOnly(array_merge($pyMarks, array_keys($excludeMap)), $guardDelete);
            $deleted = $purged['deleted'];
            $deleteGuarded = $purged['delete_guarded'];
        }

        // 队列每次表同步整体重建（覆盖旧队列，避免残留已删 skill 的 mark）
        Cache::set(self::PENDING_KEY, $pending, self::QUEUE_TTL);
        Cache::set(self::META_KEY, is_array($meta) ? $meta : [], self::QUEUE_TTL);

        return [
            'added'            => $added,
            'updated'          => $updated,
            'skipped'          => $skipped,
            'excluded'         => $excluded,
            'deleted'          => $deleted,
            'delete_guarded'   => $deleteGuarded,
            'pending_packages' => count($pending),
        ];
    }

    /**
     * 分批消费包队列：每批取 N 个 mark → getRaw 下载 zip → 安全解压 → 镜像 Py 版本集合
     * （本地多余版本删除，>6 淘汰）。文本改写不在这里做（见类注释），本方法只负责落盘；
     * 队列排空后顺带报出待改写文件数，供调用方决定是否启改写批次。
     * 成功出队；失败保留队列下批重试并计入 failed；队列空返回 remaining=0。
     * @param int $limit 每批 mark 数（默认 3，同 localizeMedia 分批口径）
     * @return array ['processed' => int, 'failed' => int, 'remaining' => int, 'rewrite_warning' => string, 'pending_rewrite_files' => int]
     */
    public static function syncPackagesBatch($limit = 3)
    {
        $limit = max(1, min(10, intval($limit)));
        $queue = Cache::get(self::PENDING_KEY);
        $queue = is_array($queue) ? array_values($queue) : [];
        // 排除名单兼防旧队列：配置变更后无需等下一轮 syncSkills 重建队列
        $excludeMap = array_flip(GetapiSetting::getCommaList('sync_exclude_skills'));
        if (!empty($excludeMap)) {
            $queue = array_values(array_filter($queue, function ($mark) use ($excludeMap) {
                return !isset($excludeMap[$mark]);
            }));
        }
        if (empty($queue)) {
            return [
                'processed'             => 0,
                'failed'                => 0,
                'remaining'             => 0,
                'rewrite_warning'       => self::rewriteWarning(),
                'pending_rewrite_files' => SyncRewriter::countPendingFiles(),
            ];
        }
        $rewriteWarning = self::rewriteWarning();

        $batch = array_slice($queue, 0, $limit);
        $processed = 0;
        $failed = 0;
        $doneMarks = [];

        foreach ($batch as $mark) {
            if (!self::isValidMark($mark)) {
                // 非法 mark 不可能下载成功，直接出队防卡死
                $doneMarks[] = $mark;
                $failed++;
                continue;
            }
            try {
                $zip = PythonSyncClient::getRaw('skill-package', ['mark' => $mark], 120);
                if ($zip === false) {
                    throw new \Exception('下载技能包失败（详见 PythonSyncClient 日志）');
                }
                $versions = self::extractZip($zip, $mark);
                self::mirrorVersions($mark, $versions);
                $doneMarks[] = $mark;
                $processed++;
            } catch (\Exception $e) {
                // 失败保留队列下批重试；日志带 mark 便于定位
                Log::error("SkillSyncService: 包同步失败 {$mark}: " . $e->getMessage());
                $failed++;
            }
        }

        $remaining = array_values(array_diff($queue, $doneMarks));
        Cache::set(self::PENDING_KEY, $remaining, self::QUEUE_TTL);
        $remainCount = count($remaining);

        return [
            'processed'       => $processed,
            'failed'          => $failed,
            'remaining'       => $remainCount,
            'rewrite_warning' => $rewriteWarning,
            // 只在队列排空时报一次：countPendingFiles 要逐个读文件内容，没必要每批都扫盘
            'pending_rewrite_files' => $remainCount === 0 ? SyncRewriter::countPendingFiles() : 0,
        ];
    }

    // ==================== 私有：mark 校验 / 增量判定 ====================

    /**
     * 删除「上游不再下发」的本地 Skill（全量同步专用）
     *
     * 上游 /api-sync/skills 只下发 below_sync=0（支持代理站点同步）的 Skill，
     * 所以「本地有、payload 无」== 上游设为 below_sync=1 或已删除。口径与
     * ProductSyncService::syncProductsFull 一致：排除名单视为「不托管」不删；
     * 计划任务全量按 sync_full_delete_safe_ratio 护栏，一次性删除占比过高视为上游
     * 返回异常、跳过删除只告警（手动同步不拦，同 product）。
     * @param array $keepMarks   payload 中的 mark + 排除名单 mark
     * @param bool  $guardDelete 是否启用删除护栏
     * @return array ['deleted' => int, 'delete_guarded' => bool]
     */
    private static function purgeLocalOnly(array $keepMarks, $guardDelete)
    {
        if (empty($keepMarks)) {
            return ['deleted' => 0, 'delete_guarded' => false];
        }
        $toDelete = Db::name('skill_list')->whereNotIn('mark', $keepMarks)->column('mark', 'id');
        $toDeleteCount = count($toDelete);
        if ($toDeleteCount <= 0) {
            return ['deleted' => 0, 'delete_guarded' => false];
        }

        $localTotal = (int) Db::name('skill_list')->count();
        if ($guardDelete && $localTotal > 20) {
            $safeRatio = (float) GetapiSetting::get('sync_full_delete_safe_ratio', 0.3);
            if ($safeRatio <= 0 || $safeRatio > 1) { $safeRatio = 0.3; }
            if ($toDeleteCount / $localTotal > $safeRatio) {
                Log::warning("Skill 全量删除护栏触发：本地 {$localTotal} 条，待删 {$toDeleteCount} 条，超过安全比例 {$safeRatio}，本次跳过删除");
                return ['deleted' => 0, 'delete_guarded' => true];
            }
        }

        $deleted = (int) Db::name('skill_list')->where('id', 'in', array_keys($toDelete))->delete();

        // 表行删掉后包目录就是孤儿（详情页/包下载都按表行访问），顺手清磁盘；
        // mark 仍需过白名单（历史人工插入的行可能非法，防路径穿越），失败只告警
        foreach ($toDelete as $mark) {
            if (!self::isValidMark($mark)) {
                continue;
            }
            try {
                $dir = Package::dir($mark);
                if (is_dir($dir)) {
                    File::del_dir($dir);
                }
            } catch (\Exception $e) {
                Log::warning("Skill 包目录清理失败 {$mark}: " . $e->getMessage());
            }
        }

        return ['deleted' => $deleted, 'delete_guarded' => false];
    }

    /**
     * mark 白名单（与 skill_list.mark 后端正则一致，兼防路径穿越）
     */
    private static function isValidMark($mark)
    {
        return is_string($mark) && preg_match('/^[a-z][a-z_]*$/', $mark) === 1;
    }

    /**
     * 增量跳过判定：已有行且上游 update_time 未晚于本地 update_time → 本行不更新。
     * 以下任一情形都退回全列 upsert（宁多改不漏改）：非增量 / 上游行没带 update_time /
     * 本地行 update_time 为 0（历史数据或人工插入，无从比较）。
     * @param bool  $incremental
     * @param array $existing 本地行
     * @param array $row      Py 行
     * @return bool
     */
    private static function skipUnchanged($incremental, $existing, $row)
    {
        if (!$incremental || !$existing) {
            return false;
        }
        $remote = intval($row['update_time'] ?? 0);
        $local  = intval($existing['update_time'] ?? 0);
        if ($remote <= 0 || $local <= 0) {
            return false;
        }
        return $remote <= $local;
    }

    /**
     * 本地包是否缺远端最高版本（增量队列判定）：以 {mark}/{ver}/SKILL.md 落盘事实为准，
     * 而非表行时间戳——避免「表更新过但包没下全」的漏同步。
     * 版本比较用 version_compare 本地算，不依赖 Py 下发顺序；非法版本名一律跳过。
     * @param string $mark
     * @param array  $versions Py 下发的 package_versions
     * @return bool true = 本地缺包，需要入队下载
     */
    private static function packageIncomplete($mark, array $versions)
    {
        $latest = '';
        foreach ($versions as $v) {
            $v = trim((string) $v);
            if ($v === '' || !Package::isValidVersion($v)) {
                continue;
            }
            if ($latest === '' || version_compare($v, $latest) > 0) {
                $latest = $v;
            }
        }
        if ($latest === '') {
            return false;
        }
        return !is_file(Package::versionDir($mark, $latest) . DS . 'SKILL.md');
    }

    /**
     * 改写告警透传：开关关闭属运营意愿（不告警）；开着却凑不出替换对才 fail-loud。
     * 本批依旧正常下载解压（文件原样落盘），告警只负责让前端与 CLI 看见。
     * @return string
     */
    private static function rewriteWarning()
    {
        if (!SyncRewriter::enabled()) {
            return '';
        }
        $ctx  = SyncRewriter::buildPairs();
        $warn = (string) ($ctx['warning'] ?? '');
        if ($warn !== '') {
            Log::warning('SkillSyncService: ' . $warn);
        }
        return $warn;
    }

    // ==================== 私有：zip 安全解压 / 版本镜像 ====================

    /**
     * 安全解压 zip 到 application/skill/script/{mark}/：
     * 条目结构 {版本号}/{相对路径}；逐条读内容写盘（不用 extractTo，杜绝 zip slip）：
     * 拒绝 .. 段 / 绝对路径 / 盘符 / 反斜杠穿越 / 空字节，版本目录白名单校验。
     * @return array 解压出的版本集合 [version => true]
     * @throws \Exception zip 损坏或含非法条目
     */
    private static function extractZip($zipBinary, $mark)
    {
        $tmp = tempnam(sys_get_temp_dir(), 'skillpkg_');
        if ($tmp === false) {
            throw new \Exception('无法创建临时文件');
        }
        file_put_contents($tmp, $zipBinary);
        $za = new \ZipArchive();
        if ($za->open($tmp) !== true) {
            @unlink($tmp);
            throw new \Exception('技能包 zip 无法打开（可能已损坏）');
        }

        $versions = [];
        try {
            for ($i = 0; $i < $za->numFiles; $i++) {
                $name = str_replace('\\', '/', (string) $za->getNameIndex($i));
                if (substr($name, -1) === '/') {
                    continue;   // 目录条目跳过（写文件时按需 mkdir）
                }
                if ($name === '' || strpos($name, "\0") !== false
                    || $name[0] === '/' || preg_match('/^[A-Za-z]:/', $name)) {
                    throw new \Exception('技能包含非法路径条目: ' . $name);
                }
                $segs = explode('/', $name);
                if (in_array('..', $segs, true) || in_array('.', $segs, true) || in_array('', $segs, true)) {
                    throw new \Exception('技能包含穿越路径条目: ' . $name);
                }
                $version = array_shift($segs);
                if (!Package::isValidVersion($version)) {
                    throw new \Exception('技能包版本目录名非法: ' . $version);
                }
                $rel = implode('/', $segs);
                $dest = Package::versionDir($mark, $version) . DS . str_replace('/', DS, $rel);
                $destDir = dirname($dest);
                if (!is_dir($destDir) && !mkdir($destDir, 0755, true) && !is_dir($destDir)) {
                    throw new \Exception('无法创建包目录: ' . $destDir);
                }
                $content = $za->getFromIndex($i);
                if ($content === false) {
                    throw new \Exception('读取 zip 条目失败: ' . $name);
                }
                if (file_put_contents($dest, $content) === false) {
                    throw new \Exception('写入包文件失败: ' . $dest);
                }
                $versions[$version] = true;
            }
        } catch (\Exception $e) {
            $za->close();
            @unlink($tmp);
            throw $e;
        }
        $za->close();
        @unlink($tmp);

        if (empty($versions)) {
            throw new \Exception('技能包 zip 为空');
        }
        return $versions;
    }

    /**
     * 镜像 Py 版本集合：本地多余的有效版本目录删除，再按 >6 淘汰最旧
     */
    private static function mirrorVersions($mark, $versions)
    {
        $dir = Package::dir($mark);
        if (is_dir($dir)) {
            foreach (scandir($dir) as $name) {
                if ($name === '.' || $name === '..' || !Package::isValidVersion($name)) {
                    continue;
                }
                $sub = $dir . DS . $name;
                if (is_dir($sub) && !isset($versions[$name])) {
                    File::del_dir($sub);
                }
            }
        }
        Package::listVersions($mark, true);
    }
}