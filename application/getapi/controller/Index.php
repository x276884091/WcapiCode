<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 前台API市场（列表/分类/搜索，仿juhe）
// +----------------------------------------------------------------------
namespace app\getapi\controller;

use app\common\controller\Homebase;
use app\getapi\model\GetapiCategory;
use app\getapi\model\GetapiProduct;
use think\Db;

class Index extends Homebase
{
    /**
     * API市场首页 /docs
     */
    public function index()
    {
        $categories = GetapiCategory::where('status', 1)->order('listorder desc')->select();
        // 过滤无接口的空分类
        $nonEmptyCatIds = Db::name('getapi_product')
            ->where('status', 1)
            ->field('category_id')
            ->group('category_id')
            ->column('category_id');
        $categories = $categories->filter(function ($cat) use ($nonEmptyCatIds) {
            return in_array($cat['id'], $nonEmptyCatIds);
        });

        // 热搜词（取 is_hot=1 的接口名，最多 8 个）
        $hotKeywords = GetapiProduct::where('status', 1)
            ->where('is_hot', 1)
            ->order('id desc')
            ->limit(8)
            ->column('name');

        // 筛选 + 搜索条件
        $filter = $this->request->param('filter', '');
        $kw     = $this->request->param('kw', '');
        $sort   = $this->request->param('sort', '');
        $query  = GetapiProduct::where('status', 1);
        if ($filter === 'free') {
            // 价格=0 即为免费
            $query->where('price', 0);
        } elseif ($filter === 'hot') {
            $query->where('is_hot', 1);
        } elseif ($filter === 'new') {
            // 最近上新：按 id 降序（默认行为，显式标记）
        }
        if ($kw) {
            $query->where('name|jk_mark', 'like', "%{$kw}%");
        }

        // 排序
        $queryParams = $this->request->param();
        if ($sort === 'new') {
            // 最热：按接口调用次数排序
            $query->order('call_count desc, id desc');
        } elseif ($sort === 'fav') {
            $query->alias('p')
                ->field('p.*, (SELECT COUNT(*) FROM `' . config('database.prefix') . 'favorite` WHERE tid = CONCAT(\'getapi-\', p.id)) AS _fav_count')
                ->order('_fav_count desc, p.id desc')
                ->group('p.id');
        } elseif ($sort === 'use') {
            $query->alias('p')
                ->field('p.*, (SELECT COUNT(*) FROM `' . config('database.prefix') . 'getapi_app_product` WHERE product_id = p.id AND audit_status = 1) AS _sub_count')
                ->order('_sub_count desc, p.id desc')
                ->group('p.id');
        } else {
            $sort = '';
            unset($queryParams['sort']);
            $query->order('id desc');
        }

        $list = $query->paginate(21, false, ['query' => $queryParams]);

        $seo = [
            'title'       => 'API市场 - 所有接口，免费试用',
            'keyword'     => 'API接口,API文档,聚合API',
            'description' => '提供身份证识别、IP查询、物流查询等丰富API接口',
        ];
        include_once ROOT_PATH . "application/inc.php";
        $this->assign([
            '_W'           => $_W,
            '_G'           => $_G,
            'SEO'          => $seo,
            'categories'   => $categories,
            'list'         => $list,
            'filter'       => $filter,
            'kw'           => $kw,
            'sort'         => $sort,
            'hot_keywords' => $hotKeywords,
        ]);
        return $this->fetch('index/index');
    }

    /**
     * 分类列表 /docs/c{code}
     */
    public function category()
    {
        $code = $this->request->param('code', '');
        $category = GetapiCategory::where('code', $code)->where('status', 1)->find();
        if (!$category) {
            $this->error('分类不存在');
        }
        // 获取所有非空分类（导航栏共用）
        $categories = GetapiCategory::where('status', 1)->order('listorder desc')->select();
        $nonEmptyCatIds = Db::name('getapi_product')
            ->where('status', 1)
            ->field('category_id')
            ->group('category_id')
            ->column('category_id');
        $categories = $categories->filter(function ($cat) use ($nonEmptyCatIds) {
            return in_array($cat['id'], $nonEmptyCatIds);
        });

        $sort = $this->request->param('sort', '');
        $queryParams = $this->request->param();
        $q2 = GetapiProduct::where('category_id', $category['id'])->where('status', 1);
        if ($sort === 'new') {
            $q2->order('call_count desc, id desc');
        } elseif ($sort === 'fav') {
            $q2->alias('p')->field('p.*, (SELECT COUNT(*) FROM `' . config('database.prefix') . 'favorite` WHERE tid = CONCAT(\'getapi-\', p.id)) AS _fav_count')
                ->order('_fav_count desc, p.id desc')->group('p.id');
        } elseif ($sort === 'use') {
            $q2->alias('p')->field('p.*, (SELECT COUNT(*) FROM `' . config('database.prefix') . 'getapi_app_product` WHERE product_id = p.id AND audit_status = 1) AS _sub_count')
                ->order('_sub_count desc, p.id desc')->group('p.id');
        } else {
            $sort = '';
            unset($queryParams['sort']);
            $q2->order('id desc');
        }
        $list = $q2->paginate(21, false, ['query' => $queryParams]);

        $seo = [
            'title'       => $category['name'] . ' - API市场',
            'keyword'     => $category['name'],
            'description' => $category['desc'],
        ];
        $hotKeywords = GetapiProduct::where('status', 1)->where('is_hot', 1)->order('id desc')->limit(8)->column('name');
        include_once ROOT_PATH . "application/inc.php";
        $this->assign([
            '_W'           => $_W,
            '_G'           => $_G,
            'SEO'          => $seo,
            'category'     => $category,
            'categories'   => $categories,
            'sort'         => $sort,
            'list'         => $list,
            'hot_keywords' => $hotKeywords,
        ]);
        return $this->fetch('index/lists');
    }

