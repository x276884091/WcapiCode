<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 文章评论回调处理器
// | callback_action = 'article_comment'
// |
// | 执行前预选目标文章（发布满N分钟且未评论），通过动态变量注入任务指令；
// | AI 返回的评论列表（JSON）写入 yzn_comments 表
// | callback_params 示例: {"catid": 196, "min_minutes": 30, "min_count": 7, "max_count": 30}
// +----------------------------------------------------------------------
namespace app\aimodule\service\handler;

use think\Db;

class ArticleCommentHandler extends BaseCallbackHandler
{
    /** AI 评论统一标识邮箱后缀（用于已评论检测，避免重复评论） */
    const BOT_EMAIL_SUFFIX = '@bot.phpwc.local';

    /** 单次最多入库评论条数（防护上限） */
    const MAX_INSERT = 30;

    /** 正文注入 AI 的最大字符数 */
    const CONTENT_LIMIT = 2500;

    /** 单次进程内已选文章缓存：preflight/resolveVar/handle 复用，避免重复选取 */
    protected static $pickedCache = [];

    public static function getActionName()
    {
        return 'article_comment';
    }

    public static function getActionLabel()
    {
        return '发布文章评论';
    }

    /**
     * 执行前预检：预选目标文章
     * 无符合条件文章时返回 skip，避免浪费 AI 调用
     */
    public function preflight($task)
    {
        $params = json_decode($task['callback_params'], true) ?: [];
        $article = $this->pickTargetArticle($params);
        if (!$article) {
            return ['status' => 'skip', 'message' => '暂无符合条件的待评论文章'];
        }
        return ['status' => 'proceed'];
    }

    /**
     * 动态变量解析（任务指令中 {{comment:xxx}} 占位符）
     * 支持: article_id / article_title / article_content / comment_count
     */
    public function resolveVar($name, $task)
    {
        $params = json_decode($task['callback_params'], true) ?: [];
        $article = $this->pickTargetArticle($params);
        if (!$article) {
            return '';
        }

        switch ($name) {
            case 'article_id':
                return (string) $article['id'];
            case 'article_title':
                return $article['title'];
            case 'article_content':
                return $this->buildArticleExcerpt($article);
            case 'comment_count':
                return (string) mt_rand(
                    max(1, intval($params['min_count'] ?? 7)),
                    max(1, intval($params['max_count'] ?? 30))
                );
        }
        return '';
    }

