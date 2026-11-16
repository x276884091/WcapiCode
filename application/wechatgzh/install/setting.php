<?php
/**
 * wechatgzh 模块默认配置
 * 字段命名约定：
 *   appid           -> 公众号 AppID
 *   appsecret       -> 公众号 AppSecret
 *   serve_url       -> 微信服务器配置 URL（仅展示给管理员看）
 *   token           -> 服务器配置 Token
 *   encodingaeskey  -> 消息加解密密钥
 *   subscribe_reply -> 关注后默认欢迎语（关键词回复在 yzn_wechatgzh_reply 表）
 */
return array(
    // 敏感凭证禁止硬编：安装后由管理员在【微信公众号 → 参数设置】填写，存入 yzn_module.setting（module=wechatgzh）
    'appid'           => '',
    'appsecret'       => '',
    'serve_url'       => '',
    'token'           => '',
    'encodingaeskey'  => '',
    'subscribe_reply' => '感谢关注本平台公众号！',
    'bind_catids'     => '',  // 图文管理绑定的文章栏目ID，多个用逗号分隔
);
