<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 标签库
// +----------------------------------------------------------------------
namespace app\cms\taglib;

use app\cms\model\Category as Category_Model;
use think\Db;

class CmsTagLib
{

    /**
     * 组合查询条件
     * @param type $attr
     * @return type
     */
    protected function where($attr)
    {
        $where = [];
        if (isset($attr['where']) && $attr['where']) {
            array_push($where, $attr['where']);
        }
        //栏目id条件
        if (isset($attr['catid']) && (int) $attr['catid']) {
            $catid = (int) $attr['catid'];
            if (getCategory($catid, 'child')) {
                $catids_str = getCategory($catid, 'arrchildid');
                $pos        = strpos($catids_str, ',') + 1;
                $catids_str = substr($catids_str, $pos);
                array_push($where, "`catid` in(" . $catids_str . ',' . $catid . ")");
            } else {
                array_push($where, "`catid` = " . $catid);
            }
        }
        $where_str = "";
        if (0 < count($where)) {
            $where_str = implode(" AND ", $where);
        }
        return $where_str;
    }

    /**
     * 栏目标签
     */
    public function Category($data)
    {
        $url_mode = isset(cache("Cms_Config")['site_url_mode']) ? cache("Cms_Config")['site_url_mode'] : 1;
        $where    = isset($data['where']) ? $data['where'] : "`status`=1";
        $order    = isset($data['order']) ? $data['order'] : 'listorder DESC,id DESC';
        //每页显示总数
        //$num = isset($data['num']) ? (int) $data['num'] : 10;
        if (!isset($data['limit'])) {
            $data['limit'] = 0 == (int) (isset($data['num']) ? $data['num'] : 0) ? 10 : (int) $data['num'];
        }
        if (isset($data['catid'])) {
            $catid = (int) $data['catid'];
            $where .= empty($where) ? "`parentid` = " . $catid : " AND `parentid` = " . $catid;
        }
        $categorys = Category_Model::where($where)->limit($data['limit'])->order($data['order'])->select();
        if (!empty($categorys)) {
            foreach ($categorys as &$vo) {
                $cat       = $url_mode == 1 ? $vo['id'] : $vo['catdir'];
                $vo['url'] = buildCatUrl($cat, $vo['url']);
            }
        }
        return $categorys;
    }

    /**
     * 列表标签
     */
    public function lists($data)
    {

        $catid = isset($data['catid']) ? trim($data['catid']) : '';

        $data['where'] = isset($data['where']) && trim($data['where']) !== '' ? $data['where'] . " AND `status`=1" : "`status`=1";
        if (!isset($data['limit'])) {
            $data['limit'] = 0 == (int) (isset($data['num']) ? $data['num'] : 0) ? 10 : (int) $data['num'];
        }
        //文章列表统一按发布时间倒序：id 只是入库顺序，导库/补录的旧文章 id 更大但发布时间更早，
        //只写 id 排序会把旧文章顶到列表最前（栏目 lbpxff 历史数据里还留着 'id'、'id desc'）。
        //空值、'0'、只写 id 的口径一律收紧成 inputtime DESC,id DESC；显式写了 updatetime/listorder 等字段的保持原样。
        if (self::orderOnlyById(isset($data['order']) ? $data['order'] : '')) {
            $data['order'] = array('inputtime' => 'DESC', 'id' => 'DESC');
        }
        if (isset($data['flag'])) {
            $flag = [];
            foreach (explode(',', $data['flag']) as $k => $v) {
                $flag[] = "FIND_IN_SET('" . $v . "', flag)";
            }
            if ($flag) {
                $data['where'] .= " AND (" . implode(' OR ', $flag) . ")";
            }
        }
        $data['field']  = isset($data['field']) ? $data['field'] : '*';
        $data['simple'] = isset($data['simple']) ? (is_numeric($data['simple']) ? (int) $data['simple'] : (bool) $data['simple']) : false;
        $moreifo        = isset($data['moreinfo']) ? $data['moreinfo'] : 0;

        //如果设置了catid，则根据catid判断modelid,传入的modelid失效
        if ($catid) {
            //当前栏目信息
            $catInfo = getCategory($catid);
            $modelid = $catInfo ? $catInfo['modelid'] : 0;
        } else {
            if (!isset($data['modelid'])) {
                return false;
            }
            $modelid = intval($data['modelid']);
        }
        $result = model('cms/Cms')->getList($modelid, $this->where($data), $moreifo, $data['field'], $data['order'], $data['limit'], $data['page'], $data['simple']);
        return $result;
    }

    /**
     * 判断排序口径是不是只按 id（空值、'0'、'id'、'id desc' 都算）
     * @param mixed $order 标签传入的 order，可能是字符串，也可能是 array('字段' => '方向')
     * @return bool
     */
    private static function orderOnlyById($order)
    {
        if (is_array($order)) {
            if (empty($order)) {
                return true;
            }
            foreach ($order as $field => $direction) {
                if (strtolower(trim($field, " \t\n\r\0\x0B`")) !== 'id') {
                    return false;
                }
            }
            return true;
        }
        $order = strtolower(trim(preg_replace('/\s+/', ' ', (string) $order)));
        if ($order === '' || $order === '0') {
            return true;
        }
        foreach (explode(',', $order) as $part) {
            $part = trim($part, " \t\n\r\0\x0B`");
            $part = preg_replace('/\s+(asc|desc)$/', '', $part);
            if ($part !== 'id') {
                return false;
            }
        }
        return true;
    }

    /**
     * 上一页
     */
    public function pre($data)
    {
        //当没有内容时的提示语
        $msg = !empty($data['msg']) ? $data['msg'] : '已经没有了';
        //是否新窗口打开
        $target = !empty($data['target']) ? ' target=_blank ' : '';
        $result = model('cms/Cms')->getContent(getCategory($data['catid'], 'modelid'), "`catid` = " . $data['catid'] . " AND `status` = 1 AND `id` < " . $data['id'], false, '*', "id desc");
        if (!$result) {
            $result['title'] = $msg;
            $result['url']   = 'javascript:alert("' . $msg . '");';
        }
        $result['target'] = $target;
        return $result;

    }

    /**
     * 下一页
     */
    public function next($data)
    {
        //当没有内容时的提示语
        $msg = !empty($data['msg']) ? $data['msg'] : '已经没有了';
        //是否新窗口打开
        $target = !empty($data['target']) ? ' target=_blank ' : '';
        $result = model('cms/Cms')->getContent(getCategory($data['catid'], 'modelid'), "`catid` = " . $data['catid'] . " AND `status` = 1 AND `id` > " . $data['id'], false, '*');
        if (!$result) {
            $result['title'] = $msg;
            $result['url']   = 'javascript:alert("' . $msg . '");';
        }
        $result['target'] = $target;
        return $result;
    }

}
