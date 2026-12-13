<?php
namespace app\seotool\controller;

use app\common\controller\Adminbase;
use think\Db;
use app\seotool\library\SeoPushService;
use app\seotool\library\SeoFileGenerator;

class Admin extends Adminbase
{
    protected $noNeedRight = ['doPush', 'seofile'];

    /**
     * 主页面：配置 + 推送日志 + 手动推送
     */
    public function index()
    {
        if ($this->request->isPost()) {
            // 保存配置
            $seo = $this->request->post('seo/a');
            $keys = ['seo_baidu_token', 'seo_baidu_site', 'seo_bing_apikey', 'seo_bing_siteurl', 'seo_indexnow_key', 'seo_push_limit'];
            foreach ($keys as $key) {
                $val = isset($seo[$key]) ? trim($seo[$key]) : '';
                Db::name('config')->where('name', $key)->update(['value' => $val]);
            }
            // 清缓存并重建
            cache('Config', null);
            (new \app\admin\model\Config())->config_cache();
            $this->success('配置保存成功');
        }

        // 读取配置
        $configRows = Db::name('config')->where('name', 'like', 'seo_%')->column('value', 'name');
        $setting = [
            'seo_baidu_token'  => $configRows['seo_baidu_token'] ?? '',
            'seo_baidu_site'   => $configRows['seo_baidu_site'] ?? '',
            'seo_bing_apikey'  => $configRows['seo_bing_apikey'] ?? '',
            'seo_bing_siteurl' => $configRows['seo_bing_siteurl'] ?? '',
            'seo_indexnow_key' => $configRows['seo_indexnow_key'] ?? '',
            'seo_push_limit'   => $configRows['seo_push_limit'] ?? '100',
        ];
        $this->assign('setting', $setting);

        // 统计信息
        $stats = [
            'baidu_today' => Db::name('seo_push_log')->where('engine', 'baidu')->whereTime('create_time', 'today')->count(),
            'bing_today'  => Db::name('seo_push_log')->where('engine', 'bing')->whereTime('create_time', 'today')->count(),
            'baidu_total' => Db::name('seo_push_log')->where('engine', 'baidu')->count(),
            'bing_total'  => Db::name('seo_push_log')->where('engine', 'bing')->count(),
        ];
        $this->assign('stats', $stats);

        return $this->fetch();
    }

