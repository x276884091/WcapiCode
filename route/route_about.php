<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 关于我们模块 - 前端路由
// +----------------------------------------------------------------------
Route::group('/', function () {
    Route::rule('about', 'about/index/index');
    Route::rule('about/about', 'about/index/about');
    Route::rule('about/contact', 'about/index/contact');
    Route::rule('about/cooperate', 'about/index/cooperate');
    Route::rule('about/aptitude', 'about/index/aptitude');
    Route::rule('about/feature', 'about/index/feature');
});
