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
// | 公众号图文管理（草稿创建/发布/同步）
// +----------------------------------------------------------------------
namespace app\wechatgzh\controller;

use app\admin\model\Module as Module_Model;
use app\common\controller\Adminbase;
use app\wechatgzh\library\ArticleSync as ArticleSyncLib;
use app\wechatgzh\library\WeChatFactory;
use app\wechatgzh\model\ArticleSync as ArticleSyncModel;

class Article extends Adminbase
{
    /** @var ArticleSyncModel */
    protected $modelClass;

    protected function initialize()
    {
        parent::initialize();
        $this->modelClass = new ArticleSyncModel;
    }

    /**
     * 获取模块配置
     * @return array
     */
    protected function getConfig()
    {
        $row = Module_Model::where(['module' => 'wechatgzh'])->value('setting');
        $cfg = $row ? @unserialize($row) : [];
        return is_array($cfg) ? $cfg : [];
    }

    /**
     * 图文管理主页（Tab切换）
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            $tab = $this->request->param('tab', 'draft');
            switch ($tab) {
                case 'draft':
                    return $this->draftList();
                case 'published':
                    return $this->publishedList();
                case 'sync_wx':
                    return $this->syncWxList();
                default:
                    return json(['code' => 0, 'msg' => '', 'count' => 0, 'data' => []]);
            }
        }
        return $this->fetch();
    }

    /**
     * AJAX：获取绑定栏目下可同步的文章列表
     */
    public function ajaxArticleList()
    {
        if (!WeChatFactory::isReady()) {
            return json(['code' => 1, 'msg' => '请先在「参数设置」中配置公众号信息']);
        }
        $cfg = $this->getConfig();
        $bindCatids = isset($cfg['bind_catids']) ? $cfg['bind_catids'] : '';
        if (empty($bindCatids)) {
            return json(['code' => 1, 'msg' => '请先在「参数设置」中绑定文章栏目ID']);
        }
        $list = ArticleSyncLib::getAvailableArticles($bindCatids, 20);
        return json(['code' => 0, 'msg' => '', 'count' => count($list), 'data' => $list]);
    }

    /**
     * 创建草稿
     */
    public function createDraft()
    {
        if (!WeChatFactory::isReady()) {
            $this->error('请先在「参数设置」中配置公众号信息');
        }
        $ids = $this->request->post('ids/a', []);
        if (empty($ids)) {
            $this->error('请至少选择一篇文章');
        }
        $ids = array_map('intval', $ids);
        $ids = array_filter(array_unique($ids));

        try {
            $result = ArticleSyncLib::createDraft($ids);
            $mediaId = isset($result['media_id']) ? $result['media_id'] : '';
            // 实际入库的文章（跳过失效/已同步的），标记已在 ArticleSync::createDraft 内完成
            $usedIds = !empty($result['article_ids']) ? $result['article_ids'] : $ids;

            // 获取首篇文章标题
            $firstArticle = \think\Db::name('article')->where('id', $usedIds[0])->find();
            $title = $firstArticle ? $firstArticle['title'] : '未命名';

            // 记录到同步表
            $this->modelClass->insert([
                'direction'     => 'local',
                'article_ids'   => implode(',', $usedIds),
                'wx_media_id'   => $mediaId,
                'title'         => mb_substr($title, 0, 255),
                'article_count' => count($usedIds),
                'status'        => 0,
                'inputtime'     => time(),
                'updatetime'    => time(),
            ]);

            $this->success('草稿创建成功（' . count($usedIds) . ' 篇）！media_id: ' . $mediaId);
        } catch (\think\exception\HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->error('创建失败：' . $e->getMessage());
        }
    }

    /**
     * 移除文章：标记为已发布到公众号（sync_website 追加 gzh），不再出现在创建草稿列表
     * 用于明确不希望同步到公众号的文章，与 flag 推荐位无关
     */
    public function removeArticle()
    {
        $ids = $this->request->post('ids/a', []);
        if (empty($ids)) {
            return json(['code' => 0, 'msg' => '请选择文章']);
        }
        $ids = array_map('intval', $ids);
        $ids = array_filter(array_unique($ids));
        if (empty($ids)) {
            return json(['code' => 0, 'msg' => '无效的文章ID']);
        }

        ArticleSyncLib::markSyncWebsite($ids, ArticleSyncLib::PLATFORM_GZH);
        $this->success('已移除 ' . count($ids) . ' 篇文章（标记为已同步公众号）');
    }

