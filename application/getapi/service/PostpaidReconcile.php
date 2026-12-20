<?php
/**
 * 后付费双侧只读对账。
 *
 * 本类只执行 SELECT 并输出中间态 JSON；不跨库、不改账单、不补扣。
 * v1 历史行不参与当前缺失/金额/状态判据，只保留历史 log/spend 缺口分类。
 */
namespace app\getapi\service;

use think\Db;

class PostpaidReconcile
{
    const DIFFERENCE_TYPES = [
        'missing_python_bill', 'missing_php_bill', 'missing_intent', 'missing_spend',
        'amount_mismatch', 'status_mismatch', 'payload_conflict', 'duplicate_tracking',
        'historical_retained_gap',
    ];

    // 快照窗口：只导出最近 N 天有变动的账单 + 全部未终态账单（不论年龄）。
    // 重复跟踪号另走全历史聚合；双侧同口径（上游 _SNAPSHOT_WINDOW_DAYS 同值）。
    const SNAPSHOT_WINDOW_DAYS = 15;
    const SETTLE_EVENT = 'getapi/PostpaidSettle/settle';
    const PREPAY_EVENT = 'getapi/Gateway/handle';

    public static function run(): array
    {
        $snapshot = self::loadSnapshot();
        $result = [
            'passed' => true, 'counts' => array_fill_keys(self::DIFFERENCE_TYPES, 0),
            'alerts' => [], 'errors' => [], 'details' => [], 'snapshot' => $snapshot,
            'compared' => false,
        ];
        $pythonPath = getenv('POSTPAID_PYTHON_SNAPSHOT');
        if ($pythonPath !== false && $pythonPath !== '') {
            $python = json_decode((string) file_get_contents($pythonPath), true);
            if (!is_array($python)) {
                throw new \RuntimeException('网程聚合数据 对账快照 JSON 无效');
            }
            $result = array_merge($result, self::compare($python, $snapshot));
            $result['snapshot'] = $snapshot;
            $result['compared'] = true;
        }
        return $result;
    }

