<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | Skill分类 模型（表 yzn_skill_classify）
// +----------------------------------------------------------------------
namespace app\skill\model;

use think\Model;

class Classify extends Model
{
    // 显式指定表名（不含前缀），禁用 $table
    protected $name = 'skill_classify';

    protected $autoWriteTimestamp = true;

    protected $append = [
        'status_text',
    ];

    public static $statusMap = [
        0 => '禁用',
        1 => '启用',
    ];

    public function getStatusTextAttr($value, $data)
    {
        $status = isset($data['status']) ? $data['status'] : 0;
        return isset(self::$statusMap[$status]) ? self::$statusMap[$status] : '未知';
    }
}