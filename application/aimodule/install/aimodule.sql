-- ============================================================
-- AI自动化平台模块 - 建表 + 预置数据
-- 前缀占位符 __PREFIX__ 由安装程序替换为实际前缀
-- ============================================================

-- -----------------------------------------------------------
-- 1. AI 模型注册表
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__aimodule_model` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '模型显示名称',
  `provider` varchar(50) NOT NULL DEFAULT '' COMMENT '提供商(deepseek/qwen/kimi/glm/minimax/dashscope)',
  `model_id` varchar(100) NOT NULL DEFAULT '' COMMENT 'API调用标识',
  `type` varchar(20) NOT NULL DEFAULT 'text' COMMENT '模型类型:text/image',
  `description` varchar(500) NOT NULL DEFAULT '' COMMENT '模型描述',
  `input_price` decimal(10,4) NOT NULL DEFAULT '0.0000' COMMENT '输入价(元/百万token)',
  `output_price` decimal(10,4) NOT NULL DEFAULT '0.0000' COMMENT '输出价(元/百万token)',
  `context_length` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '最大上下文长度',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态:1启用0停用',
  `listorder` int(10) NOT NULL DEFAULT '0' COMMENT '排序',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `model_id` (`model_id`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI模型注册表';

-- -----------------------------------------------------------
-- 2. AI 角色表
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__aimodule_role` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '角色名称',
  `model_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '关联aimodule_model.id',
  `system_prompt` mediumtext COMMENT '初始化指令(System Prompt)',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态:1启用0停用',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `model_id` (`model_id`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI角色表';

-- -----------------------------------------------------------
-- 3. AI 任务表
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__aimodule_task` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '任务名称',
  `code` varchar(50) NOT NULL DEFAULT '' COMMENT '任务标识(脚本命名和CLI调用)',
  `role_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '关联aimodule_role.id',
  `task_prompt` mediumtext COMMENT '任务指令(支持{{变量}}占位符)',
  `variables` text COMMENT '自定义变量定义(JSON)',
  `max_tokens` int(10) unsigned NOT NULL DEFAULT '8192' COMMENT '单次任务最大Token数(0=不限制)',
  `cron_type` varchar(20) NOT NULL DEFAULT 'enabled' COMMENT '计划任务类型:enabled/disabled',
  `cron_interval` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '计划任务执行间隔(分钟,0=不限制)',
  `cron_daily_limit` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '每天最多执行次数(0=不限制)',
  `url_sign` varchar(64) NOT NULL DEFAULT '' COMMENT 'URL触发签名密钥',
  `callback_action` varchar(50) NOT NULL DEFAULT '' COMMENT '回调动作标识(cms_publish/article_comment等)',
  `callback_params` text COMMENT '回调动作参数(JSON)',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态:1开启0停用',
  `last_run_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '最后执行时间',
  `run_count` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '累计执行次数',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `role_id` (`role_id`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI任务表';

-- -----------------------------------------------------------
-- 4. AI 任务执行日志表
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__aimodule_task_log` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `task_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '关联aimodule_task.id',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '0=执行中1=成功2=失败',
  `input_data` mediumtext COMMENT '输入数据(JSON)',
  `output_data` mediumtext COMMENT '输出结果(JSON)',
  `error_msg` varchar(1000) NOT NULL DEFAULT '' COMMENT '错误信息',
  `tokens_used` int(10) unsigned NOT NULL DEFAULT '0' COMMENT 'Token消耗',
  `cost` decimal(10,6) NOT NULL DEFAULT '0.000000' COMMENT '本次花费(元)',
  `duration_ms` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '耗时(ms)',
  `trigger_type` varchar(20) NOT NULL DEFAULT 'manual' COMMENT '触发方式:url_get/url_post/manual',
  `callback_result` text COMMENT '回调执行结果(JSON)',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `finish_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '完成时间',
  PRIMARY KEY (`id`),
  KEY `task_id` (`task_id`),
  KEY `status` (`status`),
  KEY `create_time` (`create_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI任务执行日志表';

-- -----------------------------------------------------------
-- 5. AI 记忆表
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__aimodule_memory` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `task_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '关联任务ID',
  `task_code` varchar(50) NOT NULL DEFAULT '' COMMENT '任务标识',
  `scope` varchar(20) NOT NULL DEFAULT 'global' COMMENT '作用域:global/role',
  `role_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '关联角色ID(scope=role时)',
  `memory_type` varchar(20) NOT NULL DEFAULT 'topic' COMMENT '记忆类型:topic/insight/lesson/selection',
  `content` text COMMENT '记忆内容',
  `quality_score` tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT '质量评分(0-10,0=未评)',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  PRIMARY KEY (`id`),
  KEY `task_code` (`task_code`),
  KEY `scope` (`scope`),
  KEY `memory_type` (`memory_type`),
  KEY `create_time` (`create_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI记忆表';

-- -----------------------------------------------------------
-- 6. AI 任务反馈表
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__aimodule_task_feedback` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `task_log_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '关联aimodule_task_log.id',
  `task_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '关联aimodule_task.id',
  `rating` tinyint(1) NOT NULL DEFAULT '1' COMMENT '评价:1满意 0不满意',
  `comment` text COMMENT '反馈内容',
  `suggested_prompt` text COMMENT 'AI建议的改进prompt',
  `status` varchar(20) NOT NULL DEFAULT 'pending' COMMENT '状态:pending/applied/dismissed',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  PRIMARY KEY (`id`),
  KEY `task_log_id` (`task_log_id`),
  KEY `task_id` (`task_id`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI任务反馈表';

-- ============================================================
-- 预置数据
-- ============================================================

-- -----------------------------------------------------------
-- 预置 AI 模型
-- -----------------------------------------------------------
INSERT INTO `__PREFIX__aimodule_model` (`name`, `provider`, `model_id`, `type`, `description`, `input_price`, `output_price`, `context_length`, `status`, `listorder`, `create_time`, `update_time`) VALUES
('DeepSeek V4 Pro', 'deepseek', 'deepseek-v4-pro-0813', 'text', 'DeepSeek 旗舰模型，复杂推理与代码生成', 4.0000, 16.0000, 128000, 1, 100, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('DeepSeek V4 Flash', 'deepseek', 'deepseek-v4-flash-0731', 'text', 'DeepSeek 轻量模型，高性价比', 0.5000, 2.0000, 128000, 1, 99, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('Qwen 3.8 Max', 'qwen', 'qwen3.8-max', 'text', '通义千问旗舰模型', 4.0000, 16.0000, 131072, 1, 90, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('Qwen 3.7 Plus', 'qwen', 'qwen3.7-plus', 'text', '通义千问增强模型', 2.0000, 8.0000, 131072, 1, 89, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('Qwen 3.7 Flash', 'qwen', 'qwen3.7-flash', 'text', '通义千问轻量模型', 0.5000, 2.0000, 131072, 1, 88, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('Kimi K3', 'kimi', 'kimi-k3', 'text', '月之暗面旗舰模型，长上下文', 4.0000, 16.0000, 131072, 1, 80, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('Kimi K2.7 Code', 'kimi', 'kimi-k2.7-code', 'text', 'Kimi 代码专用模型', 2.0000, 8.0000, 131072, 1, 79, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('GLM 5.1', 'glm', 'glm-5.1', 'text', '智谱旗舰模型', 4.0000, 16.0000, 128000, 1, 70, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('GLM 5', 'glm', 'glm-5', 'text', '智谱通用模型', 2.0000, 8.0000, 128000, 1, 69, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('MiniMax M3', 'minimax', 'MiniMax-M3', 'text', 'MiniMax 旗舰模型', 2.0000, 8.0000, 1000000, 1, 60, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('通义万相 Pro', 'dashscope', 'wan2.7-image-pro', 'image', '通义万相图片生成 Pro', 0.0000, 0.1600, 0, 1, 50, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('Qwen Image Pro', 'dashscope', 'qwen-image-3.0-pro', 'image', 'Qwen 图片生成 Pro', 0.0000, 0.1200, 0, 1, 49, UNIX_TIMESTAMP(), UNIX_TIMESTAMP());
