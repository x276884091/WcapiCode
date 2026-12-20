<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 前台API市场（列表/分类/搜索，仿juhe）
// +----------------------------------------------------------------------
namespace app\getapi\controller;

use app\common\controller\Homebase;
use app\getapi\model\GetapiCategory;
use app\getapi\model\GetapiProduct;
use app\getapi\service\CountReportService;
use think\Db;

class Index extends Homebase
{
    /**
     * 分页变量：复用 上游 手机端 wm-page 结构（wap/market.html 手写窗口分页），
     * 不再输出 {$list|raw} 的 bootstrap 分页（«» 图标 + 全量页码会换行）。
     * $params 为需保留在分页链接里的查询参数（空值自动丢弃）。
     */
    private function pageArgs($list, $base, array $params)
    {
        $qs = '';
        foreach ($params as $k => $v) {
            if ($v !== '' && $v !== null) {
                $qs .= '&' . $k . '=' . urlencode($v);
            }
        }
        return [
            'page'      => $list->currentPage(),
            'last_page' => $list->lastPage(),
            'page_base' => $base,
            'page_qs'   => $qs,
        ];
    }

    /**
     * 统一排序（index / category / lists 共用）
     *
     * 热门排序由 CountReportService::hotCounts() 聚合日报得出窗口内成功调用次数（缓存 1 小时）；
     * FIELD 保序，映射外的接口 FIELD=0 排最后（等价旧 LEFT JOIN + IFNULL 的 0 计数语义）。
     * $sort 不在白名单内时回落「最新上架」，并同步从分页参数里剔除。
     */
    private function applySort($query, &$sort, &$queryParams)
    {
        $hotDays = [
            'hot_60day'  => 60,
            'hot_365day' => 365,
        ];

        // 统一别名，与各分支的 p. 前缀条件/字段保持一致
        $query->alias('p');

        if (isset($hotDays[$sort])) {
            $hotMap = CountReportService::hotCounts($hotDays[$sort]);
            if ($hotMap) {
                $hotIds = array_keys($hotMap);
                // 次数降序，同次数按 id 降序（与旧窗口计数 DESC, id DESC 同口径）
                usort($hotIds, function ($a, $b) use ($hotMap) {
                    return ($hotMap[$b] <=> $hotMap[$a]) ?: ($b <=> $a);
                });
                // FIELD 列表倒序传入 + DESC：最热接口 FIELD 值最大排最前，映射外 FIELD=0 排最后
                $query->field('p.*')
                    ->orderRaw('FIELD(p.id, ' . implode(',', array_reverse($hotIds)) . ') DESC, p.id DESC');
            } else {
                // 窗口内无任何调用记录，回落最新上架
                $query->field('p.*')->order('p.id desc');
            }
        } elseif ($sort === 'use') {
            // 最多人用：已审核通过的订阅用户数降序
            $query->field('p.*, (SELECT COUNT(*) FROM `' . config('database.prefix') . 'getapi_app_product` WHERE product_id = p.id AND audit_status = 1) AS _sub_count')
                ->order('_sub_count desc, p.id desc')
                ->group('p.id');
        } else {
            $sort = '';
            unset($queryParams['sort']);
            $query->order('p.id desc');
        }

        return $query;
    }

    /**
     * 市场导航数据：非空分类 + 热搜词（index / category / lists 共用），缓存 300s
     * 分类存数组快照（模板只用 id/code/name），避免缓存模型对象
     */
    private function marketNav()
    {
        $nav = cache('front:market:nav');
        if (!is_array($nav)) {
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
            $catRows = [];
            foreach ($categories as $cat) {
                $catRows[] = $cat->getData();
            }

            // 热搜词：与 上游 get_hot_keywords 同口径——取最新 8 个启用接口名称
            // （ORDER BY id DESC LIMIT 8）。此前用 is_hot=1 过滤，而线上 188 个接口 is_hot
            // 全为 0，导致首页热搜胶囊整行渲染为空，顶部区域比 上游空秃。
            $hotKeywords = GetapiProduct::where('status', 1)
                ->order('id desc')
                ->limit(8)
                ->column('name');

            $nav = ['categories' => $catRows, 'hot_keywords' => $hotKeywords];
            cache('front:market:nav', $nav, 300);
        }
        return $nav;
    }

    /**
     * 市场列表分页：缓存页数据 300s（按 页码/分类/筛选/排序 分键，带关键词不缓存），
     * 命中缓存用 Bootstrap::make 重建同型 Paginator，模板零改动
     */
    private function marketPaginate($query, $page, array $queryParams, $cacheKey, $cacheable)
    {
        $cached = $cacheable ? cache($cacheKey) : false;
        if (!is_array($cached)) {
            $list = $query->paginate(21, false, ['query' => $queryParams]);
            $rows = [];
            foreach ($list->items() as $item) {
                // 只取模板实际用到的字段（content/doc_describe 等 mediumtext 不进缓存）
                $data = $item->getData();
                $rows[] = [
                    'id'          => $data['id'],
                    'name'        => $data['name'],
                    'jk_mark'     => $data['jk_mark'],
                    'description' => $data['description'],
                    'icon'        => $data['icon'],
                    'price'       => $data['price'],
                    'price_mode'  => $data['price_mode'],
                    // is_async 是模型虚拟属性（模板直接读 $vo.is_async），数组快照里补上
                    'is_async'    => (isset($data['notice_api']) && (int) $data['notice_api'] === 1) ? 1 : 0,
                ];
            }
            $cached = ['rows' => $rows, 'total' => (int) $list->total()];
            if ($cacheable) {
                cache($cacheKey, $cached, 300);
            }
        }
        return \think\paginator\driver\Bootstrap::make($cached['rows'], 21, $page, $cached['total'], false, [
            'path'  => $this->request->baseUrl(),
            'query' => $queryParams,
        ]);
    }

