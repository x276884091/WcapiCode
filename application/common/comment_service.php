<?php
// +----------------------------------------------------------------------
// | 评论模块 SSR 服务函数
// | 将评论从纯 JS JSONP 加载改造为服务端直出 HTML
// +----------------------------------------------------------------------

use think\Db;

/**
 * 获取评论树状数据
 * @param int $catid 栏目ID
 * @param int $id    文章ID
 * @param int $page  页码
 * @param int $size  每页条数
 * @return array [tree, total, pageTotal]
 */
function comments_get_tree($catid, $id, $page = 1, $size = 10)
{
    $commentId = "c-{$catid}-{$id}";
    $setting   = cache('Comments_config');
    $order     = isset($setting['order']) ? $setting['order'] : 'id DESC';

    // 总数
    $total = Db::name('comments')
        ->where(['comment_id' => $commentId, 'approved' => 1])
        ->count();

    // 一级评论（parent=0）
    $list = Db::name('comments')
        ->where(['comment_id' => $commentId, 'approved' => 1, 'parent' => 0])
        ->order($order)
        ->page($page, $size)
        ->select();

    $arr = [];
    foreach ($list as &$row) {
        // 递归获取子回复
        _comments_get_children($row['id'], $arr);
        // 替换表情
        comments_replace_emote($row['content']);
        $arr[] = $row;
    }

    $tree = _comments_build_tree($arr);

    return [
        'tree'      => $tree,
        'total'     => (int)$total,
        'pageTotal' => (int)ceil($total / $size),
        'page'      => (int)$page,
    ];
}

/**
 * 渲染评论 HTML（首屏直出）
 * @param int    $catid
 * @param int    $id
 * @param int    $page
 * @param int    $size
 * @param string $format 'full'=完整带表单, 'fragment'=纯评论列表(分页用)
 * @return string
 */
function comments_render_html($catid, $id, $page = 1, $size = 10, $format = 'full')
{
    $data   = comments_get_tree($catid, $id, $page, $size);
    $tree   = $data['tree'];
    $total  = $data['total'];
    $setting = cache('Comments_config');
    $domain  = request()->domain() . '/';
    $emotePath = config('public_url') . 'static/modules/comments/images/emotion/';

    // 头像默认图
    $avatarDefault = $domain . 'static/modules/comments/images/nophoto.gif';

    $html = '';

    // ---------- 信息栏 + 评论表单 ----------
    if ($format === 'full') {
        $html .= '<div class="ds-comments-info" id="ds-comments-info">';
        $html .= '<div class="ds-sort" style="display:none;">';
        $html .= '<a class="ds-order-desc ds-current">最新</a>';
        $html .= '<a class="ds-order-asc">最早</a>';
        $html .= '<a class="ds-order-hot">最热</a>';
        $html .= '</div>';
        $html .= '<span class="ds-comment-count">';
        $html .= '<a class="ds-comments-tab-duoshuo ds-current" href="javascript:void(0);">';
        $html .= '<span class="ds-highlight">' . $total . '</span>条评论';
        $html .= '</a></span></div>';

        // 评论表单
        $noallow = !empty($setting['status']);
        if ($noallow) {
            $token = request()->token();
            $html .= '<div class="ds-replybox" style="zoom:1;">';
            $html .= '<form class="ds_form_post" method="post">';
            $html .= '<div class="ds-user"></div>';
            $html .= '<input type="hidden" name="__token__" value="' . $token . '">';
            $html .= '<input type="hidden" name="comment_catid" value="' . $catid . '">';
            $html .= '<input type="hidden" name="comment_id" value="' . $id . '">';
            $html .= '<div class="ds-textarea-wrapper ds-rounded-top">';
            $html .= '<textarea class="J_CmFormField" name="content" placeholder="说点什么吧…"></textarea>';
            $html .= '</div>';
            $html .= '<div class="ds-post-toolbar">';
            $html .= '<div class="ds-post-options ds-gradient-bg"></div>';
            $html .= '<div class="verify-box"></div>';
            $html .= '<button class="ds-post-button" type="submit">发布</button>';
            $html .= '<div class="ds-toolbar-buttons"><a class="ds-toolbar-button ds-add-emote" title="插入表情"></a></div>';
            $html .= '</div>';
            $html .= '</form></div>';
        }
    }

    // ---------- 评论列表 ----------
    $html .= '<ul class="ds-comments ssr-comments" style="opacity:1;">';
    if (empty($tree)) {
        $html .= '<li class="ds-post ds-post-placeholder">还没有评论，沙发等你来抢</li>';
    } else {
        foreach ($tree as $comment) {
            $html .= _comments_render_item($comment, $avatarDefault);
        }
    }
    $html .= '</ul>';

    // ---------- 分页 ----------
    if ($data['pageTotal'] > 1) {
        $html .= '<div class="ds-paginator" id="ds-paginator">';
        $html .= '<div class="ds-border"></div>';
        $html .= _comments_render_pager($data['page'], $data['pageTotal']);
        $html .= '</div>';
    }

    // ---------- SEO JSON-LD ----------
    if ($format === 'full' && !empty($tree)) {
        $html .= _comments_jsonld($catid, $id, $tree, $domain);
    }

    // 标记 SSR 版本供 JS 识别
    $html .= '<script>window.__SSR_COMMENTS__ = {catid:' . $catid . ',id:' . $id . ',page:' . $page . ',total:' . $total . ',pageTotal:' . $data['pageTotal'] . ',alreadyRendered:true};</script>';

    return $html;
}