    /** 原子导出 PHP 中间态快照；仅写 JSON，不修改任何资金数据。 */
    public static function exportSnapshot(string $directory = null, ?array $snapshot = null): string
    {
        $directory = $directory === null || $directory === ''
            ? '/www/wwwroot/wcpython/app/data/postpaid_reconcile' : $directory;
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new \RuntimeException('无法创建后付费对账输出目录');
        }
        $snapshot = $snapshot === null ? self::loadSnapshot() : $snapshot;
        $snapshotPath = rtrim($directory, '/') . '/php.json';
        $temporary = $snapshotPath . '.' . getmypid() . '.tmp';
        $json = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false || file_put_contents($temporary, $json . PHP_EOL, LOCK_EX) === false) {
            throw new \RuntimeException('写入后付费对账快照失败');
        }
        if (!rename($temporary, $snapshotPath)) {
            throw new \RuntimeException('替换后付费对账快照失败');
        }
        return $snapshotPath;
    }

    /** 只读导出本库账单、intent、消费流水、重试与历史缺口。 */
    public static function loadSnapshot($db = null, int $now = null): array
    {
        $now = $now === null ? time() : $now;
        $bills = self::rows($db, 'getapi_postpaid_bill');
        $intents = self::rows($db, 'getapi_postpaid_intent');
        $fundLogs = self::rows($db, 'pay_fund_log');
        $spends = [];
        $incomes = [];
        foreach ($fundLogs as $fundLog) {
            $notes = (string) ($fundLog['notes'] ?? '');
            $event = self::fundEvent($notes);
            if ($event === '后付费补扣') {
                $event = self::SETTLE_EVENT;
            } elseif ($event === '网关预扣') {
                $event = self::PREPAY_EVENT;
            }
            $money = (string) ($fundLog['money_number'] ?? '');
            $row = [
                'event' => $event,
                'orderid_id' => self::fundOrderNo($notes),
                'money' => $money, 'money_number' => $money,
                'category' => (string) ($fundLog['category'] ?? ''),
                'notes' => $notes,
                'addtime' => (int) ($fundLog['inputtime'] ?? 0),
                'inputtime' => (int) ($fundLog['inputtime'] ?? 0),
            ];
            if ((string) ($fundLog['category'] ?? '') === 'reduce') {
                $spends[] = $row;
            } else {
                $incomes[] = $row;
            }
        }
        $retries = self::rows($db, 'getapi_postpaid_retry');
        $logs = self::rows($db, 'getapi_log');

        $intentByNo = [];
        $intentByTracking = [];
        foreach ($intents as $intent) {
            $intentByNo[(string) ($intent['intent_no'] ?? '')] = $intent;
            $intentByTracking[(string) ($intent['request_id'] ?? '')] = $intent;
        }
        $spendByOrder = [];
        foreach ($spends as $spend) {
            if ((string) ($spend['event'] ?? '') === 'getapi/PostpaidSettle/settle') {
                $spendByOrder[(string) ($spend['orderid_id'] ?? '')] = true;
            }
        }
        $logIds = [];
        foreach ($logs as $log) {
            $logIds[(int) ($log['id'] ?? 0)] = true;
        }
        // 重复跟踪号用全历史聚合（不受快照窗口限制），避免窗口边界漏报重复建单；
        // 只统计 v2 且按 bill_no 去重，与 Python 聚合 SQL 同口径。
        $trackingNumbers = [];
        foreach ($bills as $bill) {
            if ((int) ($bill['protocol_version'] ?? 1) !== 2) {
                continue;
            }
            $tracking = (string) ($bill['tracking_id'] ?? '');
            $number = (string) ($bill['bill_no'] ?? '');
            if ($tracking !== '' && $number !== '') {
                $trackingNumbers[$tracking][$number] = true;
            }
        }
        $duplicateTrackings = [];
        foreach ($trackingNumbers as $tracking => $numbers) {
            if (count($numbers) > 1) {
                $duplicateTrackings[] = $tracking;
            }
        }

        $normalized = [];
        $historical = [];
        foreach ($bills as $bill) {
            $number = (string) ($bill['bill_no'] ?? '');
            $tracking = (string) ($bill['tracking_id'] ?? '');
            $intentNo = (string) ($bill['intent_no'] ?? '');
            $intent = $intentNo !== '' && isset($intentByNo[$intentNo])
                ? $intentByNo[$intentNo] : ($intentByTracking[$tracking] ?? []);
            $orderNo = (string) ($bill['spend_order_no'] ?? '');
            $normalized[] = [
                'bill_no' => $number, 'jk_mark' => (string) ($bill['jk_mark'] ?? ''),
                'tracking_id' => $tracking, 'platform_uid' => (int) ($bill['platform_uid'] ?? 0),
                'protocol_version' => (int) ($bill['protocol_version'] ?? 1),
                'payload_hash' => (string) ($bill['payload_hash'] ?? ''),
                'upstream_cost' => (string) ($bill['upstream_cost'] ?? ''),
                'markup_ratio' => (string) ($bill['markup_ratio'] ?? ''),
                'charge_amount' => (string) ($bill['charge_amount'] ?? ''),
                'deduct_amount' => (string) ($bill['deduct_amount'] ?? ''),
                'php_status' => (string) ($bill['settle_status'] ?? ''), 'python_status' => '',
                'intent_no' => $intentNo, 'intent_status' => (string) ($intent['status'] ?? ''),
                'spend_order_no' => $orderNo,
                'updated_at' => strtotime((string) ($bill['settled_at'] ?? $bill['created_at'] ?? '')) ?: 0,
            ];

            // 历史缺口由当前留存状态推导，绝不生成补扣或资金修复动作。
            if ((int) ($bill['protocol_version'] ?? 1) === 1) {
                $logId = (int) ($bill['call_log_id'] ?? 0);
                if ($logId > 0 && !isset($logIds[$logId])) {
                    $historical[] = ['kind' => 'missing_log', 'bill_no' => $number];
                }
                $positive = self::positive((string) ($bill['charge_amount'] ?? ''))
                    || self::positive((string) ($bill['deduct_amount'] ?? ''));
                if ((string) ($bill['settle_status'] ?? '') === 'settled'
                    && $positive && ($orderNo === '' || !isset($spendByOrder[$orderNo]))) {
                    $historical[] = ['kind' => 'missing_spend', 'bill_no' => $number];
                }
            }
        }

        return [
            'schema_version' => 1, 'source' => 'php', 'captured_at' => $now,
            'bills' => self::windowBills($normalized, $now - self::SNAPSHOT_WINDOW_DAYS * 86400, 'php'),
            'intents' => array_values($intents),
            'spends' => array_values($spends), 'incomes' => array_values($incomes),
            'retries' => array_values($retries),
            'duplicate_trackings' => $duplicateTrackings,
            'outbox' => [], 'auth' => ['total' => 0, 'auth_failures' => 0],
            'historical_gaps' => $historical,
        ];
    }

    public static function compare(array $python, array $php, int $now = null): array
    {
        $now = $now === null ? time() : $now;
        $counts = array_fill_keys(self::DIFFERENCE_TYPES, 0);
        $details = array_fill_keys(self::DIFFERENCE_TYPES, []);
        $errors = [];
        if ((int) ($python['schema_version'] ?? 0) !== 1) {
            $errors[] = 'python snapshot schema_version unsupported';
        }
        if ((int) ($php['schema_version'] ?? 0) !== 1) {
            $errors[] = 'php snapshot schema_version unsupported';
        }
        $captured = $php['captured_at'] ?? null;
        if (!$errors) {
            if (!is_int($captured)) {
                $errors[] = 'php snapshot captured_at invalid';
            } elseif ($now - $captured > 900) {
                $errors[] = 'php snapshot stale';
            } elseif ($captured - $now > 60) {
                $errors[] = 'php snapshot from future';
            }
        }
        if ($errors) {
            return ['passed' => false, 'counts' => $counts, 'alerts' => [], 'errors' => $errors];
        }

        $cutoff = (int) $captured - self::SNAPSHOT_WINDOW_DAYS * 86400;
        $pyBills = self::windowBills(self::v2Bills($python['bills'] ?? []), $cutoff, 'python');
        $phpBills = self::windowBills(self::v2Bills($php['bills'] ?? []), $cutoff, 'php');
        $pyByNo = self::indexBills($pyBills);
        $phpByNo = self::indexBills($phpBills);
        foreach (array_diff_key($pyByNo, $phpByNo) as $no => $row) {
            // abnormal 按设计不创建 outbox、不通知代理，因而不创建 PHP 账单；
            // 它仍由 abnormal_over_15m 独立告警，补录为 pending 后必须恢复双边核对。
            if ((string) ($row['python_status'] ?? '') === 'abnormal') {
                continue;
            }
            $details['missing_php_bill'][] = $no;
        }
        foreach (array_diff_key($phpByNo, $pyByNo) as $no => $row) {
            $details['missing_python_bill'][] = $no;
        }
        foreach (array_intersect_key($pyByNo, $phpByNo) as $no => $pyRow) {
            $phpRow = $phpByNo[$no];
            foreach (['upstream_cost', 'markup_ratio', 'charge_amount', 'deduct_amount'] as $field) {
                if ((string) ($pyRow[$field] ?? '') !== (string) ($phpRow[$field] ?? '')) {
                    $details['amount_mismatch'][] = $no;
                    break;
                }
            }
            foreach (['jk_mark', 'tracking_id', 'platform_uid', 'payload_hash'] as $field) {
                if ((string) ($pyRow[$field] ?? '') !== (string) ($phpRow[$field] ?? '')) {
                    $details['payload_conflict'][] = $no;
                    break;
                }
            }
            $pySuccess = (string) ($pyRow['python_status'] ?? '') === 'success';
            $phpSettled = (string) ($phpRow['php_status'] ?? '') === 'settled';
            if ($pySuccess !== $phpSettled) {
                $details['status_mismatch'][] = $no;
            }
        }
        $intentByNo = [];
        foreach ($php['intents'] ?? [] as $intent) {
            $intentByNo[(string) ($intent['intent_no'] ?? '')] = $intent;
        }
        $spendOrders = [];
        $prepayOrders = [];
        foreach ($php['spends'] ?? [] as $spend) {
            $event = (string) ($spend['event'] ?? '');
            if ($event === self::SETTLE_EVENT) {
                $spendOrders[(string) ($spend['orderid_id'] ?? '')] = true;
            } elseif ($event === self::PREPAY_EVENT) {
                $prepayOrders[(string) ($spend['orderid_id'] ?? '')] = true;
            }
        }
        $incomeOrders = [];
        foreach ($php['incomes'] ?? [] as $income) {
            $incomeOrders[(string) ($income['orderid_id'] ?? '')] = true;
        }
        foreach ($phpByNo as $no => $phpRow) {
            if ((string) ($phpRow['php_status'] ?? '') !== 'settled') {
                continue;
            }
            $intentNo = (string) ($phpRow['intent_no'] ?? '');
            $intent = $intentByNo[$intentNo] ?? [];
            if ($intentNo === '' || (string) ($intent['status'] ?? '') === '') {
                $details['missing_intent'][] = $no;
            } elseif ((string) $intent['status'] !== 'settled'
                && !in_array($no, $details['status_mismatch'], true)) {
                $details['status_mismatch'][] = $no;
            }
            // 预扣冲正后资金落点有三种：补扣 reduce 流水、多退 add 流水（同 PB 单号）、
            // delta=0 不动账时落在 intent.prepay_order_no 对应的预扣 PP 流水。三者缺一即真缺失。
            $positive = self::positive((string) ($phpRow['deduct_amount'] ?? ''));
            $orderNo = (string) ($phpRow['spend_order_no'] ?? '');
            $prepayNo = (string) ($intent['prepay_order_no'] ?? '');
            if ($orderNo === '') {
                if ($positive || self::positive((string) ($intent['prepay_point'] ?? ''))) {
                    $details['missing_spend'][] = $no;
                }
                continue;
            }
            $landed = isset($spendOrders[$orderNo]) || isset($incomeOrders[$orderNo])
                || ($prepayNo !== '' && isset($prepayOrders[$prepayNo]));
            if (!$landed) {
                $details['missing_spend'][] = $no;
            }
        }

        $duplicates = array_unique(array_merge(
            self::duplicates($pyBills), self::duplicates($phpBills),
            array_filter(array_map('strval', $python['duplicate_trackings'] ?? []), 'strlen'),
            array_filter(array_map('strval', $php['duplicate_trackings'] ?? []), 'strlen')
        ));
        sort($duplicates);
        $details['duplicate_tracking'] = $duplicates;
        $details['historical_retained_gap'] = array_values(array_unique(array_merge(
            self::historyGaps($python), self::historyGaps($php)
        ), SORT_REGULAR));
        sort($details['historical_retained_gap']);
        foreach (self::DIFFERENCE_TYPES as $type) {
            $counts[$type] = count($details[$type]);
        }

        $alerts = [];
        $abnormal = array_filter($pyBills, function ($row) use ($now) {
            return ($row['python_status'] ?? '') === 'abnormal'
                && $now - (int) ($row['updated_at'] ?? 0) >= 900;
        });
        $unknown = array_filter($php['intents'] ?? [], function ($row) use ($now) {
            return ($row['status'] ?? '') === 'unknown'
                && $now - (int) ($row['updated_at'] ?? 0) >= 1800;
        });
        $retries = array_filter($php['retries'] ?? [], function ($row) use ($now) {
            return $now - (int) ($row['created_at'] ?? 0) >= 86400;
        });
        // 通知终止只统计存在于 Python 快照且未闭环的账单（已 success 的残留 dead/stop 不算）。
        $stops = [];
        foreach (array_merge($python['outbox'] ?? [], $python['notice_stops'] ?? []) as $row) {
            $isDead = (string) ($row['status'] ?? '') === 'dead'
                || (string) ($row['notice_status'] ?? '') === 'stop';
            $no = (string) ($row['bill_no'] ?? '');
            if ($isDead && isset($pyByNo[$no])
                && (string) ($pyByNo[$no]['python_status'] ?? '') !== 'success') {
                $stops[$no] = true;
            }
        }
        foreach ([
            'abnormal_over_15m' => count($abnormal), 'unknown_over_30m' => count($unknown),
            'retry_over_24h' => count($retries),
            'notification_stop' => count($stops),
            'amount_mismatch' => $counts['amount_mismatch'],
            'duplicate_tracking' => $counts['duplicate_tracking'],
        ] as $name => $count) {
            if ($count > 0) {
                $alerts[$name] = $count;
            }
        }
        $auth = $python['auth'] ?? [];
        $total = (int) ($auth['total'] ?? 0);
        $failures = (int) ($auth['auth_failures'] ?? 0);
        if ($total >= 20 && $failures * 5 >= $total) {
            $alerts['auth_failure_rate'] = $failures;
        }

        $failed = false;
        foreach ($counts as $type => $count) {
            if ($type !== 'historical_retained_gap' && $count > 0) {
                $failed = true;
            }
        }
        return [
            'passed' => !$failed && !$alerts, 'counts' => $counts,
            'alerts' => $alerts, 'errors' => [], 'details' => $details,
        ];
    }

    private static function rows($db, string $table): array
    {
        $query = $db === null ? Db::name($table) : $db->name($table);
        $rows = $query->select();
        return is_array($rows) ? array_values($rows) : [];
    }

    /** 窗口过滤：保留窗口内有变动的、未终态的、以及年龄未知的（fail-safe 不丢）。 */
    private static function windowBills(array $rows, int $cutoff, string $source): array
    {
        $field = $source === 'python' ? 'python_status' : 'php_status';
        $terminal = $source === 'python' ? 'success' : 'settled';
        return array_values(array_filter($rows, function ($row) use ($cutoff, $field, $terminal) {
            $updated = (int) ($row['updated_at'] ?? 0);
            return $updated === 0 || $updated >= $cutoff
                || (string) ($row[$field] ?? '') !== $terminal;
        }));
    }

    private static function v2Bills(array $rows): array
    {
        return array_values(array_filter($rows, function ($row) {
            return (int) ($row['protocol_version'] ?? 1) === 2;
        }));
    }

    private static function indexBills(array $rows): array
    {
        $indexed = [];
        foreach ($rows as $row) {
            if ((string) ($row['bill_no'] ?? '') !== '') {
                $indexed[(string) $row['bill_no']] = $row;
            }
        }
        return $indexed;
    }

    private static function duplicates(array $rows): array
    {
        $seen = [];
        foreach ($rows as $row) {
            $tracking = (string) ($row['tracking_id'] ?? '');
            if ($tracking !== '') {
                $seen[$tracking][(string) ($row['bill_no'] ?? '')] = true;
            }
        }
        $duplicates = [];
        foreach ($seen as $tracking => $numbers) {
            if (count($numbers) > 1) {
                $duplicates[] = $tracking;
            }
        }
        return $duplicates;
    }

    private static function historyGaps(array $snapshot): array
    {
        $gaps = [];
        foreach ($snapshot['historical_gaps'] ?? [] as $gap) {
            if (!is_array($gap)) {
                continue;
            }
            $identity = $gap['bill_no'] ?? $gap['tracking_id'] ?? $gap['id'] ?? '';
            $gaps[] = ($snapshot['source'] ?? '') . '|' . ($gap['kind'] ?? '') . '|' . $identity;
        }
        return $gaps;
    }

    private static function fundEvent(string $notes): string
    {
        $pos = strpos($notes, ':');
        return $pos === false ? $notes : substr($notes, 0, $pos);
    }

    private static function fundOrderNo(string $notes): string
    {
        if (preg_match('/订单号：([^，,]+)/u', $notes, $matches)) {
            return trim($matches[1]);
        }
        return '';
    }

    private static function positive(string $value): bool
    {
        return $value !== '' && preg_match('/^[0-9]+(?:\.[0-9]+)?$/D', $value)
            && ltrim($value, '0.') !== '';
    }
}
