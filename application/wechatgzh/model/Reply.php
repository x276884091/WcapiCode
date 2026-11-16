<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | 公众号自动回复模型
// +----------------------------------------------------------------------
namespace app\wechatgzh\model;

use think\Model;

class Reply extends Model
{
    protected $name = 'wechatgzh_reply';
    protected $autoWriteTimestamp = false;

    /**
     * 写入前自动填充时间（统一使用 inputtime / updatetime 字段名）
     */
    protected static function init()
    {
        self::beforeInsert(function ($row) {
            $now = time();
            if (empty($row->inputtime)) {
                $row->inputtime = $now;
            }
            $row->updatetime = $now;
        });
        self::beforeUpdate(function ($row) {
            $row->updatetime = time();
        });
    }

    /**
     * 命中关键词（支持逗号分割多关键词）
     * @param string $content 用户发送内容
     * @return array|null
     */
    public function matchKeyword($content)
    {
        $content = trim($content);
        if ($content === '') {
            return null;
        }
        // 完全匹配优先（keyword 字段支持逗号分割多个关键词）
        $exactList = self::where(['type' => 'keyword', 'status' => 1, 'match_mode' => 1])
            ->order('listorder', 'asc')->select();
        foreach ($exactList as $r) {
            $keywords = array_map('trim', explode(',', $r['keyword']));
            foreach ($keywords as $kw) {
                if ($kw !== '' && $kw === $content) {
                    return $r->toArray();
                }
            }
        }
        // 模糊匹配（keyword 字段支持逗号分割多个关键词）
        $fuzzList = self::where(['type' => 'keyword', 'status' => 1, 'match_mode' => 2])
            ->order('listorder', 'asc')->select();
        foreach ($fuzzList as $r) {
            $keywords = array_map('trim', explode(',', $r['keyword']));
            foreach ($keywords as $kw) {
                if ($kw !== '' && mb_strpos($content, $kw) !== false) {
                    return $r->toArray();
                }
            }
        }
        return null;
    }

    /**
     * 关注事件回复
     * @return array|null
     */
    public function getSubscribeReply()
    {
        $row = self::where(['type' => 'subscribe', 'status' => 1])->order('listorder', 'asc')->find();
        return $row ? $row->toArray() : null;
    }
}
