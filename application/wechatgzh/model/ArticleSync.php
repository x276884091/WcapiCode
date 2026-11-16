<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: phpwc
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 公众号图文同步记录模型
// +----------------------------------------------------------------------
namespace app\wechatgzh\model;

use think\Model;

class ArticleSync extends Model
{
    protected $name      = 'wechatgzh_article_sync';
    protected $autoWriteTimestamp = false;

    /**
     * 获取已同步的本站文章ID集合（用于排除已发布文章）
     * @return array
     */
    public static function getSyncedArticleIds()
    {
        $rows = self::where('direction', 'local')
            ->where('status', 'in', [0, 1, 2])
            ->column('article_ids');
        $ids = [];
        foreach ($rows as $row) {
            $ids = array_merge($ids, array_filter(explode(',', $row)));
        }
        return array_unique(array_map('intval', $ids));
    }
}
