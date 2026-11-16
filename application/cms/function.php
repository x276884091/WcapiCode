<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | cms函数文件
// +----------------------------------------------------------------------
use think\facade\Cache;
use think\facade\Request;

/**
 * 获取栏目相关信息
 * @param type $catid 栏目id或者栏目标识
 * @param type $field 返回的字段，默认返回全部，数组
 * @param type $newCache 是否强制刷新
 * @return boolean
 */
function getCategory($cat, $fields = '', $newCache = false)
{
    $url_mode = isset(cache("Cms_Config")['site_url_mode']) ? cache("Cms_Config")['site_url_mode'] : 1;
    if (empty($cat)) {
        return false;
    }
    $field = is_numeric($cat) ? 'id' : 'catdir';
    $key   = 'getCategory_' . $cat;
    //强制刷新缓存
    if ($newCache) {
        Cache::rm($key, null);
    }
    $cache = Cache::get($key);
    if ($cache === 'false') {
        return false;
    }
    if (empty($cache)) {
        //读取数据
        $cache = db('category')->where($field, $cat)->find();
        if (empty($cache)) {
            Cache::set($key, 'false', 60);
            return false;
        } else {
            //扩展配置
            $field            = 1 == $url_mode ? 'id' : 'catdir';
            $cache['setting'] = unserialize($cache['setting']);
            $cache['url']     = buildCatUrl($cache[$field], $cache['url']);
            Cache::set($key, $cache, 3600);
        }
    }
    if ($fields) {
        //支持var.property，不过只支持一维数组
        if (false !== strpos($fields, '.')) {
            $vars = explode('.', $fields);
            return $cache[$vars[0]][$vars[1]];
        } else {
            return $cache[$fields];
        }
    } else {
        return $cache;
    }
}

// 查出一级子栏目(格式：1,2,3)
function getCategory_zlm($catid) {
	$zlmlbarr = Db::name('category')->
		where('parentid',$catid)->
		order('listorder')->
	column('id');
	$arr_string = implode(',',$zlmlbarr);
	return $arr_string;
}
/**
 * 当前路径
 * 返回指定栏目路径层级
 * @param $catid 栏目id
 * @param $symbol 栏目间隔符
 */
function catpos($catid, $symbol = ' &gt; ')
{
    // 标签页、搜索页等无栏目上下文的页面会传 0/空，直接返回空面包屑，
    // 避免模板里裸写 {:catpos($catid)} 时报未定义变量
    if (empty($catid) || getCategory($catid) == false) {
        return '';
    }
    //获取当前栏目的 父栏目列表
    $arrparentid = array_filter(explode(',', getCategory($catid, 'arrparentid') . ',' . $catid));
    $parsestr    = array();
    foreach ($arrparentid as $cid) {
        $parsestr[] = '<a href="' . getCategory($cid, 'url') . '" >' . getCategory($cid, 'catname') . '</a>';
    }
    $parsestr = implode($symbol, $parsestr);
    return $parsestr;
}

/**
 * 生成分类信息中的筛选菜单
 */
