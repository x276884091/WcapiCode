<?php
/*
本模块版权所有：网程科技（http://www.phpwc.com），QQ：276884091，微信：16638312565
*/
// 前端控制器 - 关于我们模块专用，请勿与其他模块混淆

namespace app\about\controller;

use app\common\controller\Homebase;
use think\Db;
use think\facade\Config;

class Index extends Homebase
{
    protected function initialize()
    {
        parent::initialize();
    }

    // 获取模块配置（公用方法）
    private function getModuleSetting()
    {
        $m_set_cx = db('module')->where('module', 'about')->find();
        return !empty($m_set_cx['setting']) ? unserialize($m_set_cx['setting']) : [];
    }

    // Markdown 转 HTML（与 CMS 文章一致：Parser + HTML直通模式）
    private function mdToHtml($content)
    {
        if (empty($content)) {
            return '';
        }
        $parser = new \util\Parser;
        // 启用 HTML 直通模式，兼容历史 HTML 内容
        $parser->enableHtml(true);
        return $parser->makeHtml(htmlspecialchars_decode($content));
    }

    // 构建SEO数据（本模块专用，请勿与CMS的seo()混淆）
    private function buildSeo($pageTitle = '')
    {
        $site = cache("Cms_Config");
        $siteName = isset($site['site_name']) ? $site['site_name'] : '';
        $siteKeyword = isset($site['site_keyword']) ? $site['site_keyword'] : '';
        $siteDescription = isset($site['site_description']) ? $site['site_description'] : '';
        $seo = [];
        // header模板会自动追加web_site_xtname，此处与CMS模式保持一致，以' - '结尾
        $seo['title'] = !empty($pageTitle) ? $pageTitle . ' - ' : '';
        $seo['keyword'] = !empty($pageTitle) ? $pageTitle . ',' . $siteKeyword : $siteKeyword;
        $seo['description'] = !empty($pageTitle) ? $pageTitle . '，' . $siteDescription : $siteDescription;
        $seo['canonical_url'] = \think\facade\Request::url(true);
        return $seo;
    }

    // 关于我们（默认首页）
    public function index()
    {
        return $this->about();
    }

    // 关于我们
    public function about()
    {
        $setting = $this->getModuleSetting();

        // 检查是否开启
        if (isset($setting['about_enable']) && $setting['about_enable'] == '0') {
            return $this->error('该页面已关闭！');
        }

        $aboutData = Db::name('about')->find(1);
        // Markdown 转 HTML 后输出
        $aboutData['about'] = $this->mdToHtml($aboutData['about'] ?? '');
        $pageTitle = $setting['about_name'] ?? '关于我们';

        $this->assign([
            'setting'   => $setting,
            'aboutData' => $aboutData,
            'pageTitle' => $pageTitle,
            'page'      => 'about',
            'SEO'       => $this->buildSeo($pageTitle),
        ]);

        return $this->fetch('index/about');
    }

    // 联系我们
    public function contact()
    {
        $setting = $this->getModuleSetting();

        if (isset($setting['contact_enable']) && $setting['contact_enable'] == '0') {
            return $this->error('该页面已关闭！');
        }

        $pageTitle = $setting['contact_name'] ?? '联系我们';

        $this->assign([
            'setting'    => $setting,
            'pageTitle'  => $pageTitle,
            'page'       => 'contact',
            'SEO'        => $this->buildSeo($pageTitle),
        ]);

        return $this->fetch('index/contact');
    }

    // 合作机会
    public function cooperate()
    {
        $setting = $this->getModuleSetting();

        if (isset($setting['cooperate_enable']) && $setting['cooperate_enable'] == '0') {
            return $this->error('该页面已关闭！');
        }

        $aboutData = Db::name('about')->find(1);
        // Markdown 转 HTML 后输出
        $aboutData['cooperate'] = $this->mdToHtml($aboutData['cooperate'] ?? '');
        $pageTitle = $setting['cooperate_name'] ?? '合作机会';

        $this->assign([
            'setting'   => $setting,
            'aboutData' => $aboutData,
            'pageTitle' => $pageTitle,
            'page'      => 'cooperate',
            'SEO'       => $this->buildSeo($pageTitle),
        ]);

        return $this->fetch('index/cooperate');
    }

    // 资质照片
    public function aptitude()
    {
        $setting = $this->getModuleSetting();

        if (isset($setting['aptitude_enable']) && $setting['aptitude_enable'] == '0') {
            return $this->error('该页面已关闭！');
        }

        $aboutRow = Db::name('about')->find(1);
        $aptitudeList = [];
        if (!empty($aboutRow['aptitude'])) {
            $aptitudeList = json_decode($aboutRow['aptitude'], true) ?: [];
        }
        // 过滤启用状态
        $aptitudeList = array_filter($aptitudeList, function($item) {
            return ($item['status'] ?? 1) == 1;
        });
        $aptitudeList = array_values($aptitudeList);

        $pageTitle = $setting['aptitude_name'] ?? '资质照片';

        $this->assign([
            'setting'      => $setting,
            'aptitudeList' => $aptitudeList,
            'pageTitle'    => $pageTitle,
            'page'         => 'aptitude',
            'SEO'          => $this->buildSeo($pageTitle),
        ]);

        return $this->fetch('index/aptitude');
    }

    // 特色功能
    public function feature()
    {
        $setting = $this->getModuleSetting();

        if (isset($setting['feature_enable']) && $setting['feature_enable'] == '0') {
            return $this->error('该页面已关闭！');
        }

        $aboutRow = Db::name('about')->find(1);
        $featureList = [];
        if (!empty($aboutRow['feature'])) {
            $featureList = json_decode($aboutRow['feature'], true) ?: [];
        }
        // 过滤启用状态
        $featureList = array_filter($featureList, function($item) {
            return ($item['status'] ?? 1) == 1;
        });
        $featureList = array_values($featureList);

        $pageTitle = $setting['feature_name'] ?? '特色功能';

        $this->assign([
            'setting'     => $setting,
            'featureList' => $featureList,
            'pageTitle'   => $pageTitle,
            'page'        => 'feature',
            'SEO'         => $this->buildSeo($pageTitle),
        ]);

        return $this->fetch('index/feature');
    }
}
