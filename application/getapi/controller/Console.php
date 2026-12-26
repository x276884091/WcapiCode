<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 开发者中心（继承 MemberBase，融入会员中心布局）
// +----------------------------------------------------------------------
namespace app\getapi\controller;

use app\member\controller\MemberBase;
use app\getapi\model\GetapiAppProduct;
use app\getapi\model\GetapiProduct;
use app\getapi\model\GetapiLog;
use app\getapi\model\GetapiSetting;
use app\getapi\service\CountReportService;
use app\getapi\service\AsyncTaskService;
use app\getapi\service\PluginService;
use think\Db;
use think\facade\Cache;

class Console extends MemberBase
{
    /**
     * 概览已合并进「接口统计报表」，旧链接 302 兜底
     */
    public function index()
    {
        return redirect('/getapi/console/report');
    }

    /**
     * 申请接口（用户级：直接 uid+product，申请即生效）
     */
    public function subscribe()
    {
        $uid = $this->auth->id;
        if ($this->request->isPost()) {
            // CSRF 防护：校验 Referer 是否来自同域
            $referer = $this->request->header('referer', '');
            if ($referer && !self::isSameDomain($referer)) {
                $this->error('非法请求来源');
            }
            $productId = $this->request->post('product_id/d', 0);
            $product   = GetapiProduct::where('id', $productId)->where('status', 1)->find();
            if (!$product) {
                $this->error('参数错误');
            }
            $exists = GetapiAppProduct::where('uid', $uid)->where('product_id', $productId)->find();
            if ($exists) {
                $this->error('已申请过该接口');
            }
            // 申请即通过，无需审核
            GetapiAppProduct::create([
                'uid'          => $uid,
                'app_id'       => 0,
                'product_id'   => $productId,
                'audit_status' => 1,
                'expire_time'  => 0,
                'create_time'  => time(),
            ]);
            // 清掉网关的「未申请(false)」缓存（最长 60s），否则下面「立即生效」文案不成立
            Cache::rm('gw:ap:' . $uid . ':' . $productId);
            $this->success('申请成功，接口已立即生效', 'getapi/console/subscriptions');
        }
        // 已申请的过滤掉，只展示可申请的
        $subIds   = GetapiAppProduct::where('uid', $uid)->column('product_id');
        $products = GetapiProduct::where('status', 1)->order('id desc')->select();

        $seo = ['title' => '申请接口 - 开发者中心', 'keyword' => '', 'description' => ''];
        include_once ROOT_PATH . "application/inc.php";
        $this->assign(['_W' => $_W, '_G' => $_G, 'SEO' => $seo, 'products' => $products, 'subIds' => $subIds]);
        return $this->fetch('console/subscribe');
    }

