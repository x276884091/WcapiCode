<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | AI 任务模型
// +----------------------------------------------------------------------
namespace app\aimodule\model;

use think\Model;

class AiTask extends Model
{
    protected $name = 'aimodule_task';
    protected $autoWriteTimestamp = true;

    /** 计划任务类型映射 */
    public static $cronTypeMap = [
        'enabled'  => '开启',
        'disabled' => '关闭',
    ];

    /** 回调动作类型映射（新增任务类型只需在此处加一行 + 新建 Handler 文件） */
    public static $callbackActionMap = [
        ''                => '无回调',
        'cms_publish'     => '发布CMS文章',
        'article_comment' => '发布文章评论',
        // 'api_doc_write' => '编写API文档',  // 未来示例
    ];

    /**
     * 关联角色
     */
    public function role()
    {
        return $this->belongsTo('AiRole', 'role_id', 'id');
    }

    /**
     * 计划任务类型文本获取器
     */
    public function getCronTypeTextAttr($value, $data)
    {
        return isset(self::$cronTypeMap[$data['cron_type']]) ? self::$cronTypeMap[$data['cron_type']] : $data['cron_type'];
    }

    /**
     * 回调动作文本获取器
     */
    public function getCallbackActionTextAttr($value, $data)
    {
        $action = $data['callback_action'] ?? '';
        return isset(self::$callbackActionMap[$action]) ? self::$callbackActionMap[$action] : $action;
    }

    /**
     * 获取关联角色名称
     */
    public function getRoleNameAttr($value, $data)
    {
        if (!$data['role_id']) {
            return '-';
        }
        $role = AiRole::get($data['role_id']);
        return $role ? $role['name'] : '-';
    }

}
