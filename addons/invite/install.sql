CREATE TABLE IF NOT EXISTS `__PREFIX__invite` (
	`id` int(11) unsigned NOT NULL AUTO_INCREMENT,
	`uid` int(11) unsigned NOT NULL COMMENT '会员ID',
	`touid` int(11) unsigned NOT NULL COMMENT '被邀请者会员ID',
	`ip` char(15) NOT NULL DEFAULT '' COMMENT '注册IP',
	`create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
	PRIMARY KEY (`id`),
	KEY `uid` (`uid`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 AUTO_INCREMENT=1 COMMENT='会员邀请表';

CREATE TABLE IF NOT EXISTS `__PREFIX__invite_code` (
	`id` int(11) unsigned NOT NULL AUTO_INCREMENT,
	`code` varchar(40) NOT NULL COMMENT '邀请码',
	`max` smallint(5) unsigned NOT NULL COMMENT '最多使用次数',
	`users` varchar(20),
	`expired_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '过期时间',
	`status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '状态',
	PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 AUTO_INCREMENT=1 COMMENT='邀请码表';