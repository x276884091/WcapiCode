<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 用户接口管理（后台）
// +----------------------------------------------------------------------
namespace app\getapi\controller;

use app\common\controller\Adminbase;
use app\getapi\model\GetapiAppProduct as AppProductModel;
use app\getapi\model\GetapiProduct;
use think\Db;
use think\exception\ValidateException;
use think\facade\Cache;

class AppProduct extends Adminbase
{
    protected function initialize()
    {
        parent::initialize();
        $this->modelClass    = new AppProductModel;
        $this->modelValidate = false;
    }

    /**
     * 列表（覆盖 index，JOIN 接口信息和会员账号）
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            // 解析搜索参数，排除虚拟列（非数据库字段）
            list($page, $limit, $where) = $this->buildTableParames(['account', 'product_name', 'jk_mark', 'call_count', 'expire_time']);

            $total = AppProductModel::where($where)->count();
            $list  = AppProductModel::where($where)->order('id desc')
                ->page($page, $limit)
                ->select();

            // 批量查询关联数据
            $productIds = [];
            $uids = [];
            foreach ($list as $row) {
                $productIds[] = $row['product_id'];
                $uids[] = $row['uid'];
            }
            $productIds = array_unique($productIds);
            $uids = array_unique($uids);

            $productMap = [];
            if (!empty($productIds)) {
                $productMap = GetapiProduct::where('id', 'in', $productIds)
                    ->column('name,jk_mark', 'id');
            }
            $memberMap = [];
            if (!empty($uids)) {
                $memberMap = Db::name('member')->where('id', 'in', $uids)
                    ->column('username,nickname', 'id');
            }

            // 批量查询累计调用次数（从日志表聚合）
            $callCountMap = [];
            if (!empty($uids) && !empty($productIds)) {
                $callCounts = Db::name('getapi_log')
                    ->field('uid, product_id, COUNT(*) as cnt')
                    ->where('uid', 'in', $uids)
                    ->where('product_id', 'in', $productIds)
                    ->group('uid,product_id')
                    ->select();
                foreach ($callCounts as $cc) {
                    $key = $cc['uid'] . '_' . $cc['product_id'];
                    $callCountMap[$key] = $cc['cnt'];
                }
            }

            $rows = [];
            foreach ($list as $row) {
                $product = isset($productMap[$row['product_id']]) ? $productMap[$row['product_id']] : null;
                $member  = isset($memberMap[$row['uid']]) ? $memberMap[$row['uid']] : null;
                $account = $member ? ($member['nickname'] ?: $member['username']) : '-';
                $ccKey   = $row['uid'] . '_' . $row['product_id'];
                $rows[] = [
                    'id'              => $row['id'],
                    'uid'             => $row['uid'],
                    'account'         => $account,
                    'product_name'    => $product ? $product['name'] : '未知接口',
                    'jk_mark'     => $product ? $product['jk_mark'] : '-',
                    'remaining_count' => $row['remaining_count'],
                    'call_count'      => isset($callCountMap[$ccKey]) ? (int) $callCountMap[$ccKey] : 0,
                    'audit_status'    => $row['audit_status'],
                    'audit_status_text' => $row['audit_status_text'],
                    'remark'          => $row['remark'],
                    'expire_time'     => $row['expire_time'] > 0 ? date('Y-m-d', $row['expire_time']) : '永久',
                ];
            }

            return json(['code' => 0, 'count' => $total, 'data' => $rows]);
        }
        return $this->fetch();
    }

    /**
     * 新增用户接口
     */
    public function add()
    {
        if ($this->request->isPost()) {
            $params = $this->request->post("row/a");
            if ($params) {
                // 校验 uid 存在
                $uid = isset($params['uid']) ? (int) $params['uid'] : 0;
                if ($uid <= 0) {
                    $this->error('请输入有效的用户ID');
                }
                $member = Db::name('member')->where('id', $uid)->find();
                if (!$member) {
                    $this->error('用户ID不存在');
                }

                // 校验接口存在
                $productId = isset($params['product_id']) ? (int) $params['product_id'] : 0;
                $product = GetapiProduct::where('id', $productId)->find();
                if (!$product) {
                    $this->error('接口不存在，请从下拉列表选择');
                }

                // 检查唯一性
                $exists = AppProductModel::where('uid', $uid)->where('product_id', $productId)->find();
                if ($exists) {
                    $this->error('该用户已申请此接口，请直接编辑');
                }

                $params['audit_status']    = isset($params['audit_status']) ? (int) $params['audit_status'] : 1;
                $params['remaining_count'] = isset($params['remaining_count']) ? max(0, (int) $params['remaining_count']) : 0;
                $params['remark']          = isset($params['remark']) ? trim($params['remark']) : '';

                try {
                    $result = $this->modelClass->allowField(true)->save($params);
                } catch (\Exception $e) {
                    $this->error($e->getMessage());
                }

                if ($result !== false) {
                    Cache::rm('gw:ap:' . $uid . ':' . $productId);
                    $this->success('新增成功');
                } else {
                    $this->error('新增失败');
                }
            }
            $this->error('参数不能为空');
        }

        // 传入接口列表供下拉选择
        $products = GetapiProduct::order('id asc')->column('name,jk_mark', 'id');
        $this->assign('products', $products);
        return $this->fetch();
    }

