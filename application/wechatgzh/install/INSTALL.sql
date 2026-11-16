-- ----------------------------
-- wechatgzh 公众号管理模块 总安装脚本
-- 用途：可在 wccms 已安装环境直接手动执行，一次完成
--   1) 业务表
--   2) 模块注册（yzn_module，预填 appid / appsecret / token / encodingaeskey）
--   3) 后台菜单（yzn_menu）
-- 字符集：utf8 / 引擎：MyISAM
-- 重复执行安全：先 DROP / DELETE 再 INSERT
-- ----------------------------

SET NAMES utf8;

-- ============================
-- 1. 业务表
-- ============================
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

DROP TABLE IF EXISTS `yzn_wechatgzh_menu`;
CREATE TABLE `yzn_wechatgzh_menu` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT '自增ID',
  `buttons` text NULL COMMENT '菜单JSON（与微信menu/create格式一致）',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间戳',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间戳',
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='公众号自定义菜单草稿';

-- ============================
-- 2. yzn_module 注册（含预填 setting）
--   serialize(array(
--     'appid'           => '',          // 安装后在公众号后台配置
--     'appsecret'       => '', // 安装后在公众号后台配置
--     'serve_url'       => 'https://pay.phpwc.com/wechatgzh/serve', // 37 字节
--     'token'           => '',           // 安装后在公众号后台配置
--     'encodingaeskey'  => '', // 安装后在公众号后台配置
--     'subscribe_reply' => '感谢关注本平台公众号！',       // utf-8 33 字节
--   ))
-- ============================
DELETE FROM `yzn_module` WHERE `module` = 'wechatgzh';
INSERT INTO `yzn_module`
  (`module`, `name`, `sign`, `iscore`, `version`, `setting`, `create_time`, `update_time`, `listorder`, `status`)
VALUES
  ('wechatgzh', '公众号管理', 'wechatgzh1000000000000000000000000', 0, '1.0.0',
   'a:6:{s:5:"appid";s:0:"";s:9:"appsecret";s:0:"";s:9:"serve_url";s:37:"https://pay.phpwc.com/wechatgzh/serve";s:5:"token";s:0:"";s:14:"encodingaeskey";s:0:"";s:15:"subscribe_reply";s:33:"感谢关注本平台公众号！";}',
   UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 1);

-- ============================
-- 3. yzn_menu 注入（一级 + 4 个二级）
-- ============================
DELETE FROM `yzn_menu` WHERE `app` = 'wechatgzh';

INSERT INTO `yzn_menu`
  (`title`, `icon`, `parentid`, `app`, `controller`, `action`, `parameter`, `status`, `tip`, `is_dev`, `listorder`)
VALUES
  ('公众号', 'icon-wechat-line', 0, 'wechatgzh', 'setting', 'index', '', 1, '公众号管理', 0, 9);

SET @pid := LAST_INSERT_ID();

INSERT INTO `yzn_menu`
  (`title`, `icon`, `parentid`, `app`, `controller`, `action`, `parameter`, `status`, `tip`, `is_dev`, `listorder`)
VALUES
  ('粉丝管理',   'icon-group-line',           @pid, 'wechatgzh', 'fans',     'index', '', 1, '', 0, 1),
  ('模板消息',   'icon-mail-send-line',       @pid, 'wechatgzh', 'template', 'index', '', 1, '', 0, 2),
  ('自动回复',   'icon-question-answer-line', @pid, 'wechatgzh', 'reply',    'index', '', 1, '', 0, 3),
  ('自定义菜单', 'icon-menu-line',            @pid, 'wechatgzh', 'menu',     'index', '', 1, '公众号底部菜单配置', 0, 4),
  ('参数设置',   'icon-settings-3-line',      @pid, 'wechatgzh', 'setting',  'index', '', 1, '', 0, 5);

-- 完
