<?php

namespace addons\wcjuiheapi\library;

/**
 * 网程聚合API门面类
 * 提供统一静态调用方式
 *
 * 使用方式：
 *   $result = \addons\wcjuiheapi\library\Facade::codeimg_sfz($imgurl, 'front');
 *   $result = \addons\wcjuiheapi\library\Facade::codeimg_yyzz($imgurl);
 *   $result = \addons\wcjuiheapi\library\Facade::verifyrealname($name, $idcard, $mobile);
 *
 * 所有方法返回 JSON 字符串，统一结构：{code:0, desc, data:{...}, request_id}
 * code=0 为成功，调用方需 json_decode 后判断
 */
class Facade
{
    /**
     * 获取凭证配置
     * 唯一数据源：插件自身配置（后台 插件管理 - 网程聚合API - 设置，存于 config.php）
     * pid 已废弃（静态签名下线，配置项已移除），仅为兼容构造参数位而继续读取（恒为空串），不参与鉴权
     * @return array [pid, appkey, host]
     */
    protected static function getConfig()
    {
        $config = get_addon_config('wcjuiheapi');
        return [
            'pid'    => !empty($config['pid'])    ? $config['pid']    : '',
            'appkey' => !empty($config['appkey']) ? $config['appkey'] : '',
            'host'   => !empty($config['host'])   ? $config['host']   : 'http://127.0.0.1:8900',
        ];
    }

    /**
     * 创建产品类实例
     * @param string $className 产品类名（不含命名空间）
     * @return BaseClient
     */
    protected static function make($className)
    {
        $config = static::getConfig();
        $class  = __NAMESPACE__ . '\\' . $className;
        return new $class($config['pid'], $config['appkey'], $config['host']);
    }

    /**
     * 身份证照片识别（自动识别正反面，data.side 区分）
     * @param string $imgurl 身份证照片URL
     * @param string $side   front=正面 back=反面，留空自动
     * @return string JSON字符串
     */
    public static function codeimg_sfz($imgurl, $side = '')
    {
        return static::make('IdCardOcr')->recognize($imgurl, $side);
    }

    /**
     * 营业执照OCR文字识别
     * @param string $imgurl 营业执照照片URL
     * @return string JSON字符串
     */
    public static function codeimg_yyzz($imgurl)
    {
        return static::make('LicenseOcr')->recognize($imgurl);
    }

    /**
     * 姓名+身份证号+手机号 三要素实名认证
     * @param string $name   姓名
     * @param string $idcard 身份证号
     * @param string $mobile 手机号
     * @return string JSON字符串
     */
    public static function verifyrealname($name, $idcard, $mobile)
    {
        return static::make('Mobile3Verify')->verify($name, $idcard, $mobile);
    }
}
