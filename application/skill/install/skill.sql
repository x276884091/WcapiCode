-- ============================================================
-- Skill管理模块 - 建表
-- 前缀占位符 __PREFIX__ 由安装程序替换为实际前缀
-- ============================================================

-- -----------------------------------------------------------
-- 1. Skill 列表
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__skill_list` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT 'Skill名称',
  `mark` varchar(100) NOT NULL DEFAULT '' COMMENT 'Skill标识(唯一,小写字母/数字/连字符,kebab-case)',
  `skill_mark` varchar(80) NOT NULL DEFAULT '' COMMENT '对客技能标识({system_mark}-{mark},唯一)',
  `version` varchar(32) NOT NULL DEFAULT '' COMMENT '当前版本号(发布/同步工具写入)',
  `description` varchar(500) NOT NULL DEFAULT '' COMMENT '简介(≤200字,后端校验)',
  `icon` varchar(100) NOT NULL DEFAULT '' COMMENT '图标(Font Awesome 4.7 类名,如 fa-file-pdf-o)',
  `need_key` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否需配置KEY:1需要0不需要',
  `tags` varchar(500) NOT NULL DEFAULT '' COMMENT '标签,逗号分隔,最多6个',
  `classify` varchar(100) NOT NULL DEFAULT '' COMMENT '分类标识(yzn_skill_classify.mark)',
  `cover_image` varchar(255) NOT NULL DEFAULT '' COMMENT '[已废弃]封面图:前台改展示icon,仅留列兼容',
  `skill_md` mediumtext COMMENT '[已废弃]SKILL.md已文件化:application/skill/script/{mark}/SKILL.md,代码不读不写',
  `script_content` mediumtext COMMENT '[已废弃]执行脚本已文件化:application/skill/script/{mark}/scripts/,代码不读不写',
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
  UNIQUE KEY `skill_mark` (`skill_mark`),
  KEY `status_listorder` (`status`,`listorder`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Skill技能包列表';

-- -----------------------------------------------------------
-- 2. Skill 分类
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `__PREFIX__skill_classify` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `mark` varchar(100) NOT NULL DEFAULT '' COMMENT '分类标识(唯一,仅小写字母与下划线)',
  `name` varchar(50) NOT NULL DEFAULT '' COMMENT '分类名称',
  `icon` varchar(100) NOT NULL DEFAULT '' COMMENT '图标(FA 4.7 类名)',
  `listorder` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '排序权重(越小越靠前)',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态:1启用0停用',
  `create_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `mark` (`mark`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Skill分类';

-- 技能包不单独建表：包目录 application/skill/script/{mark}/ 为扁平布局（SKILL.md / manifest.json / scripts/），
-- 当前版本号由 skill_list.version 维护（发布/同步工具写入）。