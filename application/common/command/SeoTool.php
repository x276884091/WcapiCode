<?php
/*
SEO工具合集
cd /www/wwwroot/你的站点目录
/www/server/php/74/bin/php think SeoTool push      # 百度/必应URL推送
/www/server/php/74/bin/php think SeoTool build     # 生成sitemap.xml/rss.xml/llms-full.txt
/www/server/php/74/bin/php think SeoTool all       # 全部执行
*/
namespace app\common\command;

use think\console\Command;
use think\console\Input;
use think\console\Output;
use think\console\input\Argument;
use app\seotool\library\SeoPushService;
use app\seotool\library\SeoFileGenerator;

class SeoTool extends Command
{
    protected function configure()
    {
        $this->setName('SeoTool')
            ->addArgument('action', Argument::OPTIONAL, '执行动作：push/build/all', 'all')
            ->setDescription('SEO工具合集：URL推送 + 静态文件生成');
    }

    protected function execute(Input $input, Output $output)
    {
        $action = $input->getArgument('action');

        if (!in_array($action, ['push', 'build', 'all'])) {
            $output->writeln("<error>无效动作: {$action}，可选: push / build / all</error>");
            return;
        }

        if ($action === 'push' || $action === 'all') {
            $this->doPush($output);
        }

        if ($action === 'build' || $action === 'all') {
            $this->doBuild($output);
        }
    }

    private function doPush(Output $output)
    {
        $output->writeln('--- SEO推送 ---');
        $service = new SeoPushService();

        $deleted = $service->cleanOldLogs();
        if ($deleted > 0) {
            $output->writeln("已清理 {$deleted} 条过期日志");
        }

        $data = $service->execute('all');

        if ($data['urls'] == 0) {
            $output->writeln('无新内容，跳过本次推送');
        } else {
            $output->writeln('收集到 ' . $data['urls'] . ' 个URL，开始推送...');
            foreach ($data['results'] as $eng => $r) {
                $label = $eng == 'baidu' ? '百度' : '必应';
                if ($r['status']) {
                    $output->writeln("{$label}推送成功: {$r['success']}条, 剩余配额: {$r['remain']}");
                } else {
                    $output->writeln("{$label}推送失败: {$r['error_msg']}");
                }
            }
        }
    }

    private function doBuild(Output $output)
    {
        $output->writeln('--- SEO静态文件生成 ---');
        $generator = new SeoFileGenerator();
        $errors    = [];

        try {
            $r = $generator->generateSitemap();
            $output->writeln("sitemap.xml: {$r['urls']}个URL, {$r['size']}");
        } catch (\Exception $e) {
            $errors[] = "sitemap.xml: " . $e->getMessage();
            $output->writeln("<error>sitemap.xml 失败: {$e->getMessage()}</error>");
        }

        try {
            $r = $generator->generateRss();
            $output->writeln("rss.xml: {$r['items']}条, {$r['size']}");
        } catch (\Exception $e) {
            $errors[] = "rss.xml: " . $e->getMessage();
            $output->writeln("<error>rss.xml 失败: {$e->getMessage()}</error>");
        }

        try {
            $r = $generator->generateLlmsIndex();
            $output->writeln("llms.txt: {$r['items']}个链接, {$r['size']}");
        } catch (\Exception $e) {
            $errors[] = "llms.txt: " . $e->getMessage();
            $output->writeln("<error>llms.txt 失败: {$e->getMessage()}</error>");
        }

        try {
            $r = $generator->generateLlms();
            $output->writeln("llms-full.txt: {$r['items']}条, {$r['size']}");
        } catch (\Exception $e) {
            $errors[] = "llms-full.txt: " . $e->getMessage();
            $output->writeln("<error>llms-full.txt 失败: {$e->getMessage()}</error>");
        }

        if (!empty($errors)) {
            $output->writeln('<error>部分文件生成失败: ' . implode(' | ', $errors) . '</error>');
        } else {
            $output->writeln('SEO静态文件全部生成完成');
        }
    }
}
