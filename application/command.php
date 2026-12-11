<?php
return [
	'app\common\command\General', //通用计划任务
	'app\common\command\Balancea', //自动生成提现记录
	'app\common\command\Balanceb', //根据提现记录打款
	'app\common\command\MsgNotification', //队列消息通知
	'app\common\command\DianshuTZ', //用户点数不足检测
	'app\common\command\SeoTool', //SEO工具合集（push推送/build文件生成/all全部）
	'app\aimodule\command\ExecuteTask', //AI模块任务执行（CLI模式，不受PHP-FPM超时限制）
	'app\common\command\WcapiSync', //自动同步网程API接口（分类/关联组/接口信息，从 上游 拉取）
	'app\common\command\PostpaidReconcile', //后付费双侧只读对账快照（供 上游 worker 自动调用）
	'app\common\command\CountReport', //接口统计报表（daily日报/monthly月报/backfill历史回填）
];