    /**
     * 手动触发推送（AJAX）
     */
    public function doPush()
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式错误');
        }

        $engine  = $this->request->post('engine', 'all');
        $service = new SeoPushService();
        $data    = $service->execute($engine);

        if ($data['urls'] == 0) {
            $this->error('无可推送的URL（无新内容）');
        }

        // 构建消息
        $msg = "共{$data['urls']}个URL，推送完成：";
        foreach ($data['results'] as $eng => $r) {
            $label = $eng == 'baidu' ? '百度' : '必应';
            if ($r['status']) {
                $msg .= "{$label}成功{$r['success']}条(余{$r['remain']}) ";
            } else {
                $msg .= "{$label}失败({$r['error_msg']}) ";
            }
        }

        $this->success($msg);
    }

    /**
     * 推送日志列表
     */
    public function log()
    {
        if ($this->request->isAjax()) {
            $engine = $this->request->param('engine', '');
            $query  = Db::name('seo_push_log');

            if (!empty($engine)) {
                $query->where('engine', $engine);
            }

            $list = $query->order('id desc')->paginate(20, false, ['query' => $this->request->param()]);
            return json([
                'code'  => 0,
                'msg'   => '',
                'count' => $list->total(),
                'data'  => $list->items(),
            ]);
        }

        // 统计数据
        $stats = [
            'baidu_today'   => Db::name('seo_push_log')->where('engine', 'baidu')->whereTime('create_time', 'today')->count(),
            'bing_today'    => Db::name('seo_push_log')->where('engine', 'bing')->whereTime('create_time', 'today')->count(),
            'baidu_success' => Db::name('seo_push_log')->where('engine', 'baidu')->where('status', 1)->sum('success'),
            'bing_success'  => Db::name('seo_push_log')->where('engine', 'bing')->where('status', 1)->sum('success'),
            'baidu_total'   => Db::name('seo_push_log')->where('engine', 'baidu')->count(),
            'bing_total'    => Db::name('seo_push_log')->where('engine', 'bing')->count(),
        ];
        $this->assign('stats', $stats);

        return $this->fetch('log');
    }

    /**
     * 清理日志
     */
    public function cleanLog()
    {
        if ($this->request->isPost()) {
            $days = (int)$this->request->post('days', 30);
            $expireTime = time() - $days * 86400;
            $deleted = Db::name('seo_push_log')->where('create_time', '<', $expireTime)->delete();
            $this->success("已清理 {$deleted} 条超过{$days}天的日志");
        }
    }

    // ==================== SEO文件管理 ====================

    /**
     * SEO静态文件管理（sitemap / rss / llms.txt / llms-full.txt）
     */
    public function seofile()
    {
        $generator = new SeoFileGenerator();

        if ($this->request->isPost()) {
            $type = $this->request->post('type', 'all');
            $errors = [];
            $msgs = [];

            if ($type == 'all' || $type == 'sitemap') {
                try {
                    $r = $generator->generateSitemap();
                    $msgs[] = "sitemap.xml: {$r['urls']}个URL";
                } catch (\Exception $e) {
                    $errors[] = "sitemap.xml: " . $e->getMessage();
                }
            }
            if ($type == 'all' || $type == 'rss') {
                try {
                    $r = $generator->generateRss();
                    $msgs[] = "rss.xml: {$r['items']}条";
                } catch (\Exception $e) {
                    $errors[] = "rss.xml: " . $e->getMessage();
                }
            }
            // llms.txt（精简索引）与 llms-full.txt（全量）分开生成；type=llms 为历史取值，等同两个都生成
            if ($type == 'all' || $type == 'llms' || $type == 'llms_index') {
                try {
                    $r = $generator->generateLlmsIndex();
                    $msgs[] = "llms.txt: {$r['items']}个链接";
                } catch (\Exception $e) {
                    $errors[] = "llms.txt: " . $e->getMessage();
                }
            }
            if ($type == 'all' || $type == 'llms' || $type == 'llms_full') {
                try {
                    $r = $generator->generateLlms();
                    $msgs[] = "llms-full.txt: {$r['items']}条";
                } catch (\Exception $e) {
                    $errors[] = "llms-full.txt: " . $e->getMessage();
                }
            }

            if (!empty($errors)) {
                $msg = '部分失败: ' . implode(' | ', $errors);
                if (!empty($msgs)) {
                    $msg .= ' (成功: ' . implode(', ', $msgs) . ')';
                }
                $this->error($msg);
            } else {
                $this->success('生成成功: ' . implode(', ', $msgs));
            }
        }

        // 文件状态
        $fileStatus = $generator->getFileStatus();
        $this->assign('fileStatus', $fileStatus);
        $this->assign('domain', 'https://' . config('web_site_xtym'));

        return $this->fetch('seofile');
    }

    // ==================== 虚拟网友管理 ====================

    /**
     * 虚拟网友列表
     */
    public function friend()
    {
        if ($this->request->isAjax()) {
            $list = Db::name('seotool_friend')
                ->order('id desc')
                ->paginate(15, false, ['query' => $this->request->param()]);
            return json([
                'code'  => 0,
                'msg'   => '',
                'count' => $list->total(),
                'data'  => $list->items(),
            ]);
        }
        return $this->fetch('friend');
    }

    /**
     * 新增虚拟网友
     */
    public function friendAdd()
    {
        if ($this->request->isPost()) {
            $author      = trim($this->request->post('author', ''));
            $authorEmail = trim($this->request->post('author_email', ''));
            $number      = (int)$this->request->post('number', 0);

            if (empty($author)) {
                $this->error('昵称不能为空');
            }
            if (empty($authorEmail)) {
                $this->error('邮箱不能为空');
            }
            if (!filter_var($authorEmail, FILTER_VALIDATE_EMAIL)) {
                $this->error('邮箱格式不正确');
            }

            $exists = Db::name('seotool_friend')
                ->where('author_email', $authorEmail)
                ->find();
            if ($exists) {
                $this->error('该邮箱已存在');
            }

            Db::name('seotool_friend')->insert([
                'author'       => $author,
                'author_email' => $authorEmail,
                'number'       => $number,
                'create_time'  => time(),
                'update_time'  => time(),
            ]);
            $this->success('添加成功');
        }
    }

    /**
     * 删除虚拟网友（支持单个/批量）
     */
    public function friendDel()
    {
        $id  = $this->request->param('id/d', 0);
        $ids = $this->request->param('ids', '');

        if (empty($id) && empty($ids)) {
            $this->error('请选择要删除的数据');
        }

        // 批量删除
        if (!empty($ids)) {
            $ids = is_array($ids) ? $ids : explode(',', $ids);
            $ids = array_map('intval', $ids);
            $ids = array_filter($ids);
            if (empty($ids)) {
                $this->error('参数错误');
            }
            Db::name('seotool_friend')->where('id', 'in', $ids)->delete();
            $this->success('批量删除成功');
        }

        // 单个删除
        if ($id > 0) {
            $info = Db::name('seotool_friend')->where('id', $id)->find();
            if (!$info) {
                $this->error('数据不存在');
            }
            Db::name('seotool_friend')->where('id', $id)->delete();
            $this->success('删除成功');
        }

        $this->error('参数错误');
    }
}
