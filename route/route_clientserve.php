<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | 客户服务模块前台路由
// | 后台走模块/控制器/方法自动解析（clientserve/custom/index 等），无需显式注册
// +----------------------------------------------------------------------
use think\facade\Route;

// 会员中心「我的工单」列表页
Route::get('clientserve/custom', 'clientserve/Index/custom');
Route::get('clientserve/feedback', 'clientserve/Index/feedback');
Route::get('clientserve/invoice', 'clientserve/Index/invoice');

// 会员中心「开票信息设置」（列表 / 表单 / 保存 / 删除）
Route::get('clientserve/profile/form', 'clientserve/Index/profileForm');
Route::post('clientserve/profile/save', 'clientserve/Index/profileSave');
Route::post('clientserve/profile/delete', 'clientserve/Index/profileDelete');
Route::get('clientserve/profile', 'clientserve/Index/profile');

// 前台提交页（GET 表单 / POST 提交）
Route::rule('clientserve/submit/custom', 'clientserve/Index/submitCustom', 'GET|POST');
Route::rule('clientserve/submit/feedback', 'clientserve/Index/submitFeedback', 'GET|POST');
Route::rule('clientserve/submit/invoice', 'clientserve/Index/submitInvoice', 'GET|POST');
Route::rule('clientserve/submit/cooperation', 'clientserve/Index/submitCooperation', 'GET|POST');

// 前台工单附件上传（kind=feedback 截图 / kind=cooperation PDF 文档）
Route::post('clientserve/upload', 'clientserve/Index/upload');

// 独立详情页（data-open 弹层 iframe 加载，type 白名单）
Route::get('clientserve/detail/:type', 'clientserve/Index/detail')->pattern(['type' => 'custom|feedback|invoice']);

// 发票文件下载（需登录 + uid 校验）
Route::get('clientserve/invoice-file/:id', 'clientserve/Index/invoiceFile')->pattern(['id' => '\d+']);
