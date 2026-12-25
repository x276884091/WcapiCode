<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 任务执行引擎（编排层）
// | 完整链路: Task → Role → Model → DashScopeClient
// |
// | 职责划分（v2.1 拆分）：
// |   TaskExecutor     - 执行编排、预检、日志记录（本文件）
// |   TaskLock         - 并发锁、僵尸清理
// |   VariableResolver - 模板变量替换
// |   DashScopeClient  - AI 平台 HTTP 客户端
// +----------------------------------------------------------------------
namespace app\aimodule\service;

use think\Db;
use think\Exception;
use app\aimodule\model\AiModel;
use app\aimodule\model\AiRole;
use app\aimodule\model\AiTask;
use app\aimodule\service\handler\CallbackHandlerInterface;

class TaskExecutor
{
    /** @var TaskLock 并发锁管理 */
    protected $lock;

    /** @var VariableResolver 模板变量替换 */
    protected $resolver;

    public function __construct()
    {
        $this->lock     = new TaskLock();
        $this->resolver = new VariableResolver();
    }

    /**
     * 执行指定任务（完整流程）
     *
     * @param int    $taskId      任务ID
     * @param string $triggerType 触发方式: url_get/url_post/manual
     * @return array ['status' => 'success'|'error', 'message' => '...', 'data' => [...]]
     */
    public function execute($taskId, $triggerType = 'url_get')
    {
        $startTime = microtime(true);

        // 0. 主动清理僵尸日志（每次都执行，避免仅 1% 概率导致僵尸长期遗留）
        try { $this->lock->cleanupZombieLogs(); } catch (\Exception $e) {}

        // 1. 加载任务
        $task = AiTask::get($taskId);
        if (!$task) {
            return ['status' => 'error', 'message' => '任务不存在'];
        }

        // 1.5 计划任务频率限制检查（时段 + 间隔 + 日限）
        if ($task['cron_type'] === 'enabled') {
            // 时段限制：仅在允许的小时区间内自动执行（如低谷折扣时段 0-6 点）；手动触发不受限
            if ($triggerType !== 'manual') {
                $settings = $this->loadSettings();
                $winStart = intval($settings['task_window_start'] ?? 0);
                $winEnd   = intval($settings['task_window_end'] ?? 0);
                if ($winStart !== $winEnd) {
                    $hour     = intval(date('G'));
                    $inWindow = ($winStart < $winEnd)
                        ? ($hour >= $winStart && $hour < $winEnd)
                        : ($hour >= $winStart || $hour < $winEnd); // 跨零点区间
                    if (!$inWindow) {
                        return ['status' => 'skip', 'message' => "当前 {$hour} 点不在允许执行时段 {$winStart}:00-" . $winEnd . ":00，已跳过"];
                    }
                }
            }

            // 间隔检查：距上次执行不足 N 分钟则跳过
            $interval = intval($task['cron_interval'] ?? 0);
            if ($interval > 0 && $task['last_run_time'] > 0) {
                $elapsed = time() - $task['last_run_time'];
                if ($elapsed < $interval * 60) {
                    $remainMin = ceil(($interval * 60 - $elapsed) / 60);
                    return ['status' => 'skip', 'message' => "距上次执行不足 {$interval} 分钟，还需等待 {$remainMin} 分钟"];
                }
            }

            // 日限检查：今日已执行次数达到上限则跳过
            $dailyLimit = intval($task['cron_daily_limit'] ?? 0);
            if ($dailyLimit > 0) {
                $todayStart = strtotime(date('Y-m-d'));
                $todayCount = Db::name('aimodule_task_log')
                    ->where('task_id', $task['id'])
                    ->where('create_time', '>=', $todayStart)
                    ->count();
                if ($todayCount >= $dailyLimit) {
                    return ['status' => 'skip', 'message' => "今日已执行 {$todayCount} 次，达到上限 {$dailyLimit} 次"];
                }
            }
        }

        // 2. 获取并发锁（内置僵尸锁接管逻辑）
        if (!$this->lock->acquire($task['code'])) {
            return ['status' => 'error', 'message' => '任务正在执行中，请稍后再试'];
        }

        // 3. 创建执行日志
        $logId = Db::name('aimodule_task_log')->insertGetId([
            'task_id'      => $task['id'],
            'status'       => 0, // 执行中
            'trigger_type' => $triggerType,
            'create_time'  => time(),
        ]);

        // 3.5 注册 shutdown 兜底：进程致命错误时释放锁并标记日志失败
        // 注：PHP-FPM SIGKILL 强杀不会触发 shutdown，但 SIGTERM/致命错误会触发
        $taskCode = $task['code'];
        register_shutdown_function(function () use ($logId, $taskCode, $startTime) {
            $err = error_get_last();
            $isFatal = $err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR]);
            if ($isFatal) {
                try {
                    $current = Db::name('aimodule_task_log')->where('id', $logId)->find();
                    if ($current && intval($current['status']) === 0) {
                        Db::name('aimodule_task_log')->where('id', $logId)->update([
                            'status'      => 2,
                            'error_msg'   => mb_substr('致命错误: ' . $err['message'] . ' @ ' . basename($err['file']) . ':' . $err['line'], 0, 1000),
                            'duration_ms' => (int)((microtime(true) - $startTime) * 1000),
                            'finish_time' => time(),
                        ]);
                    }
                } catch (\Exception $e) {}
                try { $this->lock->release($taskCode); } catch (\Exception $e) {}
            }
        });

        try {
            // 4. 全链路预检
            $chain = $this->validateChain($task);

            // 5. 检查每日预算
            $this->checkDailyBudget();

            // 5.5 回调预检：Handler 可判断本次是否无需执行（如无待评论文章）
            if (!empty($task['callback_action'])) {
                $handler = $this->resolveHandler($task['callback_action']);
                if ($handler && method_exists($handler, 'preflight')) {
                    $preflight = $handler->preflight($task);
                    if (is_array($preflight) && ($preflight['status'] ?? '') === 'skip') {
                        Db::name('aimodule_task_log')->where('id', $logId)->update([
                            'status'          => 1,
                            'callback_result' => json_encode(['status' => 'skipped', 'message' => $preflight['message'] ?? '本次跳过'], JSON_UNESCAPED_UNICODE),
                            'finish_time'     => time(),
                        ]);
                        return ['status' => 'success', 'message' => $preflight['message'] ?? '本次无可处理目标，已跳过', 'data' => ['skipped' => true]];
                    }
                }
            }

            // 6. 解析模板变量，替换 task_prompt
            $customVars = json_decode($task['variables'], true) ?: [];
            $taskPrompt = $this->resolver->resolve(
                $task['task_prompt'],
                $customVars,
                $task,
                [$this, 'resolveHandler']
            );

            // 7. 构建 messages
            $messages = $this->buildMessages($task, $chain['role'], $taskPrompt);

            // 8. 调用 AI
            $client = new DashScopeClient();
            $result = $client->chatWithRetry($messages, [
                'model'      => $chain['model']['model_id'],
                'max_tokens' => $task['max_tokens'] ?: 8192,
            ]);

            // 9. 计算 cost
            $usage = $result['usage'] ?? [];
            $cost  = $this->calculateCost($usage, $chain['model']);
            $tokensUsed = isset($usage['total_tokens']) ? (int) $usage['total_tokens'] : 0;

            // 10. 执行回调动作（如发布CMS文章）
            $callbackResult = null;
            if (!empty($task['callback_action'])) {
                $callbackParams = json_decode($task['callback_params'], true) ?: [];
                $callbackResult = $this->executeCallback($task['callback_action'], $callbackParams, $result['content'], $logId);
                // 图片生成成本并入本次总成本（图片模型按张计价，不含在 chat usage 内）
                if (is_array($callbackResult) && isset($callbackResult['image_cost'])) {
                    $cost = round($cost + floatval($callbackResult['image_cost']), 6);
                }
            }

            // 10.5 回调业务失败判定：AI 调用成功但落地失败（如缺元数据未发布文章）
            $callbackFailed = is_array($callbackResult) && ($callbackResult['status'] ?? '') === 'error';

            // 11. 记录日志（回调失败时标记为失败，避免静默成功）
            $durationMs = (int) ((microtime(true) - $startTime) * 1000);
            $logUpdate = [
                'status'       => $callbackFailed ? 2 : 1,
                'input_data'   => json_encode(['messages' => $messages], JSON_UNESCAPED_UNICODE),
                'output_data'  => json_encode($result, JSON_UNESCAPED_UNICODE),
                'tokens_used'  => $tokensUsed,
                'cost'         => $cost,
                'duration_ms'  => $durationMs,
                'finish_time'  => time(),
            ];
            if ($callbackResult !== null) {
                $logUpdate['callback_result'] = json_encode($callbackResult, JSON_UNESCAPED_UNICODE);
            }
            if ($callbackFailed) {
                $logUpdate['error_msg'] = mb_substr('回调失败: ' . ($callbackResult['message'] ?? ''), 0, 1000);
            }
            Db::name('aimodule_task_log')->where('id', $logId)->update($logUpdate);

            // 12. 仅真正成功才累加执行计数
            if (!$callbackFailed) {
                AiTask::where('id', $task['id'])->update([
                    'last_run_time' => time(),
                    'run_count'     => Db::raw('run_count + 1'),
                ]);
            }

            if ($callbackFailed) {
                return [
                    'status'  => 'error',
                    'message' => $callbackResult['message'] ?? '回调处理失败',
                    'data'    => [
                        'tokens_used' => $tokensUsed,
                        'cost'        => $cost,
                        'duration_ms' => $durationMs,
                        'callback_result' => $callbackResult,
                    ],
                ];
            }

            return [
                'status'  => 'success',
                'message' => '任务执行成功',
                'data'    => [
                    'content'        => $result['content'],
                    'tokens_used'    => $tokensUsed,
                    'cost'           => $cost,
                    'duration_ms'    => $durationMs,
                    'callback_result' => $callbackResult,
                ],
            ];
        } catch (\Exception $e) {
            $durationMs = (int) ((microtime(true) - $startTime) * 1000);
            Db::name('aimodule_task_log')->where('id', $logId)->update([
                'status'      => 2,
                'error_msg'   => mb_substr($e->getMessage(), 0, 1000),
                'duration_ms' => $durationMs,
                'finish_time' => time(),
            ]);
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (\Throwable $e) {
            // 兼容 PHP 7+ 的 Error 类型（TypeError/DivisionByZeroError 等）
            $durationMs = (int) ((microtime(true) - $startTime) * 1000);
            Db::name('aimodule_task_log')->where('id', $logId)->update([
                'status'      => 2,
                'error_msg'   => mb_substr(get_class($e) . ': ' . $e->getMessage(), 0, 1000),
                'duration_ms' => $durationMs,
                'finish_time' => time(),
            ]);
            return ['status' => 'error', 'message' => $e->getMessage()];
        } finally {
            $this->lock->release($task['code']);
            // 清理旧日志（1% 概率，避免每次都扫描）
            if (mt_rand(1, 100) === 1) {
                try {
                    $setting = $this->loadSettings();
                    $this->lock->cleanupOldLogs(intval($setting['log_retain_days'] ?? 0));
                } catch (\Exception $e) {}
            }
        }
    }



    // ==================== 预检与模型选取 ====================

    /**
     * 全链路预检：Task → Role 启用 + 从模块设置加载模型
     */
    protected function validateChain($task)
    {
        if (!$task['status']) {
            throw new Exception('任务已停用');
        }

        $role = AiRole::get($task['role_id']);
        if (!$role) {
            throw new Exception('关联角色不存在');
        }
        if (!$role['status']) {
            throw new Exception('角色已停用');
        }

        // 从模块设置读取文字创作模型（按类型选择，不受角色影响）
        $model = $this->getModelFromSettings('model_text');
        if (!$model) {
            throw new Exception('AI 模型未配置或已停用，请在模块设置中配置');
        }

        return [
            'role'  => $role,
            'model' => $model,
        ];
    }

    /**
     * 从模块设置中获取指定类型的模型
     * 回退策略：指定类型 → model_default → 报错
     *
     * @param string $settingKey 设置键名，如 model_text / model_image / model_code
     * @return array|null 模型记录，不存在或停用返回 null
     */
    public function getModelFromSettings($settingKey = 'model_text')
    {
        $settings = $this->loadSettings();
        $modelId  = intval($settings[$settingKey] ?? 0);

        // 指定类型未配置时回退到通用默认
        if ($modelId <= 0) {
            $modelId = intval($settings['model_default'] ?? 0);
        }
        if ($modelId <= 0) {
            return null;
        }

        $model = AiModel::where('id', $modelId)->where('status', 1)->find();
        return $model ? $model->toArray() : null;
    }

    /**
     * 获取廉价文本模型（记忆分析/元数据补全等辅助调用）
     * 优先模块设置 model_memory；未配置则自动选启用文本模型中 input_price 最低者
     */
    public function getCheapTextModel()
    {
        $settings = $this->loadSettings();
        $modelId  = intval($settings['model_memory'] ?? 0);
        if ($modelId <= 0) {
            $modelId = intval($settings['model_default'] ?? 0);
        }
        if ($modelId > 0) {
            $model = AiModel::where('id', $modelId)->where('status', 1)->find();
            if ($model) {
                return $model->toArray();
            }
        }
        $model = AiModel::where('type', 'text')->where('status', 1)
            ->order('input_price asc, id asc')->find();
        return $model ? $model->toArray() : null;
    }

    // ==================== messages 构建 ====================

    /**
     * 构建 messages
     *
     * Layer 1: 项目知识库（web_knowledgedoc.md，全局共享）
     * Layer 2: AI 自我认知（ai_self_awareness.md）
     * Layer 3: role.system_prompt（角色专业指令 + 内容安全底线）
     * user: task_prompt（任务指令，含任务专属人设，变量替换后）
     */
    protected function buildMessages($task, $role, $taskPrompt)
    {
        $systemMessage = '';

        // Layer 1: 注入项目知识库
        $knowledge = $this->loadProjectKnowledge();
        if (!empty($knowledge)) {
            $systemMessage .= "# 项目知识库（以下是你所服务项目的核心信息，请在回答时参考）\n\n" . $knowledge;
        }

        // Layer 2: 注入自我认知
        $awareness = $this->loadSelfAwareness();
        if (!empty($awareness)) {
            $systemMessage .= "\n\n---\n\n" . $awareness;
        }

        // Layer 3: 角色指令
        $rolePrompt = $role['system_prompt'] ?? '';
        if (!empty($rolePrompt)) {
            $systemMessage .= "\n\n---\n\n" . $rolePrompt;
        }

        $messages = [];
        if (!empty($systemMessage)) {
            $messages[] = ['role' => 'system', 'content' => $systemMessage];
        }
        $messages[] = ['role' => 'user', 'content' => $taskPrompt];

        return $messages;
    }

    /**
     * 加载项目知识库文档
     * 静态基座（aimodule/knowledge/web_knowledgedoc.md，路径由 config('web_knowledgedoc') 指定，未配置时不加载）
     * + 动态数据（产品列表/价格/错误码实时查库）
     */
    protected function loadProjectKnowledge()
    {
        $docPath = config('web_knowledgedoc');
        $content = '';
        if (!empty($docPath)) {
            $filePath = ROOT_PATH . ltrim($docPath, '/');
            if (is_file($filePath)) {
                $content = @file_get_contents($filePath) ?: '';
            }
        }

        // 追加动态产品列表（实时查库，永不过时）
        $dynamic = $this->loadDynamicProductData();
        if (!empty($dynamic)) {
            $content .= "\n\n---\n\n" . $dynamic;
        }

        return $content;
    }

    /**
     * 从数据库实时加载 API 产品列表与错误码
     * 每次执行任务时查询，确保 AI 获取的信息始终是最新的
     */
    protected function loadDynamicProductData()
    {
        $md = '';

        // --- 产品列表（按品类分组） ---
        $categories = Db::name('getapi_category')->where('status', 1)->order('listorder', 'asc')->column('name', 'id');
        $products   = Db::name('getapi_product')
            ->where('status', 1)
            ->field('jk_mark, name, category_id, price, price_mode')
            ->order('category_id', 'asc')
            ->order('listorder', 'desc')
            ->select();

        if (!empty($products)) {
            $total = count($products);
            $catCount = count(array_unique(array_column($products, 'category_id')));
            $md .= "## 六、API 产品全景（当前 {$total} 个接口，{$catCount} 个品类，实时数据）\n\n";

            // 按品类分组
            $grouped = [];
            foreach ($products as $p) {
                $grouped[$p['category_id']][] = $p;
            }

            foreach ($grouped as $catId => $items) {
                $catName = $categories[$catId] ?? "未知分类({$catId})";
                $md .= "### " . $catName . "（" . count($items) . " 个）\n\n";
                $md .= "| 接口 CODE | 产品名称 | 计费模式 | 价格 |\n";
                $md .= "|-----------|---------|---------|------|\n";
                foreach ($items as $p) {
                    $priceText = $this->formatPrice($p);
                    $md .= "| {$p['jk_mark']} | {$p['name']} | " . $this->priceModeText($p['price_mode']) . " | {$priceText} |\n";
                }
                $md .= "\n";
            }
        }

        // --- 错误码速查表 ---
        // 与 /doc?page=error_codes 及 ApiResponse::httpStatus() 逐条同口径；
        // 40102（签名校验失败）/ 40103（已开启安全签名）/ 997（API调用已关闭）已随静态签名下线删除。
        $md .= "## 七、错误码速查表\n\n";
        $md .= "凭证载体只有两种：`Authorization: Bearer <key>`（首选）或 URL `?appkey=<key>`（支持但不推荐，key 会进访问日志）。"
             . "key 可填主key（appkey）或副key（dep_key），两把在 API 与 MCP 上权限等同。"
             . "业务参数一律用 JSON body（`Content-Type: application/json`），发 POST 表单会得到 40002。"
             . "**已取消 pid + sign 静态签名**；**已废弃 X-AppKey 头与 POST form 的 appkey**，只带它们会返回 40101。\n\n";
        $md .= "| 错误码 | HTTP | 说明 | 处理建议 |\n";
        $md .= "|--------|------|------|---------|\n";
        $md .= "| 0 | 200 | 成功 | - |\n";
        $md .= "| 40001 | 400 | 缺少接口标识 | 核对 URL 里的 /api/{接口标识} 是否完整 |\n";
        $md .= "| 40002 | 400 | 参数错误 | 对照接口参数说明检查必带项、类型与取值 |\n";
        $md .= "| 40101 | 401 | 凭证无效（不存在/为空/不足32位/含空白），或用户不存在/已禁用，或账号级 API 总开关已关闭 | 核对 key；前往用户中心-API设置-通用配置检查开关与账号状态 |\n";
        $md .= "| 40104 | 403 | 本次命中的那把 key 已关闭（主key 看 appkey_enabled，副key 看 dep_enabled） | 前往对应「主key」/「副key」选项卡开启；两把开关独立，也可改用另一把 |\n";
        $md .= "| 40106 | 403 | IP 不在本次命中的那把 key 的白名单内 | 在对应选项卡补充出口 IP（支持单 IP 与 CIDR）；开关开启而列表为空 = 全部拒绝 |\n";
        $md .= "| 40201 | 402 | 点数余额不足 | 充值点数后重试；后付费接口另有最低余额门槛 |\n";
        $md .= "| 40301 | 403 | 尚未申请该接口 | 前往接口详情页申请 |\n";
        $md .= "| 40302 | 403 | 产品不存在或已下架 | 核对接口 CODE 是否正确 |\n";
        $md .= "| 50000 | 500 | 平台内部错误 | 稍后重试；持续失败附 request_id 联系客服 |\n";
        $md .= "| 50001 | 500 | 服务请求失败 | 稍后重试 |\n";
        $md .= "| 501xx | 502 | 服务鉴权或配额异常 | 联系平台客服 |\n";
        $md .= "| 502xx | 502 | 接口业务错误（查询无结果、内容不合规等） | 按 desc 提示处理，失败不扣费 |\n";
        $md .= "| 503xx | 503 | 后端通道已停用 | 稍后重试或联系客服 |\n";
        $md .= "\n部分接口会返回更细粒度的业务错误码并原样透传（如 40003 缺少必填参数、40401 接口不存在、40303 接口已停用）；"
             . "限流类 429xx 返回 HTTP 429。MCP 通道走 JSON-RPC，error.code 统一为 -32000，"
             . "具体原因看 error.message，HTTP 状态码与上表一致。\n";

        return $md;
    }

    /**
     * 计费模式的对客名称
     * 注入 AI 的上下文不得出现内部枚举名与通道名，避免 AI 写文章时转述外泄；
     * 口径与 /doc?page=error_codes、/docs 卡片一致
     */
    protected function priceModeText($mode)
    {
        $map = [
            'per_call'          => '按次计费',
            'per_input_chars'   => '按输入字符计费',
            'per_image'         => '按张数计费',
            'per_page'          => '按页数计费',
            'per_second'        => '按时长计费',
            'per_size'          => '按文件大小计费',
            'per_upstream_cost' => '按用量后付费',
        ];
        return isset($map[$mode]) ? $map[$mode] : '详见接口详情页';
    }

    /**
     * 格式化产品价格显示
     */
    protected function formatPrice($product)
    {
        switch ($product['price_mode']) {
            case 'per_call':
                return '¥' . $product['price'] . '/次';
            case 'per_input_chars':
                return '¥' . $product['price'] . '/百字符';
            case 'per_image':
                return '¥' . $product['price'] . '/张';
            case 'per_page':
                return '¥' . $product['price'] . '/页';
            case 'per_second':
                return '¥' . $product['price'] . '/秒';
            case 'per_size':
                return '¥' . $product['price'] . '/100kb';
            case 'per_upstream_cost':
                $priceDes = trim((string) ($product['price_des'] ?? ''));
                return $priceDes !== '' ? $priceDes : '按用量后付费';
            default:
                return '¥' . $product['price'];
        }
    }

    /**
     * 加载 AI 自我认知文档
     * 从 aimodule/knowledge/ai_self_awareness.md 读取 AI 的自省与演进记录
     * 内部文档，只能放模块目录（Web 根 public/ 之外），不得放回 public/ 对外暴露
     */
    protected function loadSelfAwareness()
    {
        $filePath = APP_PATH . 'aimodule/knowledge/ai_self_awareness.md';
        if (!is_file($filePath)) {
            return '';
        }
        return @file_get_contents($filePath) ?: '';
    }

    // ==================== 回调机制 ====================

    /**
     * 执行回调动作（策略模式：每种 callback_action 对应独立 Handler 类）
     *
     * 映射规则: cms_publish → CmsPublishHandler, article_comment → ArticleCommentHandler
     * Handler 位于 service/handler/ 目录，实现 CallbackHandlerInterface 接口
     */
    protected function executeCallback($action, array $params, $aiContent, $logId)
    {
        $handler = $this->resolveHandler($action);
        if (!$handler) {
            return ['status' => 'skipped', 'message' => '回调处理器不存在: ' . $action];
        }
        return $handler->handle($params, $aiContent, $logId);
    }

    /**
     * 根据回调动作标识实例化 Handler（策略模式统一入口）
     * action 标识转 PascalCase: cms_publish → CmsPublishHandler
     *
     * @return CallbackHandlerInterface|null 处理器不存在或未实现接口返回 null
     */
    public function resolveHandler($action)
    {
        $className = str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', $action)));
        $handlerClass = 'app\\aimodule\\service\\handler\\' . $className . 'Handler';

        if (!class_exists($handlerClass)) {
            return null;
        }

        $handler = new $handlerClass();
        return ($handler instanceof CallbackHandlerInterface) ? $handler : null;
    }

    // ==================== 预算与费用 ====================

    /**
     * 检查每日 Token 预算
     */
    protected function checkDailyBudget()
    {
        $setting = $this->loadSettings();
        $budget = intval($setting['daily_token_budget'] ?? 1000000);
        if ($budget <= 0) {
            return; // 0 或负数表示不限制
        }

        $todayStart = strtotime(date('Y-m-d'));
        $todayUsed = Db::name('aimodule_task_log')
            ->where('create_time', '>=', $todayStart)
            ->where('status', 1)
            ->sum('tokens_used');

        if ($todayUsed >= $budget) {
            throw new Exception("今日 Token 预算已用尽（已用: {$todayUsed} / 预算: {$budget}）");
        }
    }

    /**
     * 计算本次花费
     * cost = (prompt_tokens / 1000000 * model.input_price) + (completion_tokens / 1000000 * model.output_price)
     */
    protected function calculateCost(array $usage, $model)
    {
        $promptTokens     = isset($usage['prompt_tokens']) ? (int) $usage['prompt_tokens'] : 0;
        $completionTokens = isset($usage['completion_tokens']) ? (int) $usage['completion_tokens'] : 0;

        $inputPrice  = floatval(isset($model['input_price']) ? $model['input_price'] : 0);
        $outputPrice = floatval(isset($model['output_price']) ? $model['output_price'] : 0);

        $cost = ($promptTokens / 1000000 * $inputPrice) + ($completionTokens / 1000000 * $outputPrice);

        return round($cost, 6);
    }

    /**
     * 加载模块设置
     */
    protected function loadSettings()
    {
        $row = Db::name('Module')->where('module', 'aimodule')->value('setting');
        $setting = $row ? @unserialize($row) : [];

        $defaultFile = APP_PATH . 'aimodule/install/setting.php';
        if (is_file($defaultFile)) {
            $default = include $defaultFile;
            if (is_array($default)) {
                $setting = array_merge($default, is_array($setting) ? $setting : []);
            }
        }

        return $setting;
    }
}
