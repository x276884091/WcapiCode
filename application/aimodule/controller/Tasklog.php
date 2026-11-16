<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | AI 任务记录
// +----------------------------------------------------------------------
namespace app\aimodule\controller;

use app\common\controller\Adminbase;
use think\Db;

class Tasklog extends Adminbase
{
    /**
     * 任务记录列表
     * 支持：按任务名称搜索、按 task_id 筛选
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            $page  = $this->request->param('page/d', 1);
            $limit = $this->request->param('limit/d', 15);

            $where = [];
            // 按 task_id 精确筛选（从任务管理页"执行记录"跳转过来）
            $taskId = $this->request->param('task_id/d', 0);
            if ($taskId > 0) {
                $where[] = ['task_id', '=', $taskId];
            }
            // 按任务名称模糊搜索
            $keyword = $this->request->param('keyword', '', 'trim');
            if ($keyword !== '') {
                // 通过任务名称反查 task_id
                $taskIds = Db::name('aimodule_task')
                    ->where('name', 'like', '%' . $keyword . '%')
                    ->column('id');
                if (!empty($taskIds)) {
                    $where[] = ['task_id', 'in', $taskIds];
                } else {
                    // 无匹配任务，返回空
                    return json(['code' => 0, 'count' => 0, 'data' => []]);
                }
            }
            // 按状态筛选
            $status = $this->request->param('status', '');
            if ($status !== '') {
                $where[] = ['status', '=', intval($status)];
            }

            $query = Db::name('aimodule_task_log')->where($where)->order('id desc');
            $count = $query->count();
            $list  = $query->page($page, $limit)->select();

            // 附加任务名称
            $taskNames = Db::name('aimodule_task')->column('name', 'id');
            foreach ($list as &$row) {
                $row['task_name'] = isset($taskNames[$row['task_id']]) ? $taskNames[$row['task_id']] : '已删除';
                $row['status_text'] = $this->statusText($row['status']);
                $row['cost_yuan']   = number_format($row['cost'], 4, '.', '');
                $row['duration_s']  = round($row['duration_ms'] / 1000, 1);
                $row['create_date'] = $row['create_time'] ? date('Y-m-d H:i:s', $row['create_time']) : '-';
                $row['finish_date'] = $row['finish_time'] ? date('Y-m-d H:i:s', $row['finish_time']) : '-';
            }

            return json(['code' => 0, 'count' => $count, 'data' => $list]);
        }

        // 传递 task_id 用于页面标题和筛选
        $taskId = $this->request->param('task_id/d', 0);
        $taskName = '';
        if ($taskId > 0) {
            $taskName = Db::name('aimodule_task')->where('id', $taskId)->value('name') ?: '';
        }
        $this->assign([
            'taskId'   => $taskId,
            'taskName' => $taskName,
        ]);
        return $this->fetch();
    }

    /**
     * 任务记录详情
     */
    public function detail()
    {
        $id = $this->request->param('id/d', 0);
        $log = Db::name('aimodule_task_log')->where('id', $id)->find();
        if (!$log) {
            $this->error('记录未找到');
        }

        // 关联任务信息
        $task = Db::name('aimodule_task')->where('id', $log['task_id'])->find();

        // 关联角色信息（任务直接绑定角色）
        $role = null;
        if ($task && $task['role_id']) {
            $role = Db::name('aimodule_role')->where('id', $task['role_id'])->find();
        }

        // 关联模型信息（角色绑定模型，仅供参考；实际执行模型以 output_data 为准）
        $model = null;
        if ($role && $role['model_id']) {
            $model = Db::name('aimodule_model')->where('id', $role['model_id'])->find();
        }

        // 格式化数据
        $log['status_text']   = $this->statusText($log['status']);
        $log['cost_yuan']     = number_format($log['cost'], 4, '.', '');
        $log['duration_s']    = round($log['duration_ms'] / 1000, 1);
        $log['create_date']   = $log['create_time'] ? date('Y-m-d H:i:s', $log['create_time']) : '-';
        $log['finish_date']   = $log['finish_time'] ? date('Y-m-d H:i:s', $log['finish_time']) : '-';

        // 解析 JSON 字段
        $inputData    = $log['input_data'] ? @json_decode($log['input_data'], true) : null;
        $outputData   = $log['output_data'] ? @json_decode($log['output_data'], true) : null;
        $callbackData = $log['callback_result'] ? @json_decode($log['callback_result'], true) : null;

        // 提取实际使用的模型（从 AI 响应中获取，优先于角色链默认模型）
        $actualModel = null;
        if ($outputData && !empty($outputData['model'])) {
            $actualModelId = $outputData['model'];
            $actualModel = Db::name('aimodule_model')->where('model_id', $actualModelId)->find();
        }

        // 提取 AI 生成的纯文本内容
        $aiContent = '';
        if ($outputData && isset($outputData['content'])) {
            $aiContent = $outputData['content'];
        }

        // 提取回调参数（任务配置）
        $callbackParams = null;
        if ($task && $task['callback_params']) {
            $callbackParams = @json_decode($task['callback_params'], true);
        }

        // 加载已有反馈
        $feedback = Db::name('aimodule_task_feedback')->where('task_log_id', $log['id'])->find();

        $this->assign([
            'log'            => $log,
            'task'           => $task,
            'role'           => $role,
            'model'          => $model,
            'actualModel'    => $actualModel,
            'inputData'      => $inputData,
            'outputData'     => $outputData,
            'callbackData'   => $callbackData,
            'aiContent'      => $aiContent,
            'callbackParams' => $callbackParams,
            'feedback'       => $feedback,
        ]);
        return $this->fetch();
    }

    /**
     * 删除记录
     */
    public function del()
    {
        $ids = $this->request->param('ids/a', null);
        if (empty($ids)) {
            $this->error('参数错误！');
        }
        if (!is_array($ids)) {
            $ids = [$ids];
        }
        $count = Db::name('aimodule_task_log')->whereIn('id', $ids)->delete();
        if ($count) {
            $this->success('操作成功！');
        }
        $this->error('没有数据删除！');
    }

    /**
     * 提交反馈
     * POST: task_log_id, rating(1满意/0不满意), comment(反馈意见)
     * 仅存储反馈记录，不再生成 AI 记忆
     */
    public function feedback()
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式错误');
        }

        $logId   = $this->request->post('task_log_id/d', 0);
        $rating  = $this->request->post('rating/d', 1);
        $comment = $this->request->post('comment', '', 'trim');

        $log = Db::name('aimodule_task_log')->where('id', $logId)->find();
        if (!$log) {
            $this->error('记录未找到');
        }

        // 检查是否已有反馈
        $exists = Db::name('aimodule_task_feedback')->where('task_log_id', $logId)->find();
        if ($exists) {
            $this->error('该记录已有反馈，不可重复提交');
        }

        $now = time();

        // 存储反馈记录
        Db::name('aimodule_task_feedback')->insert([
            'task_log_id'      => $logId,
            'task_id'          => $log['task_id'],
            'rating'           => $rating,
            'comment'          => $comment,
            'suggested_prompt' => '',
            'status'           => 'applied',
            'create_time'      => $now,
        ]);

        $this->success('反馈已提交');
    }

    /**
     * 状态文本
     */
    protected function statusText($status)
    {
        $map = [
            0 => '执行中',
            1 => '成功',
            2 => '失败',
        ];
        return isset($map[$status]) ? $map[$status] : '未知';
    }
}
