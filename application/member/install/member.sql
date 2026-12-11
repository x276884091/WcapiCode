DROP TABLE IF EXISTS `yzn_member`;
CREATE TABLE `yzn_member` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT COMMENT '用户ID',
  `username` char(16) NOT NULL COMMENT '用户名',
  `nickname` char(16) NOT NULL DEFAULT '' COMMENT '昵称',
  `password` char(32) NOT NULL COMMENT '密码',
  `encrypt` varchar(6) DEFAULT NULL COMMENT '加密因子',
  `point` mediumint(8) NOT NULL DEFAULT '0' COMMENT '用户积分',
  `amount` decimal(8,2) unsigned NOT NULL DEFAULT '0.00' COMMENT '钱金总额',
  `login` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '登录次数',
  `email` char(32) NOT NULL DEFAULT '' COMMENT '电子邮箱',
  `mobile` varchar(11) NOT NULL DEFAULT '' COMMENT '手机号',
  `avatar` varchar(255) NOT NULL DEFAULT '' COMMENT '头像',
  `groupid` tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT '用户组ID',
  `reg_ip` char(15) NOT NULL DEFAULT '' COMMENT '注册IP',
  `reg_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '注册时间',
  `last_login_ip` char(15) NOT NULL DEFAULT '' COMMENT '最后登录IP',
  `last_login_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '最后登录时间',
  `ischeck_email` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否验证过邮箱',
  `ischeck_mobile` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否验证过手机',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  KEY `email` (`email`),
  KEY `mobile` (`mobile`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='会员表';

DROP TABLE IF EXISTS `yzn_member_ext`;
CREATE TABLE `yzn_member_ext` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(10) unsigned NOT NULL COMMENT '用户ID',
  `sex` tinyint(1) NOT NULL DEFAULT '0' COMMENT '性别:0保密1男2女',
  `birthday` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '生日',
  `lx_people` varchar(255) DEFAULT NULL COMMENT '联系人',
  `lx_mobile` varchar(255) DEFAULT NULL COMMENT '联系手机',
  `lx_email` varchar(255) DEFAULT NULL COMMENT '联系邮箱',
  `lx_wx` varchar(255) DEFAULT NULL COMMENT '联系微信',
  `lx_qq` varchar(255) DEFAULT NULL COMMENT '联系QQ',
  `lx_url` varchar(255) DEFAULT NULL COMMENT '联系URL',
  `reg_prov_id` int(11) unsigned DEFAULT NULL COMMENT '省ID',
  `reg_area_id` int(11) unsigned DEFAULT NULL COMMENT '市ID',
  `reg_district_id` int(11) unsigned DEFAULT NULL COMMENT '区ID',
  `lx_address` varchar(255) DEFAULT NULL COMMENT '详细地址',
  `tz_mobile` varchar(15) DEFAULT NULL COMMENT '通知手机',
  `tz_email` varchar(255) DEFAULT NULL COMMENT '通知邮箱',
  `tz_openid` varchar(255) DEFAULT NULL COMMENT '通知微信openid',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uid` (`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='会员扩展资料表';

DROP TABLE IF EXISTS `yzn_member_api`;
CREATE TABLE `yzn_member_api` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(10) unsigned NOT NULL COMMENT '用户ID',
  `appkey` varchar(64) DEFAULT NULL COMMENT '主key密钥值',
  `appkey_enabled` tinyint(1) NOT NULL DEFAULT '1' COMMENT '主key调用开关:1=开,0=关',
  `api_enabled` tinyint(1) NOT NULL DEFAULT '1' COMMENT 'API调用开关:1开启0关闭',
  `ip_whitelist` text COMMENT 'IP白名单(一行一个)',
  `ip_whitelist_enabled` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'IP白名单开关:1开启0关闭',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='会员API配置表';

DROP TABLE IF EXISTS `yzn_member_group`;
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
) ENGINE=MyISAM AUTO_INCREMENT=9 DEFAULT CHARSET=utf8;

DROP TABLE IF EXISTS `yzn_member_content`;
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
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='会员投稿信息记录表';

DROP TABLE IF EXISTS `yzn_member_token`;
CREATE TABLE `yzn_member_token` (
  `token` varchar(50) NOT NULL COMMENT 'Token',
  `user_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '会员ID',
  `create_time` int(10) DEFAULT NULL COMMENT '创建时间',
  `expire_time` int(10) DEFAULT NULL COMMENT '过期时间',
  PRIMARY KEY (`token`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='会员Token表';

INSERT INTO `yzn_member_group` VALUES ('1', '禁止访问', '1', '0', '0', '0', '1', '1', '0', '1', '0', '0', '0', '0','0.00','0.00', '0.00', '', '', '0', '0', '1', '');
INSERT INTO `yzn_member_group` VALUES ('2', '新手上路', '1', '1', '50', '100', '1', '1', '0', '0', '0', '1', '0', '0','50.00', '10.00', '1.00' ,'', '', '', '2', '1', '');
INSERT INTO `yzn_member_group` VALUES ('6', '注册会员', '1', '2', '100', '150', '0', '1', '0', '0', '1', '1', '0', '0','300.00', '30.00', '1.00', '', '', '', '6', '1', '');
INSERT INTO `yzn_member_group` VALUES ('4', '中级会员', '1', '3', '150', '500', '1', '1', '0', '1', '1', '1', '0', '0','360.00', '60.00', '1.00', '', '', '', '4', '1', '');
INSERT INTO `yzn_member_group` VALUES ('5', '高级会员', '1', '5', '300', '999', '1', '1', '0', '1', '1', '1', '0', '0','500.00', '90.00', '1.00', '', '', '', '5', '1', '');
INSERT INTO `yzn_member_group` VALUES ('7', '邮件认证', '1', '0', '0', '0', '0', '0', '0', '0', '0', '0', '0', '0', '0.00', '0.00', '0.00','', '#000000', '', '7', '1', '');
INSERT INTO `yzn_member_group` VALUES ('8', '游客', '1', '0', '0', '0', '0', '0', '0', '1', '0', '0', '0', '0','0.00', '0.00', '0.00', '', '', '', '0', '1', '');