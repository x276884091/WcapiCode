<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 接口管理（后台）
// +----------------------------------------------------------------------
namespace app\getapi\controller;

use app\common\controller\Adminbase;
use app\getapi\model\GetapiProduct as ProductModel;
use app\getapi\model\GetapiCategory;
use app\getapi\service\GatewayService;
use think\exception\ValidateException;

class Product extends Adminbase
{
    protected function initialize()
    {
        parent::initialize();
        $this->modelClass    = new ProductModel;
        $this->modelValidate = true;
    }

    /**
     * 重写列表方法：追加分类名称
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            if ($this->request->request('keyField')) {
                return $this->selectpage();
            }
            list($page, $limit, $where) = $this->buildTableParames();
            $order = $this->request->param("order/s", "DESC");
            $sort  = $this->request->param("sort", !empty($this->modelClass) && $this->modelClass->getPk() ? $this->modelClass->getPk() : 'id');

            // 筛选条件：接口分类 / 状态 / 关键词（名称或标识）
            $categoryId = $this->request->get('category_id', '');
            if ($categoryId !== '') {
                $where[] = ['category_id', '=', intval($categoryId)];
            }
            $status = $this->request->get('status', '');
            if ($status !== '' && $status !== '-1') {
                $where[] = ['status', '=', intval($status)];
            }
            $keyword = trim((string) $this->request->get('keyword', ''));
            if ($keyword !== '') {
                $where[] = function ($query) use ($keyword) {
                    $query->whereOr('name', 'like', "%{$keyword}%")
                          ->whereOr('jk_mark', 'like', "%{$keyword}%");
                };
            }
            // 筛选条件：计费模式
            $priceMode = trim((string) $this->request->get('price_mode', ''));
            if ($priceMode !== '') {
                $where[] = ['price_mode', '=', $priceMode];
            }

            $count = $this->modelClass->where($where)->order($sort, $order)->count();
            $list  = $this->modelClass->where($where)->order($sort, $order)->page($page, $limit)->select();

            // 构建分类 id→名称映射
            $categoryMap = GetapiCategory::column('name', 'id');
            foreach ($list as &$row) {
                $row['category_text'] = isset($categoryMap[$row['category_id']]) ? $categoryMap[$row['category_id']] : '-';
            }
            unset($row);

            return json(["code" => 0, 'count' => $count, 'data' => $list]);
        }
        // 筛选下拉数据（含全部状态，便于检索历史数据）
        $this->assign('categoryList', GetapiCategory::order('listorder desc')->select());
        return $this->fetch();
    }

    /**
     * 价格配置（独立页面，从列表价格列点击打开）
     */
    public function price()
    {
        $id  = $this->request->param('id/d', 0);
        $row = $this->modelClass->get($id);
        if (!$row) {
            $this->error('记录未找到');
        }
        if ($this->request->isPost()) {
            $params = $this->request->post('row/a');
            if ($params) {
                $params = $this->convertPrice($params);
                $result = false;
                try {
                    $result = $row->allowField(true)->save($params);
                } catch (\Exception $e) {
                    $this->error($e->getMessage());
                }
                if ($result !== false) {
                    self::clearProductCache($row['jk_mark']);
                    $this->success('保存成功');
                } else {
                    $this->error('未更新任何行');
                }
            }
            $this->error('参数不能为空');
        }
        // 售价回显（元）
        $row['price_yuan'] = rtrim(rtrim(number_format((float) $row['price'], 4, '.', ''), '0'), '.');
        // 加价倍数回显
        $row['markup_ratio'] = rtrim(rtrim(number_format((float) ($row['markup_ratio'] ?? 1), 4, '.', ''), '0'), '.');
        // 预扣点数金额回显（per_upstream_cost 专用）
        $row['prepay_point'] = rtrim(rtrim(number_format((float) ($row['prepay_point'] ?? 0), 4, '.', ''), '0'), '.');
        // 价格描述回显
        $row['price_des'] = $row['price_des'] ?? '';
        $this->view->assign('data', $row);
        return $this->fetch('product/price');
    }

    public function edit()
    {
        $id  = $this->request->param('id/d', 0);
        $row = $this->modelClass->get($id);
        if (!$row) {
            $this->error('记录未找到');
        }
        if ($this->request->isPost()) {
            $params = $this->request->post("row/a");
            if ($params) {
                $params = $this->convertPrice($params);
                if (isset($params['jk_mark']) && $params['jk_mark'] != $row['jk_mark']) {
                    $exists = ProductModel::where('jk_mark', $params['jk_mark'])->where('id', '<>', $id)->count();
                    if ($exists) {
                        $this->error('后端接口标识已存在');
                    }
                }
                // api_field 字段如果是 JSON 字符串则存储
                if (isset($params['api_field']) && is_string($params['api_field'])) {
                    $decoded = json_decode($params['api_field'], true);
                    if ($decoded !== null) {
                        $params['api_field'] = json_encode($decoded, JSON_UNESCAPED_UNICODE);
                    }
                }
                // 封面兜底：未填封面则取正文第一张图（仅图片，音/视频不作封面）
                if (empty($params['cover_image'])) {
                    $content = $params['content'] ?? $row['content'];
                    $params['cover_image'] = \util\MediaExtractor::firstImage($content);
                }
                // 提交了正文（可能引入新的远程媒体）→ 重置本地化标记，重新入队。
                // 手动编辑不即时下载，避免保存卡顿；由「本地化媒体」按钮或下次 cron 处理。
                // 已本地的相对 URL 再扫描时经 isLocal() 跳过，不会重复下载。
                if (array_key_exists('content', $params)) {
                    $params['media_localized'] = 0;
                    // 手工编辑后指纹失效：下次全量同步按「以上游数据为准」重新覆盖正文并重新入队本地化
                    $params['sync_media_hash'] = '';
                }
                $result = false;
                try {
                    $result = $row->allowField(true)->save($params);
                } catch (\Exception $e) {
                    $this->error($e->getMessage());
                }
                if ($result !== false) {
                    self::clearProductCache($params['jk_mark'] ?? $row['jk_mark']);
                    if (isset($params['jk_mark']) && $params['jk_mark'] != $row['jk_mark']) {
                        self::clearProductCache($row['jk_mark']);
                    }
                    $this->success('修改成功');
                } else {
                    $this->error('未更新任何行');
                }
            }
            $this->error('参数不能为空');
        }
        $this->assign('categoryList', GetapiCategory::where('status', 1)->order('listorder desc')->select());
        // 售价回显
        $row['price_yuan'] = rtrim(rtrim(number_format((float) $row['price'], 4, '.', ''), '0'), '.');
        // 加价倍数回显（per_upstream_cost 专用）
        $row['markup_ratio'] = rtrim(rtrim(number_format((float) ($row['markup_ratio'] ?? 1), 4, '.', ''), '0'), '.');
        // 预扣点数金额回显（per_upstream_cost 专用）
        $row['prepay_point'] = rtrim(rtrim(number_format((float) ($row['prepay_point'] ?? 0), 4, '.', ''), '0'), '.');
        // 后付费价格描述回显（per_upstream_cost 专用）
        $row['price_des'] = $row['price_des'] ?? '';
        $this->view->assign("data", $row);
        return $this->fetch();
    }

