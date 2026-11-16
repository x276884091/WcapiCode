<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技 <276884091@qq.com> 商用请联系获得授权，侵权必究。
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | 前台控制模块
// +----------------------------------------------------------------------
namespace app\cms\controller;

use app\member\controller\MemberBase;

class Cmsbase extends MemberBase
{
    //CMS模型相关配置
    protected $cmsConfig = [];

    //初始化
    protected function initialize()
    {
        parent::initialize();
        // SEO优化：公开内容页覆盖PHP session.cache_limiter=nocache的默认行为
        // 对GET请求的公开页面启用短期浏览器缓存(5min)和CDN缓存(10min)
        // 已登录用户除外：页面含个性化内容（如头部登录按钮），若允许缓存会导致
        // 登录成功跳回页面时浏览器读取旧缓存，按钮状态不刷新（需手动F5才正常）
        if ($this->request->isGet()) {
            if ($this->auth && $this->auth->isLogin()) {
                header('Cache-Control: private, no-cache, must-revalidate', true);
            } else {
                header('Cache-Control: public, max-age=300, s-maxage=600', true);
            }
        }
        $siteurl         = url('cms/index/index', '', true, false);
        $this->cmsConfig = cache("Cms_Config");
        $this->assign("cms_config", $this->cmsConfig);
        $this->assign("siteurl", $siteurl);
        if (!$this->cmsConfig['web_site_status']) {
            $this->error("站点已经关闭，请稍后访问~");
        }
    }
}
