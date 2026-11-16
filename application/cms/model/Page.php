<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 单页模型
// +----------------------------------------------------------------------
namespace app\cms\model;

use think\Model;

/**
 * 模型
 */
class Page extends Model
{
    protected $pk                 = 'catid';
    protected $autoWriteTimestamp = true;
    protected $createTime         = 'inputtime';
    protected $updateTime         = 'updatetime';

    protected function setInputTimeAttr($value)
    {
        return $value && !is_numeric($value) ? strtotime($value) : $value;
    }

    /**
     * 根据栏目ID获取内容
     * @param type $catid 栏目ID
     * @return boolean
     */
    public function getPage($catid, $cache = false)
    {
        if (empty($catid)) {
            return false;
        }
        $list = self::get($catid, 10);
        return $list;

    }

    /**
     * 更新单页内容
     * @param type $post 表单数据
     * @return boolean
     */
    public function savePage($data)
    {
        if (empty($data)) {
            $this->error = '内容不能为空！';
            return false;
        }
        $catid = $data['catid'];
        $row   = self::get($catid);
        if ($row) {
            //更新
            self::update($data, [], true);
            return true;
        } else {
            //新增
            self::create($data, true);
            return true;
        }
        $this->error = '操作失败！';
        return false;

    }

}