    /**
     * 我的接口（uid 维度）
     */
    public function subscriptions()
    {
        $uid   = $this->auth->id;
        $limit = $this->request->param('limit/d', 10);
        $page  = $this->request->param('page/d', 1);

        // 筛选参数
        $cxStatus  = $this->request->param('cx_status', '');
        $cxKeyword = trim($this->request->param('cx_keyword', ''));

        // 基础查询条件
        $where = [['uid', '=', $uid]];
        if ($cxStatus !== '') {
            $where[] = ['audit_status', '=', (int) $cxStatus];
        }

        // 关键词搜索（接口名称/接口标识，跨表查询）
        if ($cxKeyword !== '') {
            $matchIds = GetapiProduct::where('name', 'like', '%' . $cxKeyword . '%')
                ->whereOr('jk_mark', 'like', '%' . $cxKeyword . '%')
                ->column('id');
            if (!empty($matchIds)) {
                $where[] = ['product_id', 'in', implode(',', $matchIds)];
            } else {
                $where[] = ['product_id', '=', 0]; // 无匹配时返回空结果
            }
        }

        // 查总数
        $total = GetapiAppProduct::where($where)->count();

        // 分页查询
        $list = GetapiAppProduct::where($where)->order('id desc')
            ->page($page, $limit)->select();

        // 批量查询接口信息（避免 N+1）
        $productIds = [];
        foreach ($list as $row) { $productIds[] = $row['product_id']; }
        $productIds = array_unique($productIds);
        $productMap = [];
        if (!empty($productIds)) {
            $productMap = GetapiProduct::where('id', 'in', $productIds)
                ->column('name,jk_mark', 'id');
        }

        // 批量查询累计调用次数（从日志表聚合）
        $callCountMap = [];
        if (!empty($productIds)) {
            $callCounts = Db::name('getapi_log')
                ->field('product_id, COUNT(*) as cnt')
                ->where('uid', $uid)
                ->where('product_id', 'in', $productIds)
                ->group('product_id')
                ->select();
            foreach ($callCounts as $cc) {
                $callCountMap[$cc['product_id']] = $cc['cnt'];
            }
        }

        // 为每条记录补充接口名称和标识
        $rows = [];
        foreach ($list as $row) {
            $product = isset($productMap[$row['product_id']]) ? $productMap[$row['product_id']] : null;
            $rows[] = [
                'id'           => $row['id'],
                'product_id'   => $row['product_id'],
                'product_name' => $product ? $product['name'] : '未知接口',
                'jk_mark'  => $product ? $product['jk_mark'] : '',
                'audit_status'    => $row['audit_status'],
                'call_count'      => isset($callCountMap[$row['product_id']]) ? (int) $callCountMap[$row['product_id']] : 0,
                'expire_time'     => $row['expire_time'],
                'create_time'  => $row['create_time'],
            ];
        }

        // AJAX 请求返回 JSON（yznTable 数据接口）
        if ($this->request->isAjax()) {
            return json(['code' => 0, 'count' => $total, 'data' => $rows]);
        }

        $seo = ['title' => '我的接口 - 开发者中心', 'keyword' => '', 'description' => ''];
        include_once ROOT_PATH . "application/inc.php";
        $this->assign([
            '_W' => $_W, '_G' => $_G, 'SEO' => $seo,
            'cx_status'  => $cxStatus,
            'cx_keyword' => $cxKeyword,
        ]);
        return $this->fetch('console/subscriptions');
    }

    /**
     * 接口统计报表（单页双选项卡：日调用报表 / 月调用报表）
     *
     * 数据来自计划任务生成的 yzn_getapi_user_daycount_log / monthcount_log，
     * 查询逻辑与 admin 后台共用 CountReportService；强制 uid=当前登录用户。
     * 顶部实时概览卡直查日志表，与报表快照无关。
     */
    public function report()
    {
        $uid = $this->auth->id;
        $tab = $this->request->param('tab', 'day');
        $tab = $tab === 'month' ? 'month' : 'day';

        // 筛选参数（GET，刷新/分页时沿用）
        $filterMark = trim((string) $this->request->param('filter_mark', ''));
        $filterName = trim((string) $this->request->param('filter_name', ''));
        $period     = trim((string) $this->request->param('period', ''));

        if ($this->request->isAjax()) {
            $page  = $this->request->param('page/d', 1);
            $limit = $this->request->param('limit/d', 10);
            $result = CountReportService::queryReport($tab, [
                'uid'    => $uid,
                'name'   => $filterName,
                'mark'   => $filterMark,
                'period' => $period,
            ], $page, $limit);
            return json(['code' => 0, 'count' => $result['count'], 'data' => $result['data']]);
        }

        $today      = strtotime(date('Y-m-d'));
        $monthStart = strtotime(date('Y-m-01'));
        $user       = $this->auth->getUser();
        $todayCalls = GetapiLog::where('uid', $uid)->where('create_time', '>=', $today)->count();
        $monthCost  = GetapiLog::where('uid', $uid)->where('create_time', '>=', $monthStart)->sum('point_cost');
        $subCount   = GetapiAppProduct::where('uid', $uid)->where('audit_status', 1)->count();

        // 日期下拉：日=昨日起近 30 天，月=上月起近 12 个月；非法/空回落最新一期
        $periodOptions = CountReportService::periodOptions($tab);
        if (!in_array($period, $periodOptions, true)) {
            $period = $periodOptions[0];
        }

        // Theme.table 初始 URL：http_build_query 全量 urlencode，用户输入不会撞破 JS 字符串
        $tableUrl = '/getapi/console/report?' . http_build_query([
            'tab'         => $tab,
            'filter_name' => $filterName,
            'filter_mark' => $filterMark,
            'period'      => $period,
        ]);

        $seo = ['title' => '接口统计报表 - 开发者中心', 'keyword' => '', 'description' => ''];
        include_once ROOT_PATH . "application/inc.php";
        $this->assign([
            '_W' => $_W, '_G' => $_G, 'SEO' => $seo,
            'todayCalls'    => $todayCalls,
            'monthCost'     => $monthCost,
            'subCount'      => $subCount,
            'point'         => $user['point'] ?? 0,
            'tab'           => $tab,
            'filterMark'    => $filterMark,
            'filterName'    => $filterName,
            'period'        => $period,
            'periodOptions' => $periodOptions,
            'tableUrl'      => $tableUrl,
        ]);
        return $this->fetch('console/report');
    }