function filters($modelid, $catid)
{
    $url_mode = isset(cache("Cms_Config")['site_url_mode']) ? cache("Cms_Config")['site_url_mode'] : 1;
    $data     = get_filters_field($modelid);
    Request::filter('trim,strip_tags');
    $param = paramdecode(Request::param('condition'));
    //$catid = Request::param('catid');
    $conditionParam = [];
    foreach ($data as $name => $rs) {
        $all[0]                 = '不限';
        $data[$name]['options'] = array_merge($all, $data[$name]['options']);
        //判断是否是单选条件
        $ifradio = 'checkbox' == $data[$name]['type'] ? false : true;
        if ($ifradio) {
            //单选选中参数
            if (!empty($param[$name])) {
                $conditionParam[$name]['options'][$param[$name]]['active'] = true;
                $nowParam                                                  = $param;
                $nowParam[$name]                                           = '';
                $conditionParam[$name]['options'][$param[$name]]['param']  = paramencode($nowParam);
                unset($nowParam);
            }
        } else {
            //多选选中参数
            if (!empty($param[$name])) {
                $paramContent = explode('_', $param[$name]);
                foreach ($paramContent as $k => $v) {
                    $nowParamContent = $paramContent;
                    unset($nowParamContent[$k]);
                    $nowParam                                       = $param;
                    $nowParam[$name]                                = implode('_', $nowParamContent);
                    $conditionParam[$name]['options'][$v]['active'] = true;
                    $conditionParam[$name]['options'][$v]['param']  = paramencode($nowParam);
                    unset($nowParam);
                    unset($nowParamContent);
                }
                unset($paramContent);
            }
        }
        $conditionParam[$name]['title'] = $rs['title'];
        $conditionParam[$name]['name']  = $rs['name'];
        //未选中 active param title url
        foreach ($data[$name]['options'] as $k => $v) {
            $conditionParam[$name]['options'][$k]['title'] = $v;
            //未选中条件参数生成
            if (!isset($conditionParam[$name]['options'][$k]['active'])) {
                //未选中条件参数生成
                $conditionParam[$name]['options'][$k]['active'] = 0;
                if ($ifradio) {
                    $nowParam                                      = $param;
                    $nowParam[$name]                               = $k;
                    $conditionParam[$name]['options'][$k]['param'] = paramencode($nowParam);
                } else {
                    $nowParam                                      = $param;
                    $nowParam[$name]                               = empty($param[$name]) ? $k : $param[$name] . '_' . $k;
                    $conditionParam[$name]['options'][$k]['param'] = paramencode($nowParam);
                }
            }
            if ($url_mode == 1) {
                $field = 'catid';
            } else {
                $field = 'catdir';
                $catid = getCategory($catid, 'catdir');
            }
            $conditionParam[$name]['options'][$k]['url'] = url('cms/index/lists', [$field => $catid, 'condition' => $conditionParam[$name]['options'][$k]['param']]);
            ksort($conditionParam[$name]['options']);
        }
        if (!isset($param[$rs['name']]) && empty($param[$rs['name']])) {
            $conditionParam[$name]['options'][0]['active'] = true;
        }
    }
    return $conditionParam;
}

function structure_filters_sql($modelid)
{
    $data       = get_filters_field($modelid);
    $fields_key = array_keys($data);
    $sql        = '`status` = \'1\'';
    $param      = paramdecode(Request::param('condition'));
    foreach ($param as $k => $r) {
        if (isset($data[$k]['type']) && in_array($k, $fields_key) && intval($r) != 0) {
            if ('radio' == $data[$k]['type']) {
                $sql .= " AND `$k` = '$r'";
            } elseif ('checkbox' == $data[$k]['type']) {
                if (strpos($r, '_')) {
                    $r = explode('_', $r);
                    foreach ($r as $key => $val) {
                        $sql .= " AND FIND_IN_SET($val,`$k`)";
                    }
                } else {
                    $sql .= " AND FIND_IN_SET($r,`$k`)";
                }
            }
        }
    }
    return $sql;
}

function get_filters_field($modelid)
{

    static $filters_data = [];
    if ($filters_data) {
        return $filters_data;
    }
    $options = cache('ModelField')[$modelid];
    foreach ($options as $_k => $_v) {
        if (isset($_v['filtertype']) && $_v['filtertype']) {
            $_v['options'] = parse_attr($_v['options']);
        } else {
            continue;
        }
        $filters_data[$_v['name']] = $_v;
    }
    return $filters_data;

}

function paramdecode($str)
{
    $arr  = [];
    $arr1 = explode('&', $str);
    foreach ($arr1 as $vo) {
        if (!empty($vo)) {
            $arr2 = explode('=', $vo);
            if (!empty($arr2[1])) {
                $arr[$arr2[0]] = $arr2[1];
            }
        }
    }
    return $arr;
}

function paramencode($arr)
{
    $str = '';
    if (!empty($arr)) {
        foreach ($arr as $key => $vo) {
            if (!empty($vo)) {
                $str .= $key . '=' . $vo . '&';
            }
        }
        $str = substr($str, 0, -1);
    }
    return $str;
}

/**
 * 生成SEO
 * @param $catid        栏目ID
 * @param $title        标题
 * @param $description  描述
 * @param $keyword      关键词
 */
