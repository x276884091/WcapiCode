<?php
/*
本模块版权所有：网程科技（http://www.phpwc.com），QQ：276884091，微信：16638312565
*/
// 公共转账服务（支付宝 / 微信）

namespace app\common\library;

use think\Db;

/**
 * 转账公共服务类
 *
 * 使用示例：
 *   $result = \app\common\library\TransferService::transfer([
 *       'type'      => 'alipay',     // alipay/wechat 或 1=微信 2=支付宝
 *       'account'   => '13800138000',
 *       'amount'    => 0.10,
 *       'real_name' => '张三',
 *       'remark'    => '佣金结算',
 *   ]);
 *
 * 返回：
 *   ['status' => 1|2, 'msg' => '...', 'out_biz_no' => 'T...', 'order_id' => '...']
 */
class TransferService
{
    /**
     * 通道常量
     */
    const TYPE_WECHAT = 1;
    const TYPE_ALIPAY = 2;

    /**
     * 统一转账入口
     *
     * @param array $params 业务参数
     *   - type      string|int  通道：'wechat'/'alipay' 或 1/2（必填）
     *   - account   string      接收人账号（必填，微信传 openid，支付宝传登录号或 2088UID）
     *   - amount    float       转账金额（元，必填，>0）
     *   - real_name string      收款人真实姓名（支付宝必填）
     *   - remark    string      转账备注（可选）
     *   - out_biz_no string     外部单号（可选，不传则自动生成）
     * @return array
     */
    public static function transfer(array $params)
    {
        // 1. 通道归一化
        $type = self::normalizeType($params['type'] ?? '');
        if ($type === 0) {
            return ['status' => 2, 'msg' => '不支持的转账通道'];
        }

        // 2. 参数校验
        $amount    = floatval($params['amount'] ?? 0);
        $account   = trim((string)($params['account'] ?? ''));
        $real_name = trim((string)($params['real_name'] ?? ''));
        $remark    = trim((string)($params['remark'] ?? ''));

        if ($amount <= 0)     return ['status' => 2, 'msg' => '转账金额必须大于0'];
        if (empty($account))  return ['status' => 2, 'msg' => '收款账号不能为空'];
        if ($type === self::TYPE_ALIPAY && empty($real_name)) {
            return ['status' => 2, 'msg' => '支付宝转账必须填写收款人真实姓名'];
        }

        // 3. 生成或使用外部单号
        $out_biz_no = $params['out_biz_no'] ?? ('T' . date('YmdHis') . rand(1000, 9999));

        // 4. 组装数据
        $data = [
            'out_biz_no' => $out_biz_no,
            'amount'     => $amount,
            'account'    => $account,
            'real_name'  => $real_name,
            'remark'     => $remark,
        ];

        // 5. 派发
        $result = $type === self::TYPE_WECHAT
            ? self::wxTransfer($data)
            : self::aliTransfer($data);

        // 6. 回填外部单号便于调用方关联
        $result['out_biz_no'] = $out_biz_no;
        return $result;
    }

    /**
     * 通道字符串/数字归一化为内部常量
     * @param mixed $type
     * @return int 0=未知 1=微信 2=支付宝
     */
    protected static function normalizeType($type)
    {
        if (is_numeric($type)) {
            $t = intval($type);
            return in_array($t, [self::TYPE_WECHAT, self::TYPE_ALIPAY]) ? $t : 0;
        }
        $type = strtolower(trim((string)$type));
        $map = [
            'wechat' => self::TYPE_WECHAT, 'wx' => self::TYPE_WECHAT, '微信' => self::TYPE_WECHAT,
            'alipay' => self::TYPE_ALIPAY, 'ali' => self::TYPE_ALIPAY, '支付宝' => self::TYPE_ALIPAY,
        ];
        return $map[$type] ?? 0;
    }

    /**
     * 读取 transfer 模块配置
     * @return array
     */
    protected static function getSetting()
    {
        $row = Db::name('module')->where('module', 'transfer')->find();
        return !empty($row['setting']) ? unserialize($row['setting']) : [];
    }

    /**
     * 写调试日志
     * @param string $msg
     */
    protected static function debugLog($msg)
    {
        $logFile = ROOT_PATH . 'runtime/log/transfer_debug.log';
        $line = '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
        @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
    }

