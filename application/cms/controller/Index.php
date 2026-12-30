<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | cms管理
// +----------------------------------------------------------------------
namespace app\cms\controller;

use app\cms\model\Cms as Cms_Model;
use app\common\library\SearchStat;
use app\getapi\model\GetapiCategory;
use app\getapi\model\GetapiProduct;
use app\getapi\service\CountReportService;
use think\Db;
use think\Response;

class Index extends Cmsbase {
    protected $noNeedLogin = ['*'];
    protected $noNeedRight = [];
    protected function initialize() {
        parent::initialize();
        $this->Cms_Model = new Cms_Model;
    }

    // 首页
    public function index(){

        $page = $this->request->param('page/d', 1);
        $seo  = seo();

        // 首页动态 API 数据（启用接口总数 / 最新 API / 热门 API）整包缓存 5 分钟，
        // 与其它前台缓存共用缓存驱动（front: 键名，Cache 统一套配置前缀），靠 TTL 自然过期
        $apiData = cache('front:home:apis');
        if (!is_array($apiData)) {
            $apiData = $this->buildHomeApis();
            cache('front:home:apis', $apiData, 300);
        }

        $this->assign([
            'SEO'       => $seo,
            'page'      => $page,
            'id'        => 0,
            'parentid'  => 0,
            'child'     => 0,
            'where'     => '1=1',
            'modelid'   => 0,
            'dhbjs'     => '',
            'apiCount'   => $apiData['apiCount'],
            'latestApis' => $apiData['latestApis'],
            'hotApis'   => $apiData['hotApis'],
        ]);
        return $this->fetch('/index');
    }

    /**
     * 首页动态 API 数据：启用接口总数 + 最新上架 6 个 + 近 180 天热门 6 个
     * 由 index() 缓存 300s（front:home:apis），PC/手机端模板共用
     */
    private function buildHomeApis()
    {
        // 启用接口总数（首页 hero 展示，口径同 /docs 市场列表：status=1）
        $apiCount = (int) GetapiProduct::where('status', 1)->count();

        // 动态获取最新 API（按 id 倒序，最近上架的 6 个）
        $latestApis = GetapiProduct::where('status', 1)
            ->order('id desc')
            ->limit(6)
            ->field('id,name,jk_mark,description,price,category_id')
            ->select();
        $latestApis = is_object($latestApis) ? $latestApis->toArray() : (array)$latestApis;
        // 批量查询分类名称
        $catIds = [];
        foreach ($latestApis as $a) { $catIds[$a['category_id']] = 1; }
        $catNames = [];
        if ($catIds) {
            $cats = GetapiCategory::whereIn('id', array_keys($catIds))->field('id,name')->select();
            $cats = is_object($cats) ? $cats->toArray() : (array)$cats;
            foreach ($cats as $c) { $catNames[$c['id']] = $c['name']; }
        }
        foreach ($latestApis as &$api) {
            $api['cat_name'] = isset($catNames[$api['category_id']]) ? $catNames[$api['category_id']] : '';
            $api['price_display'] = number_format($api['price'], 2);
            // 卡片摘要固定占 3 行，目标是让第 3 行填到约七成：首页 PC 每行约 24 个汉字、手机端约 25，66 ≈ 2.7 行
            // str_cut 按汉字宽度计数（汉字/大写计 1，小写与半角计 0.5），超长补 ...；PC 与手机端共用这份数据
            // 与 /docs（getapi/Index 模板 str_cut=###,66）同一口径，完整描述仍在 /docs/api/{jk_mark}#intro 详情页
            $api['desc_text'] = str_cut((string) $api['description'], 66);
        }
        unset($api);

        // 动态获取热门 API：取日报表近180天成功调用排行（不足 6 条补最新上架）
        // 数据由 CountReportService::hotCounts() 聚合日报得出（缓存 1 小时），不再 join 物化表
        $hotMap = CountReportService::hotCounts(180);
        $hotIds = array_keys($hotMap);
        // 次数降序，同次数按 id 降序（与旧 count_call_180day DESC, id DESC 同口径）
        usort($hotIds, function ($a, $b) use ($hotMap) {
            return ($hotMap[$b] <=> $hotMap[$a]) ?: ($b <=> $a);
        });
        $hotApis = [];
        if ($hotIds) {
            $hotApis = GetapiProduct::where('status', 1)
                ->whereIn('id', $hotIds)
                ->orderRaw('FIELD(id, ' . implode(',', $hotIds) . ')')
                ->limit(6)
                ->field('id,name,jk_mark,description,price')
                ->select();
            $hotApis = is_object($hotApis) ? $hotApis->toArray() : (array)$hotApis;
        }
        if (count($hotApis) < 6) {
            $extraIds = [];
            foreach ($hotApis as $h) { $extraIds[] = $h['id']; }
            $extra = GetapiProduct::where('status', 1)
                ->where('id', 'not in', $extraIds ?: [0])
                ->order('listorder desc, id desc')
                ->limit(6 - count($hotApis))
                ->field('id,name,jk_mark,description,price')
                ->select();
            $extra = is_object($extra) ? $extra->toArray() : (array)$extra;
            $hotApis = array_merge($hotApis, $extra);
        }
        // 预计算显示价格与摘要（截断口径同最新 API）
        foreach ($hotApis as &$api) {
            $api['price_display'] = number_format($api['price'], 2);
            $api['desc_text'] = str_cut((string) $api['description'], 66);
        }
        unset($api);

        return [
            'apiCount'   => $apiCount,
            'latestApis' => $latestApis,
            'hotApis'    => $hotApis,
        ];
    }