    /**
     * 编辑
     */
    public function edit()
    {
        $id  = $this->request->param('id/d', 0);
        $row = AppProductModel::get($id);
        if (!$row) {
            $this->error('记录不存在');
        }

        if ($this->request->isPost()) {
            $params = $this->request->post("row/a");
            if ($params) {
                $params['audit_status']    = isset($params['audit_status']) ? (int) $params['audit_status'] : $row['audit_status'];
                // remaining_count 不在编辑表单中提交，保持原值不变
                unset($params['remaining_count']);
                $params['remark']          = isset($params['remark']) ? trim($params['remark']) : '';

                try {
                    $result = $row->allowField(true)->save($params);
                } catch (\Exception $e) {
                    $this->error($e->getMessage());
                }

                if ($result !== false) {
                    Cache::rm('gw:ap:' . $row['uid'] . ':' . $row['product_id']);
                    $this->success('修改成功');
                } else {
                    $this->error('未更新任何行');
                }
            }
            $this->error('参数不能为空');
        }

        // 查询关联的接口名称和用户名
        $product = GetapiProduct::where('id', $row['product_id'])->find();
        $member  = Db::name('member')->where('id', $row['uid'])->find();
        // 查询累计调用次数
        $callCount = Db::name('getapi_log')
            ->where('uid', $row['uid'])
            ->where('product_id', $row['product_id'])
            ->count();
        $this->assign('product', $product ?: ['name' => '未知接口', 'jk_mark' => '-']);
        $this->assign('member', $member ?: ['nickname' => '-', 'username' => '-']);
        $this->assign('call_count', $callCount);
        $this->view->assign("data", $row);
        return $this->fetch();
    }

    /**
     * 充值/扣除剩余次数（AJAX 弹窗提交）
     */
    public function adjustRemaining()
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式错误');
        }

        $id       = $this->request->post('id/d', 0);
        $action   = $this->request->post('action', '');
        $quantity = $this->request->post('quantity/d', 0);

        if ($id <= 0 || !in_array($action, ['charge', 'deduct']) || $quantity <= 0) {
            $this->error('参数错误');
        }

        $row = AppProductModel::get($id);
        if (!$row) {
            $this->error('记录不存在');
        }

        $current = (int) $row['remaining_count'];
        if ($current < 0) {
            $current = 0;
        }
        if ($action === 'charge') {
            $newCount = $current + $quantity;
        } else {
            $newCount = $current - $quantity;
            if ($newCount < 0) {
                $this->error('扣除后不能为负数，当前剩余 ' . $current . ' 次');
            }
        }

        $row->save(['remaining_count' => $newCount]);
        Cache::rm('gw:ap:' . $row['uid'] . ':' . $row['product_id']);
        $this->success('操作成功，剩余次数：' . $newCount);
    }

    /**
     * 删除
     */
    public function del()
    {
        $ids = $this->request->param('ids/a', null);
        if (empty($ids)) {
            $this->error('参数错误！');
        }
        if (!is_array($ids)) {
            $ids = [$ids];
        }
        // 删除前清除缓存
        $rows = AppProductModel::where('id', 'in', $ids)->select();
        foreach ($rows as $r) {
            Cache::rm('gw:ap:' . $r['uid'] . ':' . $r['product_id']);
        }
        $count = AppProductModel::destroy($ids);
        if ($count) {
            $this->success('操作成功！');
        }
        $this->error('没有数据删除！');
    }


}
