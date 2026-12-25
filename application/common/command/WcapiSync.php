<?php
/*
自动同步网程API接口计划任务
按后台 /getapi/setting/index 的「接口自动同步设置」构造同步动作，与手动同步共用 ProductSyncService。

cd /www/wwwroot/你的站点目录
/www/server/php/74/bin/php think WcapiSync auto         # 计划任务：按配置勾选执行（sync_cron_open=0 时跳过）
/www/server/php/74/bin/php think WcapiSync category     # 手动：仅同步接口分类
/www/server/php/74/bin/php think WcapiSync group        # 手动：仅同步接口关联组
/www/server/php/74/bin/php think WcapiSync incremental  # 手动：接口增量同步（全选字段组）
/www/server/php/74/bin/php think WcapiSync full         # 手动：接口全量同步（全选字段组，不加删除护栏）
/www/server/php/74/bin/php think WcapiSync skill        # 手动：Skill 分类+列表+技能包全跑（重下全部包，兼作刷正/重试）

流程顺序固定为：同步（落库上游原文）→ 包下载解压 → 同步后改写 → 媒体本地化。
改写必须在本地化之前：正文图片 URL 的域名会被改成本站，先本地化会去不存在的
https://{本站域}/uploads/... 拉图（虽不致死循环，但白跑一批并留下 failed）。
计划任务里的 Skill（sync_skill 开关）走增量；手动 skill 子命令走全量。
*/
namespace app\common\command;

use think\console\Command;
use think\console\Input;
use think\console\Output;
use think\console\input\Argument;
use app\getapi\model\GetapiSetting;
use app\getapi\service\MediaLocalizer;
use app\getapi\service\ProductSyncService;
use app\getapi\service\SyncRewriter;
use app\skill\service\SkillSyncService;
use think\facade\Log;

class WcapiSync extends Command
{
    protected function configure()
    {
        $this->setName('WcapiSync')
            ->addArgument('action', Argument::OPTIONAL, '执行动作：auto/category/group/incremental/full/skill', 'auto')
            ->setDescription('自动同步网程API接口（分类/关联组/接口信息/Skill，从上游 /api-sync 拉取）');
    }

    protected function execute(Input $input, Output $output)
    {
        $action = $input->getArgument('action');
        $allowed = ['auto', 'category', 'group', 'incremental', 'full', 'skill'];
        if (!in_array($action, $allowed, true)) {
            $output->writeln("<error>无效动作: {$action}，可选: " . implode(' / ', $allowed) . "</error>");
            return;
        }

        if ($action === 'auto') {
            $this->doAuto($output);
        } elseif ($action === 'category') {
            $this->doCategory($output);
        } elseif ($action === 'group') {
            $this->doGroup($output);
        } elseif ($action === 'incremental') {
            $this->doProducts($output, 'incremental');
        } elseif ($action === 'full') {
            $this->doProducts($output, 'full');
        } elseif ($action === 'skill') {
            // 手动入口固定走全量：重下全部包 + 刷正历史未改写数据
            $this->doSkill($output, false, false);
        }
    }

