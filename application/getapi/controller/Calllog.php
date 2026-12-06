<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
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
                // 接口已被删除 / 不存在时只把名称回落为「-」，标识保留日志里的原始 jk_mark：
                // 一并覆盖成「-」会让整行看起来像一条空日志（名称与标识同时为空），
                // 无法看出到底是谁在调哪个不存在的接口
                if (isset($productMap[$pid])) {
                    $row['product_name'] = $productMap[$pid]['name'];
                    $row['jk_mark']      = $productMap[$pid]['jk_mark'];
                } else {
                    $row['product_name'] = '-';
                }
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
     * 并不扣费，要等 上游任务完成后回传账单通知（getapi/acceptnotice/cost）
     * 才按「上游实际成本 × 加价倍数」扣点。长音频转写 / 文生视频这类任务可能延后
     * 数分钟到数小时才回调。若在此期间清空日志，Acceptnotice 会因查不到流水而
     * 无法扣费 —— 这笔钱永久收不回来，通知方还会白重试 5 次（跨 31 小时）。
     * 所以所有 price_mode=per_upstream_cost 且 point_status=0 的流水一律保留，
     * 不再区分 code；失败调用同样可能已发生上游成本。未闭环 intent 也额外保护。
     */
    public function truncate()
    {
        // 先统计将保留多少条，用于给出可读的操作结果
        $keepQuery = LogModel::where('price_mode', Acceptnotice::COST_PRICE_MODE)
            ->where('point_status', 0);
        $keep = $keepQuery->count();

        $query = LogModel::where('1', '1');
        \app\getapi\service\PostpaidRetention::protectCallLogQuery($query);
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
        // 补充接口名称和标识（接口已删除时名称回落「-」，标识保留日志原值）
        $product = ProductModel::get($row['product_id']);
        $row['product_name'] = $product ? $product['name'] : '-';
        if ($product) {
            $row['jk_mark'] = $product['jk_mark'];
        }

        if ($this->request->isAjax()) {
            $this->success('success', '', $row);
        }
        $this->assign('data', $row);
        return $this->fetch();
    }
}