    /**
     * 获取草稿图文的临时链接（从微信 API）
     */
    public function getDraftUrls()
    {
        if (!WeChatFactory::isReady()) {
            return json(['code' => 1, 'msg' => '未配置公众号信息']);
        }
        $id = $this->request->get('id/d', 0);
        $record = $this->modelClass->where('id', $id)->find();
        if (!$record || empty($record['wx_media_id'])) {
            return json(['code' => 1, 'msg' => '记录不存在或缺少 media_id']);
        }

        try {
            $app = WeChatFactory::app();
            $detail = $app->draft->get($record['wx_media_id']);
            $detail = is_array($detail) ? $detail : (array)$detail;
            $newsItems = isset($detail['news_item']) ? $detail['news_item'] : [];
            $urls = [];
            foreach ($newsItems as $item) {
                $urls[] = [
                    'title' => isset($item['title']) ? $item['title'] : '',
                    'url'   => isset($item['url']) ? $item['url'] : '',
                ];
            }
            return json(['code' => 1, 'msg' => 'ok', 'data' => $urls]);
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => $e->getMessage(), 'data' => []]);
        }
    }

    /**
     * 发布草稿
     */
    public function publishDraft()
    {
        if (!WeChatFactory::isReady()) {
            $this->error('请先在「参数设置」中配置公众号信息');
        }
        $id = $this->request->post('id/d', 0);
        $publishTime = $this->request->post('publish_time/d', 0); // 定时发布时间戳，0=立即发布
        $sendNotify = $this->request->post('send_notify/d', 0);   // 1=群发通知

        $record = $this->modelClass->where('id', $id)->find();
        if (!$record) {
            $this->error('记录不存在');
        }
        if (empty($record['wx_media_id'])) {
            $this->error('缺少微信草稿 media_id');
        }
        if ($record['status'] == 2) {
            $this->error('该草稿已发布');
        }

        try {
            $app = WeChatFactory::app();

            // 构建发布请求参数
            $params = ['media_id' => $record['wx_media_id']];
            if ($publishTime > time()) {
                $params['publish_time'] = $publishTime;
            }

            // 调用发布 API（绕过 SDK 的单参数限制）
            $result = $app->free_publish->httpPostJson('cgi-bin/freepublish/submit', $params);
            $result = is_array($result) ? $result : (array)$result;

            if (!empty($result['errcode']) && $result['errcode'] != 0) {
                throw new \Exception($result['errmsg'] ?? '发布请求失败');
            }

            $publishId = isset($result['publish_id']) ? $result['publish_id'] : '';
            $this->modelClass->where('id', $id)->update([
                'wx_publish_id' => $publishId,
                'status'        => 1, // 发布中
                'updatetime'    => time(),
            ]);

            // 群发通知：调用群发接口推送给粉丝
            $notifyMsg = '';
            if ($sendNotify == 1) {
                try {
                    $broadcastResult = $app->broadcasting->sendNews($record['wx_media_id']);
                    $broadcastResult = is_array($broadcastResult) ? $broadcastResult : (array)$broadcastResult;
                    if (!empty($broadcastResult['errcode']) && $broadcastResult['errcode'] != 0) {
                        $notifyMsg = '（群发失败：' . ($broadcastResult['errmsg'] ?? '未知错误') . '）';
                    } else {
                        $notifyMsg = '（已群发通知粉丝）';
                    }
                } catch (\Exception $e) {
                    $notifyMsg = '（群发异常：' . $e->getMessage() . '）';
                }
            }

            $scheduled = ($publishTime > time()) ? '（定时发布：' . date('Y-m-d H:i', $publishTime) . '）' : '';
            $this->success('发布任务已提交' . $scheduled . $notifyMsg . ' publish_id: ' . $publishId);
        } catch (\think\exception\HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->error('发布失败：' . $e->getMessage());
        }
    }

    /**
     * 刷新发布状态
     */
    public function refreshStatus()
    {
        if (!WeChatFactory::isReady()) {
            $this->error('请先在「参数设置」中配置公众号信息');
        }
        $id = $this->request->post('id/d', 0);
        $record = $this->modelClass->where('id', $id)->find();
        if (!$record || empty($record['wx_publish_id'])) {
            $this->error('记录不存在或缺少 publish_id');
        }

        try {
            $app = WeChatFactory::app();
            $result = $app->free_publish->get($record['wx_publish_id']);
            $result = is_array($result) ? $result : (array)$result;

            $publishStatus = isset($result['publish_status']) ? intval($result['publish_status']) : -1;
            $articleUrl = '';
            if (!empty($result['article_detail']['item'])) {
                $articleUrl = $result['article_detail']['item'][0]['article_url'] ?? '';
            }

            $statusMap = [
                0 => 2, // 成功 → 已发布
                1 => 1, // 发布中
                2 => 3, // 原创失败
                3 => 3, // 常规失败
                4 => 3, // 审核不通过
            ];
            $newStatus = isset($statusMap[$publishStatus]) ? $statusMap[$publishStatus] : 3;
            $errmsg = ($publishStatus > 1) ? ($result['errmsg'] ?? '发布失败') : '';

            $this->modelClass->where('id', $id)->update([
                'status'        => $newStatus,
                'article_url'   => $articleUrl,
                'errmsg'        => $errmsg,
                'updatetime'    => time(),
            ]);

            $statusText = [0 => '成功', 1 => '发布中', 2 => '已发布', 3 => '失败'];
            $this->success('状态已更新：' . ($statusText[$newStatus] ?? '未知'));
        } catch (\think\exception\HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->error('查询失败：' . $e->getMessage());
        }
    }

    /**
     * 删除草稿
     */
    public function deleteDraft()
    {
        $id = $this->request->post('id/d', 0);
        $record = $this->modelClass->where('id', $id)->find();
        if (!$record) {
            $this->error('记录不存在');
        }

        // 如果有 media_id 且未发布，调用微信删除草稿
        if (!empty($record['wx_media_id']) && $record['status'] == 0) {
            try {
                $app = WeChatFactory::app();
                $app->draft->delete($record['wx_media_id']);
            } catch (\Exception $e) {
                // 忽略删除失败（可能草稿已不存在）
            }
        }

        // 草稿（未发布/发布失败）删除后释放去重标记，文章重新回到创建草稿列表
        if (in_array(intval($record['status']), [0, 3], true)) {
            $articleIds = array_filter(explode(',', $record['article_ids']));
            ArticleSyncLib::unmarkSyncWebsite($articleIds, ArticleSyncLib::PLATFORM_GZH);
        }

        $this->modelClass->where('id', $id)->delete();
        $this->success('删除成功');
    }

    /**
     * 删除已发布的图文（从微信删除 + 释放本站文章可重新创建草稿）
     */
    public function deletePublished()
    {
        if (!WeChatFactory::isReady()) {
            $this->error('请先在「参数设置」中配置公众号信息');
        }
        $articleId = $this->request->post('article_id', '');
        if (empty($articleId)) {
            $this->error('缺少 article_id');
        }

        try {
            $app = WeChatFactory::app();
            // 调用微信删除已发布图文 API
            $result = $app->free_publish->delete($articleId);
            $result = is_array($result) ? $result : (array)$result;

            if (!empty($result['errcode']) && $result['errcode'] != 0) {
                throw new \Exception($result['errmsg'] ?? '删除请求失败');
            }

            // 释放本站文章：解除 gzh 标记，文章重新回到「创建草稿」列表
            // 微信已发布列表不带本站记录ID，无法精确对应单条记录，范围与下面的状态重置保持一致
            $records = $this->modelClass->where('direction', 'local')
                ->where('status', 2)
                ->column('article_ids');
            $articleIds = [];
            foreach ($records as $row) {
                $articleIds = array_merge($articleIds, array_filter(explode(',', $row)));
            }
            ArticleSyncLib::unmarkSyncWebsite($articleIds, ArticleSyncLib::PLATFORM_GZH);

            // 释放本站文章：将对应的同步记录状态重置为已删除，使文章可重新创建草稿
            $this->modelClass->where('status', 2) // 已发布
                ->where('wx_publish_id', '<>', '')
                ->update(['status' => 3]); // 标记为已失效

            // 更精确的做法：根据 article_url 或关联关系定位具体记录
            // 这里简化处理：将所有已发布记录中状态重置，让文章重新可选
            $this->modelClass->where('direction', 'local')
                ->where('status', 2)
                ->update(['status' => 3]);

            $this->success('已删除，对应本站文章可重新创建草稿');
        } catch (\think\exception\HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->error('删除失败：' . $e->getMessage());
        }
    }

    /**
     * 从微信同步草稿到本站
     */
    public function syncFromWx()
    {
        if (!WeChatFactory::isReady()) {
            $this->error('请先在「参数设置」中配置公众号信息');
        }
        $mediaId = $this->request->post('media_id', '');
        if (empty($mediaId)) {
            $this->error('缺少 media_id');
        }

        try {
            $app = WeChatFactory::app();
            $detail = $app->draft->get($mediaId);
            $detail = is_array($detail) ? $detail : (array)$detail;

            if (empty($detail['news_item'])) {
                throw new \Exception('草稿内容为空');
            }

            $newsItems = $detail['news_item'];
            $articleIds = [];
            $cfg = $this->getConfig();
            $defaultCatid = 0;
            if (!empty($cfg['bind_catids'])) {
                $catids = array_filter(array_map('intval', explode(',', $cfg['bind_catids'])));
                $defaultCatid = !empty($catids) ? $catids[0] : 0;
            }

            foreach ($newsItems as $item) {
                // 创建主表记录
                $articleData = [
                    'catid'      => $defaultCatid,
                    'title'      => isset($item['title']) ? mb_substr($item['title'], 0, 255) : '微信同步文章',
                    'thumb'      => '',
                    'description' => isset($item['digest']) ? mb_substr($item['digest'], 0, 255) : '',
                    'uid'        => 1,
                    'username'   => 'admin',
                    'sysadd'     => 1,
                    'status'     => 1,
                    'inputtime'  => time(),
                    'updatetime' => time(),
                ];
                $articleId = \think\Db::name('article')->insertGetId($articleData);

                // 创建附表记录（正文为HTML格式）
                $content = isset($item['content']) ? htmlspecialchars($item['content']) : '';
                \think\Db::name('article_data')->insert([
                    'did'     => $articleId,
                    'content' => $content,
                ]);

                $articleIds[] = $articleId;
            }

            // 记录同步表
            $this->modelClass->insert([
                'direction'     => 'wx',
                'article_ids'   => implode(',', $articleIds),
                'wx_media_id'   => $mediaId,
                'title'         => isset($newsItems[0]['title']) ? mb_substr($newsItems[0]['title'], 0, 255) : '',
                'article_count' => count($newsItems),
                'status'        => 0,
                'inputtime'     => time(),
                'updatetime'    => time(),
            ]);

            $this->success('同步成功，已创建 ' . count($articleIds) . ' 篇文章');
        } catch (\think\exception\HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->error('同步失败：' . $e->getMessage());
        }
    }

    // ========== 内部方法：获取列表数据 ==========

    /**
     * 本地草稿列表（本站创建的+从微信同步的）
     */
    protected function draftList()
    {
        $count = $this->modelClass->count();
        $list = $this->modelClass
            ->order('inputtime desc')
            ->select();

        // 自动刷新「发布中」记录的微信发布状态（改进：无需手动点刷新）
        if (WeChatFactory::isReady()) {
            $app = WeChatFactory::app();
            $statusMap = [0 => 2, 1 => 1, 2 => 3, 3 => 3, 4 => 3];
            foreach ($list as $k => $v) {
                if ($v['status'] == 1 && !empty($v['wx_publish_id'])) {
                    try {
                        $result = $app->free_publish->get($v['wx_publish_id']);
                        $result = is_array($result) ? $result : (array)$result;
                        $publishStatus = isset($result['publish_status']) ? intval($result['publish_status']) : -1;
                        $articleUrl = '';
                        if (!empty($result['article_detail']['item'])) {
                            $articleUrl = $result['article_detail']['item'][0]['article_url'] ?? '';
                        }
                        $newStatus = isset($statusMap[$publishStatus]) ? $statusMap[$publishStatus] : 3;
                        $errmsg = ($publishStatus > 1) ? ($result['errmsg'] ?? '发布失败') : '';
                        $this->modelClass->where('id', $v['id'])->update([
                            'status'      => $newStatus,
                            'article_url' => $articleUrl,
                            'errmsg'      => $errmsg,
                            'updatetime'  => time(),
                        ]);
                        $list[$k]['status']      = $newStatus;
                        $list[$k]['article_url']  = $articleUrl;
                        $list[$k]['errmsg']       = $errmsg;
                    } catch (\Exception $e) {
                        // API 查询失败时保持原状态，不影响列表加载
                    }
                }
            }
        }

        foreach ($list as $k => $v) {
            $list[$k]['_status_text'] = $this->getStatusText($list[$k]['status']);
            $list[$k]['_inputtime'] = $v['inputtime'] ? date('Y-m-d H:i', $v['inputtime']) : '-';
            // 获取文章详情（标题+封面）
            $articleIds = array_filter(explode(',', $v['article_ids']));
            $articles = [];
            if (!empty($articleIds)) {
                $rows = \think\Db::name('article')
                    ->where('id', 'in', $articleIds)
                    ->field('id,title,thumb')
                    ->select();
                foreach ($rows as $row) {
                    $articles[] = [
                        'id'    => $row['id'],
                        'title' => $row['title'],
                        'thumb' => $row['thumb'] ?: '',
                    ];
                }
            }
            $list[$k]['articles'] = $articles;
        }
        return json(['code' => 0, 'msg' => '', 'count' => $count, 'data' => $list]);
    }

    /**
     * 已发布文章列表（从微信API获取）
     */
    protected function publishedList()
    {
        try {
            $app = WeChatFactory::app();
            $result = $app->free_publish->batchGet(0, 20, 0);
            $result = is_array($result) ? $result : (array)$result;
            $items = isset($result['item']) ? $result['item'] : [];
            $data = [];
            foreach ($items as $item) {
                $newsItem = isset($item['content']['news_item']) ? $item['content']['news_item'] : [];
                $title = !empty($newsItem) ? $newsItem[0]['title'] : '未知标题';
                $articles = [];
                foreach ($newsItem as $ni) {
                    $articles[] = [
                        'title' => isset($ni['title']) ? $ni['title'] : '',
                        'url'   => isset($ni['url']) ? $ni['url'] : '',
                        'thumb' => isset($ni['thumb_url']) ? $ni['thumb_url'] : '',
                    ];
                }
                $data[] = [
                    'article_id'  => isset($item['article_id']) ? $item['article_id'] : '',
                    'title'       => $title,
                    'count'       => count($newsItem),
                    'update_time' => isset($item['update_time']) ? date('Y-m-d H:i', $item['update_time']) : '-',
                    'article_url' => !empty($newsItem[0]['url']) ? $newsItem[0]['url'] : '',
                    'articles'    => $articles,
                ];
            }
            return json(['code' => 0, 'msg' => '', 'count' => count($data), 'data' => $data]);
        } catch (\Exception $e) {
            return json(['code' => 1, 'msg' => $e->getMessage(), 'count' => 0, 'data' => []]);
        }
    }

    /**
     * 从微信拉取草稿列表（用于同步到本站）
     */
    protected function syncWxList()
    {
        try {
            $app = WeChatFactory::app();
            $result = $app->draft->batchGet(0, 20, 1);
            $result = is_array($result) ? $result : (array)$result;
            $items = isset($result['item']) ? $result['item'] : [];
            $data = [];
            // 已同步的 media_id
            $syncedMediaIds = $this->modelClass->column('wx_media_id');
            foreach ($items as $item) {
                $mediaId = isset($item['media_id']) ? $item['media_id'] : '';
                $newsItem = isset($item['content']['news_item']) ? $item['content']['news_item'] : [];
                $title = !empty($newsItem) ? $newsItem[0]['title'] : '未知标题';
                $data[] = [
                    'media_id'    => $mediaId,
                    'title'       => $title,
                    'count'       => count($newsItem),
                    'update_time' => isset($item['update_time']) ? date('Y-m-d H:i', $item['update_time']) : '-',
                    'synced'      => in_array($mediaId, $syncedMediaIds) ? 1 : 0,
                ];
            }
            return json(['code' => 0, 'msg' => '', 'count' => count($data), 'data' => $data]);
        } catch (\Exception $e) {
            return json(['code' => 1, 'msg' => $e->getMessage(), 'count' => 0, 'data' => []]);
        }
    }

    /**
     * 状态文本
     */
    protected function getStatusText($status)
    {
        $map = [0 => '草稿', 1 => '发布中', 2 => '已发布', 3 => '失败'];
        return isset($map[$status]) ? $map[$status] : '未知';
    }
}
