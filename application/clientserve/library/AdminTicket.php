<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | 客户服务 - 后台工单受理基类（列表 / 处理工单 / 重发通知 / 删除）
// +----------------------------------------------------------------------
namespace app\clientserve\library;

use app\clientserve\service\InvoiceService;
use app\clientserve\service\NotifyService;
use app\clientserve\service\TicketService;
use app\common\controller\Adminbase;
use think\Db;

abstract class AdminTicket extends Adminbase
{
    /**
     * 工单类型：custom / feedback / invoice / cooperation（子类覆盖）
     * @var string
     */
    protected $type = '';

    /**
     * 业务表名（不含前缀，initialize 时由 $type 解析）
     * @var string
     */
    protected $table = '';

    protected function initialize()
    {
        parent::initialize();
        $this->table = TicketService::table($this->type);
    }

    /**
     * 列表：layui 表格 JSON（AJAX）+ 页面渲染
     */
    public function index()
    {
        $type = $this->type;
        if ($this->request->isAjax()) {
            $page  = max(1, (int)$this->request->param('page/d', 1));
            $limit = max(1, min(100, (int)$this->request->param('limit/d', 15)));

            $statusFilter = (string)$this->request->param('status', '');
            if (!in_array($statusFilter, ['0', '1', '2', '3'], true)) {
                $statusFilter = '';
            }
            $categoryField  = $type === 'invoice' ? 'invoice_type' : 'category';
            $categoryMap    = TicketService::categoryMap($type);
            $categoryFilter = trim((string)$this->request->param('category', ''));
            if ($categoryFilter === '' || !array_key_exists($categoryFilter, $categoryMap)) {
                $categoryFilter = '';
            }
            $keyword   = trim((string)$this->request->param('keyword', ''));
            $startTime = (int)strtotime(trim((string)$this->request->param('start_time', '')));
            $endTime   = (int)strtotime(trim((string)$this->request->param('end_time', '')));
            $table     = $this->table;

            $buildQuery = function () use ($table, $type, $statusFilter, $categoryField, $categoryFilter, $keyword, $startTime, $endTime) {
                $query = Db::name($table);
                if ($statusFilter !== '') {
                    $query->where('status', (int)$statusFilter);
                }
                if ($categoryFilter !== '') {
                    $query->where($categoryField, $categoryFilter);
                }
                if ($keyword !== '') {
                    $like = '%' . $keyword . '%';
                    if ($type === 'invoice') {
                        $fields = ['email', 'username', 'invoice_title', 'invoice_no'];
                    } elseif ($type === 'cooperation') {
                        $fields = ['email', 'phone', 'wechat', 'content'];
                    } elseif ($type === 'feedback') {
                        $fields = ['email', 'username', 'jk_mark', 'content'];
                    } else {
                        $fields = ['email', 'username', 'content'];
                    }
                    $query->where(function ($q) use ($fields, $like) {
                        foreach ($fields as $i => $field) {
                            if ($i === 0) {
                                $q->where($field, 'like', $like);
                            } else {
                                $q->whereOr($field, 'like', $like);
                            }
                        }
                    });
                }
                if ($startTime > 0) {
                    $query->where('inputtime', '>=', $startTime);
                }
                if ($endTime > 0) {
                    $query->where('inputtime', '<=', $endTime + 86399);
                }
                return $query;
            };

            $count = (int)$buildQuery()->count();
            $list  = $buildQuery()->order('id', 'desc')->page($page, $limit)->select();

            $rows = [];
            foreach ($list as $row) {
                $item = [
                    'id'               => (int)$row['id'],
                    'code'             => TicketService::code($type, $row['id']),
                    'email'            => TicketService::plain((string)$row['email']),
                    'username'         => trim((string)$row['username']) !== '' ? TicketService::plain((string)$row['username']) : '访客',
                    'category'         => TicketService::categoryText($type, TicketService::categoryValue($type, $row)),
                    'summary'          => TicketService::summary($type, $row),
                    'status'           => (int)$row['status'],
                    'inputtime_text'   => date('Y-m-d H:i:s', (int)$row['inputtime']),
                    'handle_time_text' => !empty($row['handle_time']) ? date('Y-m-d H:i:s', (int)$row['handle_time']) : '',
                ];
                if ($type === 'invoice') {
                    $item['invoice_title'] = TicketService::plain((string)$row['invoice_title']);
                    $item['amount']        = number_format((float)$row['amount'], 2, '.', '');
                    $item['invoice_no']    = TicketService::plain((string)$row['invoice_no']);
                } elseif ($type === 'cooperation') {
                    $item['phone']  = TicketService::plain((string)$row['phone']);
                    $item['wechat'] = TicketService::plain((string)$row['wechat']);
                } elseif ($type === 'feedback') {
                    $item['jk_mark'] = TicketService::plain((string)$row['jk_mark']);
                }
                $rows[] = $item;
            }
            return json(['code' => 0, 'count' => $count, 'data' => $rows]);
        }

        $this->assign([
            'type'            => $type,
            'typeName'        => TicketService::typeName($type),
            'categoryOptions' => TicketService::categoryMap($type),
        ]);
        return $this->fetch('common/ticket_index');
    }

