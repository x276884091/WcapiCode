<?php

// 列表
if (empty($_G['ymid']) || $_G['ymid'] == 'list') {
    list($page, $limit, $where) = $this->buildTableParames();

    // 按类型筛选 1微信 2支付宝
    $where_cx = [];
    if ($_G['type']) {
        $where_cx['type'] = intval($_G['type']);
    }
    if ($_G['status'] !== '' && $_G['status'] !== null) {
        $where_cx['status'] = intval($_G['status']);
    }

    // 查表
    $_list = Db::name('transfer_record')
        ->where($where)
        ->where($where_cx)
        ->page($page, $limit)
        ->order('id', 'desc')
        ->select();

    // 统计条数
    $total = Db::name('transfer_record')
        ->where($where)
        ->where($where_cx)
        ->count();

    // 输出
    $result = ["code" => 0, "count" => $total, "data" => $_list];

    // 模版赋值
    $this->assign([
        '_W' => $_W,
        '_G' => $_G,
    ]);
    $htmlmbmc = "{$_W['controller']}/{$_W['action']}/list";
}

// 详情/编辑
if ($_G['ymid'] == 'add') {
    if ($_G['id']) {
        $record = Db::name('transfer_record')->where('id', $_G['id'])->find();
        $this->assign('record', $record);
    }

    if ($this->request->isPost()) {
        $data = $this->request->post('');
        if (empty($_G['id'])) {
            $data['inputtime'] = time();
            $data['updatetime'] = time();
            $sqjg_add = Db::name('transfer_record')->strict(false)->insertGetId($data);
        } else {
            $data['updatetime'] = time();
            $sqjg_add = Db::name('transfer_record')->where(["id" => $_G['id']])->update($data);
        }

        if ($sqjg_add) {
            $this->success("提交成功");
        } else {
            $this->error('提交失败');
        }
    }
    $htmlmbmc = "{$_W['controller']}/{$_W['action']}/add";
}

// 单条删除
if ($_G['ymid'] == 'dele') {
    $id = $this->request->param('id/d', 0);
    if (Db::name('transfer_record')->where(["id" => $id])->delete()) {
        $this->success("删除成功！");
    } else {
        $this->error("删除失败！");
    }
}

// 批量删除
if ($_G['ymid'] == 'del') {
    $id = $this->request->param('ids/a', null);
    if (!is_array($id)) {
        $id = [$id];
    }

    foreach ($id as $pid) {
        $sqlczjg = Db::name('transfer_record')->where(['id' => $pid])->delete();
    }

    if ($sqlczjg) {
        $this->success("删除成功！");
    } else {
        $this->error('删除失败');
    }
}