    /**
     * 计划任务：读取后台配置，按勾选顺序执行同步
     */
    private function doAuto(Output $output)
    {
        if ((int) GetapiSetting::get('sync_cron_open', 0) !== 1) {
            $output->writeln('接口自动同步 - 计划任务开关未开启（sync_cron_open=0），跳过。');
            return;
        }

        $output->writeln('=== 接口自动同步开始 ===');

        // 1. 接口分类
        if ((int) GetapiSetting::get('sync_category', 0) === 1) {
            $this->doCategory($output);
        }

        // 2. 接口关联组
        if ((int) GetapiSetting::get('sync_product_group', 0) === 1) {
            $this->doGroup($output);
        }

        // 3. 接口信息：按勾选拼字段分组，依 sync_mode 走全量/增量
        $groups = [];
        if ((int) GetapiSetting::get('sync_basic', 0) === 1)  { $groups[] = 'basic'; }
        if ((int) GetapiSetting::get('sync_seo', 0) === 1)    { $groups[] = 'seo'; }
        if ((int) GetapiSetting::get('sync_price', 0) === 1)  { $groups[] = 'price'; }
        if ((int) GetapiSetting::get('sync_other', 0) === 1)  { $groups[] = 'other'; }

        if (empty($groups)) {
            $output->writeln('接口信息 - 未勾选任何字段分组，跳过接口同步。');
        } else {
            $mode = (int) GetapiSetting::get('sync_mode', 0);
            $this->syncProducts($output, $mode === 1 ? 'full' : 'incremental', $groups, true);
        }

        // 4. Skill（独立开关 sync_skill，默认关闭）：计划任务走增量，省带宽且避免每天重下全部包；
        //    全量才删本地行，增量不删，故此处的 guardDelete 实际不生效，与 syncProducts 口径保持一致
        if ((int) GetapiSetting::get('sync_skill', 0) === 1) {
            $this->doSkill($output, true, true);
        }

        $output->writeln('=== 接口自动同步结束 ===');
    }

    private function doCategory(Output $output)
    {
        try {
            $r = ProductSyncService::syncCategories();
            $output->writeln("接口分类同步 - 新增 {$r['added']} 条，更新 {$r['updated']} 条。");
        } catch (\Exception $e) {
            Log::error('WcapiSync category: ' . $e->getMessage());
            $output->writeln("<error>接口分类同步失败: {$e->getMessage()}</error>");
        }
    }

    private function doGroup(Output $output)
    {
        try {
            $r = ProductSyncService::syncGroups();
            $output->writeln("接口关联组同步 - 新增 {$r['added']} 条，更新 {$r['updated']} 条。");
        } catch (\Exception $e) {
            Log::error('WcapiSync group: ' . $e->getMessage());
            $output->writeln("<error>接口关联组同步失败: {$e->getMessage()}</error>");
        }
    }

    /**
     * 手动子命令：全字段分组
     */
    private function doProducts(Output $output, $mode)
    {
        $this->syncProducts($output, $mode, ['basic', 'seo', 'price', 'other'], false);
    }

    /**
     * 接口信息同步（自动/手动共用）
     * @param string $mode        full|incremental
     * @param array  $groups      字段分组
     * @param bool   $guardDelete 仅计划任务全量时启用删除护栏
     */
    private function syncProducts(Output $output, $mode, array $groups, $guardDelete)
    {
        $label = implode('+', $groups);
        try {
            if ($mode === 'full') {
                $r = ProductSyncService::syncProductsFull($groups, $guardDelete);
                $guardTip = !empty($r['delete_guarded']) ? '（删除护栏触发，本次跳过删除）' : '';
                $exTip = !empty($r['excluded']) ? "，排除 {$r['excluded']} 条" : '';
                $output->writeln("接口全量同步 - 新增 {$r['added']} 条，更新 {$r['updated']} 条，删除 {$r['deleted']} 条{$exTip}（{$label}）{$guardTip}");
            } else {
                $r = ProductSyncService::syncProductsIncremental($groups);
                $exTip = !empty($r['excluded']) ? "，排除 {$r['excluded']} 条" : '';
                $output->writeln("接口增量同步 - 新增 {$r['added']} 条，更新 {$r['updated']} 条，跳过 {$r['skipped']} 条{$exTip}（{$label}）");
            }
        } catch (\Exception $e) {
            Log::error('WcapiSync products(' . $mode . '): ' . $e->getMessage());
            $output->writeln("<error>接口{$mode}同步失败: {$e->getMessage()}</error>");
            return;   // 同步失败不跑本地化
        }
        // 同步只写库（保留远程 URL 与上游原文）；改写与本地化都是独立消费循环
        // 顺序：改写 → 本地化（改写会把正文图片 URL 域名换成本站，先本地化会白跑一批）
        $this->runRewrite($output);
        $pending = (int) ($r['pending_localize'] ?? 0);
        if ($pending > 0) {
            $this->runLocalize($output, $pending);
        }
    }

    /**
     * CLI 循环消费同步后改写（与 Web 轮询 Sync::syncRewrite 共用同一消费函数）
     * 2026-11-21 定稿：只改写技能包内的 manifest.json（数据表字段不参与）。
     * 选取条件只有一个：文件内仍含上游源串 → 改完自动不再命中，幂等且顺带刷正历史数据。
     * 开关（rewrite_open）关闭时打一行日志直接返回，不碰数据也不报错。
     */
    private function runRewrite(Output $output)
    {
        if (!SyncRewriter::enabled()) {
            $output->writeln('同步后改写 - 开关已关闭（rewrite_open=0），跳过。');
            return;
        }
        $batch = SyncRewriter::DEFAULT_BATCH;
        $totalFile = 0;
        $warns  = [];
        $guard  = 0;
        $output->writeln("开始同步后改写（只改技能包 manifest.json），每批 {$batch} 个…");
        while (true) {
            try {
                $files = SyncRewriter::runPackageFileBatch($batch);
            } catch (\Exception $e) {
                Log::error('WcapiSync rewrite: ' . $e->getMessage());
                $output->writeln("<error>同步改写批次异常: {$e->getMessage()}</error>");
                break;
            }
            $totalFile += $files['processed'];
            $w = (string) ($files['warning'] ?? '');
            if ($w !== '' && !isset($warns[$w])) {
                $warns[$w] = true;
                $output->writeln('<error>' . $w . '</error>');
            }
            $output->writeln("  本批改写包内 manifest.json {$files['processed']} 个");
            $remaining = (int) $files['remaining'];
            $processed = (int) $files['processed'];
            if ($remaining <= 0 || $processed <= 0) {
                break;
            }
            if (++$guard > 100000) {   // 安全护栏：极端情况下 remaining 不减时避免死循环
                $output->writeln('<error>改写循环超过安全上限，中止（请检查【同步改写配置】上游串与本站串是否互为子串）</error>');
                break;
            }
        }
        $output->writeln("同步后改写完成 - 共改写包内 manifest.json {$totalFile} 个。");
    }

    /**
     * CLI 循环消费本地化队列（cron 无 Web 超时；分批仅为 bound 内存与日志）
     * 与 Web 轮询共用 MediaLocalizer::localizeBatch，以 media_localized=0 为唯一选取条件，幂等安全。
     */
    private function runLocalize(Output $output, $pending)
    {
        $batch = (int) GetapiSetting::get('sync_localize_batch_size', 10);
        if ($batch < 1) { $batch = 1; }
        if ($batch > 50) { $batch = 50; }
        $output->writeln("开始媒体本地化，待处理约 {$pending} 条，每批 {$batch} 条…");
        $totalProcessed = 0; $totalFiles = 0; $totalReused = 0; $totalFailed = 0; $guard = 0;
        while (true) {
            try {
                $r = MediaLocalizer::localizeBatch($batch);
            } catch (\Exception $e) {
                Log::error('WcapiSync localize: ' . $e->getMessage());
                $output->writeln("<error>媒体本地化批次异常: {$e->getMessage()}</error>");
                break;
            }
            $totalProcessed += $r['processed'];
            $totalFiles     += $r['files'];
            $totalReused    += ($r['reused'] ?? 0);
            $totalFailed    += $r['failed'];
            $output->writeln("  本批处理 {$r['processed']} 条，新转存 {$r['files']} 个文件" . (($r['reused'] ?? 0) > 0 ? "，复用已有 {$r['reused']} 个" : '') . ($r['failed'] > 0 ? "，失败 {$r['failed']}" : '') . "，剩余 {$r['remaining']} 条");
            if ($r['remaining'] <= 0 || $r['processed'] <= 0) {
                break;
            }
            if (++$guard > 100000) {   // 安全护栏：极端情况下 remaining 不减时避免死循环
                $output->writeln('<error>本地化循环超过安全上限，中止（请检查 media_localized 是否被正确置位）</error>');
                break;
            }
        }
        $output->writeln("媒体本地化完成 - 共处理 {$totalProcessed} 条，新转存 {$totalFiles} 个文件，复用已有 {$totalReused} 个，失败 {$totalFailed}。");
    }

