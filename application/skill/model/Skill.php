<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | Skill 模型（表 yzn_skill_list）
// +----------------------------------------------------------------------
namespace app\skill\model;

use think\Model;

class Skill extends Model
{
    // 显式指定表名（不含前缀），禁用 $table
    protected $name = 'skill_list';

    protected $autoWriteTimestamp = true;

    protected $append = [
        'status_text',
        'icon_bg',
        'tags_arr',
        'classify_name',
        'prompt_arr',
    ];

    public static $statusMap = [
        0 => '下线',
        1 => '上线',
    ];

    public function getStatusTextAttr($value, $data)
    {
        $status = isset($data['status']) ? $data['status'] : 0;
        return isset(self::$statusMap[$status]) ? self::$statusMap[$status] : '未知';
    }

    /**
     * 图标底色：按 mark 哈希稳定取色（同一 Skill 前后台颜色一致）
     */
    public function getIconBgAttr($value, $data)
    {
        $palette = ['#2563EB', '#7C3AED', '#0EA5E9', '#F59E0B', '#10B981', '#EF4444', '#6366F1', '#14B8A6'];
        $mark    = isset($data['mark']) ? (string) $data['mark'] : '';
        return $palette[crc32($mark) % count($palette)];
    }

    /**
     * 标签数组（逗号分隔存储，过滤空项）
     */
    public function getTagsArrAttr($value, $data)
    {
        $tags = isset($data['tags']) ? (string) $data['tags'] : '';
        return array_values(array_filter(array_map('trim', explode(',', $tags)), 'strlen'));
    }

    /**
     * 提示词用例（问答对）数组：prompt_array 存 JSON [{"prompt":"...","agent":"..."}]；
     * 兼容旧字符串条目（→ agent 为空）与纯文本（空行分块，块内首行 prompt、余下 agent）
     */
    public function getPromptArrAttr($value, $data)
    {
        $raw = isset($data['prompt_array']) ? trim((string) $data['prompt_array']) : '';
        if ($raw === '') {
            return [];
        }
        $list = json_decode($raw, true);
        if (!is_array($list)) {
            $list = [];
            $text = str_replace(["\r\n", "\r"], "\n", $raw);
            foreach (preg_split('/\n\s*\n/', $text) as $block) {
                $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), 'strlen'));
                if ($lines) {
                    $list[] = ['prompt' => array_shift($lines), 'agent' => implode("\n", $lines)];
                }
            }
        }
        $out = [];
        foreach ((array) $list as $item) {
            if (is_array($item)) {
                $prompt = isset($item['prompt']) ? trim((string) $item['prompt']) : '';
                $agent  = isset($item['agent']) ? trim((string) $item['agent']) : '';
            } elseif (is_scalar($item)) {
                $prompt = trim((string) $item);
                $agent  = '';
            } else {
                continue;
            }
            if ($prompt === '') {
                continue;
            }
            $out[] = ['prompt' => $prompt, 'agent' => $agent];
        }
        return $out;
    }

    /**
     * 提示词用例写入：后台表单为「空行分块问答对」文本（首行 prompt、次行 agent），数组或 JSON 也可直接写入，统一规范为 JSON 数组串
     */
    public function setPromptArrayAttr($value)
    {
        if (is_array($value)) {
            $items = $value;
        } else {
            $raw = trim((string) $value);
            if ($raw === '') {
                return '';
            }
            $items = json_decode($raw, true);
            if (!is_array($items)) {
                $items = [];
                $text = str_replace(["\r\n", "\r"], "\n", $raw);
                foreach (preg_split('/\n\s*\n/', $text) as $block) {
                    $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), 'strlen'));
                    if ($lines) {
                        $items[] = ['prompt' => array_shift($lines), 'agent' => implode("\n", $lines)];
                    }
                }
            }
        }
        $out = [];
        foreach ($items as $item) {
            if (is_array($item)) {
                $prompt = isset($item['prompt']) ? trim((string) $item['prompt']) : '';
                $agent  = isset($item['agent']) ? trim((string) $item['agent']) : '';
            } elseif (is_scalar($item)) {
                $prompt = trim((string) $item);
                $agent  = '';
            } else {
                continue;
            }
            if ($prompt === '') {
                continue;
            }
            $out[] = ['prompt' => $prompt, 'agent' => $agent];
        }
        return $out ? json_encode($out, JSON_UNESCAPED_UNICODE) : '';
    }

    /**
     * 分类名称（静态缓存映射，避免逐行查库）
     */
    public function getClassifyNameAttr($value, $data)
    {
        static $map = null;
        if ($map === null) {
            // 分类映射缓存 300s（与前台 /skill 列表共用 front:skill:* 前缀）
            $map = cache('front:skill:classify_map');
            if (!is_array($map)) {
                $map = Classify::column('name', 'mark');
                cache('front:skill:classify_map', $map, 300);
            }
        }
        $mark = isset($data['classify']) ? (string) $data['classify'] : '';
        return isset($map[$mark]) ? $map[$mark] : '';
    }
}