<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | 客户服务 - 前台控制器（我的工单列表 / 四类表单提交 / 详情 / 发票下载）
// +----------------------------------------------------------------------
namespace app\clientserve\controller;

use app\clientserve\service\InvoiceProfileService;
use app\clientserve\service\InvoiceService;
use app\clientserve\service\NotifyService;
use app\clientserve\service\TicketService;
use app\member\controller\MemberBase;
use think\Db;

class Index extends MemberBase
{
    /**
     * 免登录方法：商务合作 / 问题反馈 / 接口定制提交页与附件上传（登录用户同样可访问，表单默认带出账号邮箱）
     * 其余方法（我的工单列表 / 详情 / 发票申请 / 开票信息等）仍需登录，未登录由 MemberBase 跳登录并回跳
     */
    protected $noNeedLogin = ['submitCooperation', 'submitFeedback', 'submitCustom', 'upload'];

    /**
     * 订单事件文案（xt_order.event）
     */
    protected function orderEventText($event)
    {
        $map = ['addmoney_pay' => '点数充值', 'smrz_base' => '实名认证', 'amount_pay' => '保证金充值'];
        $event = (string)$event;
        return isset($map[$event]) ? $map[$event] : $event;
    }

    /**
     * 组装可展示的订单行（系统字段做一次 HTML 转义，模板直接输出）
     */
    protected function formatOrderRow($order)
    {
        return [
            'id'             => isset($order['id']) ? (int)$order['id'] : 0,
            'out_trade_no'   => htmlspecialchars((string)(isset($order['out_trade_no']) ? $order['out_trade_no'] : ''), ENT_QUOTES, 'UTF-8'),
            'event_text'     => $this->orderEventText(isset($order['event']) ? $order['event'] : ''),
            'description'    => htmlspecialchars((string)(isset($order['description']) ? $order['description'] : ''), ENT_QUOTES, 'UTF-8'),
            'amount'         => number_format((float)(isset($order['amount']) ? $order['amount'] : 0), 2, '.', ''),
            'inputtime_text' => !empty($order['inputtime']) ? date('Y-m-d H:i:s', (int)$order['inputtime']) : '',
        ];
    }

    /**
     * 当前登录用户的用户名与邮箱（作为提交表单默认值）
     */
    protected function currentUserFields()
    {
        $user = $this->auth->getUser();
        $username = '';
        $email = '';
        if (is_object($user) || is_array($user)) {
            $username = isset($user['username']) ? (string)$user['username'] : '';
            $email = isset($user['email']) ? (string)$user['email'] : '';
        }
        return [$username, $email];
    }

    // ------------------------------------------------------------
    // 会员中心「我的工单」列表页
    // ------------------------------------------------------------

    public function custom()
    {
        return $this->renderList('custom');
    }

    public function feedback()
    {
        return $this->renderList('feedback');
    }

    public function invoice()
    {
        return $this->renderList('invoice');
    }

    /**
     * 列表统一渲染：AJAX 返回 Theme.table JSON，普通请求渲染列表模板
     */
    protected function renderList($type)
    {
        $uid = (int)$this->auth->id;
        $typeName = TicketService::typeName($type);
        $statusFilter = (string)$this->request->param('status', '');
        if (!in_array($statusFilter, ['0', '1', '2', '3'], true)) {
            $statusFilter = '';
        }

        if ($this->request->isAjax()) {
            $page = max(1, (int)$this->request->param('page/d', 1));
            $limit = max(1, min(100, (int)$this->request->param('limit/d', 10)));
            $buildQuery = function () use ($type, $uid, $statusFilter) {
                $query = Db::name(TicketService::table($type))->where('uid', $uid);
                if ($statusFilter !== '') {
                    $query->where('status', (int)$statusFilter);
                }
                return $query;
            };
            $total = (int)$buildQuery()->count();
            $list = $buildQuery()->order('id', 'desc')->page($page, $limit)->select();

            $rows = [];
            foreach ($list as $row) {
                $item = [
                    'id'               => (int)$row['id'],
                    'code'             => TicketService::code($type, $row['id']),
                    'category'         => TicketService::categoryText($type, TicketService::categoryValue($type, $row)),
                    'summary'          => TicketService::summary($type, $row),
                    'status'           => (int)$row['status'],
                    'inputtime_text'   => date('Y-m-d H:i:s', (int)$row['inputtime']),
                    'handle_time_text' => !empty($row['handle_time']) ? date('Y-m-d H:i:s', (int)$row['handle_time']) : '',
                ];
                if ($type === 'invoice') {
                    $item['invoice_title'] = TicketService::plain($row['invoice_title']);
                    $item['amount'] = number_format((float)$row['amount'], 2, '.', '');
                    $item['invoice_no'] = TicketService::plain((string)$row['invoice_no']);
                }
                $rows[] = $item;
            }
            return json(['code' => 0, 'count' => $total, 'data' => $rows]);
        }

        $seo = ['title' => $typeName . ' - 我的工单 - 会员中心', 'keyword' => '', 'description' => ''];
        include_once ROOT_PATH . "application/inc.php";
        $this->assign([
            '_W'           => $_W,
            '_G'           => $_G,
            'SEO'          => $seo,
            'type'         => $type,
            'typeName'     => $typeName,
            'statusFilter' => $statusFilter,
        ]);
        return $this->fetch($type . '/index');
    }

