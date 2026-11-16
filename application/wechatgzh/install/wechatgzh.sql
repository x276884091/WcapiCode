-- ----------------------------
-- wechatgzh 模块业务表
-- 字符集与项目保持一致：utf8 / MyISAM
-- ----------------------------

-- 粉丝表
DROP TABLE IF EXISTS `yzn_wechatgzh_fans`;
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
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间戳（本地首次入库）',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间戳（最近同步时间）',
  PRIMARY KEY (`id`),
  UNIQUE KEY `openid` (`openid`),
  KEY `subscribe` (`subscribe`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='公众号粉丝列表';

-- 粉丝标签（分组）表
DROP TABLE IF EXISTS `yzn_wechatgzh_fans_tag`;
CREATE TABLE `yzn_wechatgzh_fans_tag` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT '本地ID',
  `tagid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '微信标签ID',
  `name` varchar(64) NOT NULL DEFAULT '' COMMENT '标签名称',
  `count` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '标签下粉丝数',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间戳',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间戳',
  PRIMARY KEY (`id`),
  UNIQUE KEY `tagid` (`tagid`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='公众号粉丝标签(分组)';

-- 模板消息模板表
DROP TABLE IF EXISTS `yzn_wechatgzh_template`;
CREATE TABLE `yzn_wechatgzh_template` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `template_id` varchar(64) NOT NULL DEFAULT '' COMMENT '微信模板ID',
  `title` varchar(128) NOT NULL DEFAULT '' COMMENT '标题',
  `primary_industry` varchar(64) NOT NULL DEFAULT '' COMMENT '一级行业',
  `deputy_industry` varchar(64) NOT NULL DEFAULT '' COMMENT '二级行业',
  `content` text NULL COMMENT '模板内容',
  `example` text NULL COMMENT '示例',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间戳',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间戳（最近同步时间）',
  PRIMARY KEY (`id`),
  UNIQUE KEY `template_id` (`template_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='公众号模板消息模板';

-- 自动回复表（关注 / 关键词通用）
DROP TABLE IF EXISTS `yzn_wechatgzh_reply`;
CREATE TABLE `yzn_wechatgzh_reply` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(16) NOT NULL DEFAULT 'keyword' COMMENT '类型: subscribe=关注回复, keyword=关键词',
  `match_mode` tinyint(1) NOT NULL DEFAULT '1' COMMENT '匹配方式 1=完全匹配 2=模糊匹配',
  `keyword` varchar(128) NOT NULL DEFAULT '' COMMENT '关键词(type=keyword 时使用)',
  `reply_type` varchar(16) NOT NULL DEFAULT 'text' COMMENT '回复内容类型 text/news/image/voice',
  `content` text NULL COMMENT '回复内容（文本）或 JSON（图文等）',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '0=禁用 1=启用',
  `listorder` int(10) NOT NULL DEFAULT '0' COMMENT '排序',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间戳',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间戳',
  PRIMARY KEY (`id`),
  KEY `type` (`type`),
  KEY `keyword` (`keyword`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='公众号自动回复';

-- 图文同步记录表
DROP TABLE IF EXISTS `yzn_wechatgzh_article_sync`;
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
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='公众号图文同步记录';
