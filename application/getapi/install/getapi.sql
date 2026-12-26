-- ============================================================
-- 聚合API平台 - 建表 + 演示数据
-- 前缀占位符 __PREFIX__ 由安装程序替换为实际前缀
-- ============================================================

-- -----------------------------------------------------------
-- 1. 设置表
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__getapi_setting` (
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

-- -----------------------------------------------------------
-- 2. 接口分类表
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__getapi_category` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='API接口分类表';

-- -----------------------------------------------------------
-- 3. 接口表
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__getapi_product` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '接口名称',
  `category_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '所属分类ID',
  `icon` varchar(255) NOT NULL DEFAULT '' COMMENT '图标',
  `cover_image` varchar(255) NOT NULL DEFAULT '' COMMENT '封面图',
  `media_localized` tinyint(1) NOT NULL DEFAULT '0' COMMENT '正文/封面远程媒体是否已本地化:0=待处理,1=已完成',
  `sync_media_hash` varchar(32) NOT NULL DEFAULT '' COMMENT 'Python侧正文+封面指纹:未变且已本地化则跳过重复下载',
  `description` varchar(500) NOT NULL DEFAULT '' COMMENT '接口简介',
  `content` mediumtext COMMENT '接口介绍(markdown)',
  `doc_describe` mediumtext COMMENT '文档补充说明(markdown,由上游后台配置并同步)',
  `seo_title` varchar(255) NOT NULL DEFAULT '' COMMENT 'SEO标题',
  `seo_keywords` varchar(255) NOT NULL DEFAULT '' COMMENT 'SEO关键字',
  `seo_description` varchar(500) NOT NULL DEFAULT '' COMMENT 'SEO摘要',
  `ai_summary` varchar(1000) NOT NULL DEFAULT '' COMMENT 'AI摘要(用于结构化数据)',
  `faq_json` text COMMENT 'FAQ结构化数据(JSON)',
  `tags` varchar(255) NOT NULL DEFAULT '' COMMENT 'Tags标签(逗号分隔)',
  `jk_mark` varchar(100) NOT NULL DEFAULT '' COMMENT 'API接口标识(唯一,网关调用路由标识;wcpython通道须全小写)',
  `api_doc_url` varchar(500) NOT NULL DEFAULT '' COMMENT 'API文档URL',
  `price_mode` varchar(20) NOT NULL DEFAULT 'per_call' COMMENT '计费模式:per_call/per_input_chars/per_image/per_page/per_second/per_size/per_upstream_cost',
  `price` decimal(10,4) NOT NULL DEFAULT '0.0000' COMMENT '售价(元，单位由price_mode决定)',
  `markup_ratio` decimal(10,4) NOT NULL DEFAULT '1.0000' COMMENT '加价倍数(per_upstream_cost专用,实际扣费=上游成本×倍数)',
  `prepay_point` decimal(10,4) NOT NULL DEFAULT '0.0000' COMMENT '按量付费预扣点数量金额(元)，0=未配置/禁调',
  `price_des` varchar(255) NOT NULL DEFAULT '' COMMENT '后付费价格描述(per_upstream_cost专用,前台展示,如1.00元/每秒)',
  `price_rules` text COMMENT '后付费档位展示 JSON，源自上游 billing.py 派生',
  `is_hot` tinyint(1) NOT NULL DEFAULT '0' COMMENT '热门推荐:1是0否',
  `log_disabled` tinyint(1) NOT NULL DEFAULT '0' COMMENT '日志开关 0=开启 1=关闭（由上游同步；per_upstream_cost 下被强制忽略以保证结算能定位流水）',
  `mcp_enabled` tinyint(1) NOT NULL DEFAULT '1' COMMENT 'MCP调用支持 0=不支持 1=支持（同时约束 tools/list 可见性与 tools/call 可调用性）',
  `listorder` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '排序权重',
  `notice_api` tinyint(1) NOT NULL DEFAULT '0' COMMENT '任务类接口:0否1是',
  `subsidiary` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否为辅助接口:0=否,1=是',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态:1上架0下架',
  `call_count` int(10) unsigned NOT NULL DEFAULT '0' COMMENT 'API调用次数',
  `api_field` text COMMENT '接口字段JSON',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `jk_mark` (`jk_mark`),
  KEY `category_id` (`category_id`),
  KEY `status` (`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='API接口表';

-- -----------------------------------------------------------
-- 接口初始数据（安装后通过管理后台添加，此处仅做参考记录）
--    jk_mark 须全小写，以匹配 FastAPI 路由 /api/{jk_mark}。
--    下方模板共 19 个字段 / 19 个值；末段顺序为 price,is_hot,status,listorder,api_field,create_time,update_time，漏一个值即整体错位。
-- INSERT INTO `__PREFIX__getapi_product` (name,category_id,description,content,seo_title,seo_keywords,seo_description,ai_summary,faq_json,tags,jk_mark,api_doc_url,price,is_hot,status,listorder,api_field,create_time,update_time)
-- VALUES ('全国快递查询',6,'2500家+快递查询，输入快递单号即可查询实时物流信息。支持单号自动识别，覆盖顺丰、圆通、申通、中通、韵达等主流快递公司。','(markdown接口介绍)','全国快递查询API - 实时物流轨迹跟踪接口','快递查询,快递单号查询,物流查询,快递跟踪,物流轨迹查询,快递API,单号自动识别,顺丰查询,圆通查询,中通查询','通过快递单号实时查询物流信息，支持2500+家快递公司...','全国快递查询API提供实时物流轨迹查询能力...','(faq_json)','快递查询,物流查询,快递单号,物流跟踪,快递API,单号识别','Express','(上游文档URL)',100,1,0,0,'(api_field_json)',0,0);
-- id=46 图片自动旋正（2026-08-23，wcpython 自研）：category_id=5(图像处理), jk_mark=imageorient, price=0.01, api_doc_url=''，文档来源 apibackend/json/imageorient.json
-- id=50 多语言文本翻译（2026-08-31，wcpython DashScope SDK）：category_id=6(生活服务), jk_mark=texttranslate, price_mode=per_input_chars, price=0.004(元/百字符), 上游成本 0.0002(元/百字符), api_doc_url=''，文档来源 apibackend/json/texttranslate.json

-- -----------------------------------------------------------
-- 3.1 接口组表
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__getapi_product_group` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '接口组名称',
  `product_ids` varchar(500) NOT NULL DEFAULT '' COMMENT '关联接口ID(逗号分隔)',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='API接口组表';

-- -----------------------------------------------------------
-- 3.2 ICP备案历史查询记录表
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__getapi_data_icp` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `domain` varchar(100) NOT NULL DEFAULT '' COMMENT '查询域名',
  `company_name` varchar(200) NOT NULL DEFAULT '' COMMENT '备案主办单位名称',
  `company_type` varchar(50) NOT NULL DEFAULT '' COMMENT '主办单位性质(企业/个人等)',
  `site_license` varchar(100) NOT NULL DEFAULT '' COMMENT 'ICP许可证号(主体备案号)',
  `service_licence` varchar(100) NOT NULL DEFAULT '' COMMENT 'ICP服务许可证号(网站/应用备案号)',
  `site_name` varchar(200) NOT NULL DEFAULT '' COMMENT '网站名称',
  `main_page` varchar(300) NOT NULL DEFAULT '' COMMENT '网站首页URL',
  `verify_time` varchar(50) NOT NULL DEFAULT '' COMMENT '备案审核时间',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_domain` (`domain`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='ICP备案历史查询记录表';

-- -----------------------------------------------------------
-- 4. 后端通道表
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__getapi_upstream` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '通道名称',
  `code` varchar(50) NOT NULL DEFAULT '' COMMENT '通道标识(唯一,与接口后端通道对应)',
  `timeout` int(10) unsigned NOT NULL DEFAULT '30' COMMENT '上游调用超时(秒)',
  `retry` tinyint(3) unsigned NOT NULL DEFAULT '1' COMMENT '上游重试次数',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态:1启用0停用',
  `remark` varchar(500) NOT NULL DEFAULT '' COMMENT '备注',
  `config` text COMMENT '通道配置(加密JSON)',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='后端通道表';

-- -----------------------------------------------------------
-- 5. 开发者安全IP白名单表（已废弃，IP白名单已迁移至 yzn_member_api.ip_whitelist）
-- 保留建表语句仅用于历史数据兼容，新安装无需关注
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__getapi_ip` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '开发者UID',
  `ip` varchar(50) NOT NULL DEFAULT '' COMMENT 'IP地址',
  `remark` varchar(255) NOT NULL DEFAULT '' COMMENT '描述',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态:1启用0停用',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uid_ip` (`uid`,`ip`),
  KEY `uid_status` (`uid`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='开发者安全IP白名单表';

-- -----------------------------------------------------------
-- 6. 用户-接口申请表
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__getapi_app_product` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户-产品申请表';

-- ⚠️ audit_status 语义以代码为唯一真相：GetapiAppProduct::$auditStatusMap = [1=>'已生效', 2=>'已失效']，
--    全部业务查询均为 where('audit_status', 1)。线上生产表曾遗留 DEFAULT '0' + 注释「审核:0待审核1通过2驳回」，
--    会让漏赋值的 INSERT 写出 0 → 订阅记录被网关静默排除（返回 40301，而 DB 里明明有记录）。
--    2026-09-08 已 ALTER 线上表对齐本脚本定义（见 _archive/db_alter_audit_status_20260908.sql）。
-- ⚠️ 线上另存在历史遗留表 yzn_getapi_app（11 列：uid/name/app_key/app_secret/secret_shown/ip_whitelist/
--    daily_quota/status/create_time/update_time，0 行数据，PHP 代码零引用）。本脚本刻意不含其 DDL，新站点无需创建；
--    开发者凭证实际取自 yzn_member_api.appkey（AuthService::verify），与该表无关。上表 app_id 为历史字段，恒 0。

-- -----------------------------------------------------------
-- 7. 调用日志表
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__getapi_log` (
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
  `price_mode` varchar(20) NOT NULL DEFAULT '' COMMENT '计费模式:per_call/per_input_chars/per_image/per_page/per_second/per_size/per_upstream_cost',
  `usage` varchar(100) DEFAULT '' COMMENT '用量: per_call=1, per_input_chars=字符数, per_image=张数, per_page=页数, per_second=秒数, per_size=文件大小KB, per_upstream_cost=回调写入',
  `upstream_request_id` varchar(64) NOT NULL DEFAULT '' COMMENT '上游返回的唯一编号/追踪ID',
  `serialnumber` varchar(64) NOT NULL DEFAULT '' COMMENT '调用方幂等序列号（方案 B 幂等自判定真源）',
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

-- -----------------------------------------------------------
-- 8. 按量后付费账单表（本站侧，调整方案 §M5.2）
--     bill_no 与上游 postpaid_bill.bill_no 逐字一致，uk_bill_no 是【防重扣
--     闸口】：被动通知重放、通知与 cron 主动查询双触发，都靠它天然幂等。
--     本表与上游侧那张不是重复建模：那边记【上游成本与计价依据】
--     （usage_json / price_snapshot / refill 状态），本表只记【本站扣费与结算】。
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__getapi_postpaid_bill` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `bill_no` varchar(32) NOT NULL COMMENT '账单号，与上游 postpaid_bill.bill_no 一致',
  `jk_mark` varchar(64) NOT NULL COMMENT '接口标识',
  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '扣费会员 uid',
  `platform_uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '上游平台 UID',
  `cx_code` varchar(64) NOT NULL DEFAULT '' COMMENT '应用标识',
  `tracking_id` varchar(64) NOT NULL DEFAULT '' COMMENT '上游任务号/请求号',
  `intent_no` varchar(32) NOT NULL DEFAULT '' COMMENT '调用前 intent 编号',
  `usage_text` varchar(255) NOT NULL DEFAULT '' COMMENT '用量文案',
  `billing_items` text COMMENT '计费明细 JSON：档位名/用量/单价/小计',
  `usage_json` text COMMENT '上游原始计量用量 JSON（上游透传，供「百炼账单明细」页逐字展示）',
  `upstream_cost` decimal(14,6) NOT NULL DEFAULT '0.000000' COMMENT '上游原价（元）',
  `markup_ratio` decimal(10,4) NOT NULL DEFAULT '1.0000' COMMENT '加价倍数',
  `charge_amount` decimal(14,6) NOT NULL DEFAULT '0.000000' COMMENT '实际扣费金额（元）',
  `deduct_amount` decimal(14,4) DEFAULT NULL COMMENT '4位实扣点数',
  `payload_hash` char(64) NOT NULL DEFAULT '' COMMENT 'v2报文哈希',
  `protocol_version` tinyint(3) unsigned NOT NULL DEFAULT '2' COMMENT '1=历史v1,2=v2',
  `settle_status` varchar(16) NOT NULL DEFAULT 'unsettled' COMMENT 'unsettled/settled/failed/duplicated',
  `settle_way` varchar(16) NOT NULL DEFAULT 'notice' COMMENT 'notice=被动通知 / pull=主动查询',
  `spend_order_no` varchar(32) NOT NULL DEFAULT '' COMMENT '资金日志订单号（pay_fund_log.notes 订单号）',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `settled_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_bill_no` (`bill_no`),
  KEY `idx_uid_status` (`uid`,`settle_status`),
  KEY `idx_jk_created` (`jk_mark`,`created_at`),
  KEY `idx_cx` (`cx_code`),
  KEY `idx_platform_bill` (`platform_uid`,`bill_no`),
  KEY `idx_intent` (`intent_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='按量后付费账单（本站侧）';

-- -----------------------------------------------------------
-- 9. 后付费调用前 intent
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__getapi_postpaid_intent` (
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
  `prepay_order_no` varchar(32) NOT NULL DEFAULT '' COMMENT '预扣PP流水单号，对账资金落点凭据',
  `last_error` varchar(255) NOT NULL DEFAULT '',
  `created_at` int(10) unsigned NOT NULL,
  `updated_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`intent_no`),
  UNIQUE KEY `uk_request` (`request_id`),
  KEY `idx_tracking` (`jk_mark`,`request_id`),
  KEY `idx_status` (`status`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='后付费调用前意图';

-- -----------------------------------------------------------
-- 10. 后付费单实例查账游标
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__getapi_postpaid_sync_state` (
  `id` tinyint(3) unsigned NOT NULL,
  `last_bill_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `updated_at` int(10) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='后付费单实例查账游标';

-- -----------------------------------------------------------
-- 11. 后付费查账失败重试
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__getapi_postpaid_retry` (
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

-- -----------------------------------------------------------
-- 12. 后付费历史协议审计水位
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__getapi_postpaid_migration_state` (
  `id` tinyint(3) unsigned NOT NULL,
  `history_max_id` bigint(20) unsigned NOT NULL,
  `audited_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='后付费历史协议审计水位';

-- -----------------------------------------------------------
-- 14. 后付费 v2 nonce 防重放
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__getapi_postpaid_nonce` (
  `nonce` char(64) NOT NULL,
  `purpose` varchar(24) NOT NULL,
  `platform_uid` int(10) unsigned NOT NULL DEFAULT '0',
  `created_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`nonce`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='后付费 v2 nonce 防重放';

-- -----------------------------------------------------------
-- 15. 用户API日调用统计报表（计划任务每日 01:00 由 CountReportService 重建昨日+前2日）
--     口径：count_success 只算成功调用（code = 0），count_fail 算失败流水（code <> 0），
--     count_total = 成功 + 失败；仅统计 uid > 0 的流水；
--     use_points 只统计已结算点数（point_status = 1）；
--     average_time 为平均耗时(秒)，取成功且 latency_ms > 0 的调用均值 / 1000；
--     按归属日「DELETE + INSERT...SELECT」重建，天然幂等；迟到结算由近 3 日滚动重建兜底；
--     GROUP BY l.uid, l.product_id 保证同一用户同一接口同一天只有一行。
--     DDL 与 application/getapi/library/CountReportSchema.php 同源。
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__getapi_user_daycount_log` (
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

-- -----------------------------------------------------------
-- 16. 用户API月调用统计报表（计划任务每月 1 日 05:00 聚合上月日报重建）
--     口径同第 15 节；average_time 按日成功次数加权（近似口径）；
--     前台热门排序由 CountReportService::hotCounts() 聚合日报得出，不再另建全站物化表。
--     DDL 与 application/getapi/library/CountReportSchema.php 同源。
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__getapi_user_monthcount_log` (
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

-- -----------------------------------------------------------
-- 17. 异步任务提交幂等记录（GatewayService 第 3.5 步占坑/短路，防同号重提重复计费）
--     唯一键 (uid, jk_mark, serialnumber)；status:0占坑中 1已创建；
--     result_json 存同步结果幂等类接口（如 fileupload，无 task_id）的原业务响应 data；
--     有效期 8 天（对齐上游 cleanup_old_tasks(days=7)，每日 cron 实删最晚 <8 天），
--     每日由 General 计划任务幂等建表并清理过期记录；老站缺 result_json 列时 ensure 自动 ALTER 补列。
--     DDL 与 application/getapi/library/TaskIdemSchema.php 同源。
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__getapi_task_idem` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '用户ID（member.id）',
  `product_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '接口ID（getapi_product.id）',
  `jk_mark` varchar(100) NOT NULL DEFAULT '' COMMENT '接口标识',
  `serialnumber` varchar(64) NOT NULL DEFAULT '' COMMENT '调用方幂等序列号',
  `status` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '状态:0占坑中1已创建',
  `task_id` varchar(64) NOT NULL DEFAULT '' COMMENT '原任务ID',
  `task_msg` varchar(255) NOT NULL DEFAULT '' COMMENT '原任务提示文案（幂等命中时原样返回）',
  `result_json` text NULL COMMENT '原同步业务响应 data（JSON；同步类幂等如 fileupload，无 task_id）',
  `created_at` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '占坑时间',
  `updated_at` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_uid_mark_sn` (`uid`,`jk_mark`,`serialnumber`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='异步任务提交幂等记录';

-- -----------------------------------------------------------
-- 18. 异步任务台账（任务类接口 notice_api=1 的幂等占坑 / 状态台账 / 失败退款凭据）
--     task_id 为提交成功后回填的任务ID（NULL=占坑中，未拿到任务ID的异常退出由网关释放占坑）；
--     唯一键 uk_task_id(task_id) 允许多个 NULL；唯一键 uk_uid_mark_sn(uid,jk_mark,serialnumber)
--     防同号双提交（serialnumber 空串归一 NULL，不冲突）；
--     status: not未开始 processing处理中 finish已完成 fail失败（finish/fail 为终态）；
--     refund_status: 0待定 1已退 2无需退款；终态行留存 10 天，
--     每日由 General 计划任务清理，未闭环后付费 intent 对应的任务行由清理 SQL 保护不误删。
--     DDL 与 application/getapi/library/AsyncTaskSchema.php 同源。
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__getapi_async_tasks` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '用户ID（member.id）',
  `product_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '接口ID（getapi_product.id）',
  `log_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '调用日志ID（getapi_log.id）',
  `task_id` varchar(64) NULL DEFAULT NULL COMMENT '任务ID（NULL=提交占坑中）',
  `serialnumber` varchar(64) NULL DEFAULT NULL COMMENT '调用方幂等序列号（空串归一NULL）',
  `jk_mark` varchar(100) NOT NULL DEFAULT '' COMMENT '接口标识',
  `client_ip` varchar(64) NOT NULL DEFAULT '' COMMENT '调用方IP',
  `tracking_id` varchar(64) NOT NULL DEFAULT '' COMMENT '请求追踪ID（=网关 request_id）',
  `returns_data` mediumtext NULL COMMENT '任务结果数据（taskresult信封 returns_data，JSON）',
  `status` varchar(12) NOT NULL DEFAULT 'not' COMMENT '任务状态: not未开始 processing处理中 finish已完成 fail失败',
  `status_msg` varchar(500) NOT NULL DEFAULT '' COMMENT '状态描述/失败原因',
  `task_msg` varchar(255) NOT NULL DEFAULT '' COMMENT '提交响应提示文案',
  `start_time` datetime NOT NULL COMMENT '任务创建时间',
  `end_time` datetime NULL DEFAULT NULL COMMENT '终态时间',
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
  `refund_time` datetime NULL DEFAULT NULL COMMENT '退款完成时间',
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

-- ============================================================
-- 演示数据
-- ============================================================

-- -----------------------------------------------------------
-- 设置 (6个分组，共22项)
-- -----------------------------------------------------------
INSERT INTO `__PREFIX__getapi_setting` (`name`, `title`, `value`, `type`, `group`, `listorder`, `create_time`, `update_time`) VALUES
('site_name', '平台名称', '聚合API平台', 'string', 'general', 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('site_logo', '平台Logo', '', 'string', 'general', 2, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('point_rate', '点数兑换率', '100', 'number', 'general', 3, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('register_gift', '注册赠送点数', '10.00', 'number', 'general', 4, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('call_log_days', '日志保留天数', '60', 'number', 'general', 5, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('channel_auto_switch', '通道自动切换', '1', 'switch', 'general', 6, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('prepay_point', '按量付费接口预付点数', '10', 'number', 'general', 7, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('postpaid_pull_hours', '后付费补扣窗口(小时)', '25', 'number', 'general', 8, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('postpaid_pull_batch', '后付费补扣批量', '200', 'number', 'general', 9, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('yuan_per_point', '1元=几点数', '100', 'number', 'billing', 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('daily_limit_default', '默认日调用上限', '1000', 'number', 'billing', 2, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('low_balance_warn', '低余额预警值', '5.00', 'number', 'billing', 3, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('aliyun_appkey', 'AppKey', '', 'text', 'aliyun', 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('aliyun_appsecret', 'AppSecret', '', 'text', 'aliyun', 2, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('aliyun_appcode', '默认AppCode', '', 'text', 'aliyun', 3, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('juheshuju_key', '聚合数据AppKey', '', 'password', 'juheshuju', 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('wcpython_url', 'Python后端地址', 'http://127.0.0.1:8900', 'string', 'wcpython', 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('wcpython_pid', '用户ID(pid)【已废弃】', '1', 'number', 'wcpython', 2, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('wcpython_appkey', 'AppKey', '', 'password', 'wcpython', 3, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('wcpython_max_cpu', 'CPU停用阈值(%)', '85', 'number', 'wcpython', 4, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('wcpython_max_memory', '内存停用阈值(%)', '85', 'number', 'wcpython', 5, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('wcpython_min_cpu', 'CPU恢复阈值(%)', '70', 'number', 'wcpython', 6, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('wcpython_min_memory', '内存恢复阈值(%)', '70', 'number', 'wcpython', 7, UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- -----------------------------------------------------------
-- 接口自动同步设置 (sync 分组，共11项)
-- -----------------------------------------------------------
INSERT INTO `__PREFIX__getapi_setting` (`name`, `title`, `value`, `type`, `group`, `listorder`, `create_time`, `update_time`) VALUES
('sync_cron_open', '开启计划任务', '0', 'switch', 'sync', 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('sync_mode', '接口同步方式', '0', 'number', 'sync', 2, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('sync_category', '接口分类', '0', 'switch', 'sync', 3, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('sync_product_group', '接口关联组', '0', 'switch', 'sync', 4, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('sync_basic', '接口基础信息', '0', 'switch', 'sync', 5, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('sync_seo', '接口SEO信息', '0', 'switch', 'sync', 6, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('sync_price', '接口预设价格', '0', 'switch', 'sync', 7, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('sync_other', '接口其他信息', '0', 'switch', 'sync', 8, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('sync_localize_batch_size', '媒体本地化每批数量', '10', 'number', 'sync', 9, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('sync_exclude_apis', '排除的API接口', '', 'text', 'sync', 10, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('sync_exclude_skills', '排除的Skill', '', 'text', 'sync', 11, UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- -----------------------------------------------------------
-- 分类 (8个)
-- -----------------------------------------------------------
INSERT INTO `__PREFIX__getapi_category` (`id`, `name`, `code`, `icon`, `desc`, `status`, `listorder`, `create_time`, `update_time`) VALUES
(1, '信息核验', 'veri', '', '身份证、人脸、银行卡等身份验证类API', 1, 100, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
(2, '数据查询', 'query', '', 'IP查询、手机归属、天气等数据查询类API', 1, 90, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
(3, '人工智能', 'aiapi', '', 'AI大模型、文本生成、智能对话等AI能力', 1, 80, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
(4, '电子商务', 'boc', '', '电商相关API服务', 1, 70, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
(5, 'OCR识别', 'ocr', '', 'OCR识别、文字提取、证件识别等AI能力', 1, 75, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
(6, '办公服务', 'office', '', '文档转换、办公自动化等工具类API', 1, 60, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
(7, '生活服务', 'oto', '', '快递查询、BMI计算、密码生成等生活工具类API', 1, 50, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
(9, '其他', 'other', '', '其他未分类API', 1, 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- -----------------------------------------------------------
-- 后端通道 (3个，标识与产品后端通道一一对应)
-- -----------------------------------------------------------
INSERT INTO `__PREFIX__getapi_upstream` (`id`, `name`, `code`, `timeout`, `retry`, `status`, `remark`, `config`, `create_time`, `update_time`) VALUES
(1, '网程Python', 'wcpython', 30, 1, 1, '网程Python后端服务，调用地址和Token在模块设置中配置', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
(2, '阿里云市场', 'aliyun', 30, 2, 1, '阿里云市场通道，凭证统一在模块设置中配置', 'g/dkr7VFpsd8+IghZyHRxgaor09ch6FEyrmJjKTCeu+u6JldFUVplvXeXPUhHQq5hFc3Tskq/C2t7PQT2Jj+3ZhjAp9V5cpxiJ/L5QJrZ/pIXs1Purcp9MBkvWVgTGFLUey94ql3E6AQttzRP9DYG0opMkSul9+ebK4w/ls3m0s=', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
(3, '聚合数据通道', 'juheshuju', 30, 2, 1, '聚合数据通道，AppKey 已硬编码在各产品插件中', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- -----------------------------------------------------------
-- 产品 / 用户-产品申请 / 调用日志（无内置演示数据）
-- 新增产品请严格按《新增API产品规范.md》在后台操作
--
-- 已上线产品清单（通过后台 INSERT，此处仅做注释记录）：
--   id=1  ICP备案查询        aliyun/newicp        → cmapi00068710
--   id=5  身份证OCR识别      wcpython/aliyun       → cmapi028676
--   id=6  营业执照OCR识别    wcpython/aliyun       → cmapi034086
--   id=7  活体认证-获取URL   aliyun                → cmapi00063736
--   id=8  活体认证-获取结果  aliyun                → cmapi00063736
--   id=9  银行卡识别-高级版  aliyun                → cmapi00060951
--   id=10 全球IP归属地查询   wcpython/aliyun       → ipquery(wcpython+qqwry)
--   id=11 手机号码归属地     wcpython              → mobilenumber(phone.dat 数据源)
--   id=12 二维码生成         wcpython              → qrcode
--   id=13 二维码识别         wcpython              → qrcodedecode(ZXing)
--   id=14 身份证号码解析     wcpython              → idcard(纯离线计算，GB 11643校验+区域码映射)
--   id=15 身高体重计算器     wcpython              → bmi(纯离线计算，中国标准WS/T 428)
--   id=16 随机密码生成器     wcpython              → password(纯离线生成，random_bytes密码学安全)
--   id=17 五级行政区联动     wcpython              → district(省/市/县/镇/村 66万条, modood数据源)
--   ⚠️ id=11~17 早期记录曾标为 wcphp 通道，实际已全部迁移至 wcpython
--      （2026-09-08 生产实测：这 7 个产品 backend_code 均为 'wcpython'，且 apibackend/wcphp/ 目录不存在）
--   id=18 全国快递查询        aliyun                → cmapi00067012
--   id=19 身份证二要素验证    aliyun/Idcardverify   → cmapi026109
--   id=20 手机三要素验证      aliyun/Phoneverify    → cmapi026100
--   id=21 银行卡二要素验证    aliyun/Bankcardverify → cmapi00066583
--   id=22 银行卡三要素验证    aliyun/Bankcard3verify → cmapi00066584
--   id=23 银行卡四要素验证    aliyun/Bankcard4verify → cmapi00066584
--   id=24 商品条形码查询      aliyun/Barcodequery     → cmapi00035648
--   id=25 药品条形码查询      aliyun/Drugbarcodequery → cmapi00035648
--   id=26 身份证人像识别比对  aliyun/Faceidcompare    → cmapi00067506
--   id=27 银行卡归属地查询    aliyun/Bankcardbin        → cmapi015338
--   id=28 户口本OCR识别       wcpython+aliyun/Householdocr → cmapi00048445
--   id=29 出生证明OCR识别     wcpython+aliyun/Birthcertocr → cmapi00048445
--   id=30 房产证OCR识别       wcpython+aliyun/Estatecertocr → cmapi00048445
--   id=31 驾驶证OCR识别       wcpython+aliyun/Driverlicenseocr → cmapi00048445
--   id=32 行驶证OCR识别       wcpython+aliyun/Vehiclelicenseocr → cmapi00048445
--   id=33 车牌识别            wcpython+aliyun/Plateocr    → cmapi00048445
--   id=34 PDF转文档           wcpython(异步)             → LibreOffice
--   id=35 文档转PDF           wcpython(异步)             → LibreOffice
--   id=36 文档转图片           wcpython(异步)             → LibreOffice+ImageMagick
--   id=37 文档转换结果查询     wcpython(全局异步查询入口)  → convertresult
--   id=38 发票OCR识别         wcpython+aliyun/Invoiceocr  → cmapi00070085
--   id=39 通用图片文字识别     wcpython+aliyun/Generalocr  → cmapi00066759
--   id=40 通用发票查验         aliyun/Invoicecheck        → cmapi00069752+cmapi00069757
--   id=42 境外护照OCR识别     wcpython+aliyun/Overseaspassocr → cmapi00071883
--   id=43 中国护照OCR识别     wcpython+aliyun/Cnpassportocr → cmapi00071883
--   id=44 港澳台通行证OCR识别  wcpython+aliyun/Exitentryocr → cmapi00071883
--   id=47 结婚证OCR识别       wcpython/Marriagecertocr
--   id=48 内容敏感词审核       wcpython/sensitivefilter
--   id=49 文本内容审核-AI协作版 wcpython/sensitivefilter_ai（AI协作类产品，分类以生产库为准）
--   id=55 文件上传            wcpython/fileupload       → 独立七牛云存储（bucket=wccms, 配置在 apicontrol_list.set_field）
--   id=56 文档专用翻译         wcpython/doctranslatemajor → AnyTrans 专业文档翻译（异步，搭配 taskresult 查询）
--   id=57 文件基本信息获取     wcpython/filecounttoken → 完全自研，HEAD预检+部分采样分析文件MIME/大小/字符数/Token
--   id=58 文本语音合成           wcpython/aitexttospeech → DashScope SpeechSynthesizer SDK qwen-audio-3.0-tts-flash（异步任务，支持同步/异步双模式）
-- -----------------------------------------------------------

-- -----------------------------------------------------------
-- 上游调用日志（无内置演示数据，由网关自动写入）
-- -----------------------------------------------------------
