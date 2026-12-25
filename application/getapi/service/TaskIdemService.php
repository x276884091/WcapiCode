<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 异步任务提交幂等裁决（唯一键占坑 + 本地短路）
// +----------------------------------------------------------------------
namespace app\getapi\service;

use app\getapi\library\TaskIdemSchema;
use app\getapi\model\GetapiSetting;
use think\Db;

/**
 * 幂等真源有两层：
 * ① 调用日志 yzn_getapi_log.serialnumber（方案 B 主路径）：查自己日志同号成功行短路回放；
 * ② 占坑表 yzn_getapi_task_idem 的 (uid, jk_mark, serialnumber) 唯一键（并发防护）：
 *   claim()    INSERT 占坑（status=0）；撞唯一键则读行判定：
 *              - 已创建（status=1）且未过期 → hit，网关本地短路返回原任务（不转发不扣费）；
 *              - 已过期（超过 TTL_SECONDS）→ CAS 删除后重占；
 *              - 占坑中（status=0）→ 僵死（超过 PENDING_STALE_SECONDS）删除后重占，
 *                否则轮询等待首个请求收尾（最长 WAIT_MAX_MS），超时抛 42902；
 *   complete() 上游创建成功且返回 task_id 后回填并置 status=1；
 *   release()  创建失败/异常时删除占坑，允许同号重提；
 *   cleanup()  每日计划任务清理过期记录。
 *
 * DB 异常不在本类吞掉，由 GatewayService 决定 fail-open（42902 除外，幂等层故障
 * 不得阻断正常调用）。表缺失时自动 ensure 建表后重试一次。
 */
class TaskIdemService
{
    /** 幂等记录有效期（秒）：对齐上游 cleanup_old_tasks(days=7)（每日 cron，实删最晚 <8 天） */
    const TTL_SECONDS = 691200; // 8 天
    /** 任务类日志自判定窗口（秒）：与上游 cleanup_old_tasks(days=7) 对齐，
     *  改上游清理天数必须同改本常量（同源义务）。同步结果类（fileupload）不受此窗口约束，
     *  窗口取 call_log_days（见 lookupLog）。 */
    const LOG_WINDOW_TASK_SECONDS = 604800; // 7 天
    /** 占坑僵死阈值（秒）：进程崩溃遗留的 pending 行超过该时长可被回收（网关单请求超时上限 60s） */
    const PENDING_STALE_SECONDS = 120;
    /** 并发等待上限（毫秒） */
    const WAIT_MAX_MS = 3000;
    /** 并发等待轮询间隔（微秒） */
    const POLL_INTERVAL_US = 100000;
    /** 同步结果幂等接口白名单（无 task_id，业务响应 data 整体落 result_json）
     *  与上游 app/middleware/serial_idem.py::SYNC_IDEM_MARKS 双侧同源，变更必须同步 */
    const SYNC_RESULT_MARKS = ['fileupload'];
    /** result_json 存储字节上限（TEXT 列上限 65535 字节；超限存空串回退，命中时按 3 字段返回） */
    const RESULT_JSON_MAX_BYTES = 60000;

    /**
     * 是否为「同步结果幂等」接口（无 task_id，命中时整体返回原同步业务响应）
     * @param string $jkMark
     * @return bool
     */
    public static function isSyncResultMark($jkMark)
    {
        return in_array((string) $jkMark, self::SYNC_RESULT_MARKS, true);
    }

    /**
     * 接口是否纳入幂等裁决：任务类（notice_api=1）或同步结果幂等白名单
     * （排除 taskresult 等查询类，避免把正常查询短路成「任务已存在」）
     * @param int    $noticeApi
     * @param string $jkMark
     * @return bool
     */
    public static function isIdemEligible($noticeApi, $jkMark)
    {
        return (int) $noticeApi === 1 || self::isSyncResultMark($jkMark);
    }

    /**
     * 规范化入参 serialnumber（不适用时返回空串，调用方跳过幂等）
     * 仅接受非空字符串 / 整数，trim 后长度不超过上游字段上限 64
     * @param array $bizParams
     * @return string
     */
    public static function normalizeSerial($bizParams)
    {
        if (!is_array($bizParams) || !array_key_exists('serialnumber', $bizParams)) {
            return '';
        }
        $v = $bizParams['serialnumber'];
        if (is_int($v)) {
            $v = (string) $v;
        }
        if (!is_string($v)) {
            return '';
        }
        $v = trim($v);
        if ($v === '' || strlen($v) > 64) {
            return '';
        }
        return $v;
    }

