<?php
namespace app\aimodule\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Argument;
use think\console\Output;
use app\aimodule\service\TaskExecutor;

/**
 * AI 模块任务 CLI 执行命令
 *
 * 用法：php think aimodule:execute {task_id} [trigger_type]
 * 场景：
 * - 定时任务（crontab）调用，绕过 PHP-FPM request_terminate_timeout
 * - 后台手动触发长任务
 */
class ExecuteTask extends Command
{
    protected function configure()
    {
        $this->setName('aimodule:execute')
             ->addArgument('task_id', Argument::REQUIRED, '任务ID')
             ->addArgument('trigger_type', Argument::OPTIONAL, '触发方式', 'cli')
             ->setDescription('执行 AI 模块任务（CLI 模式，不受 PHP-FPM 超时限制）');
    }

    protected function execute(Input $input, Output $output)
    {
        $taskId      = intval($input->getArgument('task_id'));
        $triggerType = $input->getArgument('trigger_type') ?: 'cli';

        $output->writeln("开始执行任务 #{$taskId} (trigger: {$triggerType}) pid=" . getmypid());
        $startTime = microtime(true);

        try {
            $executor = new TaskExecutor();
            $result   = $executor->execute($taskId, $triggerType);
        } catch (\Throwable $e) {
            $output->writeln('<error>Exception: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() . '</error>');
            return 1;
        }

        $elapsed = round(microtime(true) - $startTime, 2);

        if (($result['status'] ?? '') === 'success') {
            $data = $result['data'] ?? [];
            $output->writeln("<info>任务执行成功</info> 耗时: {$elapsed}s");
            if (!empty($data['tokens_used'])) {
                $output->writeln("  Token: {$data['tokens_used']}, 费用: ¥{$data['cost']}");
            }
            if (!empty($data['callback_result'])) {
                $cb = $data['callback_result'];
                $output->writeln("  回调: " . ($cb['status'] ?? '') . ' - ' . ($cb['message'] ?? ''));
            }
            return 0;
        }

        $output->writeln("<error>任务执行失败</error>: " . ($result['message'] ?? 'unknown'));
        return 1;
    }
}
