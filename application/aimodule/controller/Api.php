<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 前台 API 控制器（URL 触发端点，继承 Homebase）
// +----------------------------------------------------------------------
namespace app\aimodule\controller;

use app\common\controller\Homebase;
use app\aimodule\model\AiTask;
use app\aimodule\service\TaskExecutor;

class Api extends Homebase
{
    protected $noNeedLogin = ['run'];

    /**
     * URL 触发任务执行
     * GET:  /ai-task/run?code={code}&key={trigger_key}
     * POST: {"code":"{code}", "key":"{trigger_key}"}
     */
    public function run()
    {
        // 获取参数
        if ($this->request->isPost()) {
            $code = $this->request->post('code/s', '');
            $key  = $this->request->post('key/s', '');
            $triggerType = 'url_post';
        } else {
            $code = $this->request->get('code/s', '');
            $key  = $this->request->get('key/s', '');
            $triggerType = 'url_get';
        }

        if (empty($code)) {
            return json(['code' => 1, 'msg' => '参数 code 不能为空']);
        }

        // 查找任务
        $task = AiTask::where('code', $code)->find();
        if (!$task) {
            return json(['code' => 1, 'msg' => '任务不存在']);
        }

        if (!$task['status']) {
            return json(['code' => 1, 'msg' => '任务已停用']);
        }

        // 验证触发器密钥（从模块设置读取）
        $moduleRow  = \think\Db::name('Module')->where('module', 'aimodule')->value('setting');
        $moduleSetting = $moduleRow ? @unserialize($moduleRow) : [];
        if (!is_array($moduleSetting)) {
            $moduleSetting = [];
        }
        // 合并默认配置
        $defaultFile = APP_PATH . 'aimodule/install/setting.php';
        if (is_file($defaultFile)) {
            $default = include $defaultFile;
            if (is_array($default)) {
                $moduleSetting = array_merge($default, $moduleSetting);
            }
        }
        $triggerKey = $moduleSetting['trigger_key'] ?? '';
        if (empty($triggerKey)) {
            return json(['code' => 1, 'msg' => '触发器密钥未配置']);
        }
        if (!hash_equals($triggerKey, $key)) {
            return json(['code' => 1, 'msg' => '触发器密钥错误']);
        }

        // 简易 IP 限流：每 IP 每分钟最多 10 次触发（FIX-9）
        $ip = $this->request->ip();
        $rateKey = 'aimodule:rate:' . md5($ip);
        $rateCount = intval(cache($rateKey) ?: 0);
        if ($rateCount >= 10) {
            return json(['code' => 1, 'msg' => '请求过于频繁，请稍后重试']);
        }
        cache($rateKey, $rateCount + 1, 60);

        // 执行任务
        $executor = new TaskExecutor();
        $result = $executor->execute($task['id'], $triggerType);

        if ($result['status'] === 'success') {
            return json([
                'code' => 0,
                'msg'  => '执行成功',
                'data' => [
                    'tokens_used' => $result['data']['tokens_used'] ?? 0,
                    'cost'        => $result['data']['cost'] ?? 0,
                    'duration_ms' => $result['data']['duration_ms'] ?? 0,
                ],
            ]);
        } else {
            return json(['code' => 1, 'msg' => $result['message']]);
        }
    }
}