    /**
     * 价格换算：表单人民币元 → 落库（元，1:1，4 位小数）
     */
    protected function convertPrice(array $params)
    {
        // 销售价
        if (isset($params['price_yuan'])) {
            $params['price'] = sprintf('%.4f', (float) $params['price_yuan']);
            unset($params['price_yuan']);
        }
        // 加价倍数（per_upstream_cost 专用，实际扣费=上游成本×倍数）
        if (isset($params['markup_ratio'])) {
            $ratio = (float) $params['markup_ratio'];
            if ($ratio <= 0) {
                $ratio = 1.0;
            }
            $params['markup_ratio'] = sprintf('%.4f', $ratio);
        }
        // 预扣点数金额（per_upstream_cost 专用）：空/负数归 0，0 = 未配置（网关拒调该接口）
        if (isset($params['prepay_point'])) {
            $pp = (float) $params['prepay_point'];
            if ($pp < 0) {
                $pp = 0.0;
            }
            $params['prepay_point'] = sprintf('%.4f', $pp);
        }
        // 后付费价格描述（per_upstream_cost 专用，前台展示文案，自由文本）
        if (isset($params['price_des'])) {
            $params['price_des'] = trim($params['price_des']);
        }
        // 计费模式白名单过滤（六种计费模式 + 按量后付费）
        if (isset($params['price_mode']) && !in_array($params['price_mode'], ['per_call', 'per_input_chars', 'per_image', 'per_page', 'per_second', 'per_size', 'per_upstream_cost'], true)) {
            $params['price_mode'] = 'per_call';
        }
        return $params;
    }

    /**
     * 切换接口上架/下架状态（弹窗确认）
     */
    public function status()
    {
        $_G = $this->request->param();
        if ($this->request->isPost()) {
            $id     = $this->request->param('ids/d', 0);
            $status = $this->request->param('status/d', -1);
            if (!$id || !in_array($status, [0, 1])) {
                $this->error('参数错误');
            }
            $row = ProductModel::get($id);
            if (!$row) {
                $this->error('记录未找到');
            }
            $row->save(['status' => $status]);
            self::clearProductCache($row['jk_mark']);
            $this->success($status == 1 ? '已上架' : '已下架');
        } else {
            $this->assign('_G', $_G);
            return $this->fetch();
        }
    }



    /**
     * 字段配置（请求字段 / 响应字段）只读查看
     * 字段由上游同步，不支持修改/排序/删除
     */
    public function docFields()
    {
        $id = $this->request->param('id/d', 0);
        $row = ProductModel::get($id);
        if (!$row) {
            $this->error('记录未找到');
        }

        $doc = $row['api_field'] ? json_decode($row['api_field'], true) : [];
        if (!is_array($doc)) $doc = [];
        $reqFields  = isset($doc['params']) ? $doc['params'] : [];
        $respFields = isset($doc['returns']) ? $doc['returns'] : [];

        $this->assign([
            'row'        => $row,
            'reqFields'  => $reqFields,
            'respFields' => $respFields,
        ]);
        return $this->fetch('product/doc_fields');
    }

    public function del()
    {
        $ids = $this->request->param('ids/a', null);
        if (empty($ids)) {
            $this->error('参数错误！');
        }
        if (!is_array($ids)) {
            $ids = [$ids];
        }
        // 检查是否有调用日志
        if (\app\getapi\model\GetapiLog::where('product_id', 'in', $ids)->count()) {
            $this->error('所选接口存在调用日志，禁止删除（可下架处理）！');
        }
        // 删除前清除缓存
        $rows = ProductModel::where('id', 'in', $ids)->select();
        foreach ($rows as $r) {
            self::clearProductCache($r['jk_mark']);
        }
        $count = ProductModel::destroy($ids);
        if ($count) {
            $this->success('操作成功！');
        }
        $this->error('没有数据删除！');
    }

    /**
     * 清除产品相关 Redis 缓存（委托缓存属主 GatewayService，键名只在那一处维护）
     */
    public static function clearProductCache($jkMark)
    {
        GatewayService::invalidateProduct($jkMark);
        // 订阅缓存按 uid:product_id 存储，无法按 product_id 批量清除，依赖 5 分钟 TTL 自然过期
    }
}
