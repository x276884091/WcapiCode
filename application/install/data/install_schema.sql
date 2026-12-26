DROP TABLE IF EXISTS `yzn_about`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_about` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `about` text COMMENT '关于我们内容(editormd)',
  `contact` text COMMENT '联系我们内容(全局配置)',
  `aptitude` text COMMENT '资质照片列表(JSON)',
  `cooperate` text COMMENT '合作机会内容(editormd)',
  `feature` text COMMENT '特色功能列表(JSON)',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='关于我们主表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_addon_config`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_addon_config` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL DEFAULT '' COMMENT '插件标识',
  `config` mediumtext COMMENT '配置值数组 serialize(name=>value)',
  `createtime` int(10) unsigned DEFAULT NULL,
  `updatetime` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='插件配置值';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_admin`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_admin` (
  `id` smallint(3) unsigned NOT NULL AUTO_INCREMENT COMMENT '用户ID',
  `username` varchar(20) DEFAULT NULL COMMENT '管理账号',
  `password` varchar(32) DEFAULT NULL COMMENT '管理密码',
  `op_password` varchar(32) DEFAULT NULL COMMENT '操作密码（md5+salt）',
  `op_encrypt` varchar(6) DEFAULT NULL COMMENT '操作密码盐',
  `roleid` tinyint(4) unsigned DEFAULT '0',
  `encrypt` varchar(6) DEFAULT NULL COMMENT '加密因子',
  `nickname` char(16) NOT NULL COMMENT '昵称',
  `last_login_time` int(10) unsigned DEFAULT '0' COMMENT '最后登录时间',
  `last_login_ip` char(15) NOT NULL DEFAULT '' COMMENT '最后登录IP',
  `last_login_region` varchar(255) NOT NULL DEFAULT '' COMMENT '上次登录地区',
  `safe_region` varchar(255) NOT NULL DEFAULT '' COMMENT '安全地区(逗号分隔,模糊匹配)',
  `email` varchar(40) DEFAULT NULL,
  `token` varchar(60) NOT NULL DEFAULT '' COMMENT 'Session标识',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  `loginfailure` tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT '连续登录失败次数',
  PRIMARY KEY (`id`),
  KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='管理员表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_admin_loginlog`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_admin_loginlog` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT COMMENT '日志ID',
  `uid` smallint(3) unsigned NOT NULL DEFAULT '0' COMMENT '管理员ID',
  `username` varchar(30) NOT NULL DEFAULT '' COMMENT '管理员用户名',
  `login_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '登录时间戳',
  `login_ip` varchar(50) NOT NULL DEFAULT '' COMMENT '登录IP',
  `region` varchar(100) NOT NULL DEFAULT '' COMMENT 'IP地区',
  `network` varchar(50) NOT NULL DEFAULT '' COMMENT '网络运营商',
  `device` varchar(20) NOT NULL DEFAULT '' COMMENT '设备类型(PC/Mobile)',
  `os` varchar(50) NOT NULL DEFAULT '' COMMENT '操作系统',
  `browser` varchar(80) NOT NULL DEFAULT '' COMMENT '浏览器',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态：1成功 0失败',
  `is_offsite` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否异地：1是 0否',
  PRIMARY KEY (`id`),
  KEY `idx_uid` (`uid`),
  KEY `idx_login_time` (`login_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='管理员登录日志';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_adminlog`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_adminlog` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT COMMENT '日志ID',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  `uid` smallint(3) NOT NULL DEFAULT '0' COMMENT '操作者ID',
  `info` text NOT NULL COMMENT '说明',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0',
  `ip` char(15) NOT NULL DEFAULT '' COMMENT '操作IP',
  `get` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='操作日志';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_aimodule_model`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_aimodule_model` (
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
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_aimodule_role`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_aimodule_role` (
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
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_aimodule_task`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_aimodule_task` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '任务名称',
  `code` varchar(50) NOT NULL DEFAULT '' COMMENT '任务标识(脚本命名和CLI调用)',
  `role_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '关联aimodule_role.id',
  `task_prompt` mediumtext COMMENT '任务指令(支持{{变量}}占位符)',
  `variables` text COMMENT '自定义变量定义(JSON)',
  `max_tokens` int(10) unsigned NOT NULL DEFAULT '8192' COMMENT '单次任务最大Token数(0=不限制)',
  `cron_type` varchar(20) NOT NULL DEFAULT 'shell' COMMENT '计划任务类型:shell/url_get/url_post/disabled',
  `cron_interval` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '计划任务执行间隔(分钟,0=不限制)',
  `cron_daily_limit` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '每天最多执行次数(0=不限制)',
  `callback_action` varchar(50) NOT NULL DEFAULT '' COMMENT '回调动作: cms_publish 等',
  `callback_params` text COMMENT '回调参数 JSON',
  `url_sign` varchar(64) NOT NULL DEFAULT '' COMMENT 'URL触发签名密钥',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态:1开启0停用',
  `last_run_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '最后执行时间',
  `run_count` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '累计执行次数',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `status` (`status`),
  KEY `role_id` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI任务表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_aimodule_task_feedback`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_aimodule_task_feedback` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `task_log_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '关联aimodule_task_log.id',
  `task_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '关联aimodule_task.id',
  `rating` tinyint(1) NOT NULL DEFAULT '1' COMMENT '评价:1满意 0不满意',
  `comment` text COMMENT '反馈内容',
  `suggested_prompt` text COMMENT 'AI建议的改进后prompt',
  `status` varchar(20) NOT NULL DEFAULT 'pending' COMMENT '状态:pending待处理/applied已应用/dismissed已忽略',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  PRIMARY KEY (`id`),
  KEY `task_log_id` (`task_log_id`),
  KEY `task_id` (`task_id`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI任务反馈表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_aimodule_task_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_aimodule_task_log` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `task_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '关联aimodule_task.id',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '0=执行中1=成功2=失败',
  `input_data` mediumtext COMMENT '输入数据(JSON)',
  `output_data` mediumtext COMMENT '输出结果(JSON)',
  `callback_result` text COMMENT '回调结果 JSON',
  `error_msg` varchar(1000) NOT NULL DEFAULT '' COMMENT '错误信息',
  `tokens_used` int(10) unsigned NOT NULL DEFAULT '0' COMMENT 'Token消耗',
  `cost` decimal(10,6) NOT NULL DEFAULT '0.000000' COMMENT '本次花费(元)',
  `duration_ms` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '耗时(ms)',
  `trigger_type` varchar(20) NOT NULL DEFAULT 'shell' COMMENT '触发方式:shell/url_get/url_post/manual',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `finish_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '完成时间',
  PRIMARY KEY (`id`),
  KEY `task_id` (`task_id`),
  KEY `status` (`status`),
  KEY `create_time` (`create_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI任务执行日志表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_article`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_article` (
  `id` mediumint(8) unsigned NOT NULL AUTO_INCREMENT COMMENT '文档ID',
  `catid` smallint(5) unsigned NOT NULL DEFAULT '0' COMMENT '栏目ID',
  `title` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '' COMMENT '标题',
  `thumb` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '' COMMENT '缩略图',
  `flag` varchar(32) COLLATE utf8_unicode_ci NOT NULL DEFAULT '' COMMENT '属性',
  `sync_website` varchar(64) COLLATE utf8_unicode_ci NOT NULL DEFAULT '' COMMENT '已发布外站平台(逗号分隔)',
  `keywords` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '' COMMENT 'SEO关键词',
  `description` text COLLATE utf8_unicode_ci COMMENT 'SEO描述',
  `meta_title` varchar(255) COLLATE utf8_unicode_ci NOT NULL COMMENT 'SEO标题',
  `tags` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '' COMMENT 'Tags标签',
  `listorder` smallint(5) unsigned NOT NULL DEFAULT '100' COMMENT '排序',
  `uid` mediumint(8) unsigned NOT NULL DEFAULT '0' COMMENT '用户id',
  `username` varchar(20) COLLATE utf8_unicode_ci NOT NULL DEFAULT '' COMMENT '用户名',
  `is_original` tinyint(2) NOT NULL DEFAULT '0' COMMENT '是否原创',
  `author_url` varchar(255) COLLATE utf8_unicode_ci NOT NULL COMMENT '作者链接',
  `author` varchar(255) COLLATE utf8_unicode_ci NOT NULL COMMENT '作者',
  `sysadd` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '是否后台添加',
  `hits` int(11) unsigned NOT NULL DEFAULT '0' COMMENT '点击量',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  `url` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '' COMMENT '链接地址',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  PRIMARY KEY (`id`),
  KEY `status` (`catid`,`status`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci COMMENT='文章模型模型表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_article_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_article_data` (
  `did` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `content` mediumtext COLLATE utf8_unicode_ci NOT NULL COMMENT '内容',
  `toc` text COLLATE utf8_unicode_ci COMMENT '文章目录JSON',
  `faq_json` text COLLATE utf8_unicode_ci,
  `seo_summary` varchar(255) COLLATE utf8_unicode_ci NOT NULL COMMENT 'AI摘要',
  PRIMARY KEY (`did`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci COMMENT='文章模型模型表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_attachment`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_attachment` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `aid` smallint(3) unsigned NOT NULL DEFAULT '0' COMMENT '管理员id',
  `uid` mediumint(8) unsigned NOT NULL DEFAULT '0' COMMENT '用户id',
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '文件名',
  `module` char(15) NOT NULL DEFAULT '' COMMENT '模块名，由哪个模块上传的',
  `path` varchar(255) NOT NULL DEFAULT '' COMMENT '文件路径',
  `thumb` varchar(255) NOT NULL DEFAULT '' COMMENT '缩略图路径',
  `url` varchar(255) NOT NULL DEFAULT '' COMMENT '文件链接',
  `mime` varchar(100) NOT NULL DEFAULT '' COMMENT '文件mime类型',
  `ext` char(4) NOT NULL DEFAULT '' COMMENT '文件类型',
  `size` int(11) unsigned NOT NULL DEFAULT '0' COMMENT '文件大小',
  `md5` char(32) NOT NULL DEFAULT '' COMMENT '文件md5',
  `sha1` char(40) NOT NULL DEFAULT '' COMMENT 'sha1 散列值',
  `driver` varchar(16) NOT NULL DEFAULT 'local' COMMENT '上传驱动',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '上传时间',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  `listorders` int(5) NOT NULL DEFAULT '100' COMMENT '排序',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='附件表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_auth_group`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_auth_group` (
  `id` mediumint(8) unsigned NOT NULL AUTO_INCREMENT COMMENT '用户组id,自增主键',
  `parentid` mediumint(8) unsigned NOT NULL DEFAULT '0' COMMENT '父组别',
  `module` varchar(20) NOT NULL COMMENT '用户组所属模块',
  `type` tinyint(4) NOT NULL COMMENT '组类型',
  `title` char(20) NOT NULL DEFAULT '' COMMENT '用户组中文名称',
  `description` varchar(80) NOT NULL DEFAULT '' COMMENT '描述信息',
  `rules` varchar(500) NOT NULL DEFAULT '' COMMENT '用户组拥有的规则id，多个规则 , 隔开',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='权限组表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_auth_rule`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_auth_rule` (
  `id` mediumint(8) unsigned NOT NULL AUTO_INCREMENT COMMENT '规则id,自增主键',
  `module` varchar(20) NOT NULL COMMENT '规则所属module',
  `type` tinyint(2) NOT NULL DEFAULT '1' COMMENT '1-url;2-主菜单',
  `name` char(80) NOT NULL DEFAULT '' COMMENT '规则唯一英文标识',
  `title` char(20) NOT NULL DEFAULT '' COMMENT '规则中文描述',
  `condition` varchar(300) NOT NULL DEFAULT '' COMMENT '规则附加条件',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  PRIMARY KEY (`id`),
  KEY `module` (`module`,`status`,`type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='规则表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_blacklist_sh`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_blacklist_sh` (
  `id` mediumint(8) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `title` varchar(255) COLLATE utf8_unicode_ci DEFAULT '' COMMENT '标题',
  `listorder` smallint(5) unsigned NOT NULL DEFAULT '100' COMMENT '排序',
  `uid` mediumint(8) unsigned NOT NULL DEFAULT '0' COMMENT '用户id',
  `username` varchar(20) COLLATE utf8_unicode_ci DEFAULT '' COMMENT '用户名',
  `email` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '' COMMENT '邮箱',
  `ip` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '' COMMENT 'IP地址',
  `inputtime` int(10) unsigned DEFAULT '0' COMMENT '创建时间',
  `updatetime` int(10) unsigned DEFAULT '0' COMMENT '更新时间',
  `status` tinyint(2) DEFAULT '0' COMMENT '状态',
  `legal_cert_no` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT '身份证号码',
  `legal_mobile_no` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT '手机号码',
  `card_no` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT '银行卡号',
  `license_code` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT '企业识别号',
  `legal_name` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT '法人姓名',
  `reg_name` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT '企业全称',
  `beizhu` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT '备注',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci COMMENT='用户黑名单表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_cache` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `key` char(100) NOT NULL DEFAULT '' COMMENT '缓存KEY值',
  `name` char(100) NOT NULL DEFAULT '' COMMENT '名称',
  `module` char(20) NOT NULL DEFAULT '' COMMENT '模块名称',
  `model` char(30) NOT NULL DEFAULT '' COMMENT '模型名称',
  `action` char(30) NOT NULL DEFAULT '' COMMENT '方法名',
  `system` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否系统',
  PRIMARY KEY (`id`),
  KEY `ckey` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='缓存列队表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_category`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_category` (
  `id` smallint(5) unsigned NOT NULL AUTO_INCREMENT COMMENT '栏目ID',
  `catname` varchar(30) NOT NULL DEFAULT '' COMMENT '栏目名称',
  `catdir` varchar(30) NOT NULL DEFAULT '' COMMENT '唯一标识',
  `type` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '类别',
  `modelid` smallint(5) unsigned NOT NULL DEFAULT '0' COMMENT '模型ID',
  `parentid` smallint(5) unsigned NOT NULL DEFAULT '0' COMMENT '父ID',
  `arrparentid` varchar(255) NOT NULL DEFAULT '' COMMENT '所有父ID',
  `arrchildid` mediumtext COMMENT '所有子栏目ID',
  `child` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '是否存在子栏目，1存在',
  `image` varchar(255) NOT NULL DEFAULT '' COMMENT '栏目图片',
  `icon` varchar(255) NOT NULL DEFAULT '' COMMENT '栏目图标',
  `description` mediumtext NOT NULL COMMENT '栏目描述',
  `url` varchar(100) NOT NULL DEFAULT '' COMMENT '链接地址',
  `items` mediumint(8) unsigned NOT NULL DEFAULT '0' COMMENT '文档数量',
  `setting` text COMMENT '相关配置信息',
  `listorder` smallint(5) unsigned NOT NULL DEFAULT '0' COMMENT '排序',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '在栏目页显示',
  `dhdisplay` tinyint(2) NOT NULL COMMENT '在主导航显示',
  `allow_comments` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '是否允许评论 0否1是',
  `gllmid` int(11) NOT NULL COMMENT '关联栏目ID',
  `set` text COMMENT '自定义参数设置',
  `css` text NOT NULL COMMENT '自定义CSS',
  `lbpxff` varchar(30) NOT NULL COMMENT '列表排序方法',
  `target` int(1) NOT NULL DEFAULT '0' COMMENT '新窗口打开链接',
  PRIMARY KEY (`id`),
  UNIQUE KEY `catdir` (`catdir`),
  KEY `parentid` (`parentid`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='栏目表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_category_priv`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_category_priv` (
  `catid` smallint(5) unsigned NOT NULL DEFAULT '0',
  `roleid` smallint(5) unsigned NOT NULL DEFAULT '0' COMMENT '角色或者组ID',
  `is_admin` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '是否为管理员 1、管理员',
  `action` char(30) NOT NULL DEFAULT '' COMMENT '动作',
  KEY `catid` (`catid`,`roleid`,`is_admin`,`action`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='栏目权限表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_clientserve_cooperation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_clientserve_cooperation` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '会员ID(访客固定0)',
  `username` varchar(100) NOT NULL DEFAULT '' COMMENT '会员名',
  `email` varchar(100) NOT NULL DEFAULT '' COMMENT '联系邮箱',
  `status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '状态:0待受理 1处理中 2已完成 3已驳回',
  `result` text COMMENT '最近一次受理结果',
  `admin_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '受理管理员ID',
  `admin_name` varchar(100) NOT NULL DEFAULT '' COMMENT '受理管理员',
  `handle_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '最近受理时间',
  `notify_status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '通知状态:0未发 1已发 2失败',
  `notify_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '通知时间',
  `ip` varchar(45) NOT NULL DEFAULT '' COMMENT '提交IP',
  `user_agent` varchar(255) NOT NULL DEFAULT '' COMMENT '提交UA',
  `category` varchar(16) NOT NULL DEFAULT '' COMMENT '类别:agent/upstream/other',
  `phone` varchar(20) NOT NULL DEFAULT '' COMMENT '手机号',
  `wechat` varchar(50) NOT NULL DEFAULT '' COMMENT '微信号',
  `content` text COMMENT '合作留言',
  `document` varchar(255) NOT NULL DEFAULT '' COMMENT '合作文档(选填，PDF 相对 public 路径)',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '提交时间',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_status_inputtime` (`status`,`inputtime`),
  KEY `idx_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='客户服务-商务合作申请';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_clientserve_custom`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_clientserve_custom` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '会员ID',
  `username` varchar(100) NOT NULL DEFAULT '' COMMENT '会员名',
  `email` varchar(100) NOT NULL DEFAULT '' COMMENT '联系邮箱',
  `status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '状态:0待受理 1处理中 2已完成 3已驳回',
  `result` text COMMENT '最近一次受理结果',
  `admin_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '受理管理员ID',
  `admin_name` varchar(100) NOT NULL DEFAULT '' COMMENT '受理管理员',
  `handle_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '最近受理时间',
  `notify_status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '通知状态:0未发 1已发 2失败',
  `notify_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '通知时间',
  `ip` varchar(45) NOT NULL DEFAULT '' COMMENT '提交IP',
  `user_agent` varchar(255) NOT NULL DEFAULT '' COMMENT '提交UA',
  `category` varchar(16) NOT NULL DEFAULT '' COMMENT '类别:api/skill',
  `ref_url` varchar(255) NOT NULL DEFAULT '' COMMENT '参考站外网址',
  `content` text COMMENT '详情描述',
  `document` varchar(255) NOT NULL DEFAULT '' COMMENT '需求文档(选填，PDF 相对 public 路径)',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '提交时间',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_uid_inputtime` (`uid`,`inputtime`),
  KEY `idx_status_inputtime` (`status`,`inputtime`),
  KEY `idx_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='客户服务-接口定制申请';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_clientserve_feedback`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_clientserve_feedback` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '会员ID',
  `username` varchar(100) NOT NULL DEFAULT '' COMMENT '会员名',
  `email` varchar(100) NOT NULL DEFAULT '' COMMENT '联系邮箱',
  `status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '状态:0待受理 1处理中 2已完成 3已驳回',
  `result` text COMMENT '最近一次受理结果',
  `admin_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '受理管理员ID',
  `admin_name` varchar(100) NOT NULL DEFAULT '' COMMENT '受理管理员',
  `handle_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '最近受理时间',
  `notify_status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '通知状态:0未发 1已发 2失败',
  `notify_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '通知时间',
  `ip` varchar(45) NOT NULL DEFAULT '' COMMENT '提交IP',
  `user_agent` varchar(255) NOT NULL DEFAULT '' COMMENT '提交UA',
  `category` varchar(16) NOT NULL DEFAULT '' COMMENT '类别:api/skill/platform',
  `jk_mark` varchar(100) NOT NULL DEFAULT '' COMMENT '接口标识/skill标识',
  `page_url` varchar(255) NOT NULL DEFAULT '' COMMENT '平台功能页面URL',
  `content` text COMMENT '问题描述',
  `screenshots` text COMMENT '问题截图（JSON 数组，相对 public 路径，最多 6 张）',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '提交时间',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_uid_inputtime` (`uid`,`inputtime`),
  KEY `idx_status_inputtime` (`status`,`inputtime`),
  KEY `idx_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='客户服务-问题反馈';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_clientserve_invoice`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_clientserve_invoice` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '会员ID',
  `username` varchar(100) NOT NULL DEFAULT '' COMMENT '会员名',
  `email` varchar(100) NOT NULL DEFAULT '' COMMENT '联系邮箱',
  `status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '状态:0待受理 1处理中 2已完成 3已驳回',
  `result` text COMMENT '最近一次受理结果',
  `admin_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '受理管理员ID',
  `admin_name` varchar(100) NOT NULL DEFAULT '' COMMENT '受理管理员',
  `handle_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '最近受理时间',
  `notify_status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '通知状态:0未发 1已发 2失败',
  `notify_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '通知时间',
  `ip` varchar(45) NOT NULL DEFAULT '' COMMENT '提交IP',
  `user_agent` varchar(255) NOT NULL DEFAULT '' COMMENT '提交UA',
  `invoice_type` varchar(16) NOT NULL DEFAULT '' COMMENT '发票类型:normal普通/special专用',
  `title_type` varchar(16) NOT NULL DEFAULT '' COMMENT '抬头类型:personal个人/company企业',
  `invoice_title` varchar(150) NOT NULL DEFAULT '' COMMENT '发票抬头',
  `tax_no` varchar(50) NOT NULL DEFAULT '' COMMENT '纳税人识别号',
  `reg_addr` varchar(255) NOT NULL DEFAULT '' COMMENT '注册地址',
  `reg_tel` varchar(50) NOT NULL DEFAULT '' COMMENT '注册电话',
  `bank_name` varchar(100) NOT NULL DEFAULT '' COMMENT '开户银行',
  `bank_account` varchar(50) NOT NULL DEFAULT '' COMMENT '银行账号',
  `order_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '关联订单ID(xt_order.id逗号分隔)',
  `amount` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '开票金额',
  `remark` varchar(255) NOT NULL DEFAULT '' COMMENT '备注',
  `invoice_no` varchar(50) NOT NULL DEFAULT '' COMMENT '发票号码(后台录入)',
  `invoice_date` date DEFAULT NULL COMMENT '开票日期(后台录入)',
  `attachment` varchar(255) NOT NULL DEFAULT '' COMMENT '发票文件相对public路径',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '提交时间',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_uid_inputtime` (`uid`,`inputtime`),
  KEY `idx_status_inputtime` (`status`,`inputtime`),
  KEY `idx_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='客户服务-订单发票申请';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_clientserve_invoice_profile`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_clientserve_invoice_profile` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '会员ID',
  `title_type` varchar(16) NOT NULL DEFAULT '' COMMENT '主体类型:personal个人/company企业',
  `title_name` varchar(150) NOT NULL DEFAULT '' COMMENT '主体全称',
  `tax_no` varchar(50) NOT NULL DEFAULT '' COMMENT '纳税人识别号(企业必填)',
  `reg_addr` varchar(255) NOT NULL DEFAULT '' COMMENT '注册地址(企业必填)',
  `reg_tel` varchar(50) NOT NULL DEFAULT '' COMMENT '注册电话(企业必填)',
  `bank_name` varchar(100) NOT NULL DEFAULT '' COMMENT '开户银行(企业必填)',
  `bank_account` varchar(50) NOT NULL DEFAULT '' COMMENT '银行账号(企业必填)',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_uid_inputtime` (`uid`,`inputtime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='客户服务-用户开票信息';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_comments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT '评论ID',
  `comment_id` char(30) NOT NULL COMMENT '所属文章id',
  `author` tinytext NOT NULL COMMENT '评论者名称',
  `author_email` varchar(100) NOT NULL DEFAULT '' COMMENT '评论者电邮地址',
  `author_url` varchar(200) NOT NULL DEFAULT '' COMMENT '评论者网址',
  `author_ip` char(15) NOT NULL DEFAULT '' COMMENT '评论者的IP地址',
  `create_time` int(11) NOT NULL COMMENT '评论发表时间',
  `approved` varchar(20) NOT NULL DEFAULT '1' COMMENT '评论状态，0为审核，1为正常',
  `agent` varchar(255) NOT NULL DEFAULT '' COMMENT '评论者的客户端信息',
  `parent` bigint(20) unsigned NOT NULL DEFAULT '0' COMMENT '上级评论id',
  `user_id` bigint(20) unsigned NOT NULL DEFAULT '0' COMMENT '评论对应用户id',
  `content` text NOT NULL COMMENT '评论内容',
  PRIMARY KEY (`id`),
  KEY `comment_id` (`comment_id`),
  KEY `approved` (`approved`),
  KEY `parent` (`parent`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='评论表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_comments_emotion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_comments_emotion` (
  `id` smallint(5) unsigned NOT NULL AUTO_INCREMENT COMMENT '表情ID',
  `name` varchar(20) NOT NULL DEFAULT '' COMMENT '表情名称',
  `icon` varchar(50) NOT NULL DEFAULT '' COMMENT '表情图标',
  `listorder` tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT '排序',
  `status` tinyint(2) unsigned NOT NULL DEFAULT '1' COMMENT '是否使用',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='表情数据表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_config`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_config` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT '配置ID',
  `name` varchar(30) NOT NULL DEFAULT '' COMMENT '配置名称',
  `type` varchar(32) NOT NULL DEFAULT '' COMMENT '配置类型',
  `title` varchar(50) NOT NULL DEFAULT '' COMMENT '配置说明',
  `group` varchar(32) NOT NULL DEFAULT '' COMMENT '配置分组',
  `options` varchar(255) NOT NULL DEFAULT '' COMMENT '配置项',
  `remark` varchar(100) NOT NULL DEFAULT '' COMMENT '配置说明',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  `value` text COMMENT '配置值',
  `listorder` smallint(3) unsigned NOT NULL DEFAULT '0' COMMENT '排序',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_name` (`name`),
  KEY `type` (`type`),
  KEY `group` (`group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='网站配置';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_ems`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_ems` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `event` varchar(30) NOT NULL DEFAULT '' COMMENT '事件',
  `email` varchar(100) NOT NULL DEFAULT '' COMMENT '邮箱',
  `code` varchar(10) NOT NULL DEFAULT '' COMMENT '验证码',
  `times` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '验证次数',
  `ip` char(15) NOT NULL DEFAULT '' COMMENT '操作IP',
  `create_time` int(10) unsigned DEFAULT '0' COMMENT '创建时间',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='邮箱验证码表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_favorite`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_favorite` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uid` int(11) NOT NULL,
  `tid` char(30) NOT NULL,
  `title` varchar(160) NOT NULL DEFAULT '' COMMENT '标题',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '添加时间',
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='收藏';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_field_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_field_type` (
  `name` varchar(32) NOT NULL COMMENT '字段类型',
  `title` varchar(64) NOT NULL DEFAULT '' COMMENT '中文类型名',
  `listorder` int(4) NOT NULL DEFAULT '0' COMMENT '排序',
  `default_define` varchar(128) NOT NULL DEFAULT '' COMMENT '默认定义',
  `ifoption` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '是否需要设置选项',
  `ifstring` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '是否自由字符',
  PRIMARY KEY (`name`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='字段类型表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_getapi_app_product`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_getapi_app_product` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '用户ID',
  `app_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '应用ID(历史字段,恒0)',
  `product_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '产品ID',
  `audit_status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态:1生效2失效',
  `audit_remark` varchar(500) NOT NULL DEFAULT '' COMMENT '审核备注',
  `expire_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '到期时间,0=永久',
  `remark` varchar(500) NOT NULL DEFAULT '' COMMENT '备注',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uid_product_unique` (`uid`,`product_id`),
  KEY `audit_status` (`audit_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='应用-产品申请表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_getapi_async_tasks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_getapi_async_tasks` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '用户ID（member.id）',
  `product_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '接口ID（getapi_product.id）',
  `log_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '调用日志ID（getapi_log.id）',
  `task_id` varchar(64) DEFAULT NULL COMMENT '任务ID（NULL=提交占坑中）',
  `serialnumber` varchar(64) DEFAULT NULL COMMENT '调用方幂等序列号（空串归一NULL）',
  `jk_mark` varchar(100) NOT NULL DEFAULT '' COMMENT '接口标识',
  `client_ip` varchar(64) NOT NULL DEFAULT '' COMMENT '调用方IP',
  `tracking_id` varchar(64) NOT NULL DEFAULT '' COMMENT '请求追踪ID（=网关 request_id）',
  `returns_data` mediumtext COMMENT '任务结果数据（taskresult信封 returns_data，JSON）',
  `status` varchar(12) NOT NULL DEFAULT 'not' COMMENT '任务状态: not未开始 processing处理中 finish已完成 fail失败',
  `status_msg` varchar(500) NOT NULL DEFAULT '' COMMENT '状态描述/失败原因',
  `task_msg` varchar(255) NOT NULL DEFAULT '' COMMENT '提交响应提示文案',
  `start_time` datetime NOT NULL COMMENT '任务创建时间',
  `end_time` datetime DEFAULT NULL COMMENT '终态时间',
  `price_mode` varchar(20) NOT NULL DEFAULT '' COMMENT '计费模式快照',
  `prepay_point` decimal(10,4) NOT NULL DEFAULT '0.0000' COMMENT '预扣点数（按量后付费）',
  `intent_no` varchar(32) NOT NULL DEFAULT '' COMMENT '后付费 intent_no',
  `point_cost` decimal(10,4) NOT NULL DEFAULT '0.0000' COMMENT '实扣点数（元）',
  `settle_order_no` varchar(32) NOT NULL DEFAULT '' COMMENT '扣费流水单号（GC/PB）',
  `bill_no` varchar(32) NOT NULL DEFAULT '' COMMENT '后付费账单号',
  `point_refunded` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '实扣退款凭据 0/1',
  `refund_status` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '退款状态:0待定1已退2无需退款',
  `refund_point` decimal(10,4) NOT NULL DEFAULT '0.0000' COMMENT '已退点数（元）',
  `refund_order_no` varchar(64) NOT NULL DEFAULT '' COMMENT '退款流水单号（PR）',
  `refund_msg` varchar(255) NOT NULL DEFAULT '' COMMENT '退款说明/失败原因',
  `refund_time` datetime DEFAULT NULL COMMENT '退款完成时间',
  `created_at` datetime NOT NULL COMMENT '创建时间',
  `updated_at` datetime NOT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_task_id` (`task_id`),
  UNIQUE KEY `uk_uid_mark_sn` (`uid`,`jk_mark`,`serialnumber`),
  KEY `idx_uid_id` (`uid`,`id`),
  KEY `idx_status_updated` (`status`,`updated_at`),
  KEY `idx_tracking` (`tracking_id`,`jk_mark`),
  KEY `idx_uid_serial` (`uid`,`serialnumber`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='异步任务台账';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_getapi_category`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_getapi_category` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL DEFAULT '' COMMENT '分类名称',
  `code` varchar(30) NOT NULL DEFAULT '' COMMENT '路由码(唯一)',
  `icon` varchar(255) NOT NULL DEFAULT '' COMMENT '图标',
  `desc` varchar(500) NOT NULL DEFAULT '' COMMENT '分类描述',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态:1上架0下架',
  `listorder` int(10) NOT NULL DEFAULT '0' COMMENT '排序',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='API产品分类表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_getapi_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_getapi_log` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `app_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '应用ID',
  `product_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '产品ID',
  `jk_mark` varchar(100) NOT NULL DEFAULT '' COMMENT '接口标识',
  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '用户ID',
  `ip` varchar(50) NOT NULL DEFAULT '' COMMENT '调用IP',
  `params` text COMMENT '入参摘要',
  `code` int(10) NOT NULL DEFAULT '0' COMMENT '返回码:0成功',
  `point_cost` decimal(10,4) NOT NULL DEFAULT '0.0000' COMMENT '消耗金额(元)',
  `prepay_point` decimal(11,4) NOT NULL DEFAULT '0.0000' COMMENT '按量付费本次预扣点数(元)，冲正算差额用',
  `upstream_cost` decimal(10,6) NOT NULL DEFAULT '0.000000' COMMENT '上游成本(元)',
  `latency_ms` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '耗时(ms)',
  `request_id` varchar(32) NOT NULL DEFAULT '' COMMENT '请求追踪ID',
  `response_desc` varchar(500) NOT NULL DEFAULT '' COMMENT '响应描述',
  `response_data` text COMMENT '响应数据(JSON)',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '调用时间',
  `source` varchar(30) NOT NULL DEFAULT 'other' COMMENT '请求来源:test/developer/web/other',
  `price_mode` varchar(20) NOT NULL DEFAULT '' COMMENT '计费模式:per_call/per_input_chars/per_upstream_cost',
  `usage` varchar(100) DEFAULT '' COMMENT '用量: per_call=1, per_input_chars=字符数, per_upstream_cost=回调写入',
  `upstream_request_id` varchar(64) NOT NULL DEFAULT '' COMMENT '上游返回的唯一编号/追踪ID',
  `serialnumber` varchar(64) NOT NULL DEFAULT '' COMMENT '调用方幂等序列号',
  `point_status` int(2) NOT NULL DEFAULT '0' COMMENT '是否完成扣费（0=未扣费，1=已扣费）',
  `upstream_dosage` varchar(255) DEFAULT NULL COMMENT '按量付费说明',
  PRIMARY KEY (`id`),
  KEY `app_id` (`app_id`),
  KEY `product_id` (`product_id`),
  KEY `uid` (`uid`),
  KEY `create_time` (`create_time`),
  KEY `request_id` (`request_id`),
  KEY `idx_upstream_rid` (`upstream_request_id`),
  KEY `idx_uid_mark_sn` (`uid`,`jk_mark`,`serialnumber`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='API调用日志表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_getapi_postpaid_bill`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_getapi_postpaid_bill` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `bill_no` varchar(32) NOT NULL COMMENT '账单号，与上游 postpaid_bill.bill_no 一致',
  `jk_mark` varchar(64) NOT NULL COMMENT '接口标识',
  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '扣费会员 uid',
  `cx_code` varchar(64) NOT NULL DEFAULT '' COMMENT '应用标识',
  `tracking_id` varchar(64) NOT NULL DEFAULT '' COMMENT '上游任务号/请求号',
  `usage_text` varchar(255) NOT NULL DEFAULT '' COMMENT '用量文案',
  `billing_items` text COMMENT '计费明细 JSON：档位名/用量/单价/小计',
  `usage_json` text COMMENT '上游原始计量用量 JSON',
  `upstream_cost` decimal(14,6) NOT NULL DEFAULT '0.000000' COMMENT '上游原价（元）',
  `markup_ratio` decimal(10,4) NOT NULL DEFAULT '1.0000' COMMENT '加价倍数',
  `charge_amount` decimal(14,6) NOT NULL DEFAULT '0.000000' COMMENT '实际扣费金额（元）',
  `settle_status` varchar(16) NOT NULL DEFAULT 'unsettled' COMMENT 'unsettled/settled/failed/duplicated',
  `settle_way` varchar(16) NOT NULL DEFAULT 'notice' COMMENT 'notice=被动通知 / pull=主动查询',
  `spend_order_no` varchar(32) NOT NULL DEFAULT '' COMMENT 'pay_spend 流水号',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `settled_at` datetime DEFAULT NULL,
  `platform_uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '上游平台 UID',
  `intent_no` varchar(32) NOT NULL DEFAULT '' COMMENT '调用前 intent 编号',
  `deduct_amount` decimal(14,4) DEFAULT NULL COMMENT '4位实扣点数',
  `payload_hash` char(64) NOT NULL DEFAULT '' COMMENT 'v2报文哈希',
  `protocol_version` tinyint(3) unsigned NOT NULL DEFAULT '2' COMMENT '1=历史v1,2=v2',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_bill_no` (`bill_no`),
  KEY `idx_uid_status` (`uid`,`settle_status`),
  KEY `idx_jk_created` (`jk_mark`,`created_at`),
  KEY `idx_cx` (`cx_code`),
  KEY `idx_platform_bill` (`platform_uid`,`bill_no`),
  KEY `idx_intent` (`intent_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='按量后付费账单（本站侧）';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_getapi_postpaid_intent`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_getapi_postpaid_intent` (
  `intent_no` varchar(32) NOT NULL,
  `request_id` varchar(64) NOT NULL,
  `uid` int(10) unsigned NOT NULL,
  `product_id` int(10) unsigned NOT NULL,
  `jk_mark` varchar(64) NOT NULL,
  `price_mode` varchar(20) NOT NULL,
  `status` varchar(24) NOT NULL DEFAULT 'created',
  `upstream_task_id` varchar(64) NOT NULL DEFAULT '',
  `bill_no` varchar(32) NOT NULL DEFAULT '',
  `call_log_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `prepay_point` decimal(11,4) NOT NULL DEFAULT '0.0000' COMMENT '本次调用预扣点数(元)，冲正算差额用',
  `prepay_order_no` varchar(32) NOT NULL DEFAULT '' COMMENT 'prepay PP order no for reconcile',
  `last_error` varchar(255) NOT NULL DEFAULT '',
  `created_at` int(10) unsigned NOT NULL,
  `updated_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`intent_no`),
  UNIQUE KEY `uk_request` (`request_id`),
  KEY `idx_tracking` (`jk_mark`,`request_id`),
  KEY `idx_status` (`status`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='后付费调用前意图';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_getapi_postpaid_migration_state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_getapi_postpaid_migration_state` (
  `id` tinyint(3) unsigned NOT NULL,
  `history_max_id` bigint(20) unsigned NOT NULL,
  `audited_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='后付费历史协议审计水位';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_getapi_postpaid_nonce`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_getapi_postpaid_nonce` (
  `nonce` char(64) NOT NULL,
  `purpose` varchar(24) NOT NULL,
  `platform_uid` int(10) unsigned NOT NULL DEFAULT '0',
  `created_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`nonce`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='后付费 v2 nonce 防重放';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_getapi_postpaid_retry`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_getapi_postpaid_retry` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `bill_no` varchar(32) NOT NULL,
  `platform_uid` int(10) unsigned NOT NULL,
  `payload_hash` char(64) NOT NULL,
  `payload_json` json DEFAULT NULL COMMENT '失败时原始账单快照，供游标越过后的重试使用',
  `attempts` int(10) unsigned NOT NULL DEFAULT '0',
  `next_retry_at` int(10) unsigned NOT NULL DEFAULT '0',
  `last_error` varchar(255) NOT NULL DEFAULT '',
  `created_at` int(10) unsigned NOT NULL,
  `updated_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_bill` (`bill_no`),
  KEY `idx_due` (`next_retry_at`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='后付费查账失败重试';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_getapi_postpaid_sync_state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_getapi_postpaid_sync_state` (
  `id` tinyint(3) unsigned NOT NULL,
  `last_bill_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `updated_at` int(10) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='后付费单实例查账游标';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_getapi_product`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_getapi_product` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '接口名称',
  `category_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '????ID',
  `icon` varchar(255) NOT NULL DEFAULT '' COMMENT '图标',
  `cover_image` varchar(255) NOT NULL DEFAULT '' COMMENT '封面图',
  `media_localized` tinyint(1) NOT NULL DEFAULT '0' COMMENT '远程媒体是否已本地化:0=待处理,1=已完成',
  `sync_media_hash` varchar(32) NOT NULL DEFAULT '' COMMENT 'Python侧正文+封面指纹:未变且已本地化则跳过重复下载',
  `description` varchar(500) NOT NULL DEFAULT '' COMMENT '????',
  `content` mediumtext COMMENT '接口介绍(markdown)',
  `doc_describe` mediumtext COMMENT '文档补充说明(markdown,由上游后台配置并同步)',
  `seo_title` varchar(255) NOT NULL DEFAULT '' COMMENT 'SEO标题',
  `seo_keywords` varchar(255) NOT NULL DEFAULT '' COMMENT 'SEO关键字',
  `seo_description` varchar(500) NOT NULL DEFAULT '' COMMENT 'SEO摘要',
  `ai_summary` varchar(1000) NOT NULL DEFAULT '' COMMENT 'AI摘要(用于结构化数据)',
  `faq_json` text COMMENT 'FAQ结构化数据(JSON)',
  `tags` varchar(255) NOT NULL DEFAULT '' COMMENT 'Tags标签(逗号分隔)',
  `jk_mark` varchar(100) NOT NULL DEFAULT '' COMMENT 'API接口标识(唯一,网关调用路由标识;须与apibackend/json同名文件逐字符一致,wcpython通道须全小写)',
  `price` decimal(10,4) NOT NULL DEFAULT '0.0000' COMMENT '售价(元，单位由price_mode决定)',
  `markup_ratio` decimal(10,4) NOT NULL DEFAULT '1.0000' COMMENT '加价倍数(per_upstream_cost专用,实际扣费=上游成本×倍数)',
  `prepay_point` decimal(10,4) NOT NULL DEFAULT '0.0000' COMMENT '按量付费预扣点数金额(元)，0=未配置禁调',
  `price_des` varchar(255) NOT NULL DEFAULT '' COMMENT '后付费价格描述(per_upstream_cost专用,前台展示,如1.00元/每秒)',
  `price_rules` text COMMENT '后付费档位展示 JSON，源自上游 billing.py 派生',
  `api_doc_url` varchar(500) NOT NULL DEFAULT '' COMMENT 'API??URL',
  `is_hot` tinyint(1) NOT NULL DEFAULT '0' COMMENT '热门推荐:1是0否',
  `log_disabled` tinyint(1) NOT NULL DEFAULT '0' COMMENT '日志开关 0=开启 1=关闭',
  `notice_api` tinyint(4) NOT NULL DEFAULT '0' COMMENT '任务类接口:0否1是',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态:1上架0下架',
  `call_count` int(10) unsigned NOT NULL DEFAULT '0' COMMENT 'API调用次数',
  `api_field` text COMMENT '接口字段JSON(params+returns+desc+examples)',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  `price_mode` varchar(20) NOT NULL DEFAULT 'per_call' COMMENT '计费模式:per_call/per_input_chars/per_upstream_cost',
  `listorder` int(10) unsigned NOT NULL DEFAULT '0' COMMENT 'sort weight',
  `mcp_enabled` tinyint(1) NOT NULL DEFAULT '1' COMMENT 'MCP调用支持 0=不支持 1=支持',
  `subsidiary` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否为辅助接口:0=否,1=是',
  PRIMARY KEY (`id`),
  UNIQUE KEY `jk_mark` (`jk_mark`),
  KEY `category_id` (`category_id`),
  KEY `status` (`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='API产品表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_getapi_product_group`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_getapi_product_group` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '接口组名称',
  `product_ids` varchar(500) NOT NULL DEFAULT '' COMMENT '关联接口ID(逗号分隔)',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='API产品组表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_getapi_setting`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_getapi_setting` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL DEFAULT '' COMMENT '设置标识',
  `title` varchar(100) NOT NULL DEFAULT '' COMMENT '设置标题',
  `value` text COMMENT '设置值',
  `type` varchar(20) NOT NULL DEFAULT 'string' COMMENT '字段类型:string/password/number/switch/select',
  `group` varchar(30) NOT NULL DEFAULT 'general' COMMENT '分组',
  `listorder` int(10) NOT NULL DEFAULT '0' COMMENT '排序',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`),
  KEY `group` (`group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='API平台设置表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_getapi_task_idem`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_getapi_task_idem` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '用户ID（member.id）',
  `product_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '接口ID（getapi_product.id）',
  `jk_mark` varchar(100) NOT NULL DEFAULT '' COMMENT '接口标识',
  `serialnumber` varchar(64) NOT NULL DEFAULT '' COMMENT '调用方幂等序列号',
  `status` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '状态:0占坑中1已创建',
  `task_id` varchar(64) NOT NULL DEFAULT '' COMMENT '原任务ID',
  `task_msg` varchar(255) NOT NULL DEFAULT '' COMMENT '原任务提示文案（幂等命中时原样返回）',
  `result_json` text COMMENT '原同步业务响应 data（JSON；同步类幂等如 fileupload，无 task_id）',
  `created_at` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '占坑时间',
  `updated_at` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_uid_mark_sn` (`uid`,`jk_mark`,`serialnumber`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='异步任务提交幂等记录';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_getapi_user_daycount_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_getapi_user_daycount_log` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '用户ID（member.id）',
  `jk_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '接口ID（getapi_product.id）',
  `jk_mark` varchar(100) NOT NULL DEFAULT '' COMMENT '接口标识（快照）',
  `jk_name` varchar(100) NOT NULL DEFAULT '' COMMENT '接口名称（快照）',
  `count_success` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '调用成功次数（code=0）',
  `count_fail` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '调用失败次数（code<>0）',
  `count_total` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '总调用次数（成功+失败）',
  `use_points` decimal(12,4) NOT NULL DEFAULT '0.0000' COMMENT '支出点数（仅已结算 point_status=1）',
  `average_time` decimal(10,3) NOT NULL DEFAULT '0.000' COMMENT '平均调用耗时(秒，成功且latency_ms>0的调用)',
  `count_year` smallint(5) unsigned NOT NULL DEFAULT '0' COMMENT '归属年（如2026）',
  `count_month` tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT '归属月（1-12）',
  `count_day` tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT '归属日（1-31）',
  `created_at` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '报表生成时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_uid_jk_day` (`uid`,`jk_id`,`count_year`,`count_month`,`count_day`),
  KEY `idx_day` (`count_year`,`count_month`,`count_day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户API日调用统计报表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_getapi_user_monthcount_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_getapi_user_monthcount_log` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '用户ID（member.id）',
  `jk_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '接口ID（getapi_product.id）',
  `jk_mark` varchar(100) NOT NULL DEFAULT '' COMMENT '接口标识（快照）',
  `jk_name` varchar(100) NOT NULL DEFAULT '' COMMENT '接口名称（快照）',
  `count_success` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '调用成功次数（code=0）',
  `count_fail` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '调用失败次数（code<>0）',
  `count_total` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '总调用次数（成功+失败）',
  `use_points` decimal(12,4) NOT NULL DEFAULT '0.0000' COMMENT '支出点数（仅已结算 point_status=1）',
  `average_time` decimal(10,3) NOT NULL DEFAULT '0.000' COMMENT '平均调用耗时(秒，按日成功次数加权)',
  `count_year` smallint(5) unsigned NOT NULL DEFAULT '0' COMMENT '归属年（如2026）',
  `count_month` tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT '归属月（1-12）',
  `created_at` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '报表生成时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_uid_jk_month` (`uid`,`jk_id`,`count_year`,`count_month`),
  KEY `idx_month` (`count_year`,`count_month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户API月调用统计报表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_links`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_links` (
  `id` smallint(5) unsigned NOT NULL AUTO_INCREMENT COMMENT '链接id',
  `linktype` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '0:文字链接,1:logo链接',
  `url` varchar(255) NOT NULL DEFAULT '' COMMENT '链接地址',
  `name` varchar(255) NOT NULL DEFAULT '' COMMENT '链接名称',
  `image` mediumint(8) unsigned NOT NULL COMMENT '链接图片',
  `target` varchar(25) NOT NULL DEFAULT '' COMMENT '链接打开方式',
  `description` varchar(255) NOT NULL DEFAULT '' COMMENT '链接描述',
  `inputtime` int(11) NOT NULL COMMENT '添加时间',
  `listorder` smallint(5) unsigned NOT NULL DEFAULT '0' COMMENT '排序',
  `termsid` smallint(4) NOT NULL COMMENT '分类id',
  `status` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '0未通过,1正常,2未审核',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='友情链接';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_member`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_member` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT COMMENT '用户ID',
  `sj_uid` int(11) unsigned NOT NULL DEFAULT '1' COMMENT '所属上级用户id',
  `username` char(16) NOT NULL COMMENT '用户名',
  `nickname` char(16) NOT NULL DEFAULT '' COMMENT '昵称',
  `password` char(32) NOT NULL COMMENT '密码',
  `op_password` varchar(32) NOT NULL DEFAULT '' COMMENT '操作密码（md5加密）',
  `op_encrypt` varchar(30) NOT NULL DEFAULT '' COMMENT '操作密码加密盐',
  `encrypt` varchar(6) DEFAULT NULL COMMENT '加密因子',
  `amount` decimal(10,3) NOT NULL DEFAULT '0.000' COMMENT '用户余额/佣金',
  `pointcard` bigint(20) NOT NULL DEFAULT '0' COMMENT '用户积分',
  `login` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '登录次数',
  `email` char(32) DEFAULT '' COMMENT '安全邮箱',
  `mobile` varchar(11) DEFAULT '' COMMENT '安全手机',
  `avatar` varchar(255) NOT NULL DEFAULT '' COMMENT '头像',
  `groupid` tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT '用户组ID',
  `reg_ip` char(15) NOT NULL DEFAULT '' COMMENT '注册IP',
  `reg_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '注册时间',
  `last_login_ip` char(15) NOT NULL DEFAULT '' COMMENT '最后登录IP',
  `last_login_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '最后登录时间',
  `ischeck_email` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否验证过邮箱',
  `ischeck_mobile` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否验证过手机',
  `ischeck_shiming` int(1) NOT NULL DEFAULT '0' COMMENT '是否实名认证',
  `status` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '状态（1=正常）',
  `introduce` varchar(255) DEFAULT NULL COMMENT '用户简介',
  `status_time` int(11) DEFAULT NULL COMMENT '停用时间',
  `point` decimal(10,4) NOT NULL DEFAULT '0.0000' COMMENT '点数',
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  KEY `email` (`email`),
  KEY `mobile` (`mobile`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='会员表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_member_api`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_member_api` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(10) unsigned NOT NULL,
  `appkey` varchar(64) DEFAULT NULL COMMENT '主key密钥值',
  `appkey_enabled` tinyint(1) NOT NULL DEFAULT '1' COMMENT '主key调用开关:1=开,0=关',
  `api_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `ip_whitelist` text,
  `ip_whitelist_enabled` tinyint(1) NOT NULL DEFAULT '0',
  `appkey_sign` tinyint(1) NOT NULL DEFAULT '0' COMMENT '安全签名开关 1=必须签名 0=允许简单调用',
  `dep_key` varchar(64) DEFAULT NULL COMMENT '副key密钥值',
  `mcp_enabled` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'MCP开关(0关1开)',
  `dep_enabled` tinyint(1) NOT NULL DEFAULT '1' COMMENT '副key调用开关:1=开,0=关',
  `dep_ip_whitelist_enabled` tinyint(1) NOT NULL DEFAULT '0' COMMENT '副key IP白名单开关:1=启用,0=关闭',
  `dep_ip_whitelist` text COMMENT '副key IP白名单(每行一个IP或CIDR)',
  `adj_api_open` tinyint(1) NOT NULL DEFAULT '0' COMMENT '自动添加接口开关 0=关闭 1=开启',
  `count_total` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '累计成功调用次数(累加不清0,口径=日报count_success,截至昨日)',
  `use_points` decimal(12,4) NOT NULL DEFAULT '0.0000' COMMENT '累计消耗点数(累加不清0,口径=日报已结算use_points,截至昨日)',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uid` (`uid`),
  UNIQUE KEY `uk_appkey` (`appkey`),
  UNIQUE KEY `uk_dep_key` (`dep_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_member_content`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_member_content` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `catid` smallint(5) NOT NULL COMMENT '栏目ID',
  `content_id` int(10) NOT NULL COMMENT '信息ID',
  `uid` mediumint(8) NOT NULL COMMENT '会员ID',
  `username` char(16) NOT NULL COMMENT '用户名',
  `create_time` int(10) NOT NULL COMMENT '添加时间',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  PRIMARY KEY (`id`),
  KEY `uid` (`catid`,`content_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='会员投稿信息记录表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_member_ext`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_member_ext` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(10) unsigned NOT NULL,
  `sex` tinyint(1) NOT NULL DEFAULT '0',
  `birthday` int(10) unsigned NOT NULL DEFAULT '0',
  `lx_people` varchar(255) DEFAULT NULL,
  `lx_mobile` varchar(255) DEFAULT NULL,
  `lx_email` varchar(255) DEFAULT NULL,
  `lx_wx` varchar(255) DEFAULT NULL,
  `lx_qq` varchar(255) DEFAULT NULL,
  `lx_url` varchar(255) DEFAULT NULL,
  `reg_prov_id` int(11) unsigned DEFAULT NULL,
  `reg_area_id` int(11) unsigned DEFAULT NULL,
  `reg_district_id` int(11) unsigned DEFAULT NULL,
  `lx_address` varchar(255) DEFAULT NULL,
  `tz_mobile` varchar(15) DEFAULT NULL,
  `tz_email` varchar(255) DEFAULT NULL,
  `tz_openid` varchar(255) DEFAULT NULL,
  `point_yjz` decimal(12,4) NOT NULL DEFAULT '10.0000' COMMENT '点数预警阈值(点)，默认10，0=不预警',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uid` (`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_member_group`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_member_group` (
  `id` tinyint(3) unsigned NOT NULL AUTO_INCREMENT COMMENT '会员组id',
  `name` char(15) NOT NULL COMMENT '用户组名称',
  `issystem` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '是否是系统组',
  `starnum` tinyint(2) unsigned NOT NULL COMMENT '会员组星星数',
  `point` smallint(6) unsigned NOT NULL COMMENT '积分范围',
  `allowmessage` smallint(5) unsigned NOT NULL DEFAULT '0' COMMENT '许允发短消息数量',
  `allowvisit` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '是否允许访问',
  `allowpost` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '是否允许发稿',
  `allowpostverify` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '是否投稿不需审核',
  `allowsearch` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '是否允许搜索',
  `allowupgrade` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '是否允许自主升级',
  `allowsendmessage` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '允许发送短消息',
  `allowpostnum` smallint(5) unsigned NOT NULL DEFAULT '0' COMMENT '每天允许发文章数',
  `allowattachment` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '是否允许上传附件',
  `price_y` decimal(8,2) unsigned NOT NULL DEFAULT '0.00',
  `price_m` decimal(8,2) unsigned NOT NULL DEFAULT '0.00',
  `price_d` decimal(8,2) unsigned NOT NULL DEFAULT '0.00',
  `icon` varchar(255) NOT NULL DEFAULT '' COMMENT '用户组图标',
  `usernamecolor` char(7) NOT NULL DEFAULT '' COMMENT '用户名颜色',
  `description` char(100) NOT NULL DEFAULT '' COMMENT '描述',
  `listorder` tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT '排序',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  `expand` mediumtext COMMENT '拓展',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_member_loginlog`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_member_loginlog` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT COMMENT '日志ID',
  `uid` int(11) unsigned NOT NULL DEFAULT '0' COMMENT '会员ID',
  `username` varchar(30) NOT NULL DEFAULT '' COMMENT '会员用户名',
  `login_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '登录时间戳',
  `login_ip` varchar(50) NOT NULL DEFAULT '' COMMENT '登录IP',
  `region` varchar(100) NOT NULL DEFAULT '' COMMENT 'IP地区',
  `network` varchar(50) NOT NULL DEFAULT '' COMMENT '网络运营商',
  `device` varchar(20) NOT NULL DEFAULT '' COMMENT '设备类型(PC/Mobile)',
  `os` varchar(50) NOT NULL DEFAULT '' COMMENT '操作系统',
  `browser` varchar(80) NOT NULL DEFAULT '' COMMENT '浏览器',
  PRIMARY KEY (`id`),
  KEY `idx_uid` (`uid`),
  KEY `idx_login_time` (`login_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='会员登录日志';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_member_realname`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_member_realname` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uid` int(11) NOT NULL,
  `username` varchar(30) NOT NULL DEFAULT '',
  `body_type` tinyint(4) NOT NULL DEFAULT '0' COMMENT '0=个人 1=企业',
  `body_name` varchar(100) NOT NULL DEFAULT '',
  `body_id` varchar(50) NOT NULL DEFAULT '',
  `body_photo` varchar(500) NOT NULL DEFAULT '',
  `legal_name` varchar(100) NOT NULL DEFAULT '',
  `legal_id` varchar(50) NOT NULL DEFAULT '',
  `legal_photo` varchar(500) NOT NULL DEFAULT '',
  `mobile` varchar(20) NOT NULL DEFAULT '' COMMENT '实名手机号',
  `status` varchar(20) NOT NULL DEFAULT 'not' COMMENT 'not/submit/pass/fail',
  `status_msg` varchar(500) NOT NULL DEFAULT '',
  `aurealname_result` text COMMENT '三要素验证完整结果JSON',
  `created_at` int(11) NOT NULL DEFAULT '0',
  `updated_at` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uid` (`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='实名认证表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_member_tixian`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_member_tixian` (
  `id` mediumint(8) NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `title` varchar(255) COLLATE utf8_unicode_ci DEFAULT '' COMMENT '转账事由',
  `listorder` smallint(5) unsigned NOT NULL DEFAULT '100' COMMENT '排序',
  `uid` mediumint(8) unsigned NOT NULL DEFAULT '0' COMMENT '用户id',
  `username` varchar(20) COLLATE utf8_unicode_ci NOT NULL DEFAULT '' COMMENT '用户名',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  `type` tinyint(1) NOT NULL DEFAULT '0' COMMENT '转账方式（0=手动转账，1=API转账）',
  `mc_remarks` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT '用户转账说明',
  `admin_remarks` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT '平台回复说明',
  `amount` decimal(10,2) unsigned NOT NULL DEFAULT '0.00' COMMENT '申请的金额',
  `transfer_time` int(11) unsigned NOT NULL DEFAULT '0' COMMENT '执行转账的时间',
  `event` varchar(255) COLLATE utf8_unicode_ci NOT NULL COMMENT '货币标识',
  `api_status` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'API返回的状态',
  `api_msg` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT 'API返回的状态说明',
  `out_trade_no` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT '请求转账单号',
  `api_orderid` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT 'API返回的转账单号',
  `shenhe` int(1) NOT NULL DEFAULT '0' COMMENT '管理员审核',
  `shouxufei` int(11) NOT NULL DEFAULT '0' COMMENT '手续费（万分）',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci COMMENT='用户申请提现表模型表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_member_tixian_set`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_member_tixian_set` (
  `id` mediumint(8) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `uid` mediumint(8) unsigned NOT NULL DEFAULT '0' COMMENT '用户id',
  `username` varchar(20) COLLATE utf8_unicode_ci NOT NULL DEFAULT '' COMMENT '用户名',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  `type` int(1) NOT NULL DEFAULT '0' COMMENT '账号类型（0=支付宝，1=微信）',
  `account` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT '收款账号',
  `name` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT '收款人姓名',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci COMMENT='用户提现设置表模型表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_menu`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_menu` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT '菜单ID',
  `title` varchar(50) NOT NULL DEFAULT '' COMMENT '标题',
  `icon` varchar(64) DEFAULT NULL COMMENT '图标',
  `parentid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '上级分类ID',
  `app` char(20) NOT NULL DEFAULT '' COMMENT '应用标识',
  `controller` varchar(50) NOT NULL DEFAULT '',
  `action` char(20) NOT NULL DEFAULT '' COMMENT '方法标识',
  `parameter` char(255) NOT NULL DEFAULT '' COMMENT '附加参数',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  `tip` varchar(255) NOT NULL DEFAULT '' COMMENT '提示',
  `is_dev` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '是否开发者可见',
  `listorder` smallint(6) unsigned NOT NULL DEFAULT '0' COMMENT '排序ID',
  PRIMARY KEY (`id`),
  KEY `pid` (`parentid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='后台菜单表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_message`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_message` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `send_from` char(30) NOT NULL DEFAULT '0' COMMENT '发件人',
  `send_to` char(30) NOT NULL DEFAULT '0' COMMENT '收件人',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `subject` char(80) DEFAULT NULL COMMENT '主题',
  `content` text NOT NULL COMMENT '内容',
  `replyid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '回复ID',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  PRIMARY KEY (`id`),
  KEY `replyid` (`replyid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_message_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_message_data` (
  `id` int(4) NOT NULL AUTO_INCREMENT,
  `userid` mediumint(8) NOT NULL,
  `group_message_id` int(5) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `message` (`userid`,`group_message_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_message_group`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_message_group` (
  `id` smallint(5) unsigned NOT NULL AUTO_INCREMENT,
  `groupid` tinyint(4) unsigned NOT NULL DEFAULT '0' COMMENT '用户组id',
  `subject` char(80) DEFAULT NULL COMMENT '标题',
  `content` text NOT NULL COMMENT '内容',
  `url` varchar(500) NOT NULL DEFAULT '' COMMENT '详情URL',
  `create_time` int(10) unsigned DEFAULT '0' COMMENT '创建时间',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_model`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_model` (
  `id` smallint(5) unsigned NOT NULL AUTO_INCREMENT,
  `module` varchar(15) NOT NULL DEFAULT '' COMMENT '所属模块',
  `name` char(30) NOT NULL DEFAULT '' COMMENT '模型名称',
  `tablename` char(20) NOT NULL DEFAULT '' COMMENT '表名',
  `description` char(100) NOT NULL DEFAULT '' COMMENT '描述',
  `setting` text NOT NULL COMMENT '配置信息',
  `type` tinyint(1) unsigned NOT NULL DEFAULT '1' COMMENT '模型类别：1-独立表，2-主附表',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '添加时间',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  `listorders` tinyint(3) NOT NULL DEFAULT '0' COMMENT '排序',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  `sousuo` int(1) NOT NULL COMMENT '允许搜索',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='模型列表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_model_field`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_model_field` (
  `id` smallint(5) unsigned NOT NULL AUTO_INCREMENT,
  `modelid` smallint(5) unsigned NOT NULL DEFAULT '0' COMMENT '模型ID',
  `name` varchar(20) NOT NULL DEFAULT '' COMMENT '字段名',
  `title` varchar(30) NOT NULL DEFAULT '' COMMENT '别名',
  `remark` tinytext COMMENT '字段提示',
  `pattern` varchar(255) NOT NULL DEFAULT '' COMMENT '数据校验正则',
  `errortips` varchar(255) NOT NULL DEFAULT '' COMMENT '数据校验未通过的提示信息',
  `type` varchar(20) NOT NULL DEFAULT '' COMMENT '字段类型',
  `setting` mediumtext COMMENT '字段配置',
  `ifsystem` tinyint(1) unsigned NOT NULL DEFAULT '1' COMMENT '是否主表字段 1 是',
  `iscore` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '是否内部字段',
  `iffixed` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '是否固定不可修改',
  `ifrequire` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '是否必填',
  `ifsearch` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '作为搜索条件',
  `isadd` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '在投稿中显示',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  `listorder` smallint(5) unsigned NOT NULL DEFAULT '0' COMMENT '排序',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  PRIMARY KEY (`id`),
  KEY `name` (`name`,`modelid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='模型字段列表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_module`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_module` (
  `module` varchar(15) NOT NULL COMMENT '模块',
  `name` varchar(20) NOT NULL DEFAULT '' COMMENT '模块名称',
  `sign` varchar(255) NOT NULL DEFAULT '' COMMENT '签名',
  `iscore` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '内置模块',
  `version` varchar(50) NOT NULL DEFAULT '' COMMENT '版本',
  `setting` mediumtext COMMENT '设置信息',
  `create_time` int(10) NOT NULL DEFAULT '0' COMMENT '安装时间',
  `update_time` int(10) NOT NULL DEFAULT '0' COMMENT '更新时间',
  `listorder` tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT '排序',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  PRIMARY KEY (`module`),
  KEY `sign` (`sign`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='已安装模块列表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_msg_notification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_msg_notification` (
  `id` mediumint(8) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `uid` mediumint(8) unsigned DEFAULT '0' COMMENT '用户id',
  `username` varchar(20) COLLATE utf8_unicode_ci DEFAULT '' COMMENT '用户名',
  `inputtime` int(10) unsigned DEFAULT '0' COMMENT '创建时间',
  `updatetime` int(10) unsigned DEFAULT '0' COMMENT '更新时间',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  `data` text COLLATE utf8_unicode_ci COMMENT '通知内容',
  `odd` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT '唯一识别码',
  `type` int(2) NOT NULL DEFAULT '0' COMMENT '类型',
  `event` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT '通知类型',
  `url` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT '详情URL',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci COMMENT='公众号通知队列模型表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_page`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_page` (
  `catid` smallint(5) unsigned NOT NULL DEFAULT '0' COMMENT '栏目ID',
  `title` varchar(160) NOT NULL DEFAULT '' COMMENT '标题',
  `keywords` varchar(255) NOT NULL DEFAULT '' COMMENT '关键字',
  `description` varchar(255) NOT NULL DEFAULT '' COMMENT 'SEO描述',
  `content` text COMMENT '内容',
  `thumb` varchar(255) NOT NULL DEFAULT '' COMMENT '缩略图',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`catid`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='单页内容表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_pay_card`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_pay_card` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `card_no` char(25) NOT NULL COMMENT '充值卡号(25位大小写字母+数字)',
  `face_value` decimal(10,2) NOT NULL COMMENT '面值(元)',
  `batch_no` varchar(32) NOT NULL DEFAULT '' COMMENT '批次号',
  `remark` varchar(255) NOT NULL DEFAULT '' COMMENT '批次备注',
  `status` tinyint(4) NOT NULL DEFAULT '0' COMMENT '0待使用 1已使用',
  `used_uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '使用UID',
  `username` varchar(64) NOT NULL DEFAULT '' COMMENT '使用账号',
  `used_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '使用时间',
  `expire_time` int(10) unsigned NOT NULL COMMENT '到期时间戳',
  `create_time` int(10) unsigned NOT NULL COMMENT '创建时间戳',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_card_no` (`card_no`),
  KEY `idx_status_expire` (`status`,`expire_time`),
  KEY `idx_batch` (`batch_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='充值卡';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_pay_depositrefund`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_pay_depositrefund` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(11) unsigned NOT NULL DEFAULT '0' COMMENT '商户UID',
  `amount` decimal(10,2) unsigned NOT NULL DEFAULT '0.00' COMMENT '申请退款总金额',
  `data` text COLLATE utf8mb4_unicode_ci COMMENT '退款订单明细JSON',
  `status` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '审核状态：0=待审核，1=已审核，2=已拒绝',
  `refund` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '退款执行状态：0=未退款，1=已退款',
  `refund_amount` decimal(10,2) unsigned NOT NULL DEFAULT '0.00' COMMENT '实际已退款金额',
  `admin_id` int(11) unsigned NOT NULL DEFAULT '0' COMMENT '审核管理员ID',
  `remark` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '审核备注',
  `inputtime` int(11) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `updatetime` int(11) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  `currency` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '货币字段',
  PRIMARY KEY (`id`),
  KEY `uid` (`uid`),
  KEY `status` (`status`),
  KEY `refund` (`refund`),
  KEY `inputtime` (`inputtime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='保证金退款申请记录';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_pay_fund_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_pay_fund_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT '主表ID',
  `uid` int(11) unsigned NOT NULL DEFAULT '0' COMMENT '用户UID',
  `money_type` varchar(20) NOT NULL DEFAULT '' COMMENT '货币类型：point点数/amount余额/pointcard积分',
  `money_number` decimal(16,4) NOT NULL DEFAULT '0.0000' COMMENT '货币数量',
  `category` varchar(10) NOT NULL DEFAULT 'add' COMMENT 'add=增加，reduce=减少',
  `notes` varchar(500) NOT NULL DEFAULT '' COMMENT '备注/说明',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_uid_category_inputtime` (`uid`,`category`,`inputtime`),
  KEY `idx_uid_money_type` (`uid`,`money_type`),
  KEY `idx_inputtime` (`inputtime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='资金收入/支出日志表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_pay_payment`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_pay_payment` (
  `id` tinyint(3) unsigned NOT NULL AUTO_INCREMENT COMMENT '方式ID',
  `name` varchar(120) NOT NULL COMMENT '方式名称',
  `title` varchar(50) NOT NULL,
  `icon` varchar(64) NOT NULL DEFAULT '' COMMENT '图标',
  `pay_desc` text NOT NULL COMMENT '支付描述',
  `config` text NOT NULL COMMENT '配置信息',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='支付模块表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_pay_rebate`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_pay_rebate` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '用户UID(充值用户)',
  `sj_uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '上级UID(返佣接收者)',
  `order_no` varchar(64) NOT NULL DEFAULT '' COMMENT '充值订单号',
  `recharge_amount` decimal(10,3) NOT NULL DEFAULT '0.000' COMMENT '充值金额(元)',
  `rebate_amount` decimal(10,3) NOT NULL DEFAULT '0.000' COMMENT '返佣金额(元)',
  `status` tinyint(4) NOT NULL DEFAULT '0' COMMENT '0待结算 1已结算 2已撤销',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_order_no` (`order_no`),
  KEY `idx_sj_uid` (`sj_uid`),
  KEY `idx_uid` (`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='返佣订单';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_pay_transfer`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_pay_transfer` (
  `id` mediumint(8) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `listorder` smallint(5) unsigned DEFAULT '100' COMMENT '排序',
  `uid` mediumint(8) unsigned NOT NULL DEFAULT '0' COMMENT '用户id',
  `username` varchar(20) COLLATE utf8_unicode_ci DEFAULT '' COMMENT '用户名',
  `inputtime` int(10) unsigned DEFAULT '0' COMMENT '创建时间',
  `updatetime` int(10) unsigned DEFAULT '0' COMMENT '更新时间',
  `status` tinyint(2) DEFAULT '0' COMMENT '状态',
  `money` decimal(10,2) unsigned NOT NULL COMMENT '提现金额',
  `name` varchar(255) COLLATE utf8_unicode_ci NOT NULL COMMENT '姓名',
  `idcard` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT '身份证号码',
  `account` varchar(255) COLLATE utf8_unicode_ci NOT NULL COMMENT '接受转账的账号',
  `out_biz_no` varchar(255) COLLATE utf8_unicode_ci NOT NULL COMMENT '转账订单号',
  `tk_order_id` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT 'API返回的订单号',
  `msg` text COLLATE utf8_unicode_ci COMMENT 'API消息提示',
  `shenhe` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否需要管理员审核',
  `shouxufei` decimal(10,2) unsigned NOT NULL DEFAULT '0.00' COMMENT '提现手续费',
  `api_type` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'API接口类型',
  PRIMARY KEY (`id`,`out_biz_no`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci COMMENT='提现打款列表模型表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_search_keyword`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_search_keyword` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `keyword` varchar(50) NOT NULL DEFAULT '' COMMENT '展示用搜索词，保留首次收录时的原始写法',
  `keyword_key` varchar(50) NOT NULL DEFAULT '' COMMENT '归一化键（转小写+折叠空白），去重依据',
  `hit_count` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '被搜索次数',
  `result_count` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '最近一次搜索的结果数',
  `last_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '最近一次搜索时间戳',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_keyword_key` (`keyword_key`),
  KEY `idx_hot` (`hit_count`,`last_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='搜索词统计（热门搜索）';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_search_keyword_daily`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_search_keyword_daily` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `keyword_key` varchar(50) NOT NULL DEFAULT '' COMMENT '归一化键，关联 search_keyword.keyword_key',
  `stat_day` date NOT NULL DEFAULT '1970-01-01' COMMENT '搜索发生自然日',
  `hits` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '当天被搜索次数',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_key_day` (`keyword_key`,`stat_day`),
  KEY `idx_day` (`stat_day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='搜索词按天统计（热门搜索近30天窗口）';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_seo_push_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_seo_push_log` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `engine` enum('baidu','bing') NOT NULL COMMENT '搜索引擎',
  `push_count` smallint(5) unsigned NOT NULL DEFAULT '0' COMMENT '推送URL数量',
  `success` smallint(5) unsigned NOT NULL DEFAULT '0' COMMENT '成功数量',
  `remain` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '剩余配额',
  `response` text COMMENT '接口原始响应JSON',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1成功 0失败',
  `error_msg` varchar(255) DEFAULT '' COMMENT '错误信息',
  `create_time` int(10) unsigned NOT NULL COMMENT '推送时间',
  PRIMARY KEY (`id`),
  KEY `engine_create` (`engine`,`create_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='SEO推送日志表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_seotool_friend`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_seotool_friend` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `author` varchar(50) NOT NULL DEFAULT '' COMMENT '昵称',
  `author_email` varchar(100) NOT NULL DEFAULT '' COMMENT '邮箱',
  `number` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '出场次数',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_email` (`author_email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='虚拟网友管理';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_skill_classify`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_skill_classify` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `mark` varchar(100) NOT NULL DEFAULT '' COMMENT '分类标识(唯一,小写字母下划线)',
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '分类名称',
  `icon` varchar(100) NOT NULL DEFAULT '' COMMENT 'Font Awesome 4.7 图标类名',
  `listorder` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '排序权重',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态:1启用0禁用',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `mark` (`mark`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Skill分类';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_skill_list`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_skill_list` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT 'Skill名称',
  `mark` varchar(100) NOT NULL DEFAULT '' COMMENT 'Skill标识(唯一,仅小写字母与下划线,小写字母开头)',
  `skill_mark` varchar(80) NOT NULL DEFAULT '',
  `version` varchar(32) NOT NULL DEFAULT '' COMMENT '当前版本号(发布/同步工具写入)',
  `description` varchar(500) NOT NULL DEFAULT '' COMMENT '简介(≤200字,后端校验)',
  `icon` varchar(100) NOT NULL DEFAULT '' COMMENT 'Font Awesome 4.7 图标类名(如 fa-file-pdf-o)',
  `need_key` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否需配置KEY:1是0否',
  `tags` varchar(500) NOT NULL DEFAULT '' COMMENT '标签,逗号分隔,最多6个',
  `classify` varchar(100) NOT NULL DEFAULT '' COMMENT '分类标识(yzn_skill_classify.mark)',
  `cover_image` varchar(255) NOT NULL DEFAULT '' COMMENT '[已废弃]封面图,前台不再展示,仅留列兼容',
  `skill_md` mediumtext COMMENT 'SKILL.md内容(给AI,进包)',
  `script_content` mediumtext COMMENT '执行脚本内容(给AI,进包,可空;包内路径固定scripts/main.py)',
  `content` mediumtext COMMENT 'Skill详情(给人,前台介绍页Markdown)',
  `prompt_array` text COMMENT '提示词用例(JSON数组,指导用户正确使用prompt)',
  `related_apis` varchar(500) NOT NULL DEFAULT '' COMMENT '关联接口标识,逗号分隔(jk_mark)',
  `seo_title` varchar(255) NOT NULL DEFAULT '' COMMENT 'SEO标题',
  `seo_keywords` varchar(255) NOT NULL DEFAULT '' COMMENT 'SEO关键字',
  `seo_description` varchar(500) NOT NULL DEFAULT '' COMMENT 'SEO摘要',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态:1上线0下线',
  `listorder` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '排序权重',
  `download_count` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '下载次数',
  `view_count` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '详情页浏览次数',
  `copy_count` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '安装指令复制次数',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `mark` (`mark`),
  UNIQUE KEY `uk_skill_mark` (`skill_mark`),
  KEY `status_listorder` (`status`,`listorder`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Skill技能包列表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_sms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_sms` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `event` varchar(30) NOT NULL DEFAULT '' COMMENT '事件',
  `mobile` varchar(20) NOT NULL DEFAULT '' COMMENT '手机号',
  `code` varchar(10) NOT NULL DEFAULT '' COMMENT '验证码',
  `times` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '验证次数',
  `ip` char(15) NOT NULL DEFAULT '' COMMENT '操作IP',
  `create_time` int(10) unsigned DEFAULT '0' COMMENT '创建时间',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='短信验证码表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_sync_login`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_sync_login` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uid` int(11) unsigned NOT NULL COMMENT '用户ID',
  `unionid` varchar(100) DEFAULT '' COMMENT '第三方UNIONID',
  `openid` varchar(50) DEFAULT '' COMMENT '第三方OPENID',
  `openname` varchar(50) DEFAULT '' COMMENT '第三方会员昵称',
  `type` varchar(15) NOT NULL COMMENT '第三方英文名称',
  `access_token` varchar(255) NOT NULL,
  `create_time` int(10) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(10) unsigned DEFAULT NULL COMMENT '更新时间',
  `login_time` int(10) unsigned DEFAULT NULL COMMENT '登录时间',
  `expire_time` int(10) unsigned DEFAULT NULL COMMENT '过期时间',
  `status` tinyint(4) NOT NULL DEFAULT '1' COMMENT '状态描述',
  `platform` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `uid` (`uid`,`type`) USING BTREE,
  KEY `unionid` (`type`,`unionid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='第三方登录表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_terms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_terms` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT '分类ID',
  `parentid` smallint(5) NOT NULL DEFAULT '0' COMMENT '父ID',
  `name` varchar(20) NOT NULL DEFAULT '' COMMENT '分类名称',
  `module` varchar(15) NOT NULL DEFAULT '' COMMENT '所属模块',
  `setting` mediumtext COMMENT '相关配置信息',
  PRIMARY KEY (`id`),
  KEY `name` (`name`),
  KEY `module` (`module`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='分类表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_transfer_record`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_transfer_record` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT '记录ID',
  `out_biz_no` varchar(64) NOT NULL COMMENT '转账单号',
  `order_id` varchar(128) DEFAULT '' COMMENT '平台返回订单号',
  `type` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '转账类型：1微信 2支付宝',
  `amount` decimal(10,2) unsigned NOT NULL DEFAULT '0.00' COMMENT '转账金额',
  `account` varchar(255) NOT NULL COMMENT '收款账号（openid/支付宝账号）',
  `real_name` varchar(50) DEFAULT '' COMMENT '收款人真实姓名',
  `remark` varchar(255) DEFAULT '' COMMENT '转账备注',
  `status` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '状态：0待处理 1成功 2失败',
  `result_msg` text COMMENT '结果说明/错误信息',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `out_biz_no` (`out_biz_no`),
  KEY `type` (`type`),
  KEY `status` (`status`),
  KEY `inputtime` (`inputtime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='快捷转账记录表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_wechatgzh_article_sync`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_wechatgzh_article_sync` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `direction` varchar(8) NOT NULL DEFAULT 'local' COMMENT '方向: local=本站→微信, wx=微信→本站',
  `article_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '本站文章ID，逗号分隔',
  `wx_media_id` varchar(128) NOT NULL DEFAULT '' COMMENT '微信草稿media_id',
  `wx_publish_id` varchar(64) NOT NULL DEFAULT '' COMMENT '微信发布任务ID',
  `status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '0=草稿 1=发布中 2=已发布 3=发布失败',
  `article_url` varchar(512) NOT NULL DEFAULT '' COMMENT '发布后的永久链接',
  `title` varchar(255) NOT NULL DEFAULT '' COMMENT '草稿标题（首篇文章）',
  `article_count` tinyint(2) NOT NULL DEFAULT '0' COMMENT '图文篇数',
  `errmsg` varchar(255) NOT NULL DEFAULT '' COMMENT '错误信息',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间戳',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间戳',
  PRIMARY KEY (`id`),
  KEY `wx_media_id` (`wx_media_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='公众号图文同步记录';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_wechatgzh_fans`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_wechatgzh_fans` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT '自增ID',
  `openid` varchar(64) NOT NULL DEFAULT '' COMMENT '粉丝openid',
  `unionid` varchar(64) NOT NULL DEFAULT '' COMMENT '粉丝unionid',
  `nickname` varchar(64) NOT NULL DEFAULT '' COMMENT '昵称',
  `sex` tinyint(1) NOT NULL DEFAULT '0' COMMENT '性别 0未知 1男 2女',
  `country` varchar(32) NOT NULL DEFAULT '' COMMENT '国家',
  `province` varchar(32) NOT NULL DEFAULT '' COMMENT '省',
  `city` varchar(32) NOT NULL DEFAULT '' COMMENT '市',
  `headimgurl` varchar(255) NOT NULL DEFAULT '' COMMENT '头像URL',
  `subscribe` tinyint(1) NOT NULL DEFAULT '1' COMMENT '是否订阅 0=已取关 1=已关注',
  `subscribe_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '关注时间',
  `subscribe_scene` varchar(32) NOT NULL DEFAULT '' COMMENT '关注渠道来源',
  `tagid_list` varchar(255) NOT NULL DEFAULT '' COMMENT '所属标签ID列表(逗号分隔)',
  `remark` varchar(64) NOT NULL DEFAULT '' COMMENT '公众号备注',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间戳',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间戳（最近同步时间）',
  PRIMARY KEY (`id`),
  UNIQUE KEY `openid` (`openid`),
  KEY `subscribe` (`subscribe`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='公众号粉丝列表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_wechatgzh_fans_tag`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_wechatgzh_fans_tag` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT '本地ID',
  `tagid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '微信标签ID',
  `name` varchar(64) NOT NULL DEFAULT '' COMMENT '标签名称',
  `count` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '标签下粉丝数',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间戳',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间戳',
  PRIMARY KEY (`id`),
  UNIQUE KEY `tagid` (`tagid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='公众号粉丝标签(分组)';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_wechatgzh_menu`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_wechatgzh_menu` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT '自增ID',
  `buttons` text COMMENT '菜单JSON（与微信menu/create格式一致）',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间戳',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间戳',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=MyISAM DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='公众号自定义菜单草稿';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_wechatgzh_reply`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_wechatgzh_reply` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(16) NOT NULL DEFAULT 'keyword' COMMENT '类型: subscribe=关注回复, keyword=关键词',
  `match_mode` tinyint(1) NOT NULL DEFAULT '1' COMMENT '匹配方式 1=完全匹配 2=模糊匹配',
  `keyword` varchar(128) NOT NULL DEFAULT '' COMMENT '关键词(type=keyword 时使用)',
  `reply_type` varchar(16) NOT NULL DEFAULT 'text' COMMENT '回复内容类型 text/news/image/voice',
  `content` text COMMENT '回复内容（文本）或 JSON（图文等）',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '0=禁用 1=启用',
  `listorder` int(10) NOT NULL DEFAULT '0' COMMENT '排序',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间戳',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间戳',
  PRIMARY KEY (`id`),
  KEY `type` (`type`),
  KEY `keyword` (`keyword`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='公众号自动回复';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_wechatgzh_template`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_wechatgzh_template` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `template_id` varchar(64) NOT NULL DEFAULT '' COMMENT '微信模板ID',
  `title` varchar(128) NOT NULL DEFAULT '' COMMENT '标题',
  `primary_industry` varchar(64) NOT NULL DEFAULT '' COMMENT '一级行业',
  `deputy_industry` varchar(64) NOT NULL DEFAULT '' COMMENT '二级行业',
  `content` text COMMENT '模板内容',
  `example` text COMMENT '示例',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间戳',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间戳（最近同步时间）',
  PRIMARY KEY (`id`),
  UNIQUE KEY `template_id` (`template_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='公众号模板消息模板';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_xt_notice`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_xt_notice` (
  `id` mediumint(8) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `uid` mediumint(8) unsigned NOT NULL DEFAULT '0' COMMENT '用户id',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  `cishu` int(11) NOT NULL DEFAULT '0' COMMENT '次数',
  `event` varchar(30) COLLATE utf8_unicode_ci NOT NULL COMMENT '事件',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci COMMENT='消息通知次数模型表';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `yzn_xt_order`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `yzn_xt_order` (
  `id` mediumint(8) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `uid` mediumint(8) unsigned NOT NULL DEFAULT '0' COMMENT '用户id',
  `username` varchar(20) COLLATE utf8_unicode_ci DEFAULT '' COMMENT '用户名',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `updatetime` int(10) unsigned DEFAULT '0' COMMENT '更新时间',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  `trade_no` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT '易支付订单号',
  `amount` decimal(10,2) unsigned NOT NULL DEFAULT '0.00' COMMENT '金额',
  `event` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT '事件',
  `description` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT '商品描述',
  `orderid_wx_al` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT '收单机构交易号',
  `pay_type` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '0' COMMENT '支付方式',
  `pay_status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '支付状态',
  `budan` tinyint(1) DEFAULT NULL COMMENT '是否已补单',
  `buyer_id` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT '付款人识别号',
  `refund` tinyint(1) DEFAULT NULL COMMENT '是否有退款（1=是）',
  `out_trade_no` varchar(255) COLLATE utf8_unicode_ci NOT NULL COMMENT '请求流水号',
  `return_url` text COLLATE utf8_unicode_ci COMMENT '同步跳转URL',
  `pid` int(11) DEFAULT '1' COMMENT '支付PID',
  `refund_amount` decimal(10,2) DEFAULT NULL COMMENT '退款金额',
  `invoice` tinyint(1) NOT NULL DEFAULT '0' COMMENT '发票申请状态：0=未开发票，1=已开发票',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `out_trade_no` (`out_trade_no`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci COMMENT='系统订单表模型表';
/*!40101 SET character_set_client = @saved_cs_client */;