    /**
     * 微信 V3 商家转账到零钱（平台公钥模式）
     * @param array $data
     * @return array
     */
    protected static function wxTransfer(array $data)
    {
        self::debugLog('wxTransfer start, data=' . json_encode($data, JSON_UNESCAPED_UNICODE));

        $setting = self::getSetting();
        $mchid     = $setting['wx_mchid'] ?? '';
        $appid     = $setting['wx_appid'] ?? '';
        $serial    = $setting['wx_serial'] ?? '';
        $privKey   = $setting['wx_private_key_path'] ?? '';
        $pubKey    = $setting['wx_public_key_path'] ?? '';
        $pubKeyId  = $setting['wx_public_key_id'] ?? '';
        $sceneId   = $setting['wx_transfer_scene_id'] ?? '1003';
        $sceneInfo = $setting['wx_transfer_scene_report_infos'] ?? '';

        if (empty($mchid) || empty($serial) || empty($privKey) || empty($pubKey) || empty($pubKeyId)) {
            self::debugLog('wxTransfer fail: 参数未配置完整');
            return ['status' => 2, 'msg' => '微信转账参数未配置完整'];
        }

        $privKeyFull = ROOT_PATH . ltrim($privKey, '/');
        $pubKeyFull  = ROOT_PATH . ltrim($pubKey, '/');
        if (!file_exists($privKeyFull)) {
            return ['status' => 2, 'msg' => '微信私钥文件不存在：' . $privKey];
        }
        if (!file_exists($pubKeyFull)) {
            return ['status' => 2, 'msg' => '微信平台公钥文件不存在：' . $pubKey];
        }

        try {
            $instance = \WeChatPay\Builder::factory([
                'mchid'      => $mchid,
                'serial'     => $serial,
                'privateKey' => \WeChatPay\Crypto\Rsa::from('file://' . $privKeyFull, \WeChatPay\Crypto\Rsa::KEY_TYPE_PRIVATE),
                'certs'      => [
                    $pubKeyId => \WeChatPay\Crypto\Rsa::from('file://' . $pubKeyFull, \WeChatPay\Crypto\Rsa::KEY_TYPE_PUBLIC),
                ],
            ]);

            // 场景报备信息
            $reportInfos = [];
            if (!empty($sceneInfo)) {
                $decoded = json_decode($sceneInfo, true);
                if (is_array($decoded)) $reportInfos = $decoded;
            }
            if (empty($reportInfos)) {
                $reportInfos = [
                    ['info_type' => '任务名称', 'info_content' => '佣金结算'],
                    ['info_type' => '任务说明', 'info_content' => '快捷转账'],
                ];
            }

            $body = [
                'appid'                       => $appid,
                'out_bill_no'                 => $data['out_biz_no'],
                'transfer_scene_id'           => $sceneId,
                'openid'                      => $data['account'],
                'transfer_amount'             => intval($data['amount'] * 100),
                'transfer_remark'             => mb_substr($data['remark'] ?: '快捷转账', 0, 32),
                'transfer_scene_report_infos' => $reportInfos,
            ];

            // 收款人姓名加密（金额≥2000元时必传）
            if (!empty($data['real_name'])) {
                $body['user_name'] = \WeChatPay\Crypto\Rsa::encrypt(
                    $data['real_name'],
                    $instance->config['certs'][$pubKeyId]
                );
            }

            self::debugLog('wxTransfer body=' . json_encode($body, JSON_UNESCAPED_UNICODE));
            $resp       = $instance->chain('v3/fund-app/mch-transfer/transfer-bills')->post(['json' => $body]);
            $statusCode = $resp->getStatusCode();
            $result     = json_decode((string)$resp->getBody(), true);
            self::debugLog("wxTransfer resp status={$statusCode} body=" . json_encode($result, JSON_UNESCAPED_UNICODE));

            if (($statusCode == 200 || $statusCode == 202) && isset($result['transfer_bill_no'])) {
                return [
                    'status'   => 1,
                    'msg'      => '提交成功' . (($result['state'] ?? '') === 'WAIT_USER_CONFIRM' ? '，等待用户确认' : ''),
                    'order_id' => $result['transfer_bill_no'],
                ];
            }

            // 失败原因聚合
            $msg  = $result['message'] ?? '';
            $code = $result['code'] ?? $statusCode;
            if (!empty($result['detail'])) {
                $detail = is_array($result['detail'])
                    ? json_encode($result['detail'], JSON_UNESCAPED_UNICODE)
                    : (string)$result['detail'];
                $msg .= ' 详情:' . $detail;
            }
            if ($msg === '') {
                $raw = is_string($result) ? $result : json_encode($result, JSON_UNESCAPED_UNICODE);
                $msg = '原始返回:' . mb_substr((string)$raw, 0, 300);
            }
            return ['status' => 2, 'msg' => $msg . ' (' . $code . ')'];
        } catch (\Exception $e) {
            self::debugLog('wxTransfer exception: ' . $e->getMessage());
            return ['status' => 2, 'msg' => '微信SDK调用异常：' . $e->getMessage()];
        }
    }