    /**
     * 方案 B 主路径：日志自判定——查自己调用日志同号成功行，命中回放原响应。
     * 窗口：同步结果类（fileupload）取 call_log_days（默认 90 天，0=永久不限）；
     *       任务类（notice_api=1）取 LOG_WINDOW_TASK_SECONDS（7 天，对齐上游任务留存）。
     * serialnumber 列缺失时自动 ensure 补列后重试一次；其余 DB 异常向上抛（调用方 fail-open）。
     * @param int    $uid
     * @param string $jkMark
     * @param string $serialnumber 已规范化
     * @param int    $noticeApi
     * @return array|null 命中返回 buildHitResponse 兼容行；未命中返回 null
     */
    public static function lookupLog($uid, $jkMark, $serialnumber, $noticeApi)
    {
        $uid = (int) $uid;
        $jkMark = (string) $jkMark;
        $serialnumber = (string) $serialnumber;
        if ($uid <= 0 || $jkMark === '' || $serialnumber === '') {
            return null;
        }
        if (self::isSyncResultMark($jkMark)) {
            $days = (int) GetapiSetting::get('call_log_days', 90);
            $cutoff = $days <= 0 ? 0 : time() - $days * 86400; // 0=永久保留，窗口不限
        } else {
            $cutoff = time() - self::LOG_WINDOW_TASK_SECONDS;
        }
        $query = function () use ($uid, $jkMark, $serialnumber, $cutoff) {
            return Db::name('getapi_log')
                ->where('uid', $uid)
                ->where('jk_mark', $jkMark)
                ->where('serialnumber', $serialnumber)
                ->where('code', 0)
                ->where('create_time', '>=', $cutoff)
                ->order('id', 'desc')
                ->find();
        };
        try {
            $row = $query();
        } catch (\Throwable $e) {
            if (!self::isMissingColumn($e)) {
                throw $e;
            }
            // 老站日志表缺 serialnumber 列：自动 ensure 补列后重试一次
            TaskIdemSchema::ensure(config('database.prefix'));
            $row = $query();
        }
        if (!$row) {
            return null;
        }
        return self::logRowToHit($row, $serialnumber);
    }

    /**
     * 调用日志行 → buildHitResponse 兼容形状。
     * response_data（完整响应 data JSON）同时承担 task_id/task_msg 提取源与 result_json 回放源；
     * 超长 result_json 由 trimResultJson 置空回退 3 字段（task_id 仍从 response_data 提取）。
     * @param array  $row yzn_getapi_log 行
     * @param string $serialnumber
     * @return array
     */
    private static function logRowToHit($row, $serialnumber)
    {
        $responseData = (string) ($row['response_data'] ?? '');
        $taskId = '';
        $taskMsg = '';
        if ($responseData !== '') {
            $decoded = json_decode($responseData, true);
            if (is_array($decoded)) {
                if (isset($decoded['task_id']) && is_scalar($decoded['task_id'])) {
                    $taskId = substr((string) $decoded['task_id'], 0, 64);
                }
                if (isset($decoded['task_msg']) && is_scalar($decoded['task_msg'])) {
                    $taskMsg = mb_substr((string) $decoded['task_msg'], 0, 255);
                }
            }
        }
        return [
            'task_id'      => $taskId,
            'task_msg'     => $taskMsg,
            'serialnumber' => (string) $serialnumber,
            'result_json'  => self::trimResultJson($responseData),
        ];
    }

