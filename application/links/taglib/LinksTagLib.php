<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 标签库
// +----------------------------------------------------------------------
namespace app\links\taglib;

use think\Db;

class LinksTagLib
{
    /**
     * 栏目标签
     */
    public function lists($data)
    {
        $where = isset($data['where']) ? $data['where'] : "status=1";
        $order = isset($data['order']) ? $data['order'] : 'listorder,id desc';
        $num   = isset($data['num']) ? (int) $data['num'] : 10;
        if (isset($data['linktype'])) {
            $where .= empty($where) ? "linktype = " . (int) $data['linktype'] : " AND linktype = " . (int) $data['linktype'];
        }
        if (isset($data['typeid'])) {
            $where .= empty($where) ? "termsid = " . (int) $data['typeid'] : " AND termsid = " . (int) $data['typeid'];
        }
        $result = Db::name('Links')->where($where)->limit($num)->order($order)->select();
        return $result;
    }

}
