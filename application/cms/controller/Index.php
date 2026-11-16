<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | cms管理
// +----------------------------------------------------------------------
namespace app\cms\controller;

use app\cms\model\Cms as Cms_Model;
use app\getapi\model\GetapiCategory;
use app\getapi\model\GetapiProduct;
use think\Db;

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

        // 动态获取热门 API（is_hot=1，不足6条补最新上架）
        $hotApis = GetapiProduct::where('status', 1)
            ->where('is_hot', 1)
            ->order('listorder desc, id desc')
            ->limit(6)
            ->field('id,name,jk_mark,description,price')
            ->select();
        $hotApis = is_object($hotApis) ? $hotApis->toArray() : (array)$hotApis;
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

        $this->assign([
            'SEO'       => $seo,
            'page'      => $page,
            'id'        => 0,
            'parentid'  => 0,
            'child'     => 0,
            'where'     => '1=1',
            'modelid'   => 0,
            'dhbjs'     => '',
            'latestApis' => $latestApis,
            'hotApis'   => $hotApis,
        ]);
        return $this->fetch('/index');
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
            $this->error('栏目不存在！');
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
        list($catTree, $artTotal) = $this->buildCatTree($catid, $category, $modelInfo, $top_parentid);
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
            'artTotal'     => $artTotal,
            'ajax'         => $this->request->isAjax() ? 1 : 0,
            'page_prev_url' => $page_prev_url,
            'page_next_url' => $page_next_url,
        ]);
        return $this->fetch('/' . $template);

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
            return [$catTree, $artTotal];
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
        return [$catTree, $artTotal];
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
            $this->error('栏目不存在！');
        }
        $catid = $category['catid'] = $category['id'];
        unset($category['id']);
        //模型ID
        $modelid   = $category['modelid'];
        $modelInfo = cache('Model')[$modelid];
        if (empty($modelInfo)) {
            $this->error('模型不存在！');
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
            throw new \think\Exception('内容不存在或未审核!', 404);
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

    // 搜索
    public function search()
    {
        $seo = seo('', '搜索结果');
        //模型
        $modelid = $this->request->param('modelid/d', 0);
        //关键词
        $keyword = $this->request->param('keyword/s', '', 'trim,safe_replace,strip_tags,htmlspecialchars');
        $keyword = str_replace('%', '', $keyword); //过滤'%'，用户全文搜索
        //时间范围
        $time = $this->request->param('time/s', '');

        $result = $this->validate([
            'keyword' => $keyword,
        ], [
            'keyword|标题关键词' => 'chsDash|max:25',
        ]);
        if (true !== $result) {
            $this->error($result);
        }
        debug('begin');
        //按时间搜索
        if ($time == 'day') {
            $search_time = time() - 86400;
            $sql_time    = ' AND inputtime > ' . $search_time;
        } elseif ($time == 'week') {
            $search_time = time() - 604800;
            $sql_time    = ' AND inputtime > ' . $search_time;
        } elseif ($time == 'month') {
            $search_time = time() - 2592000;
            $sql_time    = ' AND inputtime > ' . $search_time;
        } elseif ($time == 'year') {
            $search_time = time() - 31536000;
            $sql_time    = ' AND inputtime > ' . $search_time;
        } else {
            $search_time = 0;
            $sql_time    = '';
        }
        //搜索历史记录
        $shistory = cookie("shistory");
        if (!$shistory) {
            $shistory = array();
        }
        if (!empty($keyword)) {
            array_unshift($shistory, $keyword);
            $shistory = array_slice(array_unique($shistory), 0, 10);
            //加入搜索历史
            cookie("shistory", $shistory);
        }

        $modellist = cache('Model');
        if (!$modellist) {
            return $this->error('没有可搜索模型~');
        }

        if ($modelid) {
            if (!array_key_exists($modelid, $modellist)) {
                $this->error('模型错误~');
            }
            $searchField = Db::name('model_field')->where('modelid', $modelid)->where('ifsystem', 1)->where('ifsearch', 1)->column('name');
            if (empty($searchField)) {
                $this->error('没有设置搜索字段~');
            }
            $where = '';
            foreach ($searchField as $vo) {
                $where .= "$vo like '%$keyword%' or ";
            }
            $where = '(' . substr($where, 0, -4) . ') ';
            $where .= " AND status='1' $sql_time";
            $list = $this->Cms_Model->getList($modelid, $where, false, '*', "listorder DESC,id DESC", 10, 1, false, ['query' => ['keyword' => $keyword, 'modelid' => $modelid]]);
        } else {
            foreach ($modellist as $key => $vo) {
                // 仅搜索 CMS 模块的模型
                if ($vo['module'] !== 'cms') {
                    continue;
                }
                $searchField = Db::name('model_field')->where('modelid', $key)->where('ifsystem', 1)->where('ifsearch', 1)->column('name');
                if (empty($searchField)) {
                    continue;
                }
                $where = '';
                foreach ($searchField as $v) {
                    $where .= "$v like '%$keyword%' or ";
                }
                $where = '(' . substr($where, 0, -4) . ') ';
                $where .= " AND status='1' $sql_time";
                $list = $this->Cms_Model->getList($key, $where, false, '*', 'listorder DESC,id DESC', 10, 1, false, ['query' => ['keyword' => $keyword, 'modelid' => $modelid]]);
                if ($list->isEmpty()) {
                    continue;
                } else {
                    break;
                }
            }
        }
        $count = $list->total();
        debug('end');
        // SEO: 分页 prev/next 链接
        $page_current = $list->currentPage();
        $page_last    = $list->lastPage();
        $page_prev_url = $page_next_url = '';
        if ($page_current > 1) {
            $page_prev_url = seo_page_url($page_current - 1);
        }
        if ($page_current < $page_last) {
            $page_next_url = seo_page_url($page_current + 1);
        }
        $this->assign([
            'time'        => $time,
            'modelid'     => $modelid,
            'keyword'     => $keyword,
            'catid'       => 0,
            'shistory'    => $shistory,
            'SEO'         => $seo,
            'list'        => $list,
            'count'       => $count,
            'modellist'   => $modellist,
            'search_time' => debug('begin', 'end', 6), //运行时间
            'pages'       => $list->render(),
            'page_prev_url' => $page_prev_url,
            'page_next_url' => $page_next_url,
            'is_search'   => 1,
        ]);
        // 热门标签（Tag Cloud），仅搜索首页展示
        if (empty($keyword)) {
            $hotTags = Db::name('Tags')->order('hits DESC, listorder DESC')->limit(30)->select();
            // 按 hits 计算权重 1~5
            if (!empty($hotTags)) {
                $maxHits = max(array_column($hotTags, 'hits'));
                $minHits = min(array_column($hotTags, 'hits'));
                $range = $maxHits > $minHits ? $maxHits - $minHits : 1;
                foreach ($hotTags as &$t) {
                    $t['weight'] = $maxHits == $minHits ? 3 : ceil(($t['hits'] - $minHits) / $range * 4) + 1;
                }
            }
            $this->assign('hotTags', $hotTags);
        }
        if (!empty($keyword)) {
            return $this->fetch('/search_result');
        } else {
            return $this->fetch('/search');
        }

    }

    // tags 标签聚合页：同一标签下的文章 + API接口，左栏给栏目树与接口分类
    public function tags()
    {
        $tag = trim((string) $this->request->param('tag', ''));
        //如果条件为空，则显示标签首页
        if ($tag === '') {
            $data = Db::name('Tags')->order(['listorder' => 'DESC', 'hits' => 'DESC'])->limit(100)->select();
            $this->assign("SEO", seo('', '标签'));
            $this->assign('list', $data);
            return $this->fetch('/tags_list');
        }
        //旧链接 /tag/{数字ID} 兼容：先换成标签词
        if (is_numeric($tag)) {
            $tag = (string) Db::name('Tags')->where('id', (int) $tag)->value('tag');
        }
        if ($tag === '') {
            $this->error('抱歉，沒有找到您需要的内容！');
        }
        //文章与接口各走各的分页线，page 作为两者共用的兼容入口
        $page     = $this->request->param('page/d', 1);
        $articles = $this->tagArticles($tag, $this->request->param('apage/d', 0) ?: $page);
        $apis     = $this->tagApis($tag, $this->request->param('bpage/d', 0) ?: $page);
        if (empty($articles['total']) && empty($apis['total'])) {
            $this->error('抱歉，沒有找到您需要的内容！');
        }
        //命中即维护标签字典（/tag 标签云首页要用）；字典写不进（如标签词超出 tag 列长度）不影响出页
        if (!Db::name('Tags')->where('tag', $tag)->find()) {
            try {
                Db::name('Tags')->insert(['tag' => $tag, 'usetimes' => 0, 'hits' => 0, 'listorder' => 0]);
            } catch (\Exception $e) {
                //忽略重复插入与超长标签
            }
        }
        Db::name('Tags')->where('tag', $tag)->setInc('hits');
        $nav = $this->tagNav();
        //翻页链接互带对方页码，保证翻文章不会把接口重置回第一页
        $articles['urls'] = $this->tagPageUrls($tag, 'apage', $articles['page'], $articles['last_page'], 'bpage', $apis['page']);
        $apis['urls']     = $this->tagPageUrls($tag, 'bpage', $apis['page'], $apis['last_page'], 'apage', $articles['page']);
        $seo = seo('', '标签：' . $tag . '（文章与接口）', sprintf('标签「%s」下的相关 API 接口（共 %d 个）与文章教程（共 %d 篇），含接口价格、接入文档与相关使用说明。', $tag, $apis['total'], $articles['total']), $tag . ',' . $tag . '接口,' . $tag . '教程');
        $this->assign([
            'SEO'      => $seo,
            'tag'      => $tag,
            'tag_url'  => rawurlencode($tag),
            'arts'     => $articles['list'],
            'artMeta'  => $this->tagPageMeta($articles),
            'apiList'  => $apis['list'],
            'apiMeta'  => $this->tagPageMeta($apis),
            'cats'     => $nav['categories'],
            'api_cats' => $nav['api_categories'],
            // 标签页没有栏目上下文，公共头部模板会引用 $catid，统一给空值
            'catid'    => 0,
        ]);
        return $this->fetch('/tags');
    }

    /**
     * 标签下的已发布文章（分页）
     * 只按 article.tags 子串匹配：yzn_tags_content 关联表是历史口径，AI 发布等直写内容表的数据从未登记过，
     * 拿它当主数据源会漏掉大半内容（实测「二维码」「IP归属地」在关联表里是 0 行）
     */
    protected function tagArticles($tag, $page = 1, $size = 10)
    {
        $like  = $this->tagLike($tag);
        $total = Db::name('article')->where('status', 1)->where('tags', 'like', $like)->count();
        $pages = max(1, (int) ceil($total / $size));
        $page  = min(max(1, (int) $page), $pages);
        $list  = [];
        if ($total > 0) {
            $list = Db::name('article')->where('status', 1)->where('tags', 'like', $like)
                ->field('id,catid,title,thumb,description,author,hits,inputtime,updatetime,url')
                ->order('listorder ASC, id DESC')->page($page, $size)->select();
        }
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
        return ['list' => $list, 'total' => $total, 'page' => $page, 'last_page' => $pages];
    }

    /**
     * 标签下的启用接口（分页）
     * 名称也参与匹配：接口名常与文章标签同词（「手机号码归属地」接口的 tags 里写的是「手机归属地」），
     * 只查 tags 会让这类标签的接口区永远为空
     */
    protected function tagApis($tag, $page = 1, $size = 12)
    {
        $like = $this->tagLike($tag);
        //字段组条件由 TP 展开成 (tags LIKE ? OR name LIKE ?)，与 getapi/Index::search 的写法同源
        $build = function () use ($like) {
            return Db::name('getapi_product')->where('status', 1)->where('tags|name', 'like', $like);
        };
        $total = $build()->count();
        $pages = max(1, (int) ceil($total / $size));
        $page  = min(max(1, (int) $page), $pages);
        $list  = [];
        if ($total > 0) {
            $list = $build()->field('id,name,jk_mark,description,icon,price,price_mode,notice_api,category_id')
                ->order('call_count DESC, id DESC')->page($page, $size)->select();
        }
        $catNames = [];
        if (!empty($list)) {
            $ids = [];
            foreach ($list as $vo) { $ids[$vo['category_id']] = 1; }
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
        return ['list' => $list, 'total' => $total, 'page' => $page, 'last_page' => $pages];
    }

    /**
     * 左栏导航：文章栏目两级树 + 接口分类
     * 计数只算已发布内容，与右侧列表同一口径（category.items 含未发布与历史累计，两者放一起必然对不上）
     * 树在此处摊平成一维数组并带上 level，模板只用单层 volist
     */
    protected function tagNav()
    {
        $cats = Db::name('category')->where('status', 1)
            ->field('id,parentid,catname,catdir')->order('listorder ASC, id ASC')->select();
        $artCnt = [];
        foreach (Db::name('article')->where('status', 1)->field('catid,COUNT(*) cnt')->group('catid')->select() as $r) {
            $artCnt[$r['catid']] = (int) $r['cnt'];
        }
        $tree  = [];
        $child = [];
        foreach ($cats as $vo) {
            if ($vo['parentid'] > 0) { $child[$vo['parentid']][] = $vo; } else { $tree[] = $vo; }
        }
        $categories = [];
        foreach ($tree as $top) {
            $subs = isset($child[$top['id']]) ? $child[$top['id']] : [];
            $sum  = isset($artCnt[$top['id']]) ? $artCnt[$top['id']] : 0;
            foreach ($subs as $sub) {
                $sum += isset($artCnt[$sub['id']]) ? $artCnt[$sub['id']] : 0;
            }
            $top['level'] = 1;
            $top['count'] = $sum;
            $top['url']   = $this->catUrl($top['id']);
            $categories[] = $top;
            foreach ($subs as $sub) {
                $sub['level'] = 2;
                $sub['count'] = isset($artCnt[$sub['id']]) ? $artCnt[$sub['id']] : 0;
                $sub['url']   = $this->catUrl($sub['id']);
                $categories[] = $sub;
            }
        }
        $apiCats = Db::name('getapi_category')->where('status', 1)
            ->field('id,name,code')->order('listorder DESC, id ASC')->select();
        $apiCnt = [];
        foreach (Db::name('getapi_product')->where('status', 1)->field('category_id,COUNT(*) cnt')->group('category_id')->select() as $r) {
            $apiCnt[$r['category_id']] = (int) $r['cnt'];
        }
        $apiCategories = [];
        foreach ($apiCats as $vo) {
            //0 个接口的分类不进左栏，点进去只能看到空页
            if (empty($apiCnt[$vo['id']])) {
                continue;
            }
            $vo['count'] = $apiCnt[$vo['id']];
            $vo['url']   = '/docs/c' . $vo['code'];
            $apiCategories[] = $vo;
        }
        return ['categories' => $categories, 'api_categories' => $apiCategories];
    }

    // 把分页结果摊平成模板可直接输出的扁平数组
    protected function tagPageMeta($data)
    {
        return [
            'total'     => $data['total'],
            'page'      => $data['page'],
            'last_page' => $data['last_page'],
            'prev'      => $data['urls']['prev'],
            'next'      => $data['urls']['next'],
        ];
    }

    /**
     * LIKE 匹配串：转义 % 与 _，避免用户传入通配符后退化成全表匹配
     * 这里只能用参数绑定的字面量条件：三张相关表的排序规则不一致
     * （article.tags=utf8_unicode_ci、getapi_product.tags=utf8mb4_general_ci、tags.tag=utf8_general_ci），
     * 任何跨列写法（如 FIND_IN_SET(t.tag, p.tags)）都会报 ERROR 1267 直接白页
     */
    protected function tagLike($tag)
    {
        return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $tag) . '%';
    }

    /**
     * 某一侧的翻页链接：只有对方确实存在多页时才带上其页码，否则 URL 保持干净
     */
    protected function tagPageUrls($tag, $key, $page, $pages, $otherKey = '', $otherPage = 0)
    {
        $base = '/tag/' . rawurlencode($tag);
        $out  = ['prev' => '', 'next' => ''];
        foreach (['prev' => $page - 1, 'next' => $page + 1] as $k => $p) {
            if ($p < 1 || $p > $pages) {
                continue;
            }
            $qs = [$key => $p];
            if ($otherKey && $otherPage > 1) {
                $qs[$otherKey] = $otherPage;
            }
            $out[$k] = $base . '?' . http_build_query($qs);
        }
        return $out;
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

    // 接口价格文案，与 API 市场卡片口径一致
    protected function apiPriceText($price, $mode)
    {
        if ($mode === 'per_upstream_cost') {
            //按上游成本计费的实扣随用量浮动，不能写死单价
            return '按量付费';
        }
        if (floatval($price) <= 0) {
            return '免费';
        }
        $unit = $mode === 'per_input_chars' ? '/百字符' : '/每次';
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
                $this->error($ex->getMessage(), url('pay/index/pay'));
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
		// https://pay.phpwc.com/cms/index/ptkf
        $page = $this->request->param('page/d', 1);
        $seo  = seo('', '联系客服', '联系网程客服团队，获取微信客服、QQ客服、电话客服等多种联系方式，为您提供专业的技术支持与服务。');
        $this->assign([
            'SEO'  => $seo,
            'page' => $page,
        ]);
        return $this->fetch('/ptkf');
    }

}