function seo($catid = '', $title = '', $description = '', $keyword = '')
{
    if (!empty($title)) {
        $title = strip_tags($title);
    }
    if (!empty($description)) {
        $description = strip_tags($description);
    }
    if (!empty($keyword)) {
        $keyword = str_replace(' ', ',', strip_tags($keyword));
    }
    $site = cache("Cms_Config");
    $cat  = [];
    if (!empty($catid)) {
        $cat = getCategory($catid);
        if (!is_array($cat)) $cat = [];
    }
    $siteName = isset($site['site_name']) && !empty($site['site_name']) ? $site['site_name'] : '';
    $seo['site_title']  = isset($site['site_title']) && !empty($site['site_title']) ? $site['site_title'] : $siteName;
    $seo['keyword']     = !empty($keyword) ? $keyword : (!empty($cat['catname']) ? $cat['catname'] . ',' . $site['site_keyword'] : $site['site_keyword']);
    // description：优先使用传入值 → 栏目SEO配置 → 自动拼接（保证每个页面描述唯一）
    if (!empty($description)) {
        $seo['description'] = $description;
    } elseif (isset($cat['setting']['meta_description']) && !empty($cat['setting']['meta_description'])) {
        $seo['description'] = $cat['setting']['meta_description'];
    } elseif (!empty($title) && !empty($cat['catname'])) {
        // 文章/内容页：用标题+栏目名生成唯一描述
        $seo['description'] = $title . '，' . $cat['catname'] . '栏目下的详细内容，' . (isset($site['site_description']) ? $site['site_description'] : '');
    } elseif (!empty($title)) {
        // 无栏目的独立页面（搜索、标签等）：用标题+站点描述生成唯一描述
        $seo['description'] = $title . ' - ' . $siteName . '，' . (isset($site['site_description']) ? $site['site_description'] : '');
    } elseif (!empty($cat['catname'])) {
        // 栏目列表页：栏目名+站点描述
        $seo['description'] = $cat['catname'] . '栏目，' . (isset($site['site_description']) ? $site['site_description'] : '');
    } else {
        // 首页兜底
        $seo['description'] = isset($site['site_description']) ? $site['site_description'] : '';
    }
    // title：优先使用传入值 → 栏目SEO配置 → 栏目名（模板层统一追加站点名后缀）
    $rawTitle = '';
    if (!empty($title)) {
        $rawTitle = $title;
    } elseif (isset($cat['setting']['meta_title']) && !empty($cat['setting']['meta_title'])) {
        $rawTitle = $cat['setting']['meta_title'];
    } elseif (!empty($cat['catname'])) {
        $rawTitle = $cat['catname'];
    }
    $seo['title'] = $rawTitle;
    foreach ($seo as $k => $v) {
        $seo[$k] = str_replace(array("\n", "\r"), '', $v);
    }
    // 生成canonical URL（当前页面完整URL，防止重复内容）
    $seo['canonical_url'] = \think\facade\Request::url(true);
    // 面包屑导航数据
    $seo['breadcrumb'] = [];
    if (!empty($catid)) {
        $catInfo = getCategory($catid);
        if ($catInfo) {
            $seo['breadcrumb'] = buildBreadcrumb($catid);
        }
    }
    return $seo;
}

/**
 * 构建面包屑导航数据
 * @param int $catid 栏目ID
 * @return array 面包屑导航数组
 */
function buildBreadcrumb($catid)
{
    $breadcrumbs = [['name' => '首页', 'url' => '/']];
    $cat = getCategory($catid);
    if (!$cat) return $breadcrumbs;

    $parents = explode(',', $cat['arrparentid']);
    foreach ($parents as $pid) {
        if ($pid > 0) {
            $p = getCategory($pid);
            if ($p) {
                $breadcrumbs[] = ['name' => $p['catname'], 'url' => $p['url']];
            }
        }
    }
    $breadcrumbs[] = ['name' => $cat['catname'], 'url' => $cat['url']];
    return $breadcrumbs;
}

/**
 * 分页SEO：根据页码生成完整URL（prev/next用）
 * @param int $page 目标页码
 * @return string 带page参数的完整URL
 */
function seo_page_url($page)
{
    $url = \think\facade\Request::url(true);
    $url = preg_replace('/[&?]page=\d+/', '', $url);
    $url .= (strpos($url, '?') === false ? '?' : '&') . 'page=' . $page;
    return $url;
}

/**
 * 生成栏目URL
 */