// ==================== 内部辅助函数 ====================

/**
 * 递归获取子回复
 */
function _comments_get_children($parentId, &$result)
{
    $children = Db::name('comments')
        ->where(['parent' => $parentId, 'approved' => 1])
        ->order('create_time ASC')
        ->select();
    foreach ($children as &$child) {
        comments_replace_emote($child['content']);
        $result[] = $child;
        _comments_get_children($child['id'], $result);
    }
}

/**
 * 构建评论树
 */
function _comments_build_tree(array $arr, $parentId = 0)
{
    $tree = [];
    foreach ($arr as $item) {
        if ($item['parent'] == $parentId) {
            $children = _comments_build_tree($arr, $item['id']);
            if ($children) {
                $item['child'] = $children;
            }
            $tree[] = $item;
        }
    }
    return $tree;
}

/**
 * 渲染单条评论 HTML
 */
function _comments_render_item($comment, $avatarDefault)
{
    $author  = htmlspecialchars($comment['author'], ENT_QUOTES, 'UTF-8');
    $content = $comment['content']; // 已替换表情，含 HTML img 标签
    $time    = (int)$comment['create_time'];
    $timeFull  = date('Y-m-d H:i:s', $time);
    $timeBefore = comments_time_before($time);
    $userId    = isset($comment['user_id']) ? (int)$comment['user_id'] : 0;
    $comentId  = (int)$comment['id'];
    $avatarUrl = $avatarDefault;

    // SEO 语义
    $html = '<li class="ds-post" itemscope itemtype="https://schema.org/Comment">';
    $html .= '<div class="ds-post-self">';

    // 头像
    $html .= '<div class="ds-avatar">';
    $html .= '<a rel="nofollow author" href="javascript:;" title="' . $author . '">';
    $html .= '<img src="' . $avatarUrl . '" alt="' . $author . '" onerror="this.src=\'' . $avatarDefault . '\'" itemprop="image">';
    $html .= '</a></div>';

    // 内容区
    $html .= '<div class="ds-comment-body">';
    $html .= '<div class="ds-comment-header">';
    $html .= '<a class="ds-user-name ds-highlight" href="javascript:;" rel="nofollow" data-userid="' . $userId . '" itemprop="author" itemscope itemtype="https://schema.org/Person">';
    $html .= '<span itemprop="name">' . $author . '</span></a>';
    $html .= '</div>';

    // 正文
    $html .= '<div itemprop="text"><p>' . $content . '</p></div>';

    // 底部操作
    $html .= '<div class="ds-comment-footer ds-comment-actions">';
    $html .= '<span class="ds-time" title="' . $timeFull . '" itemprop="dateCreated" content="' . date('c', $time) . '">' . $timeBefore . '</span>';
    $html .= '<a class="ds-post-reply" href="javascript:void(0);" data-comentid="' . $comentId . '"><span class="ds-ui-icon"></span>回复</a>';
    $html .= '<a class="ds-post-likes" style="display:none;" href="javascript:void(0);" data-comentid="' . $comentId . '"><span class="ds-ui-icon"></span>顶</a>';
    $html .= '</div>';

    // 回复框占位
    $html .= '<div class="ds-replybox ds-inline-replybox replybox_' . $comentId . '" style="display:none;"></div>';
    $html .= '</div>';
    $html .= '</div>';

    // 子回复（递归）
    if (!empty($comment['child'])) {
        $html .= '<ul class="ds-children" id="commetnReply_' . $comentId . '">';
        foreach ($comment['child'] as $child) {
            $html .= _comments_render_item($child, $avatarDefault);
        }
        $html .= '</ul>';
    }

    $html .= '</li>';
    return $html;
}

