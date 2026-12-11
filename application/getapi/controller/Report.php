<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 接口统计报表（后台）
// |
// | 两页签共用一个页面：日调用报表（yzn_getapi_user_daycount_log）与
// | 月调用报表（yzn_getapi_user_monthcount_log），数据由计划任务
// | CountReport daily/monthly 生成，查询逻辑与用户中心共用 CountReportService。
// +----------------------------------------------------------------------
namespace app\getapi\controller;

use app\common\controller\Adminbase;
use app\getapi\service\CountReportService;

class Report extends Adminbase
{
    /**
     * 接口统计报表页（含两个选项卡）；AJAX 返回日报数据
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            return $this->tableData('day');
        }
        $this->assign([
            'dayOptions'   => CountReportService::periodOptions('day'),
            'monthOptions' => CountReportService::periodOptions('month'),
        ]);
        return $this->fetch();
    }

    /**
     * 月调用报表（仅 AJAX 数据接口，页面由 index() 统一渲染）
     */
    public function month()
    {
        if (!$this->request->isAjax()) {
            return redirect(url('index'));
        }
        return $this->tableData('month');
    }

    /**
     * yznTable 数据接口（筛选：UID/接口名称/接口标识/归属期下拉）
     */
    private function tableData($type)
    {
        $page    = $this->request->param('page/d', 1);
        $limit   = $this->request->param('limit/d', 10);
        $filters = [
            'uid'    => $this->request->param('uid/d', 0),
            'name'   => trim((string) $this->request->param('name', '')),
            'mark'   => trim((string) $this->request->param('mark', '')),
            'period' => trim((string) $this->request->param('period', '')),
        ];
        $result = CountReportService::queryReport($type, $filters, $page, $limit);
        return json(['code' => 0, 'count' => $result['count'], 'data' => $result['data']]);
    }
}