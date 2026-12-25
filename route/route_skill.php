<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | Skill管理模块前台路由（主域名 www.phpwc.com）
// | 后台走模块/控制器/方法自动解析（skill/skill/index 等），无需显式注册
// +----------------------------------------------------------------------
use think\facade\Route;

// Skill大厅 /skill
Route::get('skill$', 'skill/Index/index');

// 动态打包下载 /skill/{mark}/download（三段，先于详情注册；mark 放行连字符）
Route::get('skill/:mark/download', 'skill/Index/download')->pattern(['mark' => '[a-z][a-z0-9-]*']);

// 复制计数上报 /skill/{mark}/copy（三段，先于详情注册；fire-and-forget）
Route::post('skill/:mark/copy', 'skill/Detail/copy')->pattern(['mark' => '[a-z][a-z0-9-]*']);

// 包内文件预览 /skill/{mark}/file（三段，先于详情注册；JSON 懒加载，与上游侧同契约）
Route::get('skill/:mark/file', 'skill/Detail/file')->pattern(['mark' => '[a-z][a-z0-9-]*']);

// 安装指南（text/markdown，AI Agent 按提示词抓取；动态域名）
Route::get('install/skillhub.md', 'skill/Index/installGuide');

// Skill详情 /skill/{mark}（mark 放行连字符）
Route::get('skill/:mark', 'skill/Detail/detail')->pattern(['mark' => '[a-z][a-z0-9-]*']);