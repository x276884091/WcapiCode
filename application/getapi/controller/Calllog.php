<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 调用日志（后台）
// +----------------------------------------------------------------------
namespace app\getapi\controller;

use app\common\controller\Adminbase;
use app\getapi\model\GetapiLog as LogModel;
use app\getapi\model\GetapiProduct as ProductModel;

class Calllog extends Adminbase
{
    protected function initialize()
    {
        parent::initialize();
        $this->modelClass = new LogModel;
    }

    public function index()
    {
        if ($this->request->isAjax()) {
            list($page, $limit, $where) = $this->buildTableParames();
            $count = LogModel::where($where)->order('id desc')->count();
            $data  = LogModel::where($where)->order('id desc')->page($page, $limit)->select();

            // 构建产品 ID→名称/标识 映射
            $productMap = ProductModel::column('name,jk_mark', 'id');
            foreach ($data as &$row) {
                $pid = $row['product_id'];
                $row['product_name'] = isset($productMap[$pid]) ? $productMap[$pid]['name'] : '-';
                $row['jk_mark']  = isset($productMap[$pid]) ? $productMap[$pid]['jk_mark'] : '-';
            }
            unset($row);

            return json(["code" => 0, 'count' => $count, 'data' => $data]);
        }
        return $this->fetch();
    }

    /**
     * 清空全部调用日志（保留未结算的按量计费流水）
     *
     * 为什么不能无脑全删：price_mode='per_upstream_cost' 的产品，调用发生时网关
     * 并不扣费，要等 PythonCode 侧任务完成后回传账单通知（getapi/acceptnotice/cost）
     * 才按「上游实际成本 × 加价倍数」扣点。长音频转写 / 文生视频这类任务可能延后
     * 数分钟到数小时才回调。若在此期间清空日志，Acceptnotice 会因查不到流水而
     * 无法扣费 —— 这笔钱永久收不回来，通知方还会白重试 5 次（跨 31 小时）。
     * 所以「成功且未结算」的记录一律保留；结算完成（point_status=1）、或调用失败
     * （code<>0，零成本不会回传通知、永远等不到结算）后，即可正常清空，避免失败行无限累积。
     */
    public function truncate()
    {
        // 先统计将保留多少条，用于给出可读的操作结果
        $keep = LogModel::where('price_mode', Acceptnotice::COST_PRICE_MODE)
            ->where('point_status', 0)
            ->where('code', 0)
            ->count();

        $query = LogModel::where('1', '1');
        if ($keep > 0) {
            // 保留条件：按上游成本计费 且 尚未结算
            $query->where(function ($q) {
                $q->where('price_mode', '<>', Acceptnotice::COST_PRICE_MODE)
                    ->whereOr('point_status', 1)
                    ->whereOr('code', '<>', 0);
            });
        }
        $deleted = (int) $query->delete();

        if ($keep > 0) {
            $this->success('已删除 ' . $deleted . ' 条；另有 ' . $keep
                . ' 条「按上游成本计费」的流水尚未结算，已自动保留（等待账单通知，结算后可再次清空）');
        }
        $this->success('清空成功');
    }

    public function detail()
    {
        $id  = $this->request->param('id/d', 0);
        $row = LogModel::get($id);
        if (!$row) {
            $this->error('记录未找到');
        }
        // 补充接口名称和标识
        $product = ProductModel::get($row['product_id']);
        $row['product_name'] = $product ? $product['name'] : '-';
        $row['jk_mark']  = $product ? $product['jk_mark'] : '-';

        if ($this->request->isAjax()) {
            $this->success('success', '', $row);
        }
        $this->assign('data', $row);
        return $this->fetch();
    }
}