    /**
     * 执行评论入库
     */
    public function handle(array $params, $aiContent, $logId)
    {
        $catid      = intval($params['catid'] ?? 196);
        $minMinutes = max(1, intval($params['min_minutes'] ?? 30));
        $minCount   = max(1, intval($params['min_count'] ?? 7));

        // 重新预选目标文章（确定性规则：最早发布优先，与 preflight 一致）
        $article = $this->pickTargetArticle($params);
        if (!$article) {
            return ['status' => 'error', 'message' => '目标文章不存在或已被评论'];
        }

        // 解析 AI 评论列表
        $comments = $this->parseComments($aiContent);
        if (empty($comments)) {
            return ['status' => 'error', 'message' => 'AI 响应解析失败，未得到有效评论列表'];
        }
        if (count($comments) < $minCount) {
            $this->log('comment_debug.log', "警告: 评论数 " . count($comments) . " 低于要求 {$minCount} 条，仍继续入库");
        }
        $comments = array_slice($comments, 0, self::MAX_INSERT);

        $commentIdStr = "c-{$catid}-{$article['id']}";

        // 审核状态：跟随评论模块设置（check=0 免审核）
        $setting = cache('Comments_config');
        $approved = (isset($setting['check']) && (int) $setting['check'] != 0) ? '0' : '1';

        // 时间分布：在（发布时间 + 2分钟 ~ 当前时间）之间随机分布并排序，模拟真实节奏
        $timeStart = (int) $article['inputtime'] + 120;
        $timeEnd   = time();
        if ($timeEnd <= $timeStart) {
            $timeEnd = $timeStart + 60;
        }
        $times = [];
        foreach ($comments as $i => $c) {
            $times[$i] = mt_rand($timeStart, $timeEnd);
        }
        array_multisort($times, SORT_ASC, $comments);

        $now = time();
        $topCount = 0;
        $replyCount = 0;
        $insertedIds = []; // index => 评论ID（供回复引用）

        Db::startTrans();
        try {
            foreach ($comments as $index => $c) {
                $author  = mb_substr(trim($c['author'] ?? ''), 0, 20);
                $content = $this->cleanContent($c['content'] ?? '');
                if ($author === '' || mb_strlen($content) < 2) {
                    continue;
                }

                $replyTo = intval($c['reply_to'] ?? 0);
                $parent  = 0;
                // 回复只能指向已入库的前序一级评论
                if ($replyTo > 0 && $replyTo < $index && isset($insertedIds[$replyTo])) {
                    $parent = $insertedIds[$replyTo];
                    $parentAuthor = Db::name('comments')->where('id', $parent)->value('author');
                    if ($parentAuthor && strpos($content, '@' . $parentAuthor) === false) {
                        $content = '@' . $parentAuthor . '，' . $content;
                    }
                    $replyCount++;
                } else {
                    $topCount++;
                }

                $commentRow = [
                    'comment_id'   => $commentIdStr,
                    'parent'       => $parent,
                    'user_id'      => 0,
                    'author'       => $author,
                    'author_email' => $this->randomEmail($author),
                    'author_url'   => '',
                    'author_ip'    => $this->randomIp(),
                    'agent'        => '',
                    'create_time'  => $times[$index],
                    'approved'     => $approved,
                    'content'      => $content,
                ];

                $insertedIds[$index] = Db::name('comments')->insertGetId($commentRow);
            }
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            return ['status' => 'error', 'message' => '评论入库失败: ' . $e->getMessage()];
        }

        $total = $topCount + $replyCount;
        $articleUrl = function_exists('buildContentUrl') ? buildContentUrl($catid, $article['id']) : '';

        $this->log('comment_debug.log',
            "文章#{$article['id']}《{$article['title']}》入库 {$total} 条（一级 {$topCount} / 回复 {$replyCount}），approved={$approved}");

        return [
            'status'       => 'success',
            'message'      => "评论发布成功（{$total} 条）",
            'article_id'   => $article['id'],
            'title'        => $article['title'],
            'article_url'  => $articleUrl,
            'comment_count' => $total,
            'top_count'    => $topCount,
            'reply_count'  => $replyCount,
        ];
    }

    // ==================== 内部方法 ====================

    /**
     * 预选目标文章（确定性：最早发布优先）
     * 条件：指定栏目 + 已发布 + 发布满 min_minutes 分钟 + 尚无 AI 评论
     * SQL 层直接排除已评论文章，不再受“最旧30篇”窗口限制
     */
    protected function pickTargetArticle(array $params)
    {
        $catid      = intval($params['catid'] ?? 196);
        $cacheKey   = $catid . '_' . md5(json_encode($params));
        if (array_key_exists($cacheKey, self::$pickedCache)) {
            return self::$pickedCache[$cacheKey];
        }

        $minMinutes = max(1, intval($params['min_minutes'] ?? 30));
        $deadline   = time() - $minMinutes * 60;

        // 已评论文章ID：bot 评论 comment_id 形如 c-{catid}-{articleId}，一次性取出
        $commentedCids = Db::name('comments')
            ->where('author_email', 'like', '%' . self::BOT_EMAIL_SUFFIX)
            ->where('comment_id', 'like', "c-{$catid}-%")
            ->group('comment_id')
            ->column('comment_id');
        $excludeIds = [];
        foreach ($commentedCids as $cid) {
            $parts = explode('-', $cid);
            if (count($parts) === 3) {
                $excludeIds[] = intval($parts[2]);
            }
        }

        // SQL 层直接排除已评论文章，取最早发布的一篇
        $article = Db::name('article')
            ->where('catid', $catid)
            ->where('status', 1)
            ->where('inputtime', '<=', $deadline)
            ->where('id', 'not in', $excludeIds ?: [0])
            ->order('inputtime asc, id asc')
            ->limit(1)
            ->field('id,title,inputtime')
            ->find();

        self::$pickedCache[$cacheKey] = $article ?: null;
        return self::$pickedCache[$cacheKey];
    }

