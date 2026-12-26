<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | API文档中心（前台 /doc）
// +----------------------------------------------------------------------
namespace app\doc\controller;

use app\common\controller\Homebase;

class Index extends Homebase
{
    /**
     * 已下线的文档页 => 跳转目标页（旧 URL 一律 301）
     *
     * safe_sign / safe_examples / safe_sdk：pid+sign 静态签名已整体取消。
     * sign / examples / sdk：旧按钮与 llms-full.txt 旧索引用的非规范 key。
     * quickstart / simple_examples / mcp_prepare / mcp_quickstart：2026-11-15 导航重构下线。
     * api_url：2026-11-15 下线（URL 载体不推荐，不再提供示例）。
     * 目标页与上游 app/cms/app.py::DOC_RETIRED_PAGES 逐项一致。
     */
    protected $retiredPages = [
        'safe_sign'     => 'api_bearer',
        'safe_examples' => 'api_bearer',
        'safe_sdk'      => 'api_bearer',
        'sign'          => 'auth',
        'examples'      => 'api_bearer',
        'sdk'           => 'api_bearer',
        'api_url'       => 'api_bearer',
        'quickstart'    => 'get_key',
        'simple_examples' => 'api_bearer',
        'mcp_prepare'   => 'get_key',
        'mcp_quickstart' => 'mcp_ide',
        'secure_examples' => 'api_bearer',
        'secure_sdk'    => 'api_bearer',
        'sign_algo'     => 'auth',
    ];

    /**
     * 文档中心 /doc?page=xxx
     * 单侧栏四组（2026-11-15 移除顶部 Tab）+ 默认页重定向 + 片段渲染注入主框架
     */
    public function doc()
    {
        // 各分组（group 为分组标题，page 为文档页）
        $pagesGroups = [
            ['type' => 'group', 'name' => '入门指南'],
            ['type' => 'page',  'key' => 'get_key',    'name' => '如何获取key凭证'],
            ['type' => 'page',  'key' => 'auth',       'name' => 'key鉴权方法介绍'],
            ['type' => 'group', 'name' => 'API 调用文档'],
            ['type' => 'page',  'key' => 'api_bearer', 'name' => 'API接口快速调用示例'],
            ['type' => 'page',  'key' => 'api_sdk',    'name' => 'API接口SDK调用示例'],
            ['type' => 'page',  'key' => 'api_agent',  'name' => '在AI智能体会话中调用API接口'],
            ['type' => 'group', 'name' => '账户查询'],
            ['type' => 'page',  'key' => 'account_query', 'name' => '账户信息查询', 'title' => '用户账户信息查询'],
            ['type' => 'page',  'key' => 'api_query',  'name' => 'API接口详情查询', 'title' => 'API接口详情查询'],
            ['type' => 'group', 'name' => 'API 补充文档'],
            ['type' => 'page',  'key' => 'file_upload', 'name' => '文件上传获取file_id', 'title' => '通过文件上传接口获取file_id'],
            ['type' => 'page',  'key' => 'async_task', 'name' => '异步任务接口'],
            ['type' => 'group', 'name' => 'MCP 接入文档'],
            ['type' => 'page',  'key' => 'mcp_agent',  'name' => 'AI智能体指令接入'],
            ['type' => 'page',  'key' => 'mcp_ide',    'name' => '在IDE/编辑器中接入MCP'],
            ['type' => 'group', 'name' => '更多文档'],
            ['type' => 'page',  'key' => 'error_codes', 'name' => '错误码速查'],
            ['type' => 'page',  'key' => 'billing',    'name' => '计费与消费规则'],
            ['type' => 'page',  'key' => 'keys',       'name' => '密钥管理与安全'],
            ['type' => 'page',  'key' => 'token_calc', 'name' => '计费模式与计费量计算方法'],
        ];
        $defaultPage = 'get_key';

        // 构建有效页面映射（key => 页面标题；菜单名与页标题不同时优先 title，如「账户信息查询 → 用户账户信息查询」）
        $validPages = [];
        foreach ($pagesGroups as $item) {
            if ($item['type'] === 'page') {
                $validPages[$item['key']] = (isset($item['title']) && $item['title'] !== '') ? $item['title'] : $item['name'];
            }
        }

        $page = $this->request->param('page', '');
        // 已下线页面：301 到接替页（旧书签与搜索引擎外链仍能落到正确内容）
        if (isset($this->retiredPages[$page])) {
            return redirect('/doc?page=' . $this->retiredPages[$page], 301);
        }
        // 旧 tab 参数：301 去掉 tab，落有效页或默认页
        $tab = $this->request->param('tab', '');
        if ($tab !== '') {
            $target = isset($validPages[$page]) ? $page : $defaultPage;
            return redirect('/doc?page=' . $target, 301);
        }
        // 非法/缺省 page 重定向到默认页
        if (!isset($validPages[$page])) {
            return redirect('/doc?page=' . $defaultPage);
        }

        $seo = [
            'title'       => $validPages[$page] . ' - API文档中心',
            'keyword'     => 'API文档,MCP,接口调用,主key,副key,调用示例',
            'description' => $validPages[$page] . '：key凭证获取、鉴权方法、API与MCP接入指引、多语言调用示例、错误码速查。',
            'canonical_url' => 'https://' . config('web_site_xtym') . '/doc?page=' . $page,
        ];
        include_once ROOT_PATH . "application/inc.php";

        // 先渲染当前分组片段内容
        $content = $this->fetch('index/doc/' . $page, [
            '_W' => $_W,
            '_G' => $_G,
        ]);

        // 将扁平 pagesGroups 转换为嵌套 nav_sections（供侧边栏分组渲染）
        $navSections = [];
        $curSection = null;
        foreach ($pagesGroups as $item) {
            if ($item['type'] === 'group') {
                if ($curSection !== null) {
                    $navSections[] = $curSection;
                }
                $curSection = ['title' => $item['name'], 'pages' => []];
            } elseif ($item['type'] === 'page' && $curSection !== null) {
                $curSection['pages'][] = ['key' => $item['key'], 'name' => $item['name']];
            }
        }
        if ($curSection !== null) {
            $navSections[] = $curSection;
        }

        $this->assign([
            '_W'          => $_W,
            '_G'          => $_G,
            'SEO'         => $seo,
            'pagesGroups' => $pagesGroups,
            'navSections' => $navSections,
            'page'        => $page,
            'content'     => $content,
        ]);
        return $this->fetch('index/doc/doc');
    }
}