    /**
     * 占坑 / 幂等判定
     * @param int    $uid
     * @param string $jkMark
     * @param string $serialnumber 已规范化
     * @param int    $productId
     * @return array ['state'=>'claimed','id'=>int] 或 ['state'=>'hit','row'=>array]
     * @throws \Exception 42902=并发等待超时；其它异常为 DB 故障（调用方 fail-open）
     */
    public static function claim($uid, $jkMark, $serialnumber, $productId)
    {
        $uid = (int) $uid;
        $productId = (int) $productId;
        $jkMark = (string) $jkMark;
        $deadline = microtime(true) + self::WAIT_MAX_MS / 1000;
        $attempted = false;
        while (true) {
            if ($attempted && microtime(true) >= $deadline) {
                throw new \Exception('相同 serialnumber 的任务正在创建中，请稍后重试', 42902);
            }
            $attempted = true;
            $now = time();
            try {
                $id = self::insertClaim([
                    'uid'          => $uid,
                    'product_id'   => $productId,
                    'jk_mark'      => $jkMark,
                    'serialnumber' => $serialnumber,
                    'status'       => 0,
                    'task_id'      => '',
                    'task_msg'     => '',
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ]);
                return ['state' => 'claimed', 'id' => (int) $id];
            } catch (\Throwable $e) {
                if (!self::isDuplicateKey($e)) {
                    throw $e;
                }
            }

            $row = Db::name('getapi_task_idem')
                ->where('uid', $uid)
                ->where('jk_mark', $jkMark)
                ->where('serialnumber', $serialnumber)
                ->find();
            if (!$row) {
                // 撞键后行已被并发释放/过期删除，直接重试占坑
                continue;
            }

            $createdAt = (int) $row['created_at'];
            if ($createdAt <= time() - self::TTL_SECONDS) {
                // 过期记录：带 created_at CAS 删除（防并发误删新记录），删完重新占坑
                Db::name('getapi_task_idem')->where('id', (int) $row['id'])
                    ->where('created_at', $createdAt)->delete();
                continue;
            }
            if ((int) $row['status'] === 1) {
                $taskId = (string) $row['task_id'];
                // ?? 兼容老库（尚未自动 ALTER 补列时 SELECT * 不含 result_json）
                $resultJson = isset($row['result_json']) ? (string) $row['result_json'] : '';
                if ($taskId === '' && $resultJson === '') {
                    // 防御：异常残缺记录（status=1 既无 task_id 也无 result_json）不可用于短路，清理后重占。
                    // 残缺判定在 PHP 侧做（SQL 不引用 result_json 列，兼容老库）；删除带 updated_at CAS，
                    // 防并发刚 complete 的同步行（task_id 恒空、result_json 刚写入）被误删。
                    $updatedAt = (int) $row['updated_at'];
                    Db::name('getapi_task_idem')->where('id', (int) $row['id'])
                        ->where('status', 1)->where('task_id', '')
                        ->where('updated_at', $updatedAt)->delete();
                    continue;
                }
                return ['state' => 'hit', 'row' => $row];
            }
            // 占坑中：僵死回收，否则等待首个请求收尾
            $updatedAt = (int) $row['updated_at'];
            if ($updatedAt <= time() - self::PENDING_STALE_SECONDS) {
                Db::name('getapi_task_idem')->where('id', (int) $row['id'])
                    ->where('status', 0)->where('updated_at', $updatedAt)->delete();
                continue;
            }
            usleep(self::POLL_INTERVAL_US);
        }
    }

    /**
     * 上游创建成功后落定：回填 task_id / task_msg / result_json 并置 status=1
     * @param int    $claimId
     * @param string $taskId     任务号（同步类无 task_id 传空串）
     * @param string $taskMsg    任务提示文案
     * @param string $resultJson 同步业务响应 data（JSON；仅同步结果幂等类使用）
     * @return bool 是否成功置为已创建
     */
    public static function complete($claimId, $taskId, $taskMsg, $resultJson = '')
    {
        $claimId = (int) $claimId;
        if ($claimId <= 0) {
            return false;
        }
        $resultJson = self::trimResultJson((string) $resultJson);
        $data = [
            'status'     => 1,
            'task_id'    => mb_substr((string) $taskId, 0, 64),
            'task_msg'   => mb_substr((string) $taskMsg, 0, 255),
            'result_json' => $resultJson,
            'updated_at' => time(),
        ];
        $query = function () use ($claimId, $data) {
            return Db::name('getapi_task_idem')
                ->where('id', $claimId)
                ->where('status', 0)
                ->update($data);
        };
        try {
            $affected = $query();
        } catch (\Throwable $e) {
            // 老站已有表但缺 result_json 列：自动 ensure 补列后重试一次（fail-open 由调用方兜底）
            if (!self::isMissingColumn($e)) {
                throw $e;
            }
            TaskIdemSchema::ensure(config('database.prefix'));
            $affected = $query();
        }
        return (int) $affected === 1;
    }