    /**
     * 构建文章摘要（供 AI 阅读：Markdown 转纯文本）
     */
    protected function buildArticleExcerpt(array $article)
    {
        $raw = Db::name('article_data')->where('did', $article['id'])->value('content');
        if (empty($raw)) {
            return '（正文加载失败，请仅围绕标题评论）';
        }

        $text = htmlspecialchars_decode($raw);
        $text = preg_replace('/!\[[^\]]*\]\([^)]*\)/', '', $text);   // 图片
        $text = preg_replace('/```[\s\S]*?```/', '（代码块）', $text); // 代码块
        $text = preg_replace('/[#*`>\-]+/', '', $text);               // Markdown 符号
        $text = preg_replace('/\n{2,}/', "\n", $text);
        $text = trim($text);

        return mb_substr($text, 0, self::CONTENT_LIMIT);
    }

    /**
     * 解析 AI 评论列表
     * 期望格式: [{"author":"...","content":"...","reply_to":0}, ...]
     * 兼容: {"comments":[...]} 包装 / ```json 代码块 / 从杂文中提取数组
     */
    protected function parseComments($aiContent)
    {
        $raw = trim((string) $aiContent);

        // ```json ... ``` 代码块
        if (preg_match('/```(?:json)?\s*([\s\S]*?)```/', $raw, $m)) {
            $inner = trim($m[1]);
            $data = @json_decode($inner, true);
            if ($this->isValidList($data)) return $this->normalize($data);
        }

        // 直接解析
        $data = @json_decode($raw, true);
        if ($this->isValidList($data)) return $this->normalize($data);
        if (is_array($data) && isset($data['comments']) && $this->isValidList($data['comments'])) {
            return $this->normalize($data['comments']);
        }

        // 提取第一个 [ ... ] 数组块
        if (preg_match('/\[[\s\S]*\]/', $raw, $m)) {
            $data = @json_decode($m[0], true);
            if ($this->isValidList($data)) return $this->normalize($data);
        }

        // 兜底：按行解析 "作者：内容" 格式
        $list = [];
        foreach (preg_split('/\r?\n/', $raw) as $line) {
            $line = trim(preg_replace('/^[\d]+[.、)\]]\s*/', '', $line));
            if ($line === '') continue;
            if (preg_match('/^(.{1,20}?)[：:]\s*(.+)$/u', $line, $m)) {
                $list[] = ['author' => $m[1], 'content' => $m[2], 'reply_to' => 0];
            }
        }
        return count($list) >= 3 ? $list : [];
    }

    protected function isValidList($data)
    {
        return is_array($data) && !empty($data) && isset($data[0]);
    }

    protected function normalize(array $list)
    {
        $result = [];
        foreach ($list as $item) {
            if (!is_array($item)) continue;
            $content = trim($item['content'] ?? '');
            if ($content === '') continue;
            $result[] = [
                'author'   => trim($item['author'] ?? $item['nickname'] ?? ''),
                'content'  => $content,
                'reply_to' => intval($item['reply_to'] ?? $item['reply'] ?? 0),
            ];
        }
        return $result;
    }

    /**
     * 评论内容清洗：去除 HTML/Markdown 标记，限制长度
     */
    protected function cleanContent($content)
    {
        $content = strip_tags((string) $content);
        $content = preg_replace('/[#*`>\[\]()]+/', '', $content);
        $content = preg_replace('/\s+/', ' ', trim($content));
        return mb_substr($content, 0, 400);
    }

    /**
     * 生成 AI 评论标识邮箱（同一文章内去重判断依据）
     */
    protected function randomEmail($author)
    {
        $prefix = preg_replace('/[^a-z0-9]/', '', strtolower(md5($author . microtime(true))));
        return 'bot_' . substr($prefix, 0, 10) . self::BOT_EMAIL_SUFFIX;
    }

    /**
     * 生成随机访客 IP（112.x 网段，模拟真实用户）
     */
    protected function randomIp()
    {
        return '112.' . mt_rand(1, 254) . '.' . mt_rand(1, 254) . '.' . mt_rand(1, 254);
    }
}