    // 列表页
    public function lists()
    {
        $cat = $this->request->param('catid/d', 0);
        if (empty($cat)) {
            $cat = $this->request->param('catdir/s', '');
        }
        $page = $this->request->param('page/d', 1);
        //获取栏目数据
        $category = getCategory($cat);
        if (empty($category)) {
            $this->error404('栏目不存在！');
        }
        $catid = $category['id'];
        //模型ID
        $modelid = $category['modelid'];
        $models  = cache('Model');
		
		// 列出所有一级子栏目
		$zlmarr = getCategory_zlm($catid);

        //栏目扩展配置信息
        $setting = $category['setting'];
         //类型为列表的栏目
        if ($category['type'] == 2) {
            //栏目首页模板
            $template = $setting['category_template'] ? $setting['category_template'] : 'category';
            //栏目列表页模板
            $template_list = $setting['list_template'] ? $setting['list_template'] : 'list';
            //判断使用模板类型，如果有子栏目使用频道页模板
            $template = $category['child'] ? $template : $template_list;
            $seo      = seo($catid, $setting['title'] ?? '', $setting['meta_description'] ?? '', $setting['meta_keywords'] ?? '');
            //单页
        } else if ($category['type'] == 1) {
            $template = $setting['page_template'] ? $setting['page_template'] : 'page';
            $ifcache  = $this->cmsConfig['site_cache_time'] ? $this->cmsConfig['site_cache_time'] : false;
            $info     = model('Page')->getPage($catid, $ifcache);
            if ($info) {
                $info = $info->toArray();
            }
            //SEO
			$meta_title = $info['meta_title'] ? $info['meta_title'] : ($setting['title'] ?? '');
            $keywords    = $info['keywords'] ? $info['keywords'] : $setting['meta_keywords'];
            $description = $info['description'] ? $info['description'] : $setting['meta_description'];
            $seo         = seo($catid, $meta_title,$description, $keywords);
            $this->assign($info);
        }
        $tpar     = explode(".", $template, 2);
        $template = $tpar[0];
        unset($tpar);
        if ($this->request->isAjax()) {
            $this->success('', '', $this->fetch('/' . $template . '_ajax'));
        }
        //获取顶级栏目ID
        $category['arrparentid'] = explode(',', $category['arrparentid']);
        $top_parentid            = isset($category['arrparentid'][1]) ? $category['arrparentid'][1] : $catid;
        unset($category['id']);
        // SEO: 分页 prev/next URL（header在yzn标签之前执行，必须控制器层计算）
        $page_prev_url = $page_next_url = '';
        if ($page > 1) {
            $page_prev_url = seo_page_url($page - 1);
        }
        $modelInfo = $models[$modelid] ?? null;
        if ($modelInfo) {
            $total = Db::name($modelInfo['tablename'])->where('status', 1)->where('catid', $catid)->count();
            $limit = 6; // 默认每页条数，与模板 num 参数一致
            if ($page * $limit < $total) {
                $page_next_url = seo_page_url($page + 1);
            }
        }
        // ===== 列表页左栏栏目树（带计数）与文章总数 =====
        list($catTree, $artTotal, $catRoot) = $this->buildCatTree($catid, $category, $modelInfo, $top_parentid);
        $this->assign($category);
        $this->assign([
            'top_parentid' => $top_parentid,
            'SEO'          => $seo,
            'catid'        => $catid,
			'zlmarr'        => $zlmarr,
            'page'         => $page,
            'modelid'      => $modelid,
            'parentid'     => $category['parentid'] ?? 0,
            'child'        => $category['child'] ?? 0,
            'where'        => '',
            'fujianurl'    => '',
            'model_field_zd' => '',
            'dhbjs'        => '',
            'catTree'      => $catTree,
            'catRoot'      => $catRoot,
            'artTotal'     => $artTotal,
            'ajax'         => $this->request->isAjax() ? 1 : 0,
            'page_prev_url' => $page_prev_url,
            'page_next_url' => $page_next_url,
        ]);
        return $this->fetch('/' . $template);

    }