    /**
     * 调用记录
     */
    public function bills()
    {
        $uid   = $this->auth->id;
        $limit = $this->request->param('limit/d', 10);
        $page  = $this->request->param('page/d', 1);

        // 筛选参数
        $cxCode    = $this->request->param('cx_code', '');
        $cxKeyword = trim($this->request->param('cx_keyword', ''));

        // 基础查询条件
        $where = [['uid', '=', $uid]];
        if ($cxCode !== '') {
            if ($cxCode === 'success') {
                $where[] = ['code', '=', 0];
            } else {
                $where[] = ['code', '<>', 0];
            }
        }

        // 关键词搜索（接口名称/接口标识，跨表查询）
        if ($cxKeyword !== '') {
            $matchIds = GetapiProduct::where('name', 'like', '%' . $cxKeyword . '%')
                ->whereOr('jk_mark', 'like', '%' . $cxKeyword . '%')
                ->column('id');
            if (!empty($matchIds)) {
                $where[] = ['product_id', 'in', implode(',', $matchIds)];
            } else {
                $where[] = ['product_id', '=', 0];
            }
        }

        $total = GetapiLog::where($where)->count();
        $list  = GetapiLog::where($where)->order('id desc')
            ->page($page, $limit)->select();

        // 批量查询接口信息
        $productIds = [];
        foreach ($list as $row) { $productIds[] = $row['product_id']; }
        $productIds = array_unique($productIds);
        $productMap = [];
        if (!empty($productIds)) {
            $productMap = GetapiProduct::where('id', 'in', $productIds)
                ->column('name,jk_mark', 'id');
        }

        // 后付费账单：按 request_id 批量取回本用户的账单。列表页也必须带上：
        // 后付费是「先调用、后扣费」，流水刚写时 point_cost 必为 0，只看流水会把一笔
        // 将来要扣钱的调用显示成「免费」。本处不重算金额，只原样展示上游传来的应付额。
        $trackIds = [];
        foreach ($list as $row) {
            if (isset($row['price_mode']) && $row['price_mode'] === 'per_upstream_cost' && $row['request_id'] !== '') {
                $trackIds[] = $row['request_id'];
            }
        }
        $billMap = [];
        if (!empty($trackIds)) {
            $billMap = Db::name('getapi_postpaid_bill')
                ->where('uid', $uid)
                ->where('tracking_id', 'in', $trackIds)
                ->column('bill_no,tracking_id,settle_status,upstream_cost,markup_ratio,charge_amount,settle_way', 'tracking_id');
        }

        $rows = [];
        foreach ($list as $row) {
            $product = isset($productMap[$row['product_id']]) ? $productMap[$row['product_id']] : null;
            $rows[] = [
                'id'           => $row['id'],
                'product_id'   => $row['product_id'],
                'product_name' => $product ? $product['name'] : '未知接口',
                'jk_mark'      => $product ? $product['jk_mark'] : '-',
                'ip'           => $row['ip'],
                'point_cost'   => $row['point_cost'],
                'price_mode'   => isset($row['price_mode']) ? $row['price_mode'] : '',
                'usage'        => isset($row['usage']) ? $row['usage'] : '',
                'upstream_dosage' => isset($row['upstream_dosage']) ? $row['upstream_dosage'] : '',
                'request_id'   => isset($row['request_id']) ? $row['request_id'] : '',
                'upstream_request_id' => isset($row['upstream_request_id']) ? $row['upstream_request_id'] : '',
                'response_desc'=> isset($row['response_desc']) ? $row['response_desc'] : '',
                'params'       => isset($row['params']) ? $row['params'] : '',
                'source'       => isset($row['source']) ? $row['source'] : '',
                'point_status' => isset($row['point_status']) ? (int) $row['point_status'] : 0,
                'code'         => $row['code'],
                'latency_ms'   => $row['latency_ms'],
                'create_time'  => $row['create_time'],
                'postpaid_bill' => isset($billMap[$row['request_id']]) ? $billMap[$row['request_id']] : null,
            ];
        }

        // AJAX 请求返回 JSON（yznTable 数据接口）
        if ($this->request->isAjax()) {
            return json(['code' => 0, 'count' => $total, 'data' => $rows]);
        }

        $seo = ['title' => '调用记录 - 开发者中心', 'keyword' => '', 'description' => ''];
        include_once ROOT_PATH . "application/inc.php";
        $this->assign([
            '_W' => $_W, '_G' => $_G, 'SEO' => $seo,
            'cx_code'    => $cxCode,
            'cx_keyword' => $cxKeyword,
        ]);
        return $this->fetch('console/bills');
    }

