<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | AI 任务管理
// +----------------------------------------------------------------------
namespace app\aimodule\controller;

use app\common\controller\Adminbase;
use app\aimodule\model\AiTask as TaskModel;
use app\aimodule\model\AiRole as RoleModel;
use app\aimodule\service\TaskExecutor;
use think\Db;

class Task extends Adminbase
{
    protected function initialize()
    {
        parent::initialize();
        $this->modelClass    = new TaskModel;
    }

    /**
     * 列表
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            list($page, $limit, $where) = $this->buildTableParames();
            $count = $this->modelClass->where($where)->order('id desc')->count();
            $list  = $this->modelClass->where($where)->order('id desc')->page($page, $limit)->select();
            // 附加角色名称
            $roleNames = RoleModel::column('name', 'id');
            foreach ($list as &$row) {
                $row['role_name']            = isset($roleNames[$row['role_id']]) ? $roleNames[$row['role_id']] : '-';
                $row['cron_type_text']       = isset(TaskModel::$cronTypeMap[$row['cron_type']]) ? TaskModel::$cronTypeMap[$row['cron_type']] : $row['cron_type'];
                $action = $row['callback_action'] ?? '';
                $row['callback_action_text'] = isset(TaskModel::$callbackActionMap[$action]) ? TaskModel::$callbackActionMap[$action] : $action;
            }
            return json(['code' => 0, 'count' => $count, 'data' => $list]);
        }
        return $this->fetch();
    }

    /**
     * 添加
     */
    public function add()
    {
        if ($this->request->isPost()) {
            $params = $this->request->post('row/a');
            if ($params) {
                $params = $this->preExcludeFields($params);
                if (!empty($params['code'])) {
                    $exists = TaskModel::where('code', $params['code'])->count();
                    if ($exists) {
                        $this->error('任务标识已存在');
                    }
                }
                try {
                    $result = $this->modelClass->allowField(true)->save($params);
                } catch (\Exception $e) {
                    $this->error($e->getMessage());
                }
                if ($result !== false) {
                    $this->success('新增成功');
                } else {
                    $this->error('未插入任何行');
                }
            }
            $this->error('参数不能为空');
        }
        $this->assign('roleList', RoleModel::enabledOptions());
        return $this->fetch();
    }

    /**
     * 编辑
     */
    public function edit()
    {
        $id  = $this->request->param('id/d', 0);
        $row = $this->modelClass->get($id);
        if (!$row) {
            $this->error('记录未找到');
        }
        if ($this->request->isPost()) {
            $params = $this->request->post('row/a');
            if ($params) {
                $params = $this->preExcludeFields($params);
                if (!empty($params['code']) && $params['code'] != $row['code']) {
                    $exists = TaskModel::where('code', $params['code'])->where('id', '<>', $id)->count();
                    if ($exists) {
                        $this->error('任务标识已存在');
                    }
                }
                try {
                    $result = $row->allowField(true)->save($params);
                } catch (\Exception $e) {
                    $this->error($e->getMessage());
                }
                if ($result !== false) {
                    $this->success('修改成功');
                } else {
                    $this->error('未更新任何行');
                }
            }
            $this->error('参数不能为空');
        }
        $this->assign('roleList', RoleModel::enabledOptions());
        $this->view->assign('data', $row);
        return $this->fetch();
    }

