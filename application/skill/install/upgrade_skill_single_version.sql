-- ============================================================
-- Skill 模块升级脚本：skill_list 增加当前版本号列
-- 执行前请先 SHOW COLUMNS 确认列不存在；前缀按实际库表前缀替换
-- ============================================================
ALTER TABLE `__PREFIX__skill_list`
  ADD COLUMN `version` varchar(32) NOT NULL DEFAULT '' COMMENT '当前版本号(发布/同步工具写入)' AFTER `skill_mark`;