    /**
     * Skill 同步（auto 走增量、手动 skill 子命令走全量）：分类+表同步后 CLI 循环消费包批次，
     * 再跑同步后改写（包文件与 Skill 表字段的改写都不在同步链路里做）
     * @param bool $incremental true = 增量（表行按 update_time 跳过，包只下本地缺失版本，不删除本地行）
     * @param bool $guardDelete 全量时是否启用删除护栏（仅计划任务传 true，手动不拦）
     */
    private function doSkill(Output $output, $incremental = false, $guardDelete = false)
    {
        try {
            $c = SkillSyncService::syncClassifies($incremental);
            $s = SkillSyncService::syncSkills($incremental, $guardDelete);
        } catch (\Exception $e) {
            Log::error('WcapiSync skill: ' . $e->getMessage());
            $output->writeln("<error>Skill 同步失败: {$e->getMessage()}</error>");
            return;
        }
        $guardTip = !empty($s['delete_guarded']) ? '（删除护栏触发，本次跳过删除）' : '';
        $output->writeln("Skill 分类同步 - 新增 {$c['added']} 条，更新 {$c['updated']} 条，跳过 {$c['skipped']} 条；"
            . "Skill 列表同步 - 新增 {$s['added']} 条，更新 {$s['updated']} 条，跳过 {$s['skipped']} 条"
            . ($incremental ? '' : "，删除 {$s['deleted']} 条")
            . (!empty($s['excluded']) ? "，排除 {$s['excluded']} 条" : '') . "。{$guardTip}");
        $pending = (int) ($s['pending_packages'] ?? 0);
        if ($pending > 0) {
            $this->runSkillPackages($output, $pending);
        }
        $this->runRewrite($output);
    }

    /**
     * CLI 循环消费 Skill 包队列（cron 无 Web 超时；每批 3 个 mark，同 runLocalize 模式）
     * 与 Web 轮询共用 SkillSyncService::syncPackagesBatch，失败保留队列下批重试，幂等安全。
     */
    private function runSkillPackages(Output $output, $pending)
    {
        $output->writeln("开始 Skill 包同步，待处理约 {$pending} 个，每批 3 个…");
        $totalProcessed = 0; $totalFailed = 0; $guard = 0;
        while (true) {
            try {
                $r = SkillSyncService::syncPackagesBatch(3);
            } catch (\Exception $e) {
                Log::error('WcapiSync skill packages: ' . $e->getMessage());
                $output->writeln("<error>Skill 包批次异常: {$e->getMessage()}</error>");
                break;
            }
            $totalProcessed += $r['processed'];
            $totalFailed    += $r['failed'];
            $output->writeln("  本批处理 {$r['processed']} 个包" . ($r['failed'] > 0 ? "，失败 {$r['failed']} 个" : '') . "，剩余 {$r['remaining']} 个");
            if (($r['rewrite_warning'] ?? '') !== '') {
                $output->writeln('<error>' . $r['rewrite_warning'] . '</error>');
            }
            if ($r['remaining'] <= 0 || $r['processed'] <= 0) {
                break;
            }
            if (++$guard > 100000) {   // 安全护栏：极端情况下 remaining 不减时避免死循环
                $output->writeln('<error>Skill 包循环超过安全上限，中止（请检查 skill_sync_pending 队列是否被正确出队）</error>');
                break;
            }
        }
        $output->writeln("Skill 包同步完成 - 共处理 {$totalProcessed} 个包，失败 {$totalFailed} 个。");
    }
}