    /**
     * 组装本地幂等命中响应（GatewayService 第 3.5 步短路用）
     * - 同步类（result_json 可解码为数组）：data 原样返回、desc = 原响应语义（成功 / 任务已存在）
     * - 任务类或老行（无 result_json）：回退 3 字段 {task_id, serialnumber, task_msg}
     * @param array $row yzn_getapi_task_idem 行
     * @return array ['desc' => string, 'data' => mixed]
     */
    public static function buildHitResponse(array $row)
    {
        $taskId = isset($row['task_id']) ? (string) $row['task_id'] : '';
        $serialnumber = isset($row['serialnumber']) ? (string) $row['serialnumber'] : '';
        $taskMsg = isset($row['task_msg']) ? (string) $row['task_msg'] : '';
        $resultJson = isset($row['result_json']) ? (string) $row['result_json'] : '';
        if ($resultJson !== '') {
            $decoded = json_decode($resultJson, true);
            if (is_array($decoded)) {
                return [
                    'desc' => $taskId === '' ? '成功' : '任务已存在（幂等返回）',
                    'data' => $decoded,
                ];
            }
        }
        if ($taskId !== '') {
            return [
                'desc' => '任务已存在（幂等返回）',
                'data' => [
                    'task_id'      => $taskId,
                    'serialnumber' => $serialnumber,
                    'task_msg'     => $taskMsg,
                ],
            ];
        }
        return [
            'desc' => '任务已存在（幂等返回）',
            'data' => [
                'task_id'      => '',
                'serialnumber' => $serialnumber,
                'task_msg'     => $taskMsg,
            ],
        ];
    }

    /**
     * result_json 长度归一：按字节判长（TEXT 列上限 65535 字节，utf8mb4 中文 3 字节/字），
     * 超限存空串回退 3 字段（纯函数，便于单测）
     * @param string $resultJson
     * @return string
     */
    public static function trimResultJson($resultJson)
    {
        $resultJson = (string) $resultJson;
        if (strlen($resultJson) > self::RESULT_JSON_MAX_BYTES) {
            return '';
        }
        return $resultJson;
    }

    /**
     * 释放占坑（仅删除仍是占坑中的行，已创建行永不误删）
     * @return int 删除行数
     */
    public static function release($claimId)
    {
        $claimId = (int) $claimId;
        if ($claimId <= 0) {
            return 0;
        }
        return (int) Db::name('getapi_task_idem')
            ->where('id', $claimId)
            ->where('status', 0)
            ->delete();
    }

    /**
     * 清理过期记录（created_at 早于 TTL）
     * @return int 删除行数
     */
    public static function cleanup()
    {
        $cutoff = time() - self::TTL_SECONDS;
        return (int) Db::name('getapi_task_idem')->where('created_at', '<', $cutoff)->delete();
    }

    /**
     * 插入占坑行；表缺失时自动 ensure 建表并重试一次
     */
    private static function insertClaim(array $data)
    {
        try {
            return Db::name('getapi_task_idem')->insertGetId($data);
        } catch (\Throwable $e) {
            if (self::isMissingTable($e)) {
                TaskIdemSchema::ensure(config('database.prefix'));
                return Db::name('getapi_task_idem')->insertGetId($data);
            }
            throw $e;
        }
    }

    private static function isDuplicateKey(\Throwable $e)
    {
        return (int) $e->getCode() === 23000 || strpos($e->getMessage(), 'Duplicate entry') !== false;
    }

    private static function isMissingTable(\Throwable $e)
    {
        $msg = $e->getMessage();
        return strpos($msg, '42S02') !== false || stripos($msg, "doesn't exist") !== false;
    }

    private static function isMissingColumn(\Throwable $e)
    {
        $msg = $e->getMessage();
        return strpos($msg, '42S22') !== false || stripos($msg, 'Unknown column') !== false;
    }
}
