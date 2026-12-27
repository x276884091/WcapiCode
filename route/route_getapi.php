<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 聚合API平台路由（仿juhe.cn）
// +----------------------------------------------------------------------
use think\facade\Route;

// API市场首页
Route::get('docs$', 'getapi/Index/index');

// 分页列表 /docs/2
Route::get('docs/:page', 'getapi/Index/lists')->pattern(['page' => '\d+']);

// 分类列表 /docs/c1
Route::get('docs/c:code', 'getapi/Index/category');

// 专区标签（已废弃，筛选功能已移至首页下拉）
// Route::get('docs/o:code', 'getapi/Index/tag');
// Route::get('docs/e:code', 'getapi/Index/tag');

// API详情 /docs/api/ipquery
Route::get('docs/api/:jk_mark', 'getapi/Api/detail')->pattern(['jk_mark' => '[a-z0-9][a-z0-9_]+']);

// API详情页在线测试代理（登录用户走站内受信通道 GatewayService::handleTrusted，真实扣点）
Route::post('docs/api/test', 'getapi/Api/test');

// API详情页收藏/取消收藏（登录用户）
Route::post('docs/api/favorite', 'getapi/Api/favorite');

// 旧搜索地址 /search/天气：301 到统一入口 /search?type=whole&keyword=天气（保住旧书签/外链）
Route::get('search/:kw', 'cms/Index/searchLegacy');

// 免鉴权公共 GET 元查询（/tool 命名空间，不进 api/:api 网关分发、不扣点不转发）
// 接口元信息查询，与上游 /tool/apiquery 同构（原 tool/api_field 已废弃 2026-11-19）
Route::get('tool/apiquery', 'getapi/Tool/apiQuery');

// 需鉴权的非接口类 GET（/authtool 命名空间，携带主/副key，不扣点不转发）
// 账户基本信息查询，与上游 /authtool/account 同构（供技能包点数不足时引导充值）
Route::get('authtool/account', 'getapi/Authtool/account');
// 接口详情查询（元信息+计费明细+字段文档，含已下架接口），与上游 /authtool/apiquery 同构
Route::get('authtool/apiquery', 'getapi/Authtool/apiQuery');
// 全部接口目录（供 MCP 连接器/技能包同步），与上游 /authtool/apilist 同构
Route::get('authtool/apilist', 'getapi/Authtool/apiList');

// 对外API调用入口（GET/POST；凭证只有两种：Authorization: Bearer 头 或 query ?appkey=）
Route::post('api/:api', 'getapi/Gateway/call');
Route::get('api/:api', 'getapi/Gateway/call');

// 上游账单通知（per_upstream_cost 异步扣费，按上游成本×加价倍数）
Route::post('getapi/acceptnotice/cost', 'getapi/Acceptnotice/cost');

// MCP (Model Context Protocol) Server 端点
Route::post('mcp', 'getapi/Mcp/rpc');
Route::options('mcp', 'getapi/Mcp/rpc');
// 无状态工具服务器不提供 SSE 流，GET 返回 405
Route::get('mcp', 'getapi/Mcp/methodNotAllowed');
