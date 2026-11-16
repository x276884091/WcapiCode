<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | 公共站点信息接口 — 供码支付软件/APP等外部开发者调用，无需验签
// | POST /siteinfo
// +----------------------------------------------------------------------

namespace app\index\controller;

class Siteinfo
{
    /**
     * 返回站点公开配置信息（无需验签）
     */
    public function index()
    {
        $data = [
            'web_site_xtname'        => (string)config('web_site_xtname'),
            'web_site_jc'            => (string)config('web_site_jc'),
            'web_site_xtym'          => (string)config('web_site_xtym'),
            'web_site_apiym'         => (string)config('web_site_apiym'),
            'site_email'             => (string)config('site_email'),
            'site_pcmzf_download'    => (string)config('site_pcmzf_download'),
            'site_mzf_version'       => (string)config('site_mzf_version'),
            'site_mzf_download'      => (string)config('site_mzf_download'),
            'site_pcmzf_version'     => (string)config('site_pcmzf_version'),
        ];

        return json(['code' => 1, 'msg' => 'success', 'data' => $data]);
    }
}