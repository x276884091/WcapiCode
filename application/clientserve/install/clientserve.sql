-- ============================================================
-- 客户服务模块（clientserve）建表语句
-- 前缀占位符 __PREFIX__ 由模块安装程序替换为实际表前缀
-- 可重放：全部使用 CREATE TABLE IF NOT EXISTS
-- ============================================================

-- -----------------------------------------------------------
-- 1. 接口定制申请表
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__clientserve_custom` (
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

-- -----------------------------------------------------------
-- 2. 问题反馈表
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__clientserve_feedback` (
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

-- -----------------------------------------------------------
-- 3. 订单发票申请表
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__clientserve_invoice` (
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

-- -----------------------------------------------------------
-- 4. 商务合作申请表
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__clientserve_cooperation` (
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

-- -----------------------------------------------------------
-- 5. 用户开票信息表
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__clientserve_invoice_profile` (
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
