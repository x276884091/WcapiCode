<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | 客户服务 - 发票申请服务（订单占用校验、创建申请、v2 自动开票占位）
// +----------------------------------------------------------------------
namespace app\clientserve\service;

use think\Db;
use think\facade\Log;

class InvoiceService
{
    /**
     * 可开票订单事件范围（settings.invoice_order_events，默认 addmoney_pay,smrz_base）
     */
    public static function events()
    {
        $settings = TicketService::settings();
        $raw = isset($settings['invoice_order_events']) ? (string)$settings['invoice_order_events'] : '';
        $list = array_filter(array_map('trim', explode(',', $raw)), 'strlen');
        return $list ? array_values($list) : ['addmoney_pay', 'smrz_base'];
    }

    /**
     * 当前用户全部可开票候选订单（已支付 + 事件范围）
     */
    public static function eligibleOrders($uid)
    {
        $uid = (int)$uid;
        if ($uid <= 0) {
            return [];
        }
        return Db::name('xt_order')
            ->where('uid', $uid)
            ->where('status', 1)
            ->where('event', 'in', self::events())
            ->order('id', 'desc')
            ->select();
    }

    /**
     * 已被有效申请占用的订单 ID（status<>3 且 order_ids 非空；驳回释放）
     */
    public static function occupiedOrderIds($excludeId = 0)
    {
        $query = Db::name('clientserve_invoice')
            ->where('status', '<>', 3)
            ->where('order_ids', '<>', '');
        if ($excludeId > 0) {
            $query->where('id', '<>', (int)$excludeId);
        }
        $rows = $query->column('order_ids');
        $ids = [];
        foreach ($rows as $raw) {
            foreach (explode(',', (string)$raw) as $oid) {
                $oid = (int)trim($oid);
                if ($oid > 0) {
                    $ids[$oid] = true;
                }
            }
        }
        return array_keys($ids);
    }

    /**
     * 当前用户可选订单（已支付且未被占用）
     */
    public static function availableOrders($uid)
    {
        $occupied = array_flip(self::occupiedOrderIds());
        $list = [];
        foreach (self::eligibleOrders($uid) as $order) {
            if (isset($occupied[(int)$order['id']])) {
                continue;
            }
            $list[] = $order;
        }
        return $list;
    }

    /**
     * 校验所选订单：去重、未占用、归属当前用户、已支付、事件在范围；返回合计金额
     * @return array ['ok'=>bool,'msg'=>string,'orders'=>array,'amount'=>string]
     */
    public static function validateOrders($uid, $orderIds)
    {
        $orderIds = array_values(array_unique(array_filter(array_map('intval', (array)$orderIds))));
        if (empty($orderIds)) {
            return ['ok' => false, 'msg' => '请至少选择一个关联订单', 'orders' => [], 'amount' => '0.00'];
        }
        $occupied = array_flip(self::occupiedOrderIds());
        foreach ($orderIds as $oid) {
            if (isset($occupied[$oid])) {
                return ['ok' => false, 'msg' => '所选订单中有订单已被其他发票申请占用，请刷新页面重试', 'orders' => [], 'amount' => '0.00'];
            }
        }
        $orders = Db::name('xt_order')
            ->where('uid', (int)$uid)
            ->where('status', 1)
            ->where('event', 'in', self::events())
            ->where('id', 'in', $orderIds)
            ->select();
        if (count($orders) !== count($orderIds)) {
            return ['ok' => false, 'msg' => '所选订单不存在或当前状态不可开票', 'orders' => [], 'amount' => '0.00'];
        }
        $amount = 0;
        foreach ($orders as $order) {
            $amount += (float)$order['amount'];
        }
        return [
            'ok'     => true,
            'msg'    => '',
            'orders' => $orders,
            'amount' => number_format($amount, 2, '.', ''),
        ];
    }

    /**
     * 创建发票申请（事务内复查占用）
     * @param array $data email/invoice_type/title_type/invoice_title/tax_no/reg_addr/reg_tel/
     *                    bank_name/bank_account/order_ids(array)/remark/ip/user_agent
     * @return array ['ok'=>bool,'msg'=>string,'id'=>int,'amount'=>string]
     */
    public static function create($uid, $username, array $data)
    {
        Db::startTrans();
        try {
            $check = self::validateOrders($uid, isset($data['order_ids']) ? $data['order_ids'] : []);
            if (!$check['ok']) {
                Db::rollback();
                return ['ok' => false, 'msg' => $check['msg'], 'id' => 0, 'amount' => '0.00'];
            }
            $orderIds = array_values(array_unique(array_filter(array_map('intval', (array)$data['order_ids']))));
            $now = time();
            $row = [
                'uid'           => (int)$uid,
                'username'      => (string)$username,
                'email'         => (string)$data['email'],
                'status'        => 0,
                'invoice_type'  => (string)$data['invoice_type'],
                'title_type'    => (string)$data['title_type'],
                'invoice_title' => (string)$data['invoice_title'],
                'tax_no'        => (string)$data['tax_no'],
                'reg_addr'      => (string)$data['reg_addr'],
                'reg_tel'       => (string)$data['reg_tel'],
                'bank_name'     => (string)$data['bank_name'],
                'bank_account'  => (string)$data['bank_account'],
                'order_ids'     => implode(',', $orderIds),
                'amount'        => $check['amount'],
                'remark'        => (string)$data['remark'],
                'ip'            => (string)$data['ip'],
                'user_agent'    => (string)$data['user_agent'],
                'inputtime'     => $now,
                'updatetime'    => $now,
            ];
            $id = Db::name('clientserve_invoice')->insertGetId($row);
            if (!$id) {
                Db::rollback();
                return ['ok' => false, 'msg' => '提交失败，请稍后重试', 'id' => 0, 'amount' => '0.00'];
            }
            Db::commit();
            return ['ok' => true, 'msg' => '', 'id' => (int)$id, 'amount' => $check['amount']];
        } catch (\Exception $e) {
            Db::rollback();
            Log::error('[clientserve.InvoiceService.create] ' . $e->getMessage());
            return ['ok' => false, 'msg' => '提交失败，请稍后重试', 'id' => 0, 'amount' => '0.00'];
        }
    }

    /**
     * 自动开票入口（v1 人工登记占位，v2 在此对接第三方开票 API）
     * @return array ['mode'=>string,'message'=>string]
     */
    public static function autoIssue($row)
    {
        $settings = TicketService::settings();
        $mode = isset($settings['invoice_auto_mode']) ? (string)$settings['invoice_auto_mode'] : 'manual';
        if ($mode !== 'manual' && !empty($settings['invoice_api_url'])) {
            // v2：按 settings.invoice_api_* 调用第三方开票 API 并处理回执
            return ['mode' => $mode, 'message' => '自动开票接口暂未对接，请人工登记发票号码、开票日期并上传发票文件'];
        }
        return ['mode' => 'manual', 'message' => '当前为人工登记模式：请填写发票号码、开票日期并上传发票文件，完成后勾选发送通知'];
    }
}
