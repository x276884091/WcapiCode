<?php

// 快捷转账页面
if (empty($_G['ymid']) || $_G['ymid'] == 'index') {

    // 获取模块配置
    $m_set_cx = db('module')->where('module','transfer')->find();
    $m_set = !empty($m_set_cx['setting']) ? unserialize($m_set_cx['setting']) : [];

    // 提交转账请求
    if ($this->request->isPost()) {
        $post = $this->request->post('');
        $type = intval($post['type']); // 1微信 2支付宝
        $amount = floatval($post['amount']);
        $account = trim($post['account']);
        $real_name = trim($post['real_name'] ?? '');
        $remark = trim($post['remark'] ?? '');

        // 调用公共转账服务（内部已含参数校验 + 单号生成）
        $transferResult = \app\common\library\TransferService::transfer([
            'type'      => $type,
            'account'   => $account,
            'amount'    => $amount,
            'real_name' => $real_name,
            'remark'    => $remark,
        ]);

        // 服务返回中的参数校验失败仅有 status/msg，此时不记录表
        if (empty($transferResult['out_biz_no'])) {
            $this->error($transferResult['msg']);
        }

        $insertData = [
            'out_biz_no'  => $transferResult['out_biz_no'],
            'type'        => $type,
            'amount'      => $amount,
            'account'     => $account,
            'real_name'   => $real_name,
            'remark'      => $remark,
            'status'      => $transferResult['status'],
            'result_msg'  => $transferResult['msg'],
            'order_id'    => $transferResult['order_id'] ?? '',
            'admin_id'    => UID,
            'admin_name'  => $this->auth->username ?? '',
            'inputtime'   => time(),
            'updatetime'  => time(),
        ];
        \think\Db::name('transfer_record')->insertGetId($insertData);

        if ($transferResult['status'] == 1) {
            $this->success('转账成功：' . $transferResult['msg']);
        } else {
            $this->error('转账失败：' . $transferResult['msg']);
        }
    }

    // 模版赋值
    $this->assign([
        '_W'      => $_W,
        '_G'      => $_G,
        'setting' => $m_set,
    ]);
    $htmlmbmc = "{$_W['controller']}/{$_W['action']}/index";
}