    /**
     * 支付宝单笔转账（证书模式，alipay.fund.trans.uni.transfer）
     * @param array $data
     * @return array
     */
    protected static function aliTransfer(array $data)
    {
        self::debugLog('aliTransfer start, data=' . json_encode($data, JSON_UNESCAPED_UNICODE));

        $setting        = self::getSetting();
        $appid          = $setting['ali_appid'] ?? '';
        $privateKey     = $setting['ali_private_key'] ?? '';
        $appCertPath    = $setting['ali_app_cert_path'] ?? '';
        $alipayRootPath = $setting['ali_alipay_root_path'] ?? '';
        $alipayCertPath = $setting['ali_alipay_cert_path'] ?? '';

        if (empty($appid) || empty($privateKey) || empty($appCertPath) || empty($alipayRootPath) || empty($alipayCertPath)) {
            return ['status' => 2, 'msg' => '支付宝转账参数未配置完整'];
        }

        $appCertFull  = ROOT_PATH . ltrim($appCertPath, '/');
        $rootCertFull = ROOT_PATH . ltrim($alipayRootPath, '/');
        $aliCertFull  = ROOT_PATH . ltrim($alipayCertPath, '/');
        foreach (['应用证书' => $appCertFull, '根证书' => $rootCertFull, '支付宝公钥证书' => $aliCertFull] as $k => $v) {
            if (!file_exists($v)) {
                return ['status' => 2, 'msg' => "支付宝{$k}文件不存在"];
            }
        }

        try {
            include_once ROOT_PATH . 'extend/WeChatDeveloper/include.php';
            $alipay = new \AliPay\Transfer([
                'appid'            => $appid,
                'private_key'      => $privateKey,
                'app_cert_path'    => $appCertFull,
                'alipay_root_path' => $rootCertFull,
                'alipay_cert_path' => $aliCertFull,
                'sign_type'        => 'RSA2',
            ]);

            // 账号类型识别：2088 开头是 UID，否则当登录号
            $payeeType = preg_match('/^2088\d+$/', $data['account']) ? 'ALIPAY_USERID' : 'ALIPAY_LOGON_ID';

            $options = [
                'out_biz_no'   => $data['out_biz_no'],
                'payee_info'   => [
                    'identity'      => $data['account'],
                    'identity_type' => $payeeType,
                ],
                'trans_amount' => $data['amount'],
                'product_code' => 'TRANS_ACCOUNT_NO_PWD',
                'biz_scene'    => 'DIRECT_TRANSFER',
                'order_title'  => $data['remark'] ?: '快捷转账',
                'remark'       => $data['remark'] ?: '快捷转账',
            ];
            if (!empty($data['real_name'])) {
                $options['payee_info']['name'] = $data['real_name'];
            }

            // 合规字段：transfer_scene_name + transfer_scene_report_infos（顶层）
            // info_type / info_content 为支付宝固定值要求
            $transferSceneName = $setting['ali_transfer_scene_name'] ?? '佣金报酬';
            $options['transfer_scene_name']        = $transferSceneName;
            $options['transfer_scene_report_infos'] = [
                [
                    'info_type'    => '佣金报酬说明',
                    'info_content' => date('Y') . '年' . date('m') . '月' . date('d') . '日网站合作推广佣金结算',
                ],
            ];

            self::debugLog('aliTransfer options=' . json_encode($options, JSON_UNESCAPED_UNICODE));
            $result = $alipay->create($options);
            self::debugLog('aliTransfer result=' . json_encode($result, JSON_UNESCAPED_UNICODE));

            // BasicAliPay::getResult() 已展平 wrapper，直接读取内层字段
            // 兼容：若 SDK 未来返回带 wrapper 的结构则自动适配
            $resp = $result['alipay_fund_trans_uni_transfer_response'] ?? $result;

            if (!empty($resp['code']) && $resp['code'] == '10000') {
                return [
                    'status'   => 1,
                    'msg'      => $resp['msg'] ?? '转账成功',
                    'order_id' => $resp['order_id'] ?? '',
                ];
            }

            // 失败原因聚合（兼容多种返回结构）
            $resp = $resp
                ?? $result['error_response']
                ?? (is_array($result) ? $result : []);

            $parts = [];
            if (!empty($resp['sub_msg']))  $parts[] = $resp['sub_msg'];
            if (!empty($resp['sub_code'])) $parts[] = '[' . $resp['sub_code'] . ']';
            if (empty($parts) && !empty($resp['msg']))  $parts[] = $resp['msg'];
            if (empty($parts) && !empty($resp['code'])) $parts[] = '[' . $resp['code'] . ']';

            if (empty($parts)) {
                $raw = is_string($result) ? $result : json_encode($result, JSON_UNESCAPED_UNICODE);
                $parts[] = ($raw === '' || $raw === false || $raw === 'null')
                    ? '支付宝接口无响应（请检查证书/appid/网络/IP白名单）'
                    : '转账失败，原始返回：' . mb_substr((string)$raw, 0, 300);
            }
            return ['status' => 2, 'msg' => implode(' ', $parts)];
        } catch (\Exception $e) {
            self::debugLog('aliTransfer exception: ' . $e->getMessage());
            $extra = '';
            if (method_exists($e, 'getRaw')) {
                $raw = $e->getRaw();
                if (!empty($raw)) {
                    $extra = ' 返回:' . mb_substr(is_array($raw) ? json_encode($raw, JSON_UNESCAPED_UNICODE) : (string)$raw, 0, 300);
                }
            }
            return ['status' => 2, 'msg' => '支付宝接口异常：' . $e->getMessage() . $extra];
        }
    }
}