    /**
     * 分页列表 /docs/{page}
     */
    public function lists()
    {
        $page = $this->request->param('page/d', 1);
        // 获取所有非空分类（导航栏共用）
        $categories = GetapiCategory::where('status', 1)->order('listorder desc')->select();
        $nonEmptyCatIds = Db::name('getapi_product')
            ->where('status', 1)
            ->field('category_id')
            ->group('category_id')
            ->column('category_id');
        $categories = $categories->filter(function ($cat) use ($nonEmptyCatIds) {
            return in_array($cat['id'], $nonEmptyCatIds);
        });

        $sort = $this->request->param('sort', '');
        $queryParams = $this->request->param();
        $q2 = GetapiProduct::where('status', 1);
        if ($sort === 'new') {
            $q2->order('call_count desc, id desc');
        } elseif ($sort === 'fav') {
            $q2->alias('p')->field('p.*, (SELECT COUNT(*) FROM `' . config('database.prefix') . 'favorite` WHERE tid = CONCAT(\'getapi-\', p.id)) AS _fav_count')
                ->order('_fav_count desc, p.id desc')->group('p.id');
        } elseif ($sort === 'use') {
            $q2->alias('p')->field('p.*, (SELECT COUNT(*) FROM `' . config('database.prefix') . 'getapi_app_product` WHERE product_id = p.id AND audit_status = 1) AS _sub_count')
                ->order('_sub_count desc, p.id desc')->group('p.id');
        } else {
            $sort = '';
            unset($queryParams['sort']);
            $q2->order('id desc');
        }
        $list = $q2->paginate(21, false, ['query' => $queryParams]);

        $seo = [
            'title'       => 'API市场 - 第' . $page . '页',
            'keyword'     => '',
            'description' => '',
        ];
        $hotKeywords = GetapiProduct::where('status', 1)->where('is_hot', 1)->order('id desc')->limit(8)->column('name');
        include_once ROOT_PATH . "application/inc.php";
        $this->assign([
            '_W'           => $_W,
            '_G'           => $_G,
            'SEO'          => $seo,
            'categories'   => $categories,
            'sort'         => $sort,
            'list'         => $list,
            'hot_keywords' => $hotKeywords,
        ]);
        return $this->fetch('index/lists');
    }

    /**
     * 搜索 /search/{kw}
     */
    public function search()
    {
        $kw = $this->request->param('kw', '');
        if (!$kw) {
            $this->error('请输入搜索关键词');
        }
        // 获取所有非空分类（导航栏共用）
        $categories = GetapiCategory::where('status', 1)->order('listorder desc')->select();
        $nonEmptyCatIds = Db::name('getapi_product')
            ->where('status', 1)
            ->field('category_id')
            ->group('category_id')
            ->column('category_id');
        $categories = $categories->filter(function ($cat) use ($nonEmptyCatIds) {
            return in_array($cat['id'], $nonEmptyCatIds);
        });

        $sort = $this->request->param('sort', '');
        $queryParams = $this->request->param();
        // 搜索只匹配接口名称与接口标识（2026-11-16 收窄，与 /docs 搜索框同口径）；
        // 详情页标签已改链 /tag/{tag} 标签聚合页，不再依赖这里的 tags 匹配。
        $q2 = GetapiProduct::where('status', 1)->where('name|jk_mark', 'like', "%{$kw}%");
        if ($sort === 'new') {
            $q2->order('call_count desc, id desc');
        } elseif ($sort === 'fav') {
            $q2->alias('p')->field('p.*, (SELECT COUNT(*) FROM `' . config('database.prefix') . 'favorite` WHERE tid = CONCAT(\'getapi-\', p.id)) AS _fav_count')
                ->order('_fav_count desc, p.id desc')->group('p.id');
        } elseif ($sort === 'use') {
            $q2->alias('p')->field('p.*, (SELECT COUNT(*) FROM `' . config('database.prefix') . 'getapi_app_product` WHERE product_id = p.id AND audit_status = 1) AS _sub_count')
                ->order('_sub_count desc, p.id desc')->group('p.id');
        } else {
            $sort = '';
            unset($queryParams['sort']);
            $q2->order('id desc');
        }
        $list = $q2->paginate(21, false, ['query' => $queryParams]);

        $seo = [
            'title'       => '搜索: ' . $kw . ' - API市场',
            'keyword'     => $kw,
            'description' => '',
        ];
        include_once ROOT_PATH . "application/inc.php";
        $this->assign([
            '_W'         => $_W,
            '_G'         => $_G,
            'SEO'        => $seo,
            'categories' => $categories,
            'kw'         => $kw,
            'sort'       => $sort,
            'list'       => $list,
        ]);
        return $this->fetch('index/search');
    }


}
