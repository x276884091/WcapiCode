<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 收藏管理
// +----------------------------------------------------------------------
namespace addons\favorite\Controller;

use app\cms\model\Cms as Cms_Model;
use app\member\controller\MemberBase;
use think\Db;

class Index extends MemberBase
{
    protected $noNeedLogin = ['post'];

    public function index()
    {
        if ($this->request->isAjax()) {
            $limit = $this->request->param('limit/d', 10);
            $page  = $this->request->param('page/d', 10);
            $where = array('uid' => $this->auth->id);
            $total = Db::name('favorite')->where($where)->count();
            $_list = Db::name('favorite')->where($where)->page($page, $limit)->order("id", "DESC")->select();
            foreach ($_list as $k => $v) {
                $_list[$k]['create_time'] = time_format($v['create_time']);
                $tid                      = explode("-", $v['tid']);
                $_list[$k]['catid']       = $tid[0];
                $_list[$k]['cid']         = $tid[1];
                // getapi 模块收藏（API接口）单独处理链接
                if ($tid[0] === 'getapi') {
                    $jkMark = Db::name('getapi_product')->where('id', intval($tid[1]))->value('jk_mark');
                    $_list[$k]['url'] = $jkMark ? '/docs/api/' . $jkMark : '/docs';
                } else {
                    $_list[$k]['url'] = buildContentUrl($tid[0], $tid[1]);
                }
            }
            $result = array("code" => 0, "count" => $total, "data" => $_list);
            return json($result);
        }
        return $this->fetch();
    }

    public function post()
    {
        if (!$this->auth->isLogin()) {
            $this->error('请先登录！');
        }
        $catid = $this->request->param('catid', 0);
        $id    = $this->request->param('id/d', 0);

        // getapi 模块收藏（API接口）取消收藏
        if ($catid === 'getapi') {
            $tid = 'getapi-' . $id;
            $res = Db::name('favorite')->where('tid', $tid)->where('uid', $this->auth->id)->find();
            if (!$res) {
                $this->error('收藏不存在！');
            }
            Db::name('favorite')->where('id', $res['id'])->delete();
            $this->success('取消收藏成功！');
        }

        $catid    = intval($catid);
        $category = getCategory($catid);
        if (empty($category)) {
            $this->error('栏目不存在！');
        }
        $modelid   = $category['modelid'];
        $Cms_Model = new Cms_Model;
        $info      = $Cms_Model->getContent($modelid, "id={$id}");
        if (!$info) {
            $this->error('内容不存在！');
        }

        $model_cache = cache("Model");
        $tablename   = ucwords($model_cache[$modelid]['tablename']);

        $res = Db::name('favorite')->where('tid', $catid . '-' . $id)->where('uid', $this->auth->id)->find();
        if ($res) {
            //取消收藏
            Db::name('favorite')->where('tid', $catid . '-' . $id)->where('uid', $this->auth->id)->delete();
            Db::name($tablename)->where('id', $id)->setDec('favorite');
            $this->success("取消收藏成功！", '', ['num' => (int) $info['favorite'] - 1]);
        } else {
            //收藏
            Db::name('favorite')->insert([
                'tid'         => $catid . '-' . $id,
                'uid'         => $this->auth->id,
                'title'       => $info['title'],
                'create_time' => time(),
            ]);
            Db::name($tablename)->where('id', $id)->setInc('favorite');
            $this->success("收藏成功！", '', ['num' => (int) $info['favorite'] + 1]);
        }
    }
}