    /**
     * 处理工单（GET 渲染只读工单信息 + 受理表单 / POST 保存并可选发送通知）
     */
    public function handle()
    {
        $type = $this->type;
        if ($this->request->isPost()) {
            $id  = (int)$this->request->param('id/d', 0);
            $row = $id > 0 ? Db::name($this->table)->where('id', $id)->find() : null;
            if (!$row) {
                $this->error('记录不存在');
            }
            $params = $this->request->post('row/a', []);
            $status = isset($params['status']) ? (int)$params['status'] : 0;
            if (!in_array($status, [1, 2, 3], true)) {
                $this->error('请选择受理状态');
            }
            $result = isset($params['result']) ? trim((string)$params['result']) : '';
            if ($result === '') {
                $this->error('请填写处理结果');
            }
            if (mb_strlen($result, 'UTF-8') > 2000) {
                $this->error('处理结果不能超过 2000 字');
            }
            $now = time();
            $update = [
                'status'      => $status,
                'result'      => htmlspecialchars($result, ENT_QUOTES, 'UTF-8'),
                'admin_id'    => (int)$this->auth->id,
                'admin_name'  => (string)$this->auth->username,
                'handle_time' => $now,
                'updatetime'  => $now,
            ];
            if ($type === 'invoice') {
                $invoiceNo   = isset($params['invoice_no']) ? trim((string)$params['invoice_no']) : '';
                $invoiceDate = isset($params['invoice_date']) ? trim((string)$params['invoice_date']) : '';
                $attachment  = isset($params['attachment']) ? trim((string)$params['attachment']) : '';
                if ($status === 2) {
                    if ($invoiceNo === '' || mb_strlen($invoiceNo, 'UTF-8') > 50) {
                        $this->error('已完成状态请填写发票号码（不超过 50 字）');
                    }
                    if ($invoiceDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $invoiceDate)) {
                        $this->error('已完成状态请填写正确的开票日期（YYYY-MM-DD）');
                    }
                }
                if ($invoiceNo !== '' && mb_strlen($invoiceNo, 'UTF-8') > 50) {
                    $this->error('发票号码不能超过 50 字');
                }
                if ($invoiceDate !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $invoiceDate) || strtotime($invoiceDate) === false)) {
                    $this->error('开票日期格式应为 YYYY-MM-DD');
                }
                if ($attachment !== '' && strpos($attachment, 'uploads/clientserve/invoice/') !== 0) {
                    $this->error('发票文件路径不合法，请重新上传');
                }
                $update['invoice_no']   = htmlspecialchars($invoiceNo, ENT_QUOTES, 'UTF-8');
                $update['invoice_date'] = $invoiceDate;
                $update['attachment']   = $attachment;
            }
            Db::name($this->table)->where('id', $id)->update($update);
            // 发票受理完成即视为已开发票：同步标记关联订单的发票申请状态
            if ($type === 'invoice' && $status === 2) {
                $orderIds = array_values(array_filter(array_map('intval', explode(',', (string)$row['order_ids']))));
                if (!empty($orderIds)) {
                    Db::name('xt_order')->where('id', 'in', $orderIds)->update(['invoice' => 1]);
                }
            }
            $fresh = Db::name($this->table)->where('id', $id)->find();
            if (!empty($params['notify']) && in_array($status, [2, 3], true) && $fresh) {
                NotifyService::handleResult($type, $fresh);
            }
            $this->success('受理已保存');
        }

        $row = $this->getRowOrFail();
        $assign = [
            'row'              => $row,
            'type'             => $type,
            'typeName'         => TicketService::typeName($type),
            'code'             => TicketService::code($type, $row['id']),
            'categoryText'     => TicketService::categoryText($type, TicketService::categoryValue($type, $row)),
            'statusText'       => TicketService::statusText($row['status']),
            'notifyStatusText' => TicketService::notifyStatusText($row['notify_status']),
            'autoIssueMsg'     => $type === 'invoice' ? InvoiceService::autoIssue($row)['message'] : '',
        ];
        if ($type === 'invoice') {
            $assign['invoiceTypeText'] = TicketService::invoiceTypeText($row['invoice_type']);
            $assign['titleTypeText']   = TicketService::titleTypeText($row['title_type']);
            $assign['orders']          = $this->invoiceOrders($row);
        } elseif ($type === 'feedback') {
            $assign['screenshots'] = $this->screenshotsOf(isset($row['screenshots']) ? $row['screenshots'] : '');
        } elseif ($type === 'custom' || $type === 'cooperation') {
            $assign['documentUrl'] = $this->documentUrlOf(isset($row['document']) ? $row['document'] : '');
        }
        $this->assign($assign);
        return $this->fetch('common/ticket_handle');
    }

    /**
     * 手动重发受理结果通知（仅已完成/已驳回）
     */
    public function notify()
    {
        $row = $this->getRowOrFail();
        if (!in_array((int)$row['status'], [2, 3], true)) {
            $this->error('仅有已完成或已驳回的记录可发送受理通知');
        }
        if (NotifyService::handleResult($this->type, $row)) {
            $this->success('通知已重新发送');
        }
        $this->error('通知发送失败，请检查联系邮箱及邮件队列任务是否正常');
    }

    /**
     * 删除（支持单条 ?ids=1 与批量 ids[]）
     */
    public function del()
    {
        $ids = $this->request->param('ids/a', []);
        $ids = array_values(array_filter(array_map('intval', (array)$ids)));
        if (empty($ids)) {
            $this->error('参数错误！');
        }
        Db::name($this->table)->where('id', 'in', $ids)->delete();
        $this->success('操作成功！');
    }

    /**
     * 按 id 取记录，不存在直接报错
     */
    protected function getRowOrFail()
    {
        $id  = (int)$this->request->param('id/d', 0);
        $row = $id > 0 ? Db::name($this->table)->where('id', $id)->find() : null;
        if (!$row) {
            $this->error('记录不存在');
        }
        return $row;
    }

    /**
     * 发票申请关联订单（后台详情展示）
     */
    protected function invoiceOrders($row)
    {
        $oids = array_values(array_filter(array_map('intval', explode(',', (string)$row['order_ids']))));
        if (empty($oids)) {
            return [];
        }
        $orderRows = Db::name('xt_order')
            ->where('id', 'in', $oids)
            ->field('id,out_trade_no,event,description,amount,inputtime')
            ->select();
        $eventMap = ['addmoney_pay' => '点数充值', 'smrz_base' => '实名认证', 'amount_pay' => '保证金充值'];
        $list = [];
        foreach ($orderRows as $order) {
            $event = (string)$order['event'];
            $list[] = [
                'id'             => (int)$order['id'],
                'out_trade_no'   => (string)$order['out_trade_no'],
                'event_text'     => isset($eventMap[$event]) ? $eventMap[$event] : $event,
                'description'    => (string)$order['description'],
                'amount'         => number_format((float)$order['amount'], 2, '.', ''),
                'inputtime_text' => !empty($order['inputtime']) ? date('Y-m-d H:i:s', (int)$order['inputtime']) : '',
            ];
        }
        return $list;
    }

    /**
     * 反馈截图（JSON 路径串）→ 后台展示列表，只保留本模块上传目录下真实存在的图片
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
            if (!is_file(ROOT_PATH . 'public' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path))) {
                continue;
            }
            $list[] = ['path' => $path, 'url' => ROOT_URL . $path];
        }
        return $list;
    }

    /**
     * 工单文档路径 → 可访问 URL（仅允许本模块对应类型上传目录下的文件）
     */
    protected function documentUrlOf($path)
    {
        $path = trim((string)$path);
        if ($path === '' || !$this->hasDocument() || strpos($path, 'uploads/clientserve/' . $this->type . '/') !== 0) {
            return '';
        }
        if (!is_file(ROOT_PATH . 'public' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path))) {
            return '';
        }
        return ROOT_URL . $path;
    }

    /**
     * 在线预览工单文档（接口定制需求文档 / 商务合作文档）：PDF 以 inline 输出，浏览器内直接查看，不触发下载
     */
    public function preview()
    {
        $row = $this->getRowOrFail();
        return download($this->documentPath($row), $this->documentName($row), false, 0, true);
    }

    /**
     * 下载工单文档（attachment 方式输出）
     */
    public function download()
    {
        $row = $this->getRowOrFail();
        return download($this->documentPath($row), $this->documentName($row));
    }

    /**
     * 当前工单类型是否有文档字段（仅接口定制 / 商务合作）
     */
    protected function hasDocument()
    {
        return in_array($this->type, ['custom', 'cooperation'], true);
    }

    /**
     * 文档绝对路径（仅允许 public/uploads/clientserve/{type} 下的文件）
     */
    protected function documentPath($row)
    {
        if (!$this->hasDocument()) {
            $this->error('该类型工单没有文档');
        }
        $path = isset($row['document']) ? trim((string)$row['document']) : '';
        if ($path === '') {
            $this->error('该申请未上传文档');
        }
        $publicDir = realpath(ROOT_PATH . 'public');
        if ($publicDir === false) {
            $this->error('文档不存在或已被清理');
        }
        $filePath = realpath(ROOT_PATH . 'public' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($path, '/')));
        $prefix   = $publicDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'clientserve' . DIRECTORY_SEPARATOR . $this->type . DIRECTORY_SEPARATOR;
        if ($filePath === false || strpos($filePath, $prefix) !== 0 || !is_file($filePath)) {
            $this->error('文档不存在或已被清理');
        }
        return $filePath;
    }

    /**
     * 文档输出文件名（带工单编号，便于下载后识别）
     */
    protected function documentName($row)
    {
        $path = isset($row['document']) ? trim((string)$row['document']) : '';
        $ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($ext !== 'pdf') {
            $ext = 'pdf';
        }
        return $this->type . '-' . TicketService::code($this->type, $row['id']) . '.' . $ext;
    }
}
