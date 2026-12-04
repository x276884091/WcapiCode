<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 后付费账单（后台）
// |
// | 按量付费（per_upstream_cost）上游账单的后台视图：无论账单来自异步通知
// | （settle_way=notice）还是定时主动查账（settle_way=pull），settleV2 都会
// | 在 yzn_getapi_postpaid_bill 落一条账单，本页面即该表的只读账本视图。
// | 账单是对账与留存保护（PostpaidRetention）的凭据，删除属危险操作，
// | 故仅提供单行删除，不做批量清理。
// +----------------------------------------------------------------------
namespace app\getapi\controller;

use app\common\controller\Adminbase;
use app\getapi\model\GetapiPostpaidBill as BillModel;
use think\Db;

class Postpaidbill extends Adminbase
{
    protected function initialize()
    {
        parent::initialize();
        // buildTableParames 依赖 modelClass->getName() 推导表名，缺失会致命错误，必须赋值
        $this->modelClass = new BillModel;
    }

    public function index()
    {
        if ($this->request->isAjax()) {
            // account / product_name 为关联补全的虚拟列，不参与 SQL 条件
            list($page, $limit, $where) = $this->buildTableParames(['account', 'product_name']);
            $count = Db::name('getapi_postpaid_bill')->where($where)->count();
            $data  = Db::name('getapi_postpaid_bill')->where($where)
                ->order('id desc')->page($page, $limit)->select();

            // 批量补全接口名称与用户账号（账单表只存 jk_mark / uid）
            $jkMarks = [];
            $uids    = [];
            foreach ($data as $row) {
                if ($row['jk_mark'] !== '') { $jkMarks[] = $row['jk_mark']; }
                if ((int) $row['uid'] > 0)  { $uids[] = (int) $row['uid']; }
            }
            $productMap = [];
            if (!empty($jkMarks)) {
                $productMap = Db::name('getapi_product')
                    ->where('jk_mark', 'in', array_unique($jkMarks))
                    ->column('name', 'jk_mark');
            }
            $memberMap = [];
            if (!empty($uids)) {
                $memberMap = Db::name('member')
                    ->where('id', 'in', array_unique($uids))
                    ->column('username,nickname', 'id');
            }
            foreach ($data as &$row) {
                $row['product_name'] = isset($productMap[$row['jk_mark']]) ? $productMap[$row['jk_mark']] : '-';
                $member = isset($memberMap[$row['uid']]) ? $memberMap[$row['uid']] : null;
                $row['account'] = $member ? ($member['nickname'] ?: $member['username']) : '-';
            }
            unset($row);

            return json(["code" => 0, 'count' => $count, 'data' => $data]);
        }
        return $this->fetch();
    }

    public function detail()
    {
        $id  = $this->request->param('id/d', 0);
        $row = Db::name('getapi_postpaid_bill')->where('id', $id)->find();
        if (!$row) {
            $this->error('记录未找到');
        }
        $product = $row['jk_mark'] !== ''
            ? Db::name('getapi_product')->where('jk_mark', $row['jk_mark'])->find()
            : null;
        $row['product_name'] = $product ? $product['name'] : '-';
        $member = (int) $row['uid'] > 0
            ? Db::name('member')->where('id', (int) $row['uid'])->find()
            : null;
        $row['account'] = $member ? ($member['nickname'] ?: $member['username']) : '-';
        // 扣费明细 / 计量原文为 JSON 列，摊开成缩进 JSON 供人工核账
        $row['billing_items_pretty'] = $this->prettyJson($row['billing_items'] ?? '');
        $row['usage_json_pretty']    = $this->prettyJson($row['usage_json'] ?? '');

        if ($this->request->isAjax()) {
            $this->success('success', '', $row);
        }
        $this->assign('data', $row);
        return $this->fetch();
    }

    public function del()
    {
        // yznTable 单行删除传 ?ids=5（标量），批量传 ids[]=1&ids[]=2（数组），两种形态都要兼容
        $ids = $this->request->param('ids', null);
        if ($ids === null || $ids === '') {
            $this->error('请选择需要删除的账单！');
        }
        $ids = array_filter(array_map('intval', (array) $ids));
        if (empty($ids)) {
            $this->error('请选择需要删除的账单！');
        }
        $deleted = Db::name('getapi_postpaid_bill')->where('id', 'in', $ids)->delete();
        $this->success('已删除 ' . (int) $deleted . ' 条账单！');
    }

    /**
     * JSON 字段美化输出；非法 JSON 原样返回，空值返回占位符。
     */
    protected function prettyJson($value)
    {
        if ($value === null || $value === '' || $value === []) {
            return '-';
        }
        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        }
        $decoded = json_decode((string) $value, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return (string) $value;
        }
        return json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
}