    /**
     * 输出栏目自定义 CSS，供前台页面外置加载
     * @return \think\Response
     */
    public function categoryCss()
    {
        $catid = $this->request->param('catid/d', 0);
        $css   = $catid > 0 ? getCategory($catid, 'css') : '';
        return Response::create((string) $css, 'html')->header([
            'Content-Type'  => 'text/css; charset=utf-8',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    /**
     * 左栏栏目树（子栏目 + 实时已发布文章数），列表页与内容页共用同一份数据保证样式一致
     * 计数与 yzn lists 标签同口径：status=1 且含子栏目；category.items 是含未发布的历史累计，
     * 与右侧列表放一起必然对不上，故现场 GROUP BY 统计
     * @param  int   $catid        当前栏目ID
     * @param  array $category     当前栏目数据（需含 child、arrchildid）
     * @param  array $modelInfo    模型信息（为 null 时直接返回空树）
     * @param  int   $top_parentid 一级栏目ID
     * @return array [$catTree, $artTotal]
     */
    private function buildCatTree($catid, $category, $modelInfo, $top_parentid)
    {
        $catTree  = [];
        $artTotal = 0;
        if (!$modelInfo) {
            return [$catTree, $artTotal, null];
        }
        $tableName = $modelInfo['tablename'];
        $url_mode  = isset(cache('Cms_Config')['site_url_mode']) ? cache('Cms_Config')['site_url_mode'] : 1;
        // 有子栏目的栏目以自身为树根，叶子栏目归到一级父栏目下
        $treeRoot  = !empty($category['child']) ? $catid : $top_parentid;
        $treeCat   = getCategory($treeRoot);
        $treeIds   = $treeCat ? array_map('intval', array_filter(explode(',', $treeCat['arrchildid']))) : [$treeRoot];
        $nodes     = Db::name('category')->where('parentid', $treeRoot)->where('status', 1)
            ->field('id,catname,catdir,url,arrchildid')->order('listorder ASC,id ASC')->select();
        $counts    = [];
        if ($treeIds) {
            $rows = Db::name($tableName)->where('status', 1)->where('catid', 'in', $treeIds)
                ->field('catid,COUNT(*) AS cnt')->group('catid')->select();
            foreach ($rows as $r) {
                $counts[(int) $r['catid']] = (int) $r['cnt'];
            }
        }
        foreach ($nodes as $n) {
            $sub       = array_map('intval', array_filter(explode(',', $n['arrchildid']))) ?: [(int) $n['id']];
            $num       = 0;
            foreach ($sub as $sid) {
                $num += isset($counts[$sid]) ? $counts[$sid] : 0;
            }
            $catKey    = $url_mode == 1 ? $n['id'] : $n['catdir'];
            $catTree[] = [
                'id'      => (int) $n['id'],
                'catname' => $n['catname'],
                'url'     => buildCatUrl($catKey, $n['url']),
                'count'   => $num,
            ];
        }
        // 一级栏目下没有子栏目时左栏只显示自己，避免出现空面板
        if (!$catTree && $treeCat) {
            $num = 0;
            foreach ($treeIds as $sid) {
                $num += isset($counts[$sid]) ? $counts[$sid] : 0;
            }
            $catTree[] = [
                'id'      => (int) $treeRoot,
                'catname' => $treeCat['catname'],
                'url'     => $treeCat['url'],
                'count'   => $num,
            ];
        }
        $ownIds = array_map('intval', array_filter(explode(',', $category['arrchildid']))) ?: [$catid];
        foreach ($ownIds as $sid) {
            $artTotal += isset($counts[$sid]) ? $counts[$sid] : 0;
        }
        // "全部"根节点：仅当该栏目确有子栏目时暴露，供 H5 导航条渲染可点亮的"全部"chip（PC 左树不使用，无影响）
        $catRoot = null;
        if ($nodes) {
            $rootKey   = $url_mode == 1 ? $treeRoot : ($treeCat['catdir'] ?? $treeRoot);
            $rootTotal = 0;
            foreach ($treeIds as $sid) {
                $rootTotal += isset($counts[$sid]) ? $counts[$sid] : 0;
            }
            $catRoot = [
                'id'      => (int) $treeRoot,
                'catname' => $treeCat['catname'],
                'url'     => buildCatUrl($rootKey, $treeCat['url']),
                'count'   => $rootTotal,
            ];
        }
        return [$catTree, $artTotal, $catRoot];
    }

    // 内容页
    public function shows() {
        //ID
        $id  = $this->request->param('id/d', 0);
        $cat = $this->request->param('catid/d', 0);
        if (empty($cat)) {
            $cat = $this->request->param('catdir/s', '');
        }
        $page = $this->request->param('page/d', 1);
        $page = max(1, $page);
        //获取栏目数据
        $category = getCategory($cat);
        if (empty($category)) {
            $this->error404('栏目不存在！');
        }
        $catid = $category['catid'] = $category['id'];
        unset($category['id']);
        //模型ID
        $modelid   = $category['modelid'];
        $modelInfo = cache('Model')[$modelid];
        if (empty($modelInfo)) {
            $this->error404('模型不存在！');
        }
		
		//获取模型表名
		$model_bm = Db::name('model')->where("id",$modelid)->find();
		//Print_r($model_field_zd); // 打印变量
		
        //更新点击量（每次随机+3~10）
        Db::name($modelInfo['tablename'])->where('id', $id)->setInc('hits', mt_rand(3, 10));
        //内容所有字段
        $ifcache = $this->cmsConfig['site_cache_time'] ? $this->cmsConfig['site_cache_time'] : false;
        $info    = $this->Cms_Model->getContent($modelid, "id={$id}", true, '*', '', $ifcache);
        if (!$info || ($info['status'] !== 1 && !\app\admin\service\User::instance()->isLogin())) {
            // 内容不存在/未审核 → 真实 404（throw Exception 带 404 只会落成 500）
            $this->error404('内容不存在或未审核!');
        }
        //是否可编辑（登录管理员uid==文章uid，或超级管理员）
        $canEdit = $this->checkArticleEditAuth(isset($info['uid']) ? $info['uid'] : 0);
        //内容分页
        $paginator = strpos($info['content'], '[page]');
        if ($paginator !== false) {
            $contents = array_filter(explode('[page]', $info['content']));
            $total    = count($contents);
            $pages    = \app\cms\paginator\Page::make([], 1, $page, $total, false, ['path' => $this->request->baseUrl()]);
            //判断[page]出现的位置是否在第一位
            if ($paginator < 7) {
                $info['content'] = $contents[$page];
            } else {
                $info['content'] = $contents[$page - 1];
            }
            $this->assign("pages", $pages);
            // SEO: 内容分页 prev/next 链接
            $page_prev_url = $page > 1 ? seo_page_url($page - 1) : '';
            $page_next_url = $page < $total ? seo_page_url($page + 1) : '';
            $this->assign('page_prev_url', $page_prev_url);
            $this->assign('page_next_url', $page_next_url);
        } else {
            $this->assign("pages", '');
        }
        //栏目扩展配置信息
        $setting = $category['setting'];
        //内容页模板
        $template = $setting['show_template'] ? $setting['show_template'] : 'show';
        //去除模板文件后缀
        $newstempid = explode(".", $template);
        $template   = $newstempid[0];
        unset($newstempid);
        //阅读收费
        $readpoint     = isset($info['readpoint']) ? (int) $info['readpoint'] : 0; //金额
        $allow_visitor = 1;
        if ($readpoint > 0) {
            $paytype = isset($info['paytype']) && $info['paytype'] ? $info['paytype'] : 0;
            //检查是否支付过
            $allow_visitor = self::_check_payment($catid . '_' . $id, $paytype);
            if (!$allow_visitor) {
                //$http_referer = urlencode(\think\facade\Request::url(true));
                $allow_visitor = sys_auth($catid . '_' . $id . '|' . $readpoint . '|' . $paytype);
            } else {
                $allow_visitor = 1;
            }
        }
		
		// 临时获取附件路径并存储
		/* $fujianurl = get_file_path($info['thumb']);
		if (is_numeric($info['thumb'])){
			Db::name($modelInfo['tablename'])->where('id',$id)->update(['thumb' => $fujianurl]);
		} */
		// 临时获取附件路径并存储
		
		// Print_r($modelInfo['tablename']);
		
        //SEO
        $keywords    = $info['keywords'] ? $info['keywords'] : $setting['meta_keywords'];
        $title       = $info['title'] ? $info['title'] : $setting['meta_title'];
        $description = $info['description'] ? $info['description'] : $setting['meta_description'];
        $seo         = seo($catid, $title, $description, $keywords);
        //获取顶级栏目ID
        $arrparentid  = explode(',', $category['arrparentid']);
        $top_parentid = isset($arrparentid[1]) ? $arrparentid[1] : $catid;
        $fujianurl = isset($info['thumb']) ? get_file_path($info['thumb']) : '';
        $model_field_zd = '';
        $dhbjs = '';
        // SEO增强：canonical_url 和 article 结构化数据
        $seo['canonical_url'] = $info['url'] ? $info['url'] : buildContentUrl($catid, $id);
        // 确保canonical为绝对URL（Google/Baidu推荐）
        if (strpos($seo['canonical_url'], '://') === false) {
            $seo['canonical_url'] = 'https://' . config('web_site_xtym') . $seo['canonical_url'];
        }
        // 作者信息默认值：字段为空时取网站配置
        $author = !empty($info['author']) ? $info['author'] : config('web_site_jc');
        $author_url = !empty($info['author_url']) ? $info['author_url'] : config('web_site_xtym');
        $seo['article'] = [
            'title' => $info['title'],
            'author' => $author,
            'author_url' => $author_url,
            'datePublished' => date('Y-m-d\TH:i:s', $info['inputtime']),
            'dateModified' => date('Y-m-d\TH:i:s', $info['updatetime']),
            'description' => $info['description'],
            'image' => $fujianurl,
            'seo_summary' => isset($info['seo_summary']) ? $info['seo_summary'] : '',
            'faq_json' => isset($info['faq_json']) ? $info['faq_json'] : '',
            'mainEntityOfPage' => $seo['canonical_url'],
            'articleSection' => $setting['title'] ?? $category['catname'] ?? '',
        ];
        // FAQ 问答对：faq_json 存的是 JSON 字符串（问题 q / 回答 a 的对象数组），在此解码成列表供模板直接渲染。
        // 与上方 SEO 结构化数据同源一份数据，只是展示层需要数组而非原文；解析失败或为空时模板整块不输出。
        $faqList = [];
        if (!empty($info['faq_json'])) {
            $faqRaw = json_decode((string) $info['faq_json'], true);
            if (is_array($faqRaw)) {
                foreach ($faqRaw as $faqItem) {
                    if (!is_array($faqItem)) {
                        continue;
                    }
                    $faqQ = !empty($faqItem['q']) ? $faqItem['q'] : (!empty($faqItem['question']) ? $faqItem['question'] : '');
                    $faqA = !empty($faqItem['a']) ? $faqItem['a'] : (!empty($faqItem['answer']) ? $faqItem['answer'] : '');
                    if ($faqQ === '' && $faqA === '') {
                        continue;
                    }
                    $faqList[] = ['q' => $faqQ, 'a' => $faqA];
                }
            }
        }
        // FAQ 结构化数据：faq_json 存的是 {q,a} 数组，必须转成 schema.org 的 Question/Answer
        // （模板原先直接 raw 输出 {q,a}，mainEntity 不是合法 Question，搜索引擎解析不出来）
        if (!empty($faqList)) {
            $faqEntities = [];
            foreach ($faqList as $faq) {
                if ($faq['q'] === '' || $faq['a'] === '') {
                    continue;
                }
                $faqEntities[] = [
                    '@type'          => 'Question',
                    'name'           => $faq['q'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['a']],
                ];
            }
            if (!empty($faqEntities)) {
                $seo['schema_json'] = json_encode([
                    '@context'   => 'https://schema.org',
                    '@type'      => 'FAQPage',
                    'mainEntity' => $faqEntities,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
        // SEO优化：文章内容图片懒加载，减少首屏带宽占用
        if (!empty($info['content'])) {
            $info['content'] = str_replace('<img ', '<img loading="lazy" ', $info['content']);
        }
        // 左栏栏目树：与列表页同款数据，保证两个页面的左栏样式一致
        list($catTree, $artTotal) = $this->buildCatTree($catid, $category, $modelInfo, $top_parentid);
        $this->assign($info);
        $this->assign([
            'article'       => $seo['article'],
            'faq_list'      => $faqList,
            'catTree'       => $catTree,
            'artTotal'      => $artTotal,
            'category'      => $category,
            'readpoint'     => $readpoint,
            'allow_visitor' => $allow_visitor,
            'top_parentid'  => $top_parentid,
            'arrparentid'   => $arrparentid,
            'SEO'           => $seo,
            'catid'         => $catid,
            'page'          => $page,
            'modelid'       => $modelid,
            'fujianurl'     => $fujianurl,
            'model_field_zd'=> $model_field_zd,
            'dhbjs'         => $dhbjs,
            'parentid'      => $category['parentid'] ?? 0,
            'child'         => $category['child'] ?? 0,
            'where'         => '',
            'ajax'          => $this->request->isAjax() ? 1 : 0,
            'canEdit'       => $canEdit,
        ]);
        return $this->fetch('/' . $template);
    }

    // 前台编辑内容页
    public function edit() {
        $catid = $this->request->param('catid/d', 0);
        $id    = $this->request->param('id/d', 0);
        //获取栏目数据
        $category = getCategory($catid);
        if (empty($category)) {
            $this->error('栏目不存在！');
        }
        //模型ID
        $modelid = $category['modelid'];
        //内容所有字段（不走缓存，确保取到最新uid）
        $info = $this->Cms_Model->getContent($modelid, "id={$id}", true, '*');
        if (empty($info)) {
            $this->error('内容不存在！');
        }
        //权限校验（未登录/无权限直接拦截）
        $this->checkArticleEditAuth(isset($info['uid']) ? $info['uid'] : 0, true);
        if ($this->request->isPost()) {
            $data = $this->request->post();
            $data['modelField']    = isset($data['modelField']) ? $data['modelField'] : [];
            $data['modelFieldExt'] = isset($data['modelFieldExt']) ? $data['modelFieldExt'] : [];
            //绕过Homebase的strip_tags过滤，重读正文（markdown可能含HTML标签）
            foreach (['modelField', 'modelFieldExt'] as $arr) {
                $rawContent = $this->request->param($arr . '.content', '', 'trim');
                if (isset($data[$arr]['content']) && $rawContent !== '') {
                    $data[$arr]['content'] = $rawContent;
                }
            }
            //强制补catid/id（banFields不在编辑表单中）
            $data['modelField']['catid'] = $catid;
            $data['modelField']['id']    = $id;
            try {
                $this->Cms_Model->editModelData($data['modelField'], $data['modelFieldExt']);
                // IndexNow：前台编辑文章主动推送
                $pushUrl = buildContentUrl($catid, $id);
                if (strpos($pushUrl, '://') === false) {
                    $pushUrl = 'https://' . config('web_site_xtym') . $pushUrl;
                }
                indexnow_push($pushUrl);
            } catch (\Exception $ex) {
                $this->error($ex->getMessage());
            }
            $this->success('编辑成功！', buildContentUrl($catid, $id));
        } else {
            $fieldList = $this->Cms_Model->getFieldList($modelid, $id);
            $this->assign([
                'catid'     => $catid,
                'id'        => $id,
                'fieldList' => $fieldList,
                'cmsConfig' => $this->cmsConfig,
            ]);
            return $this->fetch('/edit');
        }
    }

    // 校验当前登录管理员是否可编辑该文章
    protected function checkArticleEditAuth($articleUid, $throw = false) {
        $userService = \app\admin\service\User::instance();
        $loginUid    = $userService->isLogin();
        $ok          = false;
        if ($loginUid) {
            //超级管理员始终放行
            if ($userService->isAdministrator()) {
                $ok = true;
            } elseif ((int) $articleUid > 0 && (int) $loginUid === (int) $articleUid) {
                //登录uid == 文章uid
                $ok = true;
            }
        }
        if (!$ok && $throw) {
            if (!$loginUid) {
                $this->error('请先登录管理员账号！');
            }
            $this->error('您没有编辑该文章的权限！');
        }
        return $ok;
    }

    /**
     * 搜索 /search?type=whole|api|skill|article&keyword=xxx
     * 一次查三张表（文章 / API接口 / Skill技能），左栏只给类型切换，右栏风格复用 /tag
     * 旧参数 modelid / sort / time 已废弃，传入也不再读取
     */
    public function search()
    {
        //关键词
        $keyword = trim((string) $this->request->param('keyword/s', ''));
        //类型：whole=全部 / api=API接口 / skill=Skill技能 / article=文章/文档
        $typeLabels = ['whole' => '全部', 'api' => 'API接口', 'skill' => 'Skill技能', 'article' => '文章/文档'];
        $typeParam  = (string) $this->request->param('type/s', '');
        $type       = isset($typeLabels[$typeParam]) ? $typeParam : 'whole';

        //入口规范化：type 缺失或非法时 301 到带 type 的规范 URL（whole 段不分页，页码一并丢弃），
        //避免 /search?keyword=x 与 /search?type=whole&keyword=x 变成两个内容相同的页面
        if ($keyword !== '' && !isset($typeLabels[$typeParam])) {
            return redirect($this->searchUrl($keyword, 'whole'), 301);
        }

        //搜索历史：纯浏览器本地存储（localStorage），服务端不写库也不写 cookie，
        //模板里由 JS 读写并自己限制条数（最多 13 个），不再在服务端处理

        //空关键词：搜索落地页（搜索历史 + 热门搜索）
        if ($keyword === '') {
            $this->assign([
                'keyword'       => '',
                'type'          => $type,
                'hotKeywords'   => $this->searchHotKeywords(),
                //热搜排名窗口天数（模板文案用，与 SearchStat::WINDOW_DAYS 同源）
                'hotWindowDays' => SearchStat::WINDOW_DAYS,
                'SEO'           => seo('', '搜索'),
            ]);
            return $this->fetch('/search');
        }

        $result = $this->validate([
            'keyword' => $keyword,
        ], [
            'keyword|标题关键词' => 'chsDash|max:25',
        ]);
        if (true !== $result) {
            $this->error($result);
        }

        $like = $this->likeParam($keyword);

        // 结果缓存 60s：仅第一页到第 20 页（很深的翻页不缓存，避免缓存碎片）；空结果不缓存
        $page      = max(1, (int) $this->request->param('page/d', 1));
        $cacheable = $page <= 20;
        $cacheKey  = 'front:search:' . $type . ':' . $page . ':' . md5($keyword);
        $cached    = $cacheable ? cache($cacheKey) : false;
        if (is_array($cached) && isset($cached['assign'], $cached['total'])) {
            // 命中缓存时搜索统计仍照常记一次（只有「全部」首屏才计）
            if ($type === 'whole' && $page <= 1) {
                SearchStat::record($keyword, $cached['total']);
            }
            $this->assign($cached['assign']);
            return $this->fetch('/search_result');
        }

        //三类命中量：左栏类型导航与「全部」合计同口径（只算已发布/启用的内容）
        $counts = [
            'article' => Db::name('article')->where('status', 1)->where('title|tags', 'like', $like)->count(),
            'api'     => Db::name('getapi_product')->where('status', 1)->where('name|tags|jk_mark', 'like', $like)->count(),
            'skill'   => $this->searchSkillCount($like),
        ];
        $counts['whole'] = $counts['article'] + $counts['api'] + $counts['skill'];

        //热门搜索统计：只记「全部」分类首屏且确有命中的搜索——
        //切类型（type=api/skill/article）与翻页都不重复计数；零结果词由 record() 直接丢弃，不落表
        if ($type === 'whole' && $page <= 1) {
            SearchStat::record($keyword, $counts['whole']);
        }

        //左栏类型导航（切类型不带页码，回到第 1 页）
        $typeNav = [];
        foreach ($typeLabels as $t => $label) {
            $typeNav[] = [
                'type'   => $t,
                'label'  => $label,
                'count'  => $counts[$t],
                'url'    => $this->searchUrl($keyword, $t),
                'active' => $t === $type,
            ];
        }

        //取数：whole 三段各取前 6 条（段内不分页，剩余走「查看剩余 X 条结果」链接）；
        //单一类型每页 12 条，正常分页
        $artSet = $apiSet = $skillSet = null;
        if ($type === 'whole') {
            $artSet   = $this->searchSectionMore($keyword, 'article', $this->searchArticles($like, 1, 6));
            $apiSet   = $this->searchSectionMore($keyword, 'api', $this->searchApis($like, 1, 6));
            $skillSet = $this->searchSectionMore($keyword, 'skill', $this->searchSkills($like, 1, 6));
        } elseif ($type === 'api') {
            $apiSet         = $this->searchApis($like, $page, 12);
            $apiSet['urls'] = $this->searchSectionUrls($keyword, 'api', 'page', $apiSet);
        } elseif ($type === 'skill') {
            $skillSet         = $this->searchSkills($like, $page, 12);
            $skillSet['urls'] = $this->searchSectionUrls($keyword, 'skill', 'page', $skillSet);
        } else {
            $artSet         = $this->searchArticles($like, $page, 12);
            $artSet['urls'] = $this->searchSectionUrls($keyword, 'article', 'page', $artSet);
        }

        //模板段可见性：whole 三段并列（各自命中才会渲染），单一类型只渲染自己那一段
        $hasApi   = ($type === 'whole' || $type === 'api') && $apiSet && $apiSet['total'] > 0;
        $hasSkill = ($type === 'whole' || $type === 'skill') && $skillSet && $skillSet['total'] > 0;
        $hasArt   = ($type === 'whole' || $type === 'article') && $artSet && $artSet['total'] > 0;

        $seo = seo('', '搜索：' . $keyword, sprintf('与「%s」相关的 API 接口（%d 个）、Skill 技能（%d 个）与文章教程（%d 篇）。', $keyword, $counts['api'], $counts['skill'], $counts['article']), $keyword);
        // 搜索结果页属参数页：内容随关键词变化、无独立收录价值，一律 noindex（保留链接权重传递）
        $seo['noindex'] = true;
        $assign = [
            'SEO'      => $seo,
            'keyword'  => $keyword,
            'type'     => $type,
            'typeNav'  => $typeNav,
            'totalAll' => $counts['whole'],
            'artSet'   => $artSet,
            'apiSet'   => $apiSet,
            'skillSet' => $skillSet,
            //三段可见性 + 全空标记（模板只做输出，不做 null 判断）
            'hasApi'   => $hasApi,
            'hasSkill' => $hasSkill,
            'hasArt'   => $hasArt,
            'hasResult' => ($hasApi || $hasSkill || $hasArt),
            //空态与落地页共用同一份热门搜索
            'hotKeywords'   => $this->searchHotKeywords(),
            'hotWindowDays' => SearchStat::WINDOW_DAYS,
            //结果页没有栏目上下文，公共头部模板会引用 $catid，统一给空值
            'catid'    => 0,
        ];
        if ($cacheable && $counts['whole'] > 0) {
            cache($cacheKey, ['total' => $counts['whole'], 'assign' => $assign], 60);
        }
        $this->assign($assign);
        return $this->fetch('/search_result');
    }

    /**
     * 旧搜索地址兼容 /search/{kw}：301 到新的统一搜索入口
     */
    public function searchLegacy($kw = '')
    {
        return redirect($this->searchUrl((string) $kw, 'whole'), 301);
    }

    /**
     * 旧标签页 /tag/{标签} 已下线（2026-12）：301 到统一搜索入口，保住外链与收录权重
     */
    public function tagLegacy($tag = '')
    {
        $tag = trim((string) $tag);
        if ($tag === '') {
            return redirect('/search', 301);
        }
        return redirect('/search?type=whole&keyword=' . rawurlencode($tag), 301);
    }

    // 搜索落地页/空态用热门搜索（近 30 天内有结果词的搜索次数排名，最多 30 个）
    protected function searchHotKeywords()
    {
        return SearchStat::hot(SearchStat::HOT_LIMIT);
    }

    // 统一搜索地址：/search?type=xxx&keyword=xxx（+ 页码等附加参数）
    protected function searchUrl($keyword, $type, array $extra = [])
    {
        return '/search?' . http_build_query(array_merge(['type' => $type, 'keyword' => $keyword], $extra));
    }

    // whole 段尾的「查看剩余 X 条结果」：只补剩余量与单一类型入口，不生成段内翻页链接
    protected function searchSectionMore($keyword, $typeKey, array $set)
    {
        $shown           = isset($set['list']) ? count($set['list']) : 0;
        $set['shown']    = $shown;
        $set['remain']   = max(0, (int) $set['total'] - $shown);
        $set['more_url'] = $set['remain'] > 0 ? $this->searchUrl($keyword, $typeKey) : '';
        return $set;
    }

    // 单段翻页链接：只有其它段确实多页时才带上其页码，URL 保持干净
    protected function searchSectionUrls($keyword, $type, $key, $set, array $others = [])
    {
        $out = ['prev' => '', 'next' => ''];
        foreach (['prev' => $set['page'] - 1, 'next' => $set['page'] + 1] as $k => $p) {
            if ($p < 1 || $p > $set['last_page']) {
                continue;
            }
            $extra = [$key => $p];
            foreach ($others as $otherKey => $otherPage) {
                if ($otherPage > 1) {
                    $extra[$otherKey] = $otherPage;
                }
            }
            $out[$k] = $this->searchUrl($keyword, $type, $extra);
        }
        return $out;
    }

    // 搜索命中的已发布文章（标题 / 标签）
    protected function searchArticles($like, $page = 1, $size = 10)
    {
        $build = function () use ($like) {
            return Db::name('article')->where('status', 1)->where('title|tags', 'like', $like);
        };
        $total = $build()->count();
        $pages = max(1, (int) ceil($total / $size));
        $page  = min(max(1, (int) $page), $pages);
        $list  = [];
        if ($total > 0) {
            $list = $build()->field('id,catid,title,thumb,description,author,hits,inputtime,updatetime,url')
                ->order('listorder ASC, id DESC')->page($page, $size)->select();
            $this->decorateArticles($list);
        }
        return ['list' => $list, 'total' => $total, 'page' => $page, 'last_page' => $pages];
    }

    // 搜索命中的启用接口（名称 / 标签 / 标识）
    protected function searchApis($like, $page = 1, $size = 10)
    {
        $build = function () use ($like) {
            return Db::name('getapi_product')->where('status', 1)->where('name|tags|jk_mark', 'like', $like);
        };
        $total = $build()->count();
        $pages = max(1, (int) ceil($total / $size));
        $page  = min(max(1, (int) $page), $pages);
        $list  = [];
        if ($total > 0) {
            $list = $build()->field('id,name,jk_mark,description,icon,price,price_mode,notice_api,category_id')
                ->order('call_count DESC, id DESC')->page($page, $size)->select();
            $this->decorateApis($list);
        }
        return ['list' => $list, 'total' => $total, 'page' => $page, 'last_page' => $pages];
    }

    // 搜索命中的上架 Skill（名称 / 标签 / 标识）；模块未安装时恒为 0
    protected function searchSkills($like, $page = 1, $size = 10)
    {
        $total = $this->searchSkillCount($like);
        $pages = max(1, (int) ceil($total / $size));
        $page  = min(max(1, (int) $page), $pages);
        $list  = [];
        if ($total > 0) {
            $list = Db::name('skill_list')->where('status', 1)->where('name|tags|mark', 'like', $like)
                ->field('id,name,mark,description,icon,tags,classify,need_key,download_count,view_count')
                ->order('listorder DESC, id DESC')->page($page, $size)->select();
            $classifyNames = Db::name('skill_classify')->column('name', 'mark');
            foreach ($list as &$vo) {
                $vo['classify_name'] = isset($classifyNames[$vo['classify']]) ? $classifyNames[$vo['classify']] : '';
            }
            unset($vo);
        }
        return ['list' => $list, 'total' => $total, 'page' => $page, 'last_page' => $pages];
    }

    // Skill 命中量：模块未安装时直接 0（避免缺表报错）
    protected function searchSkillCount($like)
    {
        if (!isModuleInstall('skill')) {
            return 0;
        }
        return Db::name('skill_list')->where('status', 1)->where('name|tags|mark', 'like', $like)->count();
    }

    /**
     * 文章列表字段装饰（缩略图/栏目/日期/详情链接），/search 各段共用
     */
    protected function decorateArticles(&$list)
    {
        $Category = cache('Category') ?: [];
        $url_mode = isset(cache('Cms_Config')['site_url_mode']) ? cache('Cms_Config')['site_url_mode'] : 1;
        foreach ($list as &$vo) {
            $catid         = $vo['catid'];
            $catKey        = $url_mode == 2 && isset($Category[$catid]['catdir']) ? $Category[$catid]['catdir'] : $catid;
            $vo['url']      = buildContentUrl($catKey, $vo['id'], $vo['url']);
            $vo['catname']  = isset($Category[$catid]['catname']) ? $Category[$catid]['catname'] : '';
            $vo['caturl']   = $this->catUrl($catid);
            $vo['thumb']    = $this->thumbPath($vo['thumb']);
            $vo['date_text'] = date('Y-m-d', $vo['updatetime'] ? $vo['updatetime'] : $vo['inputtime']);
        }
        unset($vo);
    }

    /**
     * 接口列表字段装饰（分类名/异步标记/价格文案/详情链接），/search 各段共用
     */
    protected function decorateApis(&$list)
    {
        $catNames = [];
        if (!empty($list)) {
            $ids = [];
            foreach ($list as $vo) {
                $ids[$vo['category_id']] = 1;
            }
            $catNames = Db::name('getapi_category')->whereIn('id', array_keys($ids))->column('name', 'id');
        }
        foreach ($list as &$vo) {
            $vo['cat_name']   = isset($catNames[$vo['category_id']]) ? $catNames[$vo['category_id']] : '';
            $vo['is_async']   = intval($vo['notice_api']) === 1;
            $vo['price_text'] = $this->apiPriceText($vo['price'], $vo['price_mode']);
            $vo['intro_url']  = '/docs/api/' . $vo['jk_mark'] . '#intro';
            $vo['desc_text']  = mb_substr((string) $vo['description'], 0, 70);
        }
        unset($vo);
    }

    /**
     * 统一 LIKE 匹配串（/search 共用）：转义 % 与 _，避免用户传入通配符后退化成全表匹配
     */
    protected function likeParam($kw)
    {
        return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $kw) . '%';
    }

    // 栏目链接，跟随 site_url_mode 在 catid/catdir 两种模式间切换
    protected function catUrl($catid)
    {
        $url_mode = isset(cache('Cms_Config')['site_url_mode']) ? cache('Cms_Config')['site_url_mode'] : 1;
        return buildCatUrl($url_mode == 2 ? getCategory($catid, 'catdir') : $catid);
    }

    // 缩略图路径修正，与 Cms::getList 的字段处理保持同源
    protected function thumbPath($thumb)
    {
        $thumb = (string) $thumb;
        if ($thumb === '' || strpos($thumb, 'http') === 0 || strpos($thumb, '/') === 0) {
            return $thumb;
        }
        return '/' . $thumb;
    }

    // 接口价格文案，与 API 市场卡片口径一致（六种计费模式单位）
    protected function apiPriceText($price, $mode)
    {
        if ($mode === 'per_upstream_cost') {
            //按上游成本计费的实扣随用量浮动，不能写死单价
            return '按量付费';
        }
        if (floatval($price) <= 0) {
            return '免费';
        }
        $unitMap = [
            'per_call'        => '/每次',
            'per_input_chars' => '/百字符',
            'per_image'       => '/张',
            'per_page'        => '/页',
            'per_second'      => '/秒',
            'per_size'        => '/100kb',
        ];
        $unit = isset($unitMap[$mode]) ? $unitMap[$mode] : '/每次';
        return '¥' . rtrim(rtrim(number_format(floatval($price), 4, '.', ''), '0'), '.') . $unit;
    }

    // 阅读付费
    public function readpoint()
    {
        if (isModuleInstall('pay')) {
            if (!$this->auth->isLogin()) {
                $this->error('请先登录！', url('member/index/login'));
            }
            $Spend_Model   = new \app\pay\model\Spend;
            $allow_visitor = $this->request->param('allow_visitor');
            $auth          = sys_auth($allow_visitor, 'DECODE');
            if (strpos($auth, '|') === false) {
                $this->error('非法操作！');
            }
            $auth_str = explode('|', $auth);
            $flag     = $auth_str[0];
            if (!preg_match('/^([0-9]+)|([0-9]+)/', $flag)) {
                $this->error('非法操作！');
            }
            $readpoint = intval($auth_str[1]);
            $paytype   = intval($auth_str[2]);

            $flag_arr = explode('_', $flag);
            $catid    = $flag_arr[0];
            try {
                $Spend_Model->_spend($paytype, floatval($readpoint), $this->auth->id, $this->auth->username, '阅读付费', $flag);
            } catch (\Exception $ex) {
                $this->error($ex->getMessage(), url('/paypoint'));
            }
            $this->success("恭喜你！支付成功!");
        } else {
            $this->error('请先在后台安装支付模块！');
        }

    }

    // 检查支付状态
    protected function _check_payment($flag, $paytype){
        if (!$this->auth->isLogin()) {
            return false;
        }
        if (\app\pay\model\Spend::spend_time($this->auth->id, '24', $flag)) {
            return true;
        }
        return false;
    }
	
	// 平台客服
    public function ptkf(){
		// https://pay.example.com/cms/index/ptkf
        $page = $this->request->param('page/d', 1);
        $seo  = seo('', '联系客服', '联系网程客服团队，获取微信客服、QQ客服、电话客服等多种联系方式，为您提供专业的技术支持与服务。');
        $this->assign([
            'SEO'  => $seo,
            'page' => $page,
        ]);
        return $this->fetch('/ptkf');
    }

}