    /**
     * 调用详情（弹窗页）
     */
    public function billDetail()
    {
        $uid = $this->auth->id;
        $id  = $this->request->param('id/d', 0);
        $row = GetapiLog::where('id', $id)->where('uid', $uid)->find();

        // 列表页「调用结果」点击弹层：按需返回入参/响应原文，避免列表接口全量携带长文本。
        // 与后台调用日志 detail 同口径（只读、按 uid 隔离，越权查他人流水拿不到数据）。
        $wantJson = $this->request->param('format', '') === 'json';
        if (!$row) {
            if ($wantJson) {
                return json(['code' => 0, 'msg' => '记录不存在']);
            }
            return $this->error('记录不存在');
        }
        if ($wantJson) {
            return json([
                'code' => 1,
                'msg'  => 'ok',
                'data' => [
                    'id'            => (int) $row['id'],
                    'code'          => (int) $row['code'],
                    'response_desc' => isset($row['response_desc']) ? (string) $row['response_desc'] : '',
                    'params'        => isset($row['params']) ? (string) $row['params'] : '',
                    'response_data' => isset($row['response_data']) ? (string) $row['response_data'] : '',
                    'request_id'    => isset($row['request_id']) ? (string) $row['request_id'] : '',
                    'create_time'   => (int) $row['create_time'],
                ],
            ]);
        }

        $product = GetapiProduct::where('id', $row['product_id'])->find();

        // 后付费扣费明细：把「这笔钱怎么算出来的」逐档摊开给用户看。
        // billing_items 是上游 cost_engine.make_item 产出的同一结构
        // （label/usage/unit_name/unit_price/amount），前台与账单通知用词因此不会分叉。
        // 只按 uid+tracking_id 双条件取，避免越权读到别人的账单。
        $postpaid     = null;
        $billingItems = [];
        if (isset($row['price_mode']) && $row['price_mode'] === 'per_upstream_cost' && $row['request_id'] !== '') {
            $postpaid = Db::name('getapi_postpaid_bill')
                ->where('uid', $uid)->where('tracking_id', $row['request_id'])->find();
            if ($postpaid) {
                $items = json_decode((string) $postpaid['billing_items'], true);
                if (is_array($items)) {
                    foreach ($items as $it) {
                        if (is_array($it)) {
                            $billingItems[] = $it;
                        }
                    }
                }
            }
        }

        $seo = ['title' => '调用详情 - 开发者中心', 'keyword' => '', 'description' => ''];
        include_once ROOT_PATH . "application/inc.php";
        $this->assign([
            '_W' => $_W, '_G' => $_G, 'SEO' => $seo,
            'log'          => $row,
            'product'      => $product,
            'postpaid'     => $postpaid,
            'billingItems' => $billingItems,
        ]);
        return $this->fetch('console/bill_detail');
    }

