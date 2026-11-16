-- 关于我们主表（所有数据存一张表）
DROP TABLE IF EXISTS `yzn_about`;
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

-- 初始化一条记录
INSERT INTO `yzn_about` (`id`, `about`, `contact`, `aptitude`, `cooperate`, `feature`, `inputtime`, `updatetime`) VALUES
(1, '', '', '[]', '', '[]', 0, 0);
