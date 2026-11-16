<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | AI 仪表盘
// +----------------------------------------------------------------------
namespace app\aimodule\controller;

use app\common\controller\Adminbase;
use app\aimodule\model\AiModel;
use app\aimodule\model\AiRole;
use app\aimodule\model\AiTask;
use think\Db;

class Index extends Adminbase
{
    public function index()
    {
        if ($this->request->isAjax()) {
            $todayStart = strtotime(date('Y-m-d'));

            // 统计卡片数据
            $stats = [
                'model_count'    => AiModel::where('status', 1)->count(),
                'role_count'     => AiRole::where('status', 1)->count(),
            ];

            // 今日执行统计
            $todayLogs = Db::name('aimodule_task_log')
                ->where('create_time', '>=', $todayStart)
                ->field('COUNT(*) as total, SUM(CASE WHEN status=1 THEN 1 ELSE 0 END) as success, SUM(CASE WHEN status=2 THEN 1 ELSE 0 END) as failed, SUM(tokens_used) as tokens, SUM(cost) as cost')
                ->find();

            $stats['today_run']    = $todayLogs['total'] ?? 0;
            $stats['today_tokens'] = $todayLogs['tokens'] ?? 0;
            $stats['today_cost']   = round(floatval($todayLogs['cost'] ?? 0), 4);

            // 最近 10 条执行日志
            $recentLogs = Db::name('aimodule_task_log')
                ->alias('l')
                ->join('aimodule_task t', 'l.task_id = t.id', 'LEFT')
                ->field('l.*, t.name as task_name, t.code as task_code')
                ->order('l.id desc')
                ->limit(10)
                ->select();

            return json(['code' => 0, 'data' => ['stats' => $stats, 'recent_logs' => $recentLogs]]);
        }

        // 首次加载获取基本统计（非 AJAX）
        $todayStart = strtotime(date('Y-m-d'));
        $stats = [
            'model_count'    => AiModel::where('status', 1)->count(),
            'role_count'     => AiRole::where('status', 1)->count(),
            'task_count'     => AiTask::where('status', 1)->count(),
        ];

        $todayLogs = Db::name('aimodule_task_log')
            ->where('create_time', '>=', $todayStart)
            ->field('COUNT(*) as total, SUM(tokens_used) as tokens, SUM(cost) as cost')
            ->find();

        $stats['today_run']    = $todayLogs['total'] ?? 0;
        $stats['today_tokens'] = $todayLogs['tokens'] ?? 0;
        $stats['today_cost']   = round(floatval($todayLogs['cost'] ?? 0), 4);

        $recentLogs = Db::name('aimodule_task_log')
            ->alias('l')
            ->join('aimodule_task t', 'l.task_id = t.id', 'LEFT')
            ->field('l.*, t.name as task_name, t.code as task_code')
            ->order('l.id desc')
            ->limit(10)
            ->select();

        $this->assign([
            'stats'      => $stats,
            'recentLogs' => $recentLogs,
        ]);
        return $this->fetch();
    }
}
