DROP TABLE IF EXISTS `yzn_pay_fund_log`;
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

DROP TABLE IF EXISTS `yzn_pay_payment`;
CREATE TABLE `yzn_pay_payment` (
  `id` tinyint(3) unsigned NOT NULL AUTO_INCREMENT COMMENT '方式ID',
  `name` varchar(120) NOT NULL COMMENT '方式名称',
  `title` varchar(50) NOT NULL,
  `icon` varchar(64) NOT NULL DEFAULT '' COMMENT '图标',
  `pay_desc` text NOT NULL COMMENT '支付描述',
  `config` text NOT NULL COMMENT '配置信息',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=3 DEFAULT CHARSET=utf8 COMMENT='支付模块表';

INSERT INTO `yzn_pay_payment` VALUES ('1', 'alipay', '支付宝','icon-zhifubao', '支付宝是国内领先的独立第三方支付平台，由阿里巴巴集团创办。致力于为中国电子商务提供“简单、安全、快速”的在线支付解决方案。', '', '1');
INSERT INTO `yzn_pay_payment` VALUES ('2', 'wechat', '微信','icon-weixin', '腾讯集团旗下中国领先的第三方支付平台，致力于为用户和企业提供安全、便捷、专业的在线支付服务', '', '1');