    /**
     * API市场首页 /docs
     */
    public function index()
    {
        $nav         = $this->marketNav();
        $categories  = $nav['categories'];
        $hotKeywords = $nav['hot_keywords'];

        // 筛选 + 搜索条件
        $filter = $this->request->param('filter', '');
        $kw     = $this->request->param('kw', '');
        $sort   = $this->request->param('sort', '');
        $page   = max(1, (int) $this->request->param('page/d', 1));
        // 条件统一带 p. 前缀，与 applySort 的别名保持一致
        $query  = GetapiProduct::alias('p')->where('p.status', 1);
        if ($filter === 'free') {
            // 价格=0 即为免费
            $query->where('p.price', 0);
        } elseif ($filter === 'hot') {
            $query->where('p.is_hot', 1);
        } elseif ($filter === 'new') {
            // 最近上新：按 id 降序（默认行为，显式标记）
        }
        if ($kw) {
            $query->where('p.name|p.jk_mark', 'like', "%{$kw}%");
        }

        // 排序
        $queryParams = $this->request->param();
        $this->applySort($query, $sort, $queryParams);

        $cacheable = ($kw === '');
        $filterKey = ($filter === 'free' || $filter === 'hot') ? $filter : '';
        $cacheKey  = 'front:market:list:index:' . $page . ':' . $sort . ':' . $filterKey;
        $list = $this->marketPaginate($query, $page, $queryParams, $cacheKey, $cacheable);

        $seo = [
            'title'       => 'API市场 - 所有接口，免费试用',
            'keyword'     => 'API接口,API文档,聚合API',
            'description' => '提供身份证识别、IP查询、物流查询等丰富API接口',
            // 站内筛选/排序/关键词搜索都是 /docs 的参数变体，统一归一到 /docs
            'canonical_url' => 'https://' . config('web_site_xtym') . '/docs',
        ];
        // 站内关键词搜索属参数页，不单独收录
        if ($kw !== '') {
            $seo['noindex'] = true;
        }
        include_once ROOT_PATH . "application/inc.php";
        $this->assign(array_merge([
            '_W'           => $_W,
            '_G'           => $_G,
            'SEO'          => $seo,
            'categories'   => $categories,
            'list'         => $list,
            'filter'       => $filter,
            'kw'           => $kw,
            'sort'         => $sort,
            'hot_keywords' => $hotKeywords,
        ], $this->pageArgs($list, '/docs', ['filter' => $filter, 'kw' => $kw, 'sort' => $sort])));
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
            $this->error404('分类不存在');
        }
        // 获取所有非空分类（导航栏共用），缓存 300s
        $nav         = $this->marketNav();
        $categories  = $nav['categories'];
        $hotKeywords = $nav['hot_keywords'];

        $sort        = $this->request->param('sort', '');
        $page        = max(1, (int) $this->request->param('page/d', 1));
        $queryParams = $this->request->param();
        $q2 = GetapiProduct::alias('p')->where('p.category_id', $category['id'])->where('p.status', 1);
        $this->applySort($q2, $sort, $queryParams);
        $cacheKey = 'front:market:list:c' . $category['code'] . ':' . $page . ':' . $sort;
        $list = $this->marketPaginate($q2, $page, $queryParams, $cacheKey, true);

        $seo = [
            'title'       => $category['name'] . ' - API市场',
            'keyword'     => $category['name'],
            'description' => $category['desc'],
            // 排序/分页参数不进 canonical
            'canonical_url' => 'https://' . config('web_site_xtym') . '/docs/c' . $category['code'],
        ];
        include_once ROOT_PATH . "application/inc.php";
        $this->assign(array_merge([
            '_W'           => $_W,
            '_G'           => $_G,
            'SEO'          => $seo,
            'category'     => $category,
            'categories'   => $categories,
            'sort'         => $sort,
            'list'         => $list,
            'hot_keywords' => $hotKeywords,
        ], $this->pageArgs($list, '/docs/c' . $category['code'], ['sort' => $sort])));
        return $this->fetch('index/lists');
    }

    /**
     * 分页列表 /docs/{page}
     */
    public function lists()
    {
        $page = $this->request->param('page/d', 1);
        // 获取所有非空分类（导航栏共用），缓存 300s
        $nav         = $this->marketNav();
        $categories  = $nav['categories'];
        $hotKeywords = $nav['hot_keywords'];

        $sort        = $this->request->param('sort', '');
        $pageNo      = max(1, (int) $page);
        $queryParams = $this->request->param();
        $q2 = GetapiProduct::alias('p')->where('p.status', 1);
        $this->applySort($q2, $sort, $queryParams);
        $cacheKey = 'front:market:list:all:' . $pageNo . ':' . $sort;
        $list = $this->marketPaginate($q2, $pageNo, $queryParams, $cacheKey, true);

        $seo = [
            'title'       => 'API市场 - 第' . $page . '页',
            'keyword'     => 'API接口,API文档,聚合API',
            'description' => '提供身份证识别、IP查询、物流查询等丰富API接口',
            // 分页列表归一到 /docs（详情页各自有独立 URL，列表页不必分散收录）
            'canonical_url' => 'https://' . config('web_site_xtym') . '/docs',
        ];
        include_once ROOT_PATH . "application/inc.php";
        $this->assign(array_merge([
            '_W'           => $_W,
            '_G'           => $_G,
            'SEO'          => $seo,
            'categories'   => $categories,
            'sort'         => $sort,
            'list'         => $list,
            'hot_keywords' => $hotKeywords,
        ], $this->pageArgs($list, '/docs', ['sort' => $sort])));
        return $this->fetch('index/lists');
    }

}
