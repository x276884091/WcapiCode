<?php
/*
接口统计报表计划任务（日/月报表 + 历史回填）
cd /www/wwwroot/你的站点目录
/www/server/php/74/bin/php think CountReport daily      # 每日 01:00，重建昨日+前2日日报（滚动重刷捕捉迟到结算）
/www/server/php/74/bin/php think CountReport monthly    # 每月 1 日 05:00，聚合上月日报生成月报
/www/server/php/74/bin/php think CountReport backfill   # 一次性历史回填（上线时手动执行，幂等可重跑）
/www/server/php/74/bin/php think CountReport totals     # 仅同步会员累计总量（count_total/use_points，幂等）

各动作按归属期 DELETE+INSERT 重建，天然幂等；失败开响抛出，不静默报成功。
daily/monthly/backfill 结束后自动追加一次会员累计同步（全量重算覆盖，非增量累加）。
*/
namespace app\common\command;

use think\console\Command;
use think\console\Input;
use think\console\Output;
use think\console\input\Argument;
use think\facade\Log;
use app\getapi\service\CountReportService;

class CountReport extends Command
{
    protected function configure()
    {
        $this->setName('CountReport')
            ->addArgument('action', Argument::OPTIONAL, '执行动作：daily/monthly/backfill/totals', 'daily')
            ->setDescription('接口统计报表：日报重建/月报聚合/历史回填/会员累计同步');
    }

    protected function execute(Input $input, Output $output)
    {
        $action = $input->getArgument('action');
        if (!in_array($action, ['daily', 'monthly', 'backfill', 'totals'])) {
            $output->writeln("<error>无效动作: {$action}，可选: daily / monthly / backfill / totals</error>");
            return;
        }

        try {
            if ($action === 'daily') {
                $result = CountReportService::refreshRecent();
                foreach ($result as $date => $rows) {
                    $output->writeln("日报 {$date} - 重建 {$rows} 行。");
                }
            } elseif ($action === 'monthly') {
                $result = CountReportService::refreshLastMonth();
                $output->writeln("月报 {$result['period']} - 重建 {$result['rows']} 行。");
            } elseif ($action === 'backfill') {
                $output->writeln('开始历史回填（按日志逐日重建日报，再逐月聚合月报）...');
                $result = CountReportService::backfill();
                $output->writeln("回填完成 - 日报 {$result['days']} 天 {$result['day_rows']} 行，月报 {$result['months']} 个月 {$result['month_rows']} 行。");
            }
            // totals 动作不重建报表，仅执行下方累计同步
            // 报表动作结束后同步会员累计总量（totals 动作仅执行本步）
            $totals = CountReportService::syncMemberTotals();
            $output->writeln("会员累计同步 - 受影响 {$totals} 行（count_total/use_points，截至昨日）。");
        } catch (\Throwable $e) {
            Log::error('CountReport ' . $action . ': ' . $e->getMessage());
            $output->writeln('<error>CountReport ' . $action . ' 失败：' . $e->getMessage() . '</error>');
            throw $e;
        }
    }
}