/**
 * 友好时间
 */
function comments_time_before($time)
{
    $now  = time();
    $diff = $now - $time;

    if ($diff > 10 * 86400) {
        return date('Y-m-d H:i:s', $time);
    } elseif ($diff >= 86400) {
        $days = floor($diff / 86400);
        if ($days == 1) return '昨天' . date('H:i', $time);
        if ($days == 2) return '前天' . date('H:i', $time);
        return $days . '天前';
    } elseif ($diff >= 3600) {
        return floor($diff / 3600) . '小时前';
    } elseif ($diff >= 60) {
        return floor($diff / 60) . '分钟前';
    } elseif ($diff >= 0) {
        return '刚刚';
    }
    return date('Y-m-d H:i:s', $time);
}

/**
 * 渲染分页
 */
function _comments_render_pager($current, $total)
{
    $html = '';
    $cPage = $current - 2;
    if ($cPage > 1) {
        $html .= '<a data-page="1" href="javascript:void(0);">1</a> ';
        if ($cPage > 2) $html .= '<span class="page-break">...</span>';
        for ($i = $cPage; $i < $current; $i++) {
            $html .= '<a data-page="' . $i . '" href="javascript:void(0);">' . $i . '</a> ';
        }
    } else {
        for ($i = 1; $i < $current; $i++) {
            $html .= '<a data-page="' . $i . '" href="javascript:void(0);">' . $i . '</a> ';
        }
    }
    $html .= '<a data-page="' . $current . '" href="javascript:void(0);" class="ds-current">' . $current . '</a> ';
    $hPage = $current + 2;
    if ($total >= $hPage) {
        for ($i = $current + 1; $i <= $hPage; $i++) {
            $html .= '<a data-page="' . $i . '" href="javascript:void(0);">' . $i . '</a> ';
        }
        if ($total > $current + 2) {
            if ($total - $hPage >= 2) $html .= '<span class="page-break">...</span>';
            $html .= '<a data-page="' . $total . '" href="javascript:void(0);">' . $total . '</a> ';
        }
    } else {
        for ($i = $current + 1; $i <= $total; $i++) {
            $html .= '<a data-page="' . $i . '" href="javascript:void(0);">' . $i . '</a> ';
        }
    }
    return $html;
}

/**
 * 替换评论中的表情
 */
function comments_replace_emote(&$content)
{
    static $replace = null;
    if ($replace === null) {
        $replace = cache('cacheReplaceExpression');
        if (empty($replace)) {
            try {
                $list = Db::name('comments_emotion')->select();
                $replace = [];
                $emotePath = config('public_url') . 'static/modules/comments/images/emotion/';
                foreach ($list as $row) {
                    $img = '<img class="ds-img-emote" src="' . $emotePath . $row['emotion_icon'] . '" title="' . htmlspecialchars($row['emotion_name']) . '" alt="' . htmlspecialchars($row['emotion_name']) . '">';
                    $replace[$row['emotion_notation']] = $img;
                }
            } catch (\Exception $e) {
                $replace = [];
            }
        }
    }
    if ($replace) {
        $content = strtr($content, $replace);
    }
}

/**
 * SEO JSON-LD 结构化数据
 */
function _comments_jsonld($catid, $id, $tree, $domain)
{
    $url = $domain . 'shows/' . $catid . '/' . $id . '#comments';
    $jsonld = [
        '@context' => 'https://schema.org',
        '@type'    => 'DiscussionForumPosting',
        'url'      => $url,
        'commentCount' => 0,
        'comment'  => [],
    ];

    $count = 0;
    foreach ($tree as $comment) {
        $count++;
        $jsonld['comment'][] = [
            '@type' => 'Comment',
            'author' => [
                '@type' => 'Person',
                'name'  => $comment['author'],
            ],
            'text' => strip_tags($comment['content']),
            'dateCreated' => date('c', (int)$comment['create_time']),
        ];
    }
    $jsonld['commentCount'] = $count;

    return "\n<script type=\"application/ld+json\">\n" . json_encode($jsonld, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n</script>";
}