    /**
     * API安全 — 已合并到 /member/settings/appkey，301重定向
     */
    public function security()
    {
        $this->redirect('/member/settings/appkey', 301);
    }

    /**
     * 上游通道 - 百炼账单明细（Q4 方案B）
     * 面向用户的「按量后付费」账单列表：直接读本站 yzn_getapi_postpaid_bill
     * （只有 bailian_model 的 per_upstream_cost 接口会建这张账单），
     * 不重算金额、不改口径，charge_amount 就是实扣额。
     */
    public function bailianBills()
    {
        $uid     = $this->auth->id;
        $limit   = $this->request->param('limit/d', 10);
        $page    = $this->request->param('page/d', 1);
        $keyword = trim($this->request->param('cx_keyword', ''));

        $where = [['uid', '=', $uid]];
        if ($keyword !== '') {
            $marks = GetapiProduct::where('name', 'like', '%' . $keyword . '%')
                ->whereOr('jk_mark', 'like', '%' . $keyword . '%')
                ->column('jk_mark');
            if (!empty($marks)) {
                $where[] = ['jk_mark', 'in', $marks];
            } else {
                $where[] = ['jk_mark', '=', '__none__'];
            }
        }

        $total = Db::name('getapi_postpaid_bill')->where($where)->count();
        $list  = Db::name('getapi_postpaid_bill')->where($where)->order('id desc')
            ->page($page, $limit)->select();

        // 接口名回填：账单表只存 jk_mark，名称去产品表取（与调用记录页同口径）
        $marks = [];
        foreach ($list as $row) { $marks[] = $row['jk_mark']; }
        $nameMap = [];
        if ($marks) {
            $nameMap = Db::name('getapi_product')->whereIn('jk_mark', array_unique($marks))
                ->column('name', 'jk_mark');
        }

        $rows = [];
        foreach ($list as $row) {
            $rows[] = [
                'request_id'    => $row['tracking_id'],
                'bill_no'       => $row['bill_no'],
                'jk_mark'       => $row['jk_mark'],
                'product_name'  => isset($nameMap[$row['jk_mark']]) ? $nameMap[$row['jk_mark']] : '未知接口',
                'usage_text'    => $row['usage_text'],
                'charge_amount' => $row['charge_amount'],
                'settle_status' => $row['settle_status'],
                'settle_way'    => $row['settle_way'],
                'created_at'    => $row['created_at'],
                'settled_at'    => $row['settled_at'],
            ];
        }

        if ($this->request->isAjax()) {
            return json(['code' => 0, 'count' => $total, 'data' => $rows]);
        }

        $seo = ['title' => 'AI账单明细 - 开发者中心', 'keyword' => '', 'description' => ''];
        include_once ROOT_PATH . "application/inc.php";
        $this->assign(['_W' => $_W, '_G' => $_G, 'SEO' => $seo, 'cx_keyword' => $keyword]);
        return $this->fetch('console/bailian_bills');
    }