function buildCatUrl($cat, $url = '', $suffix = true, $domain = false)
{
    // 栏目已自定义URL则直接使用
    if (!empty($url)) {
        return (strpos($url, '://') !== false) ? $url : $url;
    }
    // 根据 site_url_mode 手动拼接路由 URL，避免 ThinkPHP url() 在不同请求上下文/缓存状态下生成不一致
    $url_mode = isset(cache('Cms_Config')['site_url_mode']) ? cache('Cms_Config')['site_url_mode'] : 1;
    if ($url_mode == 2 && !is_numeric($cat)) {
        // catdir 模式: /c/{catdir}
        return '/c/' . $cat;
    }
    // catid 模式: /lists/{catid}
    return '/lists/' . $cat;
}

/**
 * IndexNow 主动推送 URL 到搜索引擎（Bing、Yandex、Naver等）
 * @param string|array $urls 要推送的 URL，可以是单个字符串或数组
 * @return array ['success' => bool, 'code' => int, 'message' => string]
 */
function indexnow_push($urls)
{
    // IndexNow key 与 host 均从数据表读取（config→cache→Db 三级兜底，禁止硬编密钥）
    // host 必须与推送 URL 的域名一致，否则 IndexNow 拒绝；key 文件需部署在本站 public 下
    // CLI/计划任务场景无 Config 行为，回退读缓存/数据库兼容（SeoFileBuild 等命令依赖）
    $key  = config('seo_indexnow_key');
    $host = config('web_site_xtym');
    if (empty($key) || empty($host)) {
        // cache() 依赖 extend/libs/Cache_factory，部分环境未加载时直接回退查库
        $cfg = [];
        if (class_exists('libs\Cache_factory')) {
            $c   = cache('Config');
            $cfg = is_array($c) ? $c : [];
        }
        if (empty($key)) {
            $key = isset($cfg['seo_indexnow_key']) ? $cfg['seo_indexnow_key'] : '';
        }
        if (empty($host)) {
            $host = isset($cfg['web_site_xtym']) ? $cfg['web_site_xtym'] : '';
        }
    }
    if (empty($key)) {
        $key = (string) \think\Db::name('config')->where('name', 'seo_indexnow_key')->value('value');
    }
    if (empty($host)) {
        $host = (string) \think\Db::name('config')->where('name', 'web_site_xtym')->value('value');
    }
    if (empty($key)) {
        return ['success' => false, 'code' => 0, 'message' => 'IndexNow key 未配置'];
    }
    if (!is_array($urls)) {
        $urls = [$urls];
    }
    // 过滤无效 URL
    $urls = array_filter($urls, function ($u) {
        return !empty($u) && strpos($u, '://') !== false;
    });
    if (empty($urls)) {
        return ['success' => false, 'code' => 0, 'message' => '无有效 URL 可推送'];
    }
    $payload = json_encode([
        'host'    => $host,
        'key'     => $key,
        'keyLocation' => 'https://' . $host . '/' . $key . '.txt',
        'urlList' => array_values($urls),
    ], JSON_UNESCAPED_SLASHES);
    $ch = curl_init('https://api.indexnow.org/indexnow');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json; charset=utf-8'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err      = curl_error($ch);
    curl_close($ch);
    $success = $httpCode >= 200 && $httpCode < 300;
    return [
        'success' => $success,
        'code'    => $httpCode,
        'message' => $success ? '推送成功' : ($err ?: 'HTTP ' . $httpCode),
    ];
}

//创建内容链接
function buildContentUrl($cat, $id, $url = '', $suffix = true, $domain = false)
{
    // 内容已自定义URL则直接使用
    if (!empty($url)) {
        return (strpos($url, '://') !== false) ? $url : $url;
    }
    // 根据 site_url_mode 手动拼接路由 URL，避免 ThinkPHP url() 在不同请求上下文/缓存状态下生成不一致
    $url_mode = isset(cache('Cms_Config')['site_url_mode']) ? cache('Cms_Config')['site_url_mode'] : 1;
    if ($url_mode == 2 && !is_numeric($cat)) {
        // catdir 模式: /d/{catdir}/{id}
        return '/d/' . $cat . '/' . $id;
    }
    // catid 模式: /shows/{catid}/{id}
    return '/shows/' . $cat . '/' . $id;
}
