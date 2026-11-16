<?php

/*
#!/bin/bash
cd /www/wwwroot/pay.example.com
php think Balancea

调度建议：每天 00:30 执行一次（或按业务窗口）
*/

namespace app\common\command;

use think\console\Command; // 引入ThinkPHP Console Command 类
use think\console\Input;
use think\console\Output;
use think\Db;
use think\facade\Log;

class Balancea extends Command
{
    /** 单批处理上限（避免单次执行过长） */
    const BATCH_SIZE = 200;

    /**
     * pointcard 提现门槛（严格大于此值才允许提现）
     * pointcard 单位：元/10000；pointcard > 9999 即 >= 10000 即 >= 1.00 元
     * 业务规则：佣金不足 1 元（pointcard <= 9999）禁止生成转账提现单
     */
    const MIN_POINTCARD = 9999;

    /** 锁文件最长存活时间（秒），超过视为陈旧锁 */
    const LOCK_STALE_SECONDS = 1800;

    // 配置命令名称和描述
    protected function configure()
    {
        $this->setName('Balancea')->setDescription('自动生成提现记录');
    }

    // 执行命令逻辑
    protected function execute(Input $input, Output $output)
    {
        $this->implement(); // 调用处理函数
    }

    protected function implement()
    {
        // ========== 任务锁（防 cron 重叠/手动重跑） ==========
        $lockFile = ROOT_PATH . 'public/lockfile/command/balancea.lock';
        $lockDir  = dirname($lockFile);
        if (!is_dir($lockDir)) {
            @mkdir($lockDir, 0755, true);
        }
        // 陈旧锁自愈
        if (file_exists($lockFile) && (time() - filemtime($lockFile)) > self::LOCK_STALE_SECONDS) {
            @unlink($lockFile);
        }
        if (file_exists($lockFile)) {
            echo "上一个 Balancea 任务实例仍在运行，退出当前实例。" . PHP_EOL;
            return;
        }

        // ========== 拉取候选 ==========
        $biao = Db::name('member')
            ->field('id,username,groupid,pointcard')
            ->where('status', 1)
            ->where('id', '<>', 1) //排除id
            ->where('pointcard', '>', self::MIN_POINTCARD)
            ->order('id', 'asc')
            ->limit(self::BATCH_SIZE)
            ->select();

        if (empty($biao)) {
            echo "没有符合提现条件的会员。" . PHP_EOL;
            return;
        }

        file_put_contents($lockFile, (string) getmypid());

        // 配置预读（避免循环内重复 config 调用 + 提供兜底）
        $fwsGroupid = (int) config('fws_groupid');
        $dlGroupid  = (int) config('dl_groupid');
        $sxfRate    = (float) config('tixianshouxufei') / 100; // 手续费比率

        $countercg = 0; // 成功计数器
        $countersk = 0; // 跳过计数器

        try {
            foreach ($biao as $data) {
                $uid       = (int) $data['id'];
                $pointcard = (int) $data['pointcard'];
                $groupid   = (int) $data['groupid'];

                // 业务规则：佣金必须 > 9999（即 >= 1.00 元）才能转账
                // SQL 已过滤，此处兜底防止并发期间 pointcard 被消费降至 <= 9999
                if ($pointcard <= self::MIN_POINTCARD) {
                    Log::error("Balancea 佣金不足1元跳过 uid={$uid} pointcard={$pointcard}");
                    $countersk++;
                    continue;
                }

                // 是否需要后台审核（注意：仅当配置非0且匹配才免审核）
                $shenhe = 0; // 默认需要后台审核
                if (($fwsGroupid > 0 && $groupid === $fwsGroupid)
                    || ($dlGroupid > 0 && $groupid === $dlGroupid)) {
                    $shenhe = 1; // 免审核
                }

                // 金额计算（pointcard / 10000 = 人民币元）
                $mc_pointcard = $pointcard / 10000;
                $sxf_money    = number_format($mc_pointcard * $sxfRate, 2, '.', ''); // 手续费
                $zz_money     = number_format($mc_pointcard - (float) $sxf_money, 2, '.', ''); // 实际转账金额

                if ((float) $zz_money <= 0) {
                    Log::error("Balancea 转账金额异常 uid={$uid} pointcard={$pointcard} sxf={$sxf_money} zz={$zz_money}");
                    $countersk++;
                    continue;
                }

                $out_trade_no = \util\OrderNo::generate('TX'); // 请求单号
                $now          = time();

                $adddata = [
                    'out_trade_no' => $out_trade_no,
                    'uid'          => $uid,
                    'username'     => $data['username'],
                    'title'        => '佣金自动提现',
                    'type'         => 1, // api转账
                    'event'        => 'pointcard', // 货币标识
                    'shouxufei'    => $sxf_money,
                    'amount'       => $zz_money,
                    'status'       => 0,
                    'shenhe'       => $shenhe,
                    'inputtime'    => $now,
                ];

                // ========== 事务包裹：写提现单 + 扣佣金 + 写消费日志 ==========
                Db::startTrans();
                try {
                    Db::name('member_tixian')->strict(false)->insertGetId($adddata);

                    // 关键：用 setDec(快照值) 替代 update=0，避免与"新增佣金"竞态导致丢数
                    $r = Db::name('member')
                        ->where('id', $uid)
                        ->where('pointcard', '>=', $pointcard) // 双保险：保证不会扣成负数
                        ->setDec('pointcard', $pointcard);
                    if ($r === false || $r === 0) {
                        throw new \Exception("扣减佣金失败（可能并发已变更）");
                    }

                    // 审计日志（与 Tixian::amount_add 模式一致）
                    Db::name('pay_spend')->strict(false)->insertGetId([
                        'creat_at'   => $out_trade_no,
                        'orderid_id' => $out_trade_no,
                        'uid'        => $uid,
                        'username'   => $data['username'],
                        'money'      => $pointcard,
                        'type'       => 3, // 1=余额 2=点数 3=佣金
                        'msg'        => '佣金自动提现',
                        'remarks'    => 'Balancea',
                        'addtime'    => $now,
                    ]);

                    Db::commit();
                    $countercg++;
                    echo "uid={$uid} 生成提现单 {$out_trade_no} 金额 {$zz_money} 元" . PHP_EOL;
                } catch (\Throwable $e) {
                    Db::rollback();
                    Log::error("Balancea uid={$uid} 错误:" . $e->getMessage());
                    echo "uid={$uid} 提现记录生成失败：" . $e->getMessage() . PHP_EOL;
                    continue;
                }
            }
            echo "成功创建 {$countercg} 条提现记录，跳过 {$countersk} 条。" . PHP_EOL;
        } finally {
            // 统一在 finally 删锁
            if (file_exists($lockFile)) {
                @unlink($lockFile);
            }
        }
    }
}
