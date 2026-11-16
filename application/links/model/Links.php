<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | Links模型
// +----------------------------------------------------------------------
namespace app\links\model;

use think\Model;

/**
 * 模型
 */
class Links extends Model
{
    protected $autoWriteTimestamp = true;
    protected $createTime         = 'inputtime';

    protected static function init()
    {
        self::beforeWrite(function ($row) {
            if (isset($row['termsname']) && $row['termsname']) {
                $row['termsid'] = self::addTerms(trim($row['termsname']));
            }
        });
    }

    /**
     * 添加分类
     * @param type $name
     */
    protected static function addTerms($name)
    {
        $count = \think\Db::name('Terms')->where(["name" => $name, "module" => "links"])->count();
        if ($count > 0) {
            throw new \Exception("该分类已经存在！");
        }
        return \think\Db::name('Terms')->insertGetId(["name" => $name, "module" => "links"]);
    }

}
