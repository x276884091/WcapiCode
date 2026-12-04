<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 标签云：从内容表 tags 字段实时聚合（2026-12 起不再维护 yzn_tags 字典表）
// +----------------------------------------------------------------------
namespace app\common\library;

use think\Db;

class TagCloud
{
    //聚合结果缓存键：内容变更后由 Cms 模型 / PublishHandler 调用 flush() 清理
    const CACHE_KEY = 'TagCloud';
    const CACHE_TTL = 1800;

    /**
     * 标签词频排行
     * @param  int   $limit 取前 N 个，<=0 表示全部
     * @return array [['tag' => '词', 'count' => N], ...]
     */
    public static function rank($limit = 500)
    {
        $all = cache(self::CACHE_KEY);
        if (!is_array($all)) {
            $all = self::aggregate();
            cache(self::CACHE_KEY, $all, self::CACHE_TTL);
        }
        $limit = (int) $limit;
        return $limit > 0 ? array_slice($all, 0, $limit) : $all;
    }

    /**
     * 清空聚合缓存（内容新增 / 修改 / 删除后调用）
     */
    public static function flush()
    {
        cache(self::CACHE_KEY, null);
    }

    /**
     * 汇总三张内容表的 tags 字段并按词频排序
     * Skill 模块未安装时不查 skill_list，避免缺表报错
     */
    protected static function aggregate()
    {
        $tables = ['article', 'getapi_product'];
        if (isModuleInstall('skill')) {
            $tables[] = 'skill_list';
        }
        $counter = [];
        foreach ($tables as $table) {
            try {
                $rows = Db::name($table)->where('status', 1)->where('tags', '<>', '')->column('tags');
            } catch (\Throwable $e) {
                //单张表缺失不能让整个标签云失效
                continue;
            }
            foreach ($rows as $tags) {
                foreach (self::split((string) $tags) as $term) {
                    if (!isset($counter[$term])) {
                        $counter[$term] = 0;
                    }
                    $counter[$term]++;
                }
            }
        }
        arsort($counter);
        $list = [];
        foreach ($counter as $term => $count) {
            $list[] = ['tag' => (string) $term, 'count' => $count];
        }
        return $list;
    }

    /**
     * 拆分 tags 字段：历史数据既有「a,b」也有「a b」，中英文逗号、顿号、空白统一当分隔符
     */
    protected static function split($tags)
    {
        $parts  = preg_split('/[,，、\s]+/u', $tags);
        $result = [];
        foreach ((array) $parts as $part) {
            $part = trim($part);
            //超长词丢弃：搜索框 keyword 上限 25 字，塞不进去的词点开也是空页
            if ($part === '' || mb_strlen($part) > 25) {
                continue;
            }
            $result[] = $part;
        }
        return $result;
    }
}
