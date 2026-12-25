<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------
namespace app\skill\validate;

use \think\Validate;

/**
 * Skill 验证器
 * 标识唯一性在控制器查重（编辑排除自身 id），此处只做格式与长度校验
 * SKILL.md / 执行脚本已文件化（包目录人工上传），不再校验；content（Skill详情）仍入表
 */
class Skill extends Validate
{
    //定义验证规则
    protected $rule = [
        'name|Skill名称'        => 'require|max:100',
        'mark|Skill标识'        => 'require|regex:^[a-z][a-z0-9-]*$|max:64',
        'description|简介'      => 'require|max:200',
        'icon|图标'             => 'max:100|regex:^fa-[a-z0-9-]+$',
        'need_key|是否需配置KEY' => 'in:0,1',
        'tags|标签'             => 'max:500',
        'classify|分类标识'     => 'max:100|regex:^([a-z][a-z_]*)?$',
        'related_apis|关联接口' => 'max:500',
        'prompt_array|提示词用例' => 'max:10000',
        'seo_title|SEO标题'     => 'max:255',
        'seo_keywords|SEO关键字' => 'max:255',
        'seo_description|SEO摘要' => 'max:500',
        'listorder|排序'        => 'number',
        'status|状态'           => 'in:0,1',
    ];

    //定义验证提示
    protected $message = [
        'mark.regex'        => '标识仅支持小写字母、数字与连字符，且以小写字母开头',
        'mark.max'          => '标识不能超过 64 字',
        'description.max'   => '简介不能超过 200 字',
        'icon.regex'        => '图标须为 Font Awesome 4.7 类名（如 fa-file-pdf-o），留空则前台显示默认图标',
        'classify.regex'    => '分类标识仅支持小写字母与下划线，且以小写字母开头',
        'prompt_array.max'  => '提示词用例不能超过 10000 字',
    ];

    //定义验证场景
    protected $scene = [
        'add'  => ['name', 'mark', 'description', 'icon', 'need_key', 'tags', 'classify', 'related_apis', 'prompt_array', 'seo_title', 'seo_keywords', 'seo_description', 'listorder', 'status'],
        'edit' => ['name', 'mark', 'description', 'icon', 'need_key', 'tags', 'classify', 'related_apis', 'prompt_array', 'seo_title', 'seo_keywords', 'seo_description', 'listorder', 'status'],
    ];
}