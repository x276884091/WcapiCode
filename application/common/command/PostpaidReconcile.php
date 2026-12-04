<?php
/** 后付费双侧只读对账：导出 PhpCode 中间态快照，可选读取 PythonCode 快照比较。 */
namespace app\common\command;

use think\console\Command;
use think\console\Input;
use think\console\Output;
use app\getapi\service\PostpaidReconcile as PostpaidReconcileService;

class PostpaidReconcile extends Command
{
    protected function configure()
    {
        $this->setName('PostpaidReconcile')
            ->setDescription('只读导出后付费对账快照，可选与 PythonCode 快照比较');
    }

    protected function execute(Input $input, Output $output)
    {
        $directory = getenv('POSTPAID_RECONCILE_DIR');
        $result = PostpaidReconcileService::run();
        PostpaidReconcileService::exportSnapshot(
            $directory === false ? null : $directory, $result['snapshot']
        );

        $compared = (bool) ($result['compared'] ?? false);
        $status = $compared ? ($result['passed'] ? 'PASS' : 'FAIL') : 'EXPORTED';
        $output->writeln('RESULT: ' . $status . ' counts=' . json_encode(
            $result['counts'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ));
        if ($result['errors']) {
            $output->writeln('errors=' . json_encode($result['errors'], JSON_UNESCAPED_UNICODE));
        }
        if ($result['alerts']) {
            $output->writeln('alerts=' . json_encode($result['alerts'], JSON_UNESCAPED_UNICODE));
        }
        return $result['passed'] ? 0 : 1;
    }
}
