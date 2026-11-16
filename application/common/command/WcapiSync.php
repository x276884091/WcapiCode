<?php
/*
自动同步网程API接口计划任务
按后台 /getapi/setting/index 的「接口自动同步设置」构造同步动作，与手动同步共用 ProductSyncService。

cd /www/wwwroot/api.phpwc.com
/www/server/php/74/bin/php think WcapiSync auto         # 计划任务：按配置勾选执行（sync_cron_open=0 时跳过）
/www/server/php/74/bin/php think WcapiSync category     # 手动：仅同步接口分类
/www/server/php/74/bin/php think WcapiSync group        # 手动：仅同步接口关联组
/www/server/php/74/bin/php think WcapiSync incremental  # 手动：接口增量同步（全选字段组）
/www/server/php/74/bin/php think WcapiSync full         # 手动：接口全量同步（全选字段组，不加删除护栏）
*/
namespace app\common\command;

use think\console\Command;
use think\console\Input;
use think\console\Output;
use think\console\input\Argument;
use app\getapi\model\GetapiSetting;
use app\getapi\service\MediaLocalizer;
use app\getapi\service\ProductSyncService;
use think\facade\Log;

class WcapiSync extends Command
{
    protected function configure()
    {
        $this->setName('WcapiSync')
            ->addArgument('action', Argument::OPTIONAL, '执行动作：auto/category/group/incremental/full', 'auto')
            ->setDescription('自动同步网程API接口（分类/关联组/接口信息，从 PythonCode /api-sync 拉取）');
    }

    protected function execute(Input $input, Output $output)
    {
        $action = $input->getArgument('action');
        $allowed = ['auto', 'category', 'group', 'incremental', 'full'];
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
                $output->writeln("接口全量同步 - 新增 {$r['added']} 条，更新 {$r['updated']} 条，删除 {$r['deleted']} 条（{$label}）{$guardTip}");
            } else {
                $r = ProductSyncService::syncProductsIncremental($groups);
                $output->writeln("接口增量同步 - 新增 {$r['added']} 条，跳过 {$r['skipped']} 条（{$label}）");
            }
        } catch (\Exception $e) {
            Log::error('WcapiSync products(' . $mode . '): ' . $e->getMessage());
            $output->writeln("<error>接口{$mode}同步失败: {$e->getMessage()}</error>");
            return;   // 同步失败不跑本地化
        }
        // 同步只写库（保留远程 URL）；CLI 无 Web 超时，循环跑完所有本地化批次
        $pending = (int) ($r['pending_localize'] ?? 0);
        if ($pending > 0) {
            $this->runLocalize($output, $pending);
        }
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
}
