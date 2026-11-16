DROP TABLE IF EXISTS `yzn_transfer_record`;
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
  `admin_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '操作人ID',
  `admin_name` varchar(50) DEFAULT '' COMMENT '操作人账号',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `out_biz_no` (`out_biz_no`),
  KEY `type` (`type`),
  KEY `status` (`status`),
  KEY `admin_id` (`admin_id`),
  KEY `inputtime` (`inputtime`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='快捷转账记录表';
