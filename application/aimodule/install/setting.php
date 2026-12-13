<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | AI自动化平台 - 默认设置
// +----------------------------------------------------------------------
return array(
    // DashScope 配置
    'dashscope_api_key'       => '',
    'dashscope_base_url'      => 'https://dashscope.aliyuncs.com/compatible-mode/v1',
    // 预算配置
    'daily_token_budget'      => 1000000,
    // AI 模型配置（值为 aimodule_model 表的 id）
    'model_default'           => 0,
    'model_text'              => 0,
    'model_image'             => 0,
    'model_video'             => 0,
    'model_code'              => 0,
    'model_memory'            => 0,
    // 自动任务可执行时段（24 小时制，左闭右开；start==end 表示不限制）
    // 默认仅 0-6 点执行，利用低谷折扣降低 token 成本
    'task_window_start'       => 0,
    'task_window_end'         => 6,
    // 通用配置
    'trigger_key'             => '',
    'dashscope_image_size'    => '2K',
    'context_cache_ttl'       => 86400,
    'log_retain_days'         => 60,
);
