<?php

// 特色功能 - 列表
if (empty($_G['ymid']) || $_G['ymid'] == 'list') {
    list($page, $limit, $where) = $this->buildTableParames();

    // 从 yzn_about 读取 JSON 数据
    $aboutRow = Db::name('about')->find(1);
    $featureList = [];
    if (!empty($aboutRow['feature'])) {
        $featureList = json_decode($aboutRow['feature'], true) ?: [];
    }

    // 搜索过滤
    if (!empty($where)) {
        $filtered = [];
        foreach ($featureList as $item) {
            $match = true;
            foreach ($where as $w) {
                if (count($w) >= 3 && $w[1] == 'LIKE') {
                    $field = $w[0];
                    $val = str_replace('%', '', $w[2]);
                    if (isset($item[$field]) && strpos($item[$field], $val) === false) {
                        $match = false;
                        break;
                    }
                }
            }
            if ($match) $filtered[] = $item;
        }
        $featureList = $filtered;
    }

    $total = count($featureList);
    // 分页
    $featureList = array_slice($featureList, ($page - 1) * $limit, $limit);

    $result = ["code" => 0, "count" => $total, "data" => $featureList];

    $this->assign([
        '_W' => $_W,
        '_G' => $_G,
    ]);
    $htmlmbmc = "{$_W['controller']}/{$_W['action']}/list";
}

// 添加/编辑
if ($_G['ymid'] == 'add') {
    $aboutRow = Db::name('about')->find(1);
    $featureList = [];
    if (!empty($aboutRow['feature'])) {
        $featureList = json_decode($aboutRow['feature'], true) ?: [];
    }

    if ($_G['id']) {
        // 按 id 字段查找对应项（不能用数组索引，排序后索引与id不对应）
        $idx = intval($_G['id']);
        $data = [];
        foreach ($featureList as $item) {
            if (isset($item['id']) && $item['id'] == $idx) {
                $data = $item;
                break;
            }
        }
        $this->assign('data', $data);
    }

    if ($this->request->isPost()) {
        $post = $this->request->post('');

        if (empty($_G['id'])) {
            // 新增
            $maxId = 0;
            foreach ($featureList as $item) {
                if (isset($item['id']) && $item['id'] > $maxId) $maxId = $item['id'];
            }
            $post['id'] = $maxId + 1;
            $post['inputtime'] = time();
            $post['updatetime'] = time();
            $post['status'] = isset($post['status']) ? intval($post['status']) : 1;
            $post['listorder'] = isset($post['listorder']) ? intval($post['listorder']) : 0;
            $featureList[] = $post;
        } else {
            // 编辑
            $idx = intval($_G['id']);
            foreach ($featureList as $i => &$item) {
                if (isset($item['id']) && $item['id'] == $idx) {
                    $post['id'] = $item['id'];
                    $post['inputtime'] = $item['inputtime'] ?? time();
                    $post['updatetime'] = time();
                    $post['status'] = isset($post['status']) ? intval($post['status']) : ($item['status'] ?? 1);
                    $post['listorder'] = isset($post['listorder']) ? intval($post['listorder']) : ($item['listorder'] ?? 0);
                    $featureList[$i] = $post;
                    break;
                }
            }
            unset($item);
        }

        // 按排序、ID倒序
        usort($featureList, function($a, $b) {
            $la = intval($a['listorder'] ?? 0);
            $lb = intval($b['listorder'] ?? 0);
            if ($la != $lb) return $la - $lb;
            return intval($b['id'] ?? 0) - intval($a['id'] ?? 0);
        });

        $sqjg = Db::name('about')->where('id', 1)->update([
            'feature' => json_encode($featureList, JSON_UNESCAPED_UNICODE),
            'updatetime' => time(),
        ]);

        if ($sqjg !== false) {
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
    $aboutRow = Db::name('about')->find(1);
    $featureList = json_decode($aboutRow['feature'] ?? '[]', true) ?: [];

    $featureList = array_filter($featureList, function($item) use ($id) {
        return (isset($item['id']) && $item['id'] == $id) ? false : true;
    });

    $featureList = array_values($featureList);
    Db::name('about')->where('id', 1)->update([
        'feature' => json_encode($featureList, JSON_UNESCAPED_UNICODE),
        'updatetime' => time(),
    ]);
    $this->success("删除成功！");
}

// 批量删除
if ($_G['ymid'] == 'del') {
    $ids = $this->request->param('ids/a', null);
    if (!is_array($ids)) {
        $ids = [$ids];
    }

    $aboutRow = Db::name('about')->find(1);
    $featureList = json_decode($aboutRow['feature'] ?? '[]', true) ?: [];

    $featureList = array_filter($featureList, function($item) use ($ids) {
        return in_array($item['id'] ?? 0, $ids) ? false : true;
    });

    $featureList = array_values($featureList);
    Db::name('about')->where('id', 1)->update([
        'feature' => json_encode($featureList, JSON_UNESCAPED_UNICODE),
        'updatetime' => time(),
    ]);
    $this->success("删除成功！");
}