    // ------------------------------------------------------------
    // 前台附件上传（问题反馈截图 / 合作申请 PDF 文档）
    // ------------------------------------------------------------

    /**
     * 工单附件上传：kind=feedback 仅图片（单张≤5MB）、kind=cooperation / custom 仅 PDF（≤10MB）
     * 成功返回相对 public 的路径（随表单回传存库）与可直接访问的 URL（仅前端预览用）
     */
    public function upload()
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式错误');
        }
        $kind = (string)$this->request->param('kind', '');
        if (!in_array($kind, ['feedback', 'cooperation', 'custom'], true)) {
            $this->error('上传类型不正确');
        }
        $file = $this->request->file('file');
        if (!$file) {
            $this->error('请选择要上传的文件');
        }
        $ext = strtolower(pathinfo($file->getInfo('name'), PATHINFO_EXTENSION));
        if ($kind === 'feedback') {
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
                $this->error('截图仅支持 JPG/JPEG/PNG/GIF/WEBP 格式');
            }
            if ((int)$file->getSize() > 5 * 1024 * 1024) {
                $this->error('单张截图不能超过 5MB');
            }
            if (!@getimagesize($file->getPathname())) {
                $this->error('上传文件不是有效的图片');
            }
        } else {
            $label = $kind === 'custom' ? '需求文档' : '合作文档';
            if ($ext !== 'pdf') {
                $this->error($label . '仅支持 PDF 格式');
            }
            if ((int)$file->getSize() > 10 * 1024 * 1024) {
                $this->error($label . '不能超过 10MB');
            }
        }
        $folder  = 'uploads/clientserve/' . $kind . '/' . date('Ym');
        $saveDir = ROOT_PATH . 'public' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $folder) . DIRECTORY_SEPARATOR;
        if (!is_dir($saveDir) && !mkdir($saveDir, 0755, true)) {
            $this->error('上传目录创建失败，请检查 public/uploads 写权限');
        }
        $filename = date('YmdHis') . '_' . mt_rand(1000, 9999) . '.' . $ext;
        if (!$file->move($saveDir, $filename)) {
            $this->error($file->getError() ?: '文件保存失败');
        }
        $this->success('上传成功', null, [
            'path' => $folder . '/' . $filename,
            'url'  => ROOT_URL . $folder . '/' . $filename,
        ]);
    }

    /**
     * 提交的截图路径校验（只接受本模块上传目录下的图片），返回去重后的路径数组
     */
    protected function screenshotPaths($raw)
    {
        $paths = [];
        foreach ((array)$raw as $path) {
            $path = is_string($path) ? trim($path) : '';
            if ($path === '') {
                continue;
            }
            if (!preg_match('#^uploads/clientserve/feedback/\d{6}/[A-Za-z0-9_\-]+\.(?:jpg|jpeg|png|gif|webp)$#i', $path)) {
                $this->error('截图路径不合法，请重新上传截图');
            }
            if (!is_file(ROOT_PATH . 'public' . DS . str_replace('/', DS, $path))) {
                $this->error('截图文件已失效，请重新上传截图');
            }
            $paths[$path] = $path;
        }
        if (count($paths) > 6) {
            $this->error('截图最多上传 6 张');
        }
        return array_values($paths);
    }

    /**
     * 库里的截图 JSON → 展示列表（只保留真实存在、且在本模块上传目录下的图片）
     */
    protected function screenshotsOf($raw)
    {
        $list = [];
        $paths = json_decode((string)$raw, true);
        if (!is_array($paths)) {
            return $list;
        }
        foreach ($paths as $path) {
            $path = is_string($path) ? trim($path) : '';
            if ($path === '' || strpos($path, 'uploads/clientserve/feedback/') !== 0) {
                continue;
            }
            if (!is_file(ROOT_PATH . 'public' . DS . str_replace('/', DS, $path))) {
                continue;
            }
            $list[] = ['path' => $path, 'url' => ROOT_URL . $path];
        }
        return $list;
    }

    /**
     * 库里的需求文档路径 → 可访问 URL（只保留真实存在、且在本模块接口定制上传目录下的文件）
     */
    protected function documentUrlOf($path)
    {
        $path = trim((string)$path);
        if ($path === '' || strpos($path, 'uploads/clientserve/custom/') !== 0) {
            return '';
        }
        if (!is_file(ROOT_PATH . 'public' . DS . str_replace('/', DS, $path))) {
            return '';
        }
        return ROOT_URL . $path;
    }

    // ------------------------------------------------------------
    // 前台提交页：接口定制（免登录 / 登录用户均可提交，访客 uid 记 0）
    // ------------------------------------------------------------

    public function submitCustom()
    {
        $type = 'custom';
        if (!TicketService::isEnabled($type)) {
            $this->error('接口定制申请暂未开放', '/clientserve/custom');
        }
        $uid = (int)$this->auth->id;
        list($username, $defaultEmail) = $this->currentUserFields();

        if ($this->request->isPost()) {
            $category = trim((string)$this->request->post('category/s', ''));
            $refUrl   = trim((string)$this->request->post('ref_url/s', ''));
            $email    = trim((string)$this->request->post('email/s', ''));
            $document = trim((string)$this->request->post('document/s', ''));
            $content  = trim((string)$this->request->post('content/s', ''));

            if (!array_key_exists($category, TicketService::categoryMap($type))) {
                $this->error('请选择申请类别');
            }
            if ($refUrl !== '' && (!TicketService::isHttpUrl($refUrl) || mb_strlen($refUrl, 'UTF-8') > 255)) {
                $this->error('参考站外网址仅支持 http/https 链接且不超过 255 字');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->error('请填写正确的邮箱地址');
            }
            $contentLen = mb_strlen($content, 'UTF-8');
            if ($contentLen < 10 || $contentLen > 2000) {
                $this->error('详情描述需为 10~2000 字');
            }
            if ($document !== '' && (!preg_match('#^uploads/clientserve/custom/\d{6}/[A-Za-z0-9_\-]+\.pdf$#i', $document)
                || !is_file(ROOT_PATH . 'public' . DS . str_replace('/', DS, $document)))) {
                $this->error('需求文档已失效，请重新上传');
            }
            $ip = (string)$this->request->ip();
            if (!TicketService::checkRateLimit($type, $uid, $ip)) {
                $this->error('提交过于频繁，请稍后再试');
            }

            $now = time();
            $id = Db::name(TicketService::table($type))->insertGetId([
                'uid'        => $uid,
                'username'   => $username,
                'email'      => $email,
                'status'     => 0,
                'category'   => $category,
                'ref_url'    => $refUrl,
                'content'    => $content,
                // 需求文档：可为空，存相对 public 的 PDF 路径
                'document'   => $document,
                'ip'         => $ip,
                'user_agent' => TicketService::userAgent($this->request),
                'inputtime'  => $now,
                'updatetime' => $now,
            ]);
            if (!$id) {
                $this->error('提交失败，请稍后重试');
            }
            TicketService::markRateLimit($type, $uid, $ip);
            $row = Db::name(TicketService::table($type))->where('id', $id)->find();
            if ($row) {
                NotifyService::afterSubmit($type, $row);
            }
            if ($uid > 0) {
                $this->success('提交成功，可在「我的工单」中查看处理进度', '/clientserve/custom');
            }
            $this->success('提交成功，处理结果将通过邮件通知您', '/');
        }

        $seo = ['title' => '接口定制申请 - 客户服务', 'keyword' => '', 'description' => ''];
        include_once ROOT_PATH . "application/inc.php";
        $this->assign([
            '_W'           => $_W,
            '_G'           => $_G,
            'SEO'          => $seo,
            'defaultEmail' => $defaultEmail,
            'categoryMap'  => TicketService::categoryMap($type),
        ]);
        return $this->fetch('submit/custom');
    }

    // ------------------------------------------------------------
    // 前台提交页：问题反馈（免登录 / 登录用户均可提交，访客 uid 记 0）
    // ------------------------------------------------------------

    public function submitFeedback()
    {
        $type = 'feedback';
        if (!TicketService::isEnabled($type)) {
            $this->error('问题反馈暂未开放', '/clientserve/feedback');
        }
        $uid = (int)$this->auth->id;
        list($username, $defaultEmail) = $this->currentUserFields();

        if ($this->request->isPost()) {
            $category = trim((string)$this->request->post('category/s', ''));
            $jkMark   = trim((string)$this->request->post('jk_mark/s', ''));
            $pageUrl  = trim((string)$this->request->post('page_url/s', ''));
            $email    = trim((string)$this->request->post('email/s', ''));
            $content  = trim((string)$this->request->post('content/s', ''));

            if (!array_key_exists($category, TicketService::categoryMap($type))) {
                $this->error('请选择反馈类别');
            }
            if ($category === 'api' || $category === 'skill') {
                $pageUrl = '';
                if ($jkMark === '') {
                    $this->error($category === 'api' ? '请填写接口标识' : '请填写 skill 标识');
                }
                if (mb_strlen($jkMark, 'UTF-8') > 100) {
                    $this->error('标识长度不能超过 100 字');
                }
            } else {
                $jkMark = '';
                if ($pageUrl === '') {
                    $this->error('请填写页面 URL');
                }
                if (!TicketService::isHttpUrl($pageUrl) || mb_strlen($pageUrl, 'UTF-8') > 255) {
                    $this->error('页面 URL 仅支持 http/https 链接且不超过 255 字');
                }
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->error('请填写正确的邮箱地址');
            }
            $contentLen = mb_strlen($content, 'UTF-8');
            if ($contentLen < 10 || $contentLen > 2000) {
                $this->error('问题描述需为 10~2000 字');
            }
            // 截图：0~6 张，只认本模块上传目录下的图片（前端隐藏域 screenshots[] 回传路径）
            $screenshots = $this->screenshotPaths($this->request->post('screenshots/a', []));
            $ip = (string)$this->request->ip();
            if (!TicketService::checkRateLimit($type, $uid, $ip)) {
                $this->error('提交过于频繁，请稍后再试');
            }

            // 软校验：标识在对应库中不存在时仅提示不拦截
            $softNotice = '';
            if ($category === 'api') {
                $exists = Db::name('getapi_product')->where('jk_mark', $jkMark)->count();
                if (!$exists) {
                    $softNotice = '（提示：未匹配到对应接口标识，请确认填写是否正确）';
                }
            } elseif ($category === 'skill') {
                $exists = Db::name('skill_list')->where('mark', $jkMark)->count();
                if (!$exists) {
                    $softNotice = '（提示：未匹配到对应 skill 标识，请确认填写是否正确）';
                }
            }

            $now = time();
            $id = Db::name(TicketService::table($type))->insertGetId([
                'uid'         => $uid,
                'username'    => $username,
                'email'       => $email,
                'status'      => 0,
                'category'    => $category,
                'jk_mark'     => $jkMark,
                'page_url'    => $pageUrl,
                'content'     => $content,
                // 空字符串表示未上传截图，避免 text 列写 NULL
                'screenshots' => empty($screenshots) ? '' : json_encode($screenshots, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'ip'          => $ip,
                'user_agent'  => TicketService::userAgent($this->request),
                'inputtime'   => $now,
                'updatetime'  => $now,
            ]);
            if (!$id) {
                $this->error('提交失败，请稍后重试');
            }
            TicketService::markRateLimit($type, $uid, $ip);
            $row = Db::name(TicketService::table($type))->where('id', $id)->find();
            if ($row) {
                NotifyService::afterSubmit($type, $row);
            }
            if ($uid > 0) {
                $this->success('提交成功，可在「我的工单」中查看处理进度' . $softNotice, '/clientserve/feedback');
            }
            $this->success('提交成功，处理结果将通过邮件通知您' . $softNotice, '/');
        }

        $seo = ['title' => '问题反馈 - 客户服务', 'keyword' => '', 'description' => ''];
        include_once ROOT_PATH . "application/inc.php";
        $this->assign([
            '_W'           => $_W,
            '_G'           => $_G,
            'SEO'          => $seo,
            'defaultEmail' => $defaultEmail,
            'categoryMap'  => TicketService::categoryMap($type),
        ]);
        return $this->fetch('submit/feedback');
    }

    // ------------------------------------------------------------
    // 前台提交页：发票申请（需登录）
    // ------------------------------------------------------------

    public function submitInvoice()
    {
        $type = 'invoice';
        if (!TicketService::isEnabled($type)) {
            $this->error('发票申请暂未开放', '/clientserve/invoice');
        }
        $uid = (int)$this->auth->id;
        list($username, $defaultEmail) = $this->currentUserFields();

        if ($this->request->isPost()) {
            $invoiceType = trim((string)$this->request->post('invoice_type/s', ''));
            $profileId   = (int)$this->request->post('profile_id/d', 0);
            $remark      = trim((string)$this->request->post('remark/s', ''));
            $email       = trim((string)$this->request->post('email/s', ''));
            $orderIds    = $this->request->post('order_ids/a', []);

            if (!in_array($invoiceType, ['normal', 'special'], true)) {
                $this->error('请选择发票类型');
            }
            if ($profileId <= 0) {
                $this->error('请选择开票信息（如未设置请先添加开票信息）', '/clientserve/profile?guide=invoice');
            }
            $profile = InvoiceProfileService::findOwn($uid, $profileId);
            if (!$profile) {
                $this->error('所选开票信息不存在，请重新选择或先添加开票信息', '/clientserve/profile?guide=invoice');
            }
            $titleType    = (string)$profile['title_type'];
            $invoiceTitle = trim((string)$profile['title_name']);
            $taxNo        = trim((string)$profile['tax_no']);
            $regAddr      = trim((string)$profile['reg_addr']);
            $regTel       = trim((string)$profile['reg_tel']);
            $bankName     = trim((string)$profile['bank_name']);
            $bankAccount  = trim((string)$profile['bank_account']);
            if (!in_array($titleType, ['personal', 'company'], true) || $invoiceTitle === '') {
                $this->error('所选开票信息不完整，请先完善开票信息', '/clientserve/profile');
            }
            if ($invoiceType === 'special') {
                if ($titleType !== 'company') {
                    $this->error('专用发票需选择企业主体的开票信息', '/clientserve/profile');
                }
                if ($taxNo === '' || $regAddr === '' || $regTel === '' || $bankName === '' || $bankAccount === '') {
                    $this->error('专用发票的开票信息需完整填写纳税人识别号、注册地址、注册电话、开户银行与银行账号，请先完善开票信息', '/clientserve/profile');
                }
            }
            if (mb_strlen($remark, 'UTF-8') > 255) {
                $this->error('备注不能超过 255 字');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->error('请填写正确的邮箱地址');
            }
            $ip = (string)$this->request->ip();
            if (!TicketService::checkRateLimit($type, $uid, $ip)) {
                $this->error('提交过于频繁，请稍后再试');
            }

            $res = InvoiceService::create($uid, $username, [
                'email'         => $email,
                'invoice_type'  => $invoiceType,
                'title_type'    => $titleType,
                'invoice_title' => $invoiceTitle,
                'tax_no'        => $taxNo,
                'reg_addr'      => $regAddr,
                'reg_tel'       => $regTel,
                'bank_name'     => $bankName,
                'bank_account'  => $bankAccount,
                'order_ids'     => $orderIds,
                'remark'        => $remark,
                'ip'            => $ip,
                'user_agent'    => TicketService::userAgent($this->request),
            ]);
            if (empty($res['ok'])) {
                $this->error($res['msg']);
            }
            TicketService::markRateLimit($type, $uid, $ip);
            $row = Db::name(TicketService::table($type))->where('id', (int)$res['id'])->find();
            if ($row) {
                NotifyService::afterSubmit($type, $row);
            }
            $this->success('发票申请已提交，可在「我的工单」中查看处理进度', '/clientserve/invoice');
        }

        // 未设置开票信息时引导先去「开票信息设置」
        $profiles = [];
        foreach (InvoiceProfileService::listByUid($uid) as $profile) {
            $profiles[] = [
                'id'              => (int)$profile['id'],
                'title_type'      => (string)$profile['title_type'],
                'title_type_text' => InvoiceProfileService::titleTypeText($profile['title_type']),
                'title_name'      => (string)$profile['title_name'],
            ];
        }
        if (empty($profiles)) {
            return $this->redirect('/clientserve/profile?guide=invoice');
        }

        $orders = [];
        foreach (InvoiceService::availableOrders($uid) as $order) {
            $orders[] = $this->formatOrderRow($order);
        }
        $seo = ['title' => '发票申请 - 客户服务', 'keyword' => '', 'description' => ''];
        include_once ROOT_PATH . "application/inc.php";
        $this->assign([
            '_W'           => $_W,
            '_G'           => $_G,
            'SEO'          => $seo,
            'profiles'     => $profiles,
            'orders'       => $orders,
            'settings'     => TicketService::settings(),
            'defaultEmail' => $defaultEmail,
            'categoryMap'  => TicketService::categoryMap($type),
        ]);
        return $this->fetch('submit/invoice');
    }

    // ------------------------------------------------------------
    // 会员中心「开票信息设置」（多条开票信息 CRUD）
    // ------------------------------------------------------------

    /**
     * 开票信息列表：AJAX 返回 Theme.table JSON，普通请求渲染列表模板
     */
    public function profile()
    {
        $uid = (int)$this->auth->id;
        if ($this->request->isAjax()) {
            $rows = [];
            foreach (InvoiceProfileService::listByUid($uid) as $row) {
                $isCompany = ((string)$row['title_type'] === 'company');
                $rows[] = [
                    'id'              => (int)$row['id'],
                    'title_type'      => (string)$row['title_type'],
                    'title_type_text' => InvoiceProfileService::titleTypeText($row['title_type']),
                    'title_name'      => TicketService::plain($row['title_name']),
                    'tax_no'          => $isCompany ? TicketService::plain($row['tax_no']) : '-',
                    'reg_addr'        => $isCompany ? TicketService::plain($row['reg_addr']) : '-',
                    'reg_tel'         => $isCompany ? TicketService::plain($row['reg_tel']) : '-',
                    'bank_name'       => $isCompany ? TicketService::plain($row['bank_name']) : '-',
                    'bank_account'    => $isCompany ? TicketService::plain($row['bank_account']) : '-',
                    'updatetime_text' => !empty($row['updatetime']) ? date('Y-m-d H:i:s', (int)$row['updatetime']) : '',
                ];
            }
            return json(['code' => 0, 'count' => count($rows), 'data' => $rows]);
        }

        $guide = (string)$this->request->param('guide', '');
        $seo = ['title' => '开票信息设置 - 我的工单 - 会员中心', 'keyword' => '', 'description' => ''];
        include_once ROOT_PATH . "application/inc.php";
        $this->assign([
            '_W'    => $_W,
            '_G'    => $_G,
            'SEO'   => $seo,
            'guide' => $guide === 'invoice' ? 'invoice' : '',
        ]);
        return $this->fetch('profile/index');
    }

    /**
     * 新增 / 编辑开票信息表单（data-open 弹层 iframe 加载）
     */
    public function profileForm()
    {
        $uid = (int)$this->auth->id;
        $id  = (int)$this->request->param('id/d', 0);
        $isEdit = false;
        $row = [
            'id'           => 0,
            'title_type'   => 'personal',
            'title_name'   => '',
            'tax_no'       => '',
            'reg_addr'     => '',
            'reg_tel'      => '',
            'bank_name'    => '',
            'bank_account' => '',
        ];
        if ($id > 0) {
            $found = InvoiceProfileService::findOwn($uid, $id);
            if (!$found) {
                $this->error('开票信息不存在', '/clientserve/profile');
            }
            $row = [
                'id'           => (int)$found['id'],
                'title_type'   => (string)$found['title_type'],
                'title_name'   => (string)$found['title_name'],
                'tax_no'       => (string)$found['tax_no'],
                'reg_addr'     => (string)$found['reg_addr'],
                'reg_tel'      => (string)$found['reg_tel'],
                'bank_name'    => (string)$found['bank_name'],
                'bank_account' => (string)$found['bank_account'],
            ];
            $isEdit = true;
        }
        $seo = ['title' => ($isEdit ? '编辑开票信息' : '新增开票信息') . ' - 会员中心', 'keyword' => '', 'description' => ''];
        include_once ROOT_PATH . "application/inc.php";
        $this->assign([
            '_W'     => $_W,
            '_G'     => $_G,
            'SEO'    => $seo,
            'row'    => $row,
            'isEdit' => $isEdit,
        ]);
        return $this->fetch('profile/form');
    }

    /**
     * 保存开票信息（POST，新增 / 编辑）
     */
    public function profileSave()
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式错误', '/clientserve/profile');
        }
        $uid = (int)$this->auth->id;
        $id  = (int)$this->request->post('id/d', 0);
        $input = [
            'title_type'   => trim((string)$this->request->post('title_type/s', '')),
            'title_name'   => trim((string)$this->request->post('title_name/s', '')),
            'tax_no'       => trim((string)$this->request->post('tax_no/s', '')),
            'reg_addr'     => trim((string)$this->request->post('reg_addr/s', '')),
            'reg_tel'      => trim((string)$this->request->post('reg_tel/s', '')),
            'bank_name'    => trim((string)$this->request->post('bank_name/s', '')),
            'bank_account' => trim((string)$this->request->post('bank_account/s', '')),
        ];
        $res = InvoiceProfileService::save($uid, $id, $input);
        if (empty($res['ok'])) {
            $this->error($res['msg']);
        }
        $this->success($res['msg'], '/clientserve/profile');
    }

    /**
     * 删除开票信息（POST）
     */
    public function profileDelete()
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式错误');
        }
        $uid = (int)$this->auth->id;
        $id  = (int)$this->request->post('id/d', 0);
        $res = InvoiceProfileService::delete($uid, $id);
        if (empty($res['ok'])) {
            $this->error($res['msg']);
        }
        $this->success($res['msg']);
    }

    // ------------------------------------------------------------
    // 前台提交页：商务合作（免登录）
    // ------------------------------------------------------------

    public function submitCooperation()
    {
        $type = 'cooperation';
        $settings = TicketService::settings();
        if (!TicketService::isEnabled($type)) {
            $this->error('商务合作申请暂未开放', '/about/contact');
        }

        if ($this->request->isPost()) {
            $category = trim((string)$this->request->post('category/s', ''));
            $email    = trim((string)$this->request->post('email/s', ''));
            $phone    = trim((string)$this->request->post('phone/s', ''));
            $wechat   = trim((string)$this->request->post('wechat/s', ''));
            $document = trim((string)$this->request->post('document/s', ''));
            $content  = trim((string)$this->request->post('content/s', ''));

            if (!array_key_exists($category, TicketService::categoryMap($type))) {
                $this->error('请选择合作类别');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->error('请填写正确的邮箱地址');
            }
            // 手机号、微信号均为选填：留空跳过格式校验，填了才校验
            if ($phone !== '' && !preg_match('/^1[3-9]\d{9}$/', $phone)) {
                $this->error('手机号格式不正确（可不填，填写需为 11 位手机号）');
            }
            $wechatLen = mb_strlen($wechat, 'UTF-8');
            if ($wechat !== '' && ($wechatLen < 2 || $wechatLen > 50)) {
                $this->error('微信号需为 2~50 字（可不填）');
            }
            if ($document !== '' && (!preg_match('#^uploads/clientserve/cooperation/\d{6}/[A-Za-z0-9_\-]+\.pdf$#i', $document)
                || !is_file(ROOT_PATH . 'public' . DS . str_replace('/', DS, $document)))) {
                $this->error('合作文档已失效，请重新上传');
            }
            $contentLen = mb_strlen($content, 'UTF-8');
            if ($contentLen < 10 || $contentLen > 2000) {
                $this->error('合作留言需为 10~2000 字');
            }
            if (!empty($settings['cooperation_captcha_enable']) && !captcha_check((string)$this->request->post('verify/s', ''))) {
                $this->error('验证码输入错误！');
            }
            $ip = (string)$this->request->ip();
            if (!TicketService::checkRateLimit($type, 0, $ip)) {
                $this->error('提交过于频繁，请稍后再试');
            }

            $now = time();
            $id = Db::name(TicketService::table($type))->insertGetId([
                'uid'        => 0,
                'username'   => '',
                'email'      => $email,
                'status'     => 0,
                'category'   => $category,
                'phone'      => $phone,
                'wechat'     => $wechat,
                'content'    => $content,
                // 合作文档：可为空，存相对 public 的 PDF 路径
                'document'   => $document,
                'ip'         => $ip,
                'user_agent' => TicketService::userAgent($this->request),
                'inputtime'  => $now,
                'updatetime' => $now,
            ]);
            if (!$id) {
                $this->error('提交失败，请稍后重试');
            }
            TicketService::markRateLimit($type, 0, $ip);
            $row = Db::name(TicketService::table($type))->where('id', $id)->find();
            if ($row) {
                NotifyService::afterSubmit($type, $row);
            }
            $this->success('提交成功，我们会尽快与您联系', '/clientserve/submit/cooperation?done=1');
        }

        $done = (int)$this->request->get('done/d', 0) === 1 ? 1 : 0;
        $seo = ['title' => '合作申请 - 客户服务', 'keyword' => '', 'description' => ''];
        include_once ROOT_PATH . "application/inc.php";
        $this->assign([
            '_W'          => $_W,
            '_G'          => $_G,
            'SEO'         => $seo,
            'done'        => $done,
            'settings'    => $settings,
            'categoryMap' => TicketService::categoryMap($type),
        ]);
        return $this->fetch('submit/cooperation');
    }

    // ------------------------------------------------------------
    // 独立详情页（data-open 弹层 iframe 加载；uid 越权按 404 处理）
    // ------------------------------------------------------------

    public function detail($type = 'custom')
    {
        if (!in_array($type, ['custom', 'feedback', 'invoice'], true)) {
            $this->error404('申请记录不存在');
        }
        $uid = (int)$this->auth->id;
        $id = (int)$this->request->param('id/d', 0);
        $row = Db::name(TicketService::table($type))->where('id', $id)->where('uid', $uid)->find();
        if (!$row) {
            $this->error404('申请记录不存在');
        }

        $orders = [];
        if ($type === 'invoice') {
            $oids = array_values(array_filter(array_map('intval', explode(',', (string)$row['order_ids']))));
            if (!empty($oids)) {
                $orderRows = Db::name('xt_order')
                    ->where('uid', $uid)
                    ->where('id', 'in', $oids)
                    ->field('id,out_trade_no,event,description,amount,inputtime')
                    ->select();
                foreach ($orderRows as $order) {
                    $orders[] = $this->formatOrderRow($order);
                }
            }
        }

        $typeName = TicketService::typeName($type);
        $seo = ['title' => $typeName . '详情 - 我的工单 - 会员中心', 'keyword' => '', 'description' => ''];
        include_once ROOT_PATH . "application/inc.php";
        $assign = [
            '_W'               => $_W,
            '_G'               => $_G,
            'SEO'              => $seo,
            'type'             => $type,
            'typeName'         => $typeName,
            'row'              => $row,
            'code'             => TicketService::code($type, $row['id']),
            'categoryText'     => TicketService::categoryText($type, TicketService::categoryValue($type, $row)),
            'statusText'       => TicketService::statusText($row['status']),
            'notifyStatusText' => TicketService::notifyStatusText($row['notify_status']),
        ];
        if ($type === 'custom') {
            $assign['documentUrl'] = $this->documentUrlOf(isset($row['document']) ? $row['document'] : '');
        }
        if ($type === 'feedback') {
            $assign['screenshots'] = $this->screenshotsOf(isset($row['screenshots']) ? $row['screenshots'] : '');
        }
        if ($type === 'invoice') {
            $assign['invoiceTypeText'] = TicketService::invoiceTypeText($row['invoice_type']);
            $assign['titleTypeText'] = TicketService::titleTypeText($row['title_type']);
            $assign['orders'] = $orders;
        }
        $this->assign($assign);
        return $this->fetch('detail/' . $type);
    }

    // ------------------------------------------------------------
    // 发票文件下载（需登录 + uid 校验 + public 目录逃逸防护）
    // ------------------------------------------------------------

    public function invoiceFile()
    {
        $uid = (int)$this->auth->id;
        $id = (int)$this->request->param('id/d', 0);
        $row = Db::name(TicketService::table('invoice'))->where('id', $id)->where('uid', $uid)->find();
        $attachment = ($row && isset($row['attachment'])) ? (string)$row['attachment'] : '';
        if ($attachment === '') {
            $this->error404('发票文件不存在');
        }
        $publicRoot = realpath(ROOT_PATH . 'public');
        $file = realpath(ROOT_PATH . 'public' . DS . str_replace('/', DS, ltrim($attachment, '/')));
        if (!$publicRoot || !$file || strpos($file, $publicRoot) !== 0 || !is_file($file)) {
            $this->error404('发票文件不存在');
        }
        return download($file, 'invoice-' . TicketService::code('invoice', $row['id']));
    }
}