    /**
     * 百炼账单详情（弹窗）：逐档扣费明细 + 上游原始计量用量 usage_json 原文
     */
    public function bailianBillDetail()
    {
        $uid     = $this->auth->id;
        $billNo  = trim((string) $this->request->param('bill_no', ''));
        $row = Db::name('getapi_postpaid_bill')
            ->where('uid', $uid)->where('bill_no', $billNo)->find();
        if (!$row) {
            return $this->error('记录不存在');
        }
        $product = Db::name('getapi_product')->where('jk_mark', $row['jk_mark'])->find();

        $billingItems = [];
        $items = json_decode((string) $row['billing_items'], true);
        if (is_array($items)) {
            foreach ($items as $it) {
                if (is_array($it)) { $billingItems[] = $it; }
            }
        }
        $usageJson = [];
        $decoded = json_decode((string) $row['usage_json'], true);
        if (is_array($decoded)) { $usageJson = $decoded; }

        $seo = ['title' => 'AI账单详情 - 开发者中心', 'keyword' => '', 'description' => ''];
        include_once ROOT_PATH . "application/inc.php";
        $this->assign([
            '_W' => $_W, '_G' => $_G, 'SEO' => $seo,
            'bill'         => $row,
            'product'      => $product,
            'billingItems' => $billingItems,
            'usageJson'    => $usageJson,
            'usagePretty'  => json_encode($usageJson, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        ]);
        return $this->fetch('console/bailian_bill_detail');
    }

    /**
     * 异步任务列表（任务类接口台账：状态 / 失败原因 / 扣费与退款）
     * 列表刷新时对未终态任务最多同步 5 条最新结果（单次预算 4 秒，5 秒缓存防刷）。
     */
    public function tasks()
    {
        AsyncTaskService::ensureTable();
        $uid   = $this->auth->id;
        $limit = $this->request->param('limit/d', 20);
        $page  = $this->request->param('page/d', 1);

        $cxStatus  = (string) $this->request->param('cx_status', '');
        $cxKeyword = trim((string) $this->request->param('cx_keyword', ''));

        // 刷新时同步未终态任务结果（taskresult 写表 + 失败退款）
        $this->syncPendingTasks($uid);

        // 关键词：接口名称/接口标识跨表匹配 + 任务ID/序列号/请求追踪ID 直接模糊
        $matchMarks = [];
        if ($cxKeyword !== '') {
            $matchMarks = GetapiProduct::where('name', 'like', '%' . $cxKeyword . '%')
                ->whereOr('jk_mark', 'like', '%' . $cxKeyword . '%')
                ->column('jk_mark');
            $matchMarks[] = $cxKeyword;
            $matchMarks = array_values(array_unique($matchMarks));
        }

        $build = function () use ($uid, $cxStatus, $cxKeyword, $matchMarks) {
            $q = Db::name('getapi_async_tasks')->where('uid', $uid);
            if (in_array($cxStatus, ['not', 'processing', 'finish', 'fail'], true)) {
                $q->where('status', $cxStatus);
            }
            if ($cxKeyword !== '') {
                $like = '%' . $cxKeyword . '%';
                $q->where(function ($sub) use ($like, $matchMarks) {
                    $sub->where('task_id', 'like', $like)
                        ->whereOr('serialnumber', 'like', $like)
                        ->whereOr('tracking_id', 'like', $like)
                        ->whereOr('jk_mark', 'in', $matchMarks);
                });
            }
            return $q;
        };

        $total = $build()->count();
        $list  = $build()->order('id desc')->page($page, $limit)->select();

        $productIds = [];
        foreach ($list as $row) {
            if ((int) $row['product_id'] > 0) {
                $productIds[] = (int) $row['product_id'];
            }
        }
        $productMap = [];
        if (!empty($productIds)) {
            $productMap = Db::name('getapi_product')
                ->whereIn('id', array_values(array_unique($productIds)))
                ->column('name', 'id');
        }

        $rows = [];
        foreach ($list as $row) {
            $rows[] = [
                'id'            => (int) $row['id'],
                'task_id'       => isset($row['task_id']) ? (string) $row['task_id'] : '',
                'serialnumber'  => isset($row['serialnumber']) ? (string) $row['serialnumber'] : '',
                'jk_mark'       => (string) $row['jk_mark'],
                'product_name'  => isset($productMap[$row['product_id']]) ? $productMap[$row['product_id']] : '未知接口',
                'status'        => (string) $row['status'],
                'status_msg'    => (string) $row['status_msg'],
                'task_msg'      => (string) $row['task_msg'],
                'price_mode'    => (string) $row['price_mode'],
                'point_cost'    => (string) $row['point_cost'],
                'refund_status' => (int) $row['refund_status'],
                'refund_point'  => (string) $row['refund_point'],
                'tracking_id'   => (string) $row['tracking_id'],
                'start_time'    => (string) $row['start_time'],
                'end_time'      => isset($row['end_time']) ? (string) $row['end_time'] : '',
            ];
        }

        if ($this->request->isAjax()) {
            return json(['code' => 0, 'count' => $total, 'data' => $rows]);
        }

        $tableUrl = '/getapi/console/tasks?' . http_build_query([
            'cx_status'  => $cxStatus,
            'cx_keyword' => $cxKeyword,
        ]);
        $seo = ['title' => '异步任务 - 开发者中心', 'keyword' => '', 'description' => ''];
        include_once ROOT_PATH . "application/inc.php";
        $this->assign([
            '_W' => $_W, '_G' => $_G, 'SEO' => $seo,
            'cx_status'  => $cxStatus,
            'cx_keyword' => $cxKeyword,
            'tableUrl'   => $tableUrl,
        ]);
        return $this->fetch('console/tasks');
    }

    /**
     * 异步任务详情（弹窗页）
     */
    public function taskDetail()
    {
        AsyncTaskService::ensureTable();
        $uid = $this->auth->id;
        $id  = $this->request->param('id/d', 0);
        $row = Db::name('getapi_async_tasks')->where('id', $id)->where('uid', $uid)->find();
        if (!$row) {
            return $this->error('记录不存在');
        }
        $product = null;
        if ((int) $row['product_id'] > 0) {
            $product = Db::name('getapi_product')->where('id', (int) $row['product_id'])->find();
        }
        if (!$product && (string) $row['jk_mark'] !== '') {
            $product = Db::name('getapi_product')->where('jk_mark', (string) $row['jk_mark'])->find();
        }

        $returnsPretty = '';
        $rawReturns = isset($row['returns_data']) ? (string) $row['returns_data'] : '';
        if ($rawReturns !== '') {
            $decoded = json_decode($rawReturns, true);
            if (is_array($decoded)) {
                $encoded = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
                $returnsPretty = is_string($encoded) ? $encoded : $rawReturns;
            } else {
                $returnsPretty = $rawReturns;
            }
        }

        $seo = ['title' => '任务详情 - 开发者中心', 'keyword' => '', 'description' => ''];
        include_once ROOT_PATH . "application/inc.php";
        $this->assign([
            '_W' => $_W, '_G' => $_G, 'SEO' => $seo,
            'task'          => $row,
            'product'       => $product,
            'returnsPretty' => $returnsPretty,
        ]);
        return $this->fetch('console/task_detail');
    }

    /**
     * 同步当前用户未终态任务：直接调 taskresult 查询并写回台账（不产生用户扣费/调用日志）。
     * 5 秒缓存防频繁刷新；最多 5 条、总耗时预算 4 秒，单条异常不阻断。
     */
    protected function syncPendingTasks($uid)
    {
        $uid = (int) $uid;
        if ($uid <= 0) {
            return;
        }
        $cacheKey = 'gw:task_sync:' . $uid;
        try {
            if (Cache::get($cacheKey)) {
                return;
            }
            Cache::set($cacheKey, 1, 5);
        } catch (\Throwable $e) {
            // 缓存不可用不阻断同步
        }
        try {
            $taskIds = Db::name('getapi_async_tasks')
                ->where('uid', $uid)
                ->where('status', 'IN', ['not', 'processing'])
                ->whereNotNull('task_id')
                ->where('task_id', '<>', '')
                ->where('created_at', '>=', date('Y-m-d H:i:s', time() - 30 * 86400))
                ->order('id', 'desc')
                ->limit(5)
                ->column('task_id');
        } catch (\Throwable $e) {
            return;
        }
        if (empty($taskIds)) {
            return;
        }
        $plugin = PluginService::create('taskresult');
        $start = microtime(true);
        foreach ($taskIds as $taskId) {
            if (microtime(true) - $start >= 4) {
                break;
            }
            try {
                $resp = $plugin->invoke(['task_id' => (string) $taskId]);
                if (is_array($resp) && (int) ($resp['code'] ?? -1) === 0
                    && isset($resp['data']) && is_array($resp['data'])) {
                    if (!isset($resp['data']['task_id']) || $resp['data']['task_id'] === '') {
                        $resp['data']['task_id'] = (string) $taskId;
                    }
                    AsyncTaskService::applyResponse($uid, $resp['data']);
                }
            } catch (\Throwable $e) {
                \think\facade\Log::warning('console task sync error: uid=' . $uid
                    . ' task_id=' . $taskId . ' ' . $e->getMessage());
            }
        }
    }

    /**
     * 我的收藏
     */
    public function favorites()
    {
        $uid   = $this->auth->id;
        $limit = $this->request->param('limit/d', 10);
        $page  = $this->request->param('page/d', 1);

        $where = [['uid', '=', $uid], ['tid', 'like', 'getapi-%']];
        $total = Db::name('favorite')->where($where)->count();
        $list  = Db::name('favorite')->where($where)->order('id desc')
            ->page($page, $limit)->select();

        // 批量查询产品标识，用于前台构建新格式URL
        $productIds = [];
        foreach ($list as $row) {
            $parts = explode('-', $row['tid']);
            if (isset($parts[1])) $productIds[] = intval($parts[1]);
        }
        $markMap = [];
        if ($productIds) {
            $markMap = Db::name('getapi_product')->whereIn('id', array_unique($productIds))->column('jk_mark', 'id');
        }
        foreach ($list as $k => $row) {
            $parts = explode('-', $row['tid']);
            $pid = isset($parts[1]) ? intval($parts[1]) : 0;
            $list[$k]['jk_mark'] = isset($markMap[$pid]) ? $markMap[$pid] : '';
        }

        // AJAX 请求返回 JSON（yznTable 数据接口）
        if ($this->request->isAjax()) {
            return json(['code' => 0, 'count' => $total, 'data' => $list]);
        }

        $seo = ['title' => '我的收藏 - 开发者中心', 'keyword' => '', 'description' => ''];
        include_once ROOT_PATH . "application/inc.php";
        $this->assign(['_W' => $_W, '_G' => $_G, 'SEO' => $seo]);
        return $this->fetch('console/favorites');
    }

    /**
     * 删除接口（用户自行删除不需要的接口）
     */
    public function unsubscribe()
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式错误');
        }
        // CSRF 防护：校验 Referer 是否来自同域
        $referer = $this->request->header('referer', '');
        if ($referer && !self::isSameDomain($referer)) {
            $this->error('非法请求来源');
        }
        $uid = $this->auth->id;
        $id  = $this->request->post('id/d', 0);
        if ($id <= 0) {
            $this->error('参数错误');
        }
        $row = GetapiAppProduct::where('id', $id)->where('uid', $uid)->find();
        if (!$row) {
            $this->error('记录不存在或无权操作');
        }
        // 先取缓存键再删行：退订后若不清 gw:ap（已申请缓存 300s），
        // 最长 5 分钟内仍可调用并扣费，与后台 AppProduct 删除路径同口径即时失效
        $apCacheKey = 'gw:ap:' . $row['uid'] . ':' . $row['product_id'];
        $row->delete();
        Cache::rm($apCacheKey);
        $this->success('删除成功');
    }

    /**
     * 校验 URL 是否与当前站点同域
     */
    protected static function isSameDomain($url)
    {
        $host = request()->host();
        $parsed = parse_url($url);
        $refHost = isset($parsed['host']) ? $parsed['host'] : '';
        return strcasecmp($host, $refHost) === 0;
    }
}
