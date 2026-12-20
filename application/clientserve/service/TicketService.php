<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | 客户服务 - 工单公共服务
// +----------------------------------------------------------------------
namespace app\clientserve\service;

use think\Db;
use think\facade\Cache;

class TicketService
{
    /**
     * 默认配置：读取 install/setting.php 作为唯一默认值真值源
     */
    public static function defaultSettings()
    {
        $file = APP_PATH . 'clientserve' . DS . 'install' . DS . 'setting.php';
        $default = is_file($file) ? include $file : [];
        return is_array($default) ? $default : [];
    }

    /**
     * 当前模块设置（yzn_module.setting，带默认值兜底；同请求静态缓存）
     */
    public static function settings($refresh = false)
    {
        static $cache = null;
        if ($cache === null || $refresh) {
            $row = Db::name('module')->where('module', 'clientserve')->value('setting');
            $saved = $row ? @unserialize($row) : [];
            if (!is_array($saved)) {
                $saved = [];
            }
            $cache = array_merge(self::defaultSettings(), $saved);
        }
        return $cache;
    }

    public static function typeNames()
    {
        return [
            'custom'      => '接口定制申请',
            'feedback'    => '问题反馈',
            'invoice'     => '发票申请',
            'cooperation' => '商务合作',
        ];
    }

    public static function typeName($type)
    {
        $names = self::typeNames();
        return isset($names[$type]) ? $names[$type] : '';
    }

    public static function prefixMap()
    {
        return [
            'custom'      => 'CUS',
            'feedback'    => 'FDB',
            'invoice'     => 'INV',
            'cooperation' => 'COOP',
        ];
    }

    public static function table($type)
    {
        $tables = [
            'custom'      => 'clientserve_custom',
            'feedback'    => 'clientserve_feedback',
            'invoice'     => 'clientserve_invoice',
            'cooperation' => 'clientserve_cooperation',
        ];
        if (!isset($tables[$type])) {
            throw new \InvalidArgumentException('未知的客户服务类型：' . $type);
        }
        return $tables[$type];
    }

    public static function isEnabled($type)
    {
        $settings = self::settings();
        $key = 'form_' . $type . '_enable';
        return !empty($settings[$key]);
    }

    public static function statusText($status)
    {
        $map = [0 => '待受理', 1 => '处理中', 2 => '已完成', 3 => '已驳回'];
        $status = (int)$status;
        return isset($map[$status]) ? $map[$status] : '未知';
    }

    public static function notifyStatusText($status)
    {
        $map = [0 => '未发送', 1 => '已发送', 2 => '发送失败'];
        $status = (int)$status;
        return isset($map[$status]) ? $map[$status] : '未知';
    }

    public static function categoryMap($type)
    {
        $maps = [
            'custom'      => ['api' => 'API接口', 'skill' => 'skill'],
            'feedback'    => ['api' => 'API接口', 'skill' => 'skill', 'platform' => '平台功能'],
            'invoice'     => ['normal' => '普通发票', 'special' => '专用发票'],
            'cooperation' => ['agent' => '代理业务合作', 'upstream' => '上游业务合作', 'other' => '其他业务合作'],
        ];
        return isset($maps[$type]) ? $maps[$type] : [];
    }

    public static function categoryValue($type, $row)
    {
        if ($type === 'invoice') {
            return isset($row['invoice_type']) ? (string)$row['invoice_type'] : '';
        }
        return isset($row['category']) ? (string)$row['category'] : '';
    }

    public static function categoryText($type, $value)
    {
        $map = self::categoryMap($type);
        return isset($map[$value]) ? $map[$value] : (string)$value;
    }

    public static function titleTypeText($value)
    {
        $map = ['personal' => '个人', 'company' => '企业'];
        return isset($map[$value]) ? $map[$value] : (string)$value;
    }

    public static function invoiceTypeText($value)
    {
        return self::categoryText('invoice', $value);
    }

    public static function code($type, $id)
    {
        $prefixes = self::prefixMap();
        $prefix = isset($prefixes[$type]) ? $prefixes[$type] : 'CS';
        return $prefix . '-' . (int)$id;
    }

    /**
     * 解除入库时的一次 HTML 转义（前台 Homebase filter / 后台手动 htmlspecialchars），
     * 列表 JSON 输出给前端表格组件（Theme.util.escape / layui escape）时由组件完成唯一一次转义
     */
    public static function plain($text)
    {
        return htmlspecialchars_decode((string)$text, ENT_QUOTES);
    }

    /**
     * 列表摘要（纯文本，已解除一次转义，交给前端组件转义后展示）
     */
    public static function summary($type, $row)
    {
        if ($type === 'invoice') {
            $text = isset($row['invoice_title']) ? (string)$row['invoice_title'] : '';
        } else {
            $text = isset($row['content']) ? (string)$row['content'] : '';
        }
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags(self::plain($text))));
        if (mb_strlen($text, 'UTF-8') > 60) {
            $text = mb_substr($text, 0, 60, 'UTF-8') . '…';
        }
        return $text;
    }

    public static function isHttpUrl($url)
    {
        $url = trim((string)$url);
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        return $scheme === 'http' || $scheme === 'https';
    }

    public static function userAgent($request)
    {
        $ua = (string)$request->server('HTTP_USER_AGENT', '');
        if (mb_strlen($ua, 'UTF-8') > 255) {
            $ua = mb_substr($ua, 0, 255, 'UTF-8');
        }
        return $ua;
    }

    public static function checkRateLimit($type, $uid = 0, $ip = '')
    {
        $settings = self::settings();
        if (empty($settings['rate_limit_enable'])) {
            return true;
        }
        $who = self::rateWho($uid, $ip);
        $now = time();
        $interval = max(0, (int)$settings['rate_limit_interval']);
        $daily = max(0, (int)$settings['rate_limit_daily']);
        $last = (int)Cache::get('cs_rl_last_' . $type . '_' . $who, 0);
        if ($interval > 0 && $last > 0 && ($now - $last) < $interval) {
            return false;
        }
        if ($daily > 0) {
            $dayKey = 'cs_rl_day_' . $type . '_' . $who . '_' . date('Ymd', $now);
            $count = (int)Cache::get($dayKey, 0);
            if ($count >= $daily) {
                return false;
            }
        }
        return true;
    }

    public static function markRateLimit($type, $uid = 0, $ip = '')
    {
        $settings = self::settings();
        $who = self::rateWho($uid, $ip);
        $now = time();
        $interval = max(60, (int)$settings['rate_limit_interval']);
        Cache::set('cs_rl_last_' . $type . '_' . $who, $now, $interval);
        $dayKey = 'cs_rl_day_' . $type . '_' . $who . '_' . date('Ymd', $now);
        $count = (int)Cache::get($dayKey, 0);
        Cache::set($dayKey, $count + 1, 86400);
    }

    protected static function rateWho($uid, $ip)
    {
        return ((int)$uid > 0) ? ('u' . (int)$uid) : ('ip' . md5((string)$ip));
    }
}