    /**
     * 删除保护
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
        $count = TaskModel::destroy($ids);
        if ($count) {
            $this->success('操作成功！');
        }
        $this->error('没有数据删除！');
    }

    /**
     * 手动执行任务（先响应浏览器，再后台执行）
     * 注意：不能用 $this->success()，它会抛 HttpResponseException 导致后续代码不执行
     */
    public function run()
    {
        $id = $this->request->param('id/d', 0);
        if (!$id) {
            $this->error('参数错误：缺少任务ID');
        }

        // 1. 直接输出 JSON 响应（绕过 ThinkPHP 的异常机制）
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'code' => 1,
            'msg'  => '任务已提交，后台执行中。请稍后刷新任务日志查看结果。',
            'url'  => '',
            'wait' => 0,
        ], JSON_UNESCAPED_UNICODE);

        // 2. 刷新输出并断开浏览器连接
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } else {
            flush();
        }
        ignore_user_abort(true);
        set_time_limit(0);

        // 3. 后台执行任务
        $executor = new TaskExecutor();
        $executor->execute($id, 'manual');
    }

    /**
     * 触发配置页（展示 GET/POST 触发方式）
     */
    public function script()
    {
        $id = $this->request->param('id/d', 0);
        $task = $this->modelClass->get($id);
        if (!$task) {
            $this->error('任务不存在');
        }

        // 读取模块设置中的触发器密钥
        $moduleRow  = Db::name('Module')->where('module', 'aimodule')->value('setting');
        $moduleSetting = $moduleRow ? @unserialize($moduleRow) : [];
        if (!is_array($moduleSetting)) {
            $moduleSetting = [];
        }
        $defaultFile = APP_PATH . 'aimodule/install/setting.php';
        if (is_file($defaultFile)) {
            $default = include $defaultFile;
            if (is_array($default)) {
                $moduleSetting = array_merge($default, $moduleSetting);
            }
        }
        $triggerKey = $moduleSetting['trigger_key'] ?? '';

        $domain = $this->request->domain();

        $this->assign([
            'task'        => $task,
            'domain'      => $domain,
            'trigger_key' => $triggerKey,
        ]);
        return $this->fetch();
    }

    /**
     * 执行日志
     */
    public function logs()
    {
        $taskId = $this->request->param('id/d', 0);
        if ($this->request->isAjax()) {
            $page  = $this->request->param('page/d', 1);
            $limit = $this->request->param('limit/d', 15);
            $query = Db::name('aimodule_task_log')->where('task_id', $taskId)->order('id desc');
            $count = $query->count();
            $data  = $query->page($page, $limit)->select();
            return json(['code' => 0, 'count' => $count, 'data' => $data]);
        }
        $this->assign('taskId', $taskId);
        return $this->fetch();
    }

    /**
     * 初始化预置数据（角色→任务）
     */
    public function init()
    {
        if ($this->request->isPost()) {
            $now = time();
            $msg = [];
            try {
                // 1. 角色
                $role = Db::name('aimodule_role')->where('name', 'AI内容创作专家')->find();
                if ($role) {
                    $msg[] = "角色 [AI内容创作专家] 已存在 (ID:{$role['id']})";
                    $roleId = $role['id'];
                } else {
                    $roleId = Db::name('aimodule_role')->insertGetId([
                        'name' => 'AI内容创作专家', 'model_id' => 4,
                        'system_prompt' => '你是一位资深内容创作专家，专注于网站开发和API服务领域。',
                        'status' => 1, 'create_time' => $now, 'update_time' => $now,
                    ]);
                    $msg[] = "角色 [AI内容创作专家] 创建成功 (ID:{$roleId})";
                }

                // 2. 任务（直接绑定角色）
                $task = Db::name('aimodule_task')->where('code', 'kb_article_publish')->find();
                if ($task) {
                    $msg[] = "任务 [kb_article_publish] 已存在 (ID:{$task['id']})";
                } else {
                    $callbackParams = json_encode(['catid' => 196, 'status' => 1, 'uid' => 1, 'author' => 'AI助手'], JSON_UNESCAPED_UNICODE);
                    $taskId = Db::name('aimodule_task')->insertGetId([
                        'name' => '知识库文章编写发布', 'code' => 'kb_article_publish',
                        'role_id' => $roleId, 'max_tokens' => 8192,
                        'cron_type' => 'enabled', 'callback_action' => 'cms_publish',
                        'callback_params' => $callbackParams,
                        'status' => 1, 'create_time' => $now, 'update_time' => $now,
                    ]);
                    $msg[] = "任务 [kb_article_publish] 创建成功 (ID:{$taskId})";
                }

                $this->success('初始化完成：' . implode('；', $msg));
            } catch (\Exception $e) {
                $this->error('初始化失败: ' . $e->getMessage());
            }
        }
    }
}
