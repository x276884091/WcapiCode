# 网程CMS（Wccms）

> 基于 **ThinkPHP 5.1** 的一体化内容管理与业务中台：CMS 内容管理 + 用户中心 + 聚合支付 + 对外 API 网关 + 微信公众号运营 + AI 业务模块，内置可视化后台与一键 Web 安装器。

- 当前版本：**v1.1.25**
- 运行环境：PHP 7.4+（不建议 8.0+）· MySQL 5.7/8.0 · Nginx/Apache
- 表前缀：`yzn_`（安装器固定，暂不支持自定义）

---

## 目录

- [为什么选择它](#为什么选择它)
- [功能模块](#功能模块)
- [插件（addons）](#插件addons)
- [技术栈](#技术栈)
- [环境要求](#环境要求)
- [快速安装](#快速安装)
- [目录结构](#目录结构)
- [配置说明](#配置说明)
- [安全须知](#安全须知)
- [常见问题](#常见问题)
- [版权与许可](#版权与许可)

---

## 为什么选择它

- **开箱即用的安装器**：`public/install.php` 自包含，无需命令行，浏览器填写数据库与管理员信息即可自动建表、导入初始数据、创建超级管理员。
- **多业务融合**：内容、会员、支付、接口网关、公众号、AI 模块在同一后台统一管理，适合企业官网 / 门户 / 轻量中台 / 数字产品售卖等场景。
- **模块化 + 插件化**：`application/` 下按业务划分模块，`addons/` 提供可插拔能力（短信、邮件、对象存储、验证码、队列等）。
- **权限体系**：后台基于用户组 + 节点权限（RBAC），支持多管理员与细粒度授权。

## 功能模块

| 模块 | 说明 |
|---|---|
| `admin` | 后台管理核心：管理员、用户组权限、菜单、系统配置、模块管理、日志 |
| `cms` | 内容管理：模型、栏目、文章、单页、标签、附件、SEO 推送 |
| `member` | 用户中心：注册登录、会员组、积分点数、资料、微信登录 |
| `pay` | 聚合支付：支付宝 / 微信 / 易支付、订单、充值、提现、发票 |
| `getapi` | 对外 API 网关：接口产品分类、调用计费、密钥鉴权 |
| `api` / `apitest` | API 服务与在线测试面板 |
| `wechatgzh` | 微信公众号：粉丝、模板消息、自动回复、自定义菜单 |
| `aimodule` | AI 业务模块：模型、角色、员工、任务编排 |
| `doc` | 文档中心 |
| `links` `about` `message` `comments` `formguide` `biaodan` `seotool` `attachment` | 友情链接、单页、留言、评论、表单、SEO 工具、附件管理 |

## 插件（addons）

`ajcaptcha`（滑动验证码）、`aliapi`（阿里云）、`dataoutput`（数据导出）、`easysms`（短信）、`editormd`（Markdown 编辑器）、`favorite`（收藏）、`invite`（邀请）、`phpmailer`（邮件）、`qiniu`（七牛云存储）、`queue`（消息队列）、`sitemap`（站点地图）、`synclogin`（第三方同步登录）、`wcjuiheapi`（聚合接口）。

## 技术栈

- 框架：ThinkPHP 5.1（源码内嵌于 `thinkphp/`）
- 依赖管理：Composer（`vendor/` 不入版本库，需自行 `composer install`）
- 前端：Layui + Tabler UI
- 第三方 SDK：支付宝、微信支付（`extend/` 下以源码形式维护）

## 环境要求

- PHP ≥ 7.4，需扩展：`pdo_mysql` `mbstring` `curl` `gd` `fileinfo` `zip` `openssl`
- MySQL 5.7+ / 8.0（字符集 `utf8mb4`）
- Web 服务器并绑定站点根目录到 `public/`
- Redis（可选，用于缓存 / 会话 / 队列）

## 快速安装

1. 拉取代码并安装依赖：

   ```bash
   git clone <your-repo-url> WcCmsCode
   cd WcCmsCode
   composer install
   ```

2. 在宝塔 / 数据库中**先创建好数据库**（字符集 `utf8mb4`），并授予该库全部权限。

3. 站点根目录指向 `public/`，浏览器访问：

   ```
   https://你的域名/install.php
   ```

4. 填写数据库信息与超级管理员账号密码，点击「开始安装」。安装器会自动：
   - 写入 `config/database.php`
   - 导入全部数据表结构与初始种子数据
   - 生成随机数据加密密钥并创建超级管理员

5. **安装成功后请立即删除 `public/install.php`**（或删除 `config/install.lock` 才能重装）。

## 目录结构

```
application/        业务模块（admin/cms/member/pay/getapi/...）
└── install/
    └── data/
        ├── install_schema.sql   全库表结构（脱敏）
        └── install_seed.sql     初始种子数据（脱敏）
addons/             可插拔插件
config/             全局配置（database/env 为本地文件，随 .example 模板分发）
extend/             第三方 SDK 与公共类库
public/             Web 根目录（index.php 入口、install.php 安装器）
route/              路由定义
templates/          前台模板
thinkphp/           框架核心（不入库，composer 管理）
```

## 配置说明

以下配置随仓库以模板形式提供，安装/部署时按需填写：

| 文件 | 说明 |
|---|---|
| `config/database.php.example` | 复制为 `config/database.php`，安装器会自动生成 |
| `config/env.php.example` | 复制为 `config/env.php`，配置发布密钥等 |
| `addons/easysms/config.php` | 阿里云短信 AccessKey |
| `addons/qiniu/config.php` | 七牛云 AK/SK/bucket |
| `addons/phpmailer/config.php` | SMTP 邮箱与授权码 |
| `addons/synclogin/config.php` | QQ / 微信开放平台登录凭证 |
| `application/wechatgzh/` | 公众号 appid/appsecret/token/aeskey |

> 上述文件中所有真实密钥均已替换为 `CHANGE_ME_*` 占位符，请在后台「系统配置」或对应插件配置中填入**你自己的**凭证。

## 安全须知

- 数据库连接信息（`config/database.php`）、环境信息（`config/env.php`）、支付证书、`runtime/` 运行时目录均已被 `.gitignore` 排除，不会进入公开仓库。
- 安装器与种子数据中的第三方凭证已全部脱敏为 `CHANGE_ME_*`，**不会**泄露任何真实密钥。
- 生产环境务必：① 删除 `public/install.php`；② 修改默认管理员密码；③ 配置你自己的支付/短信/存储凭证。

## 常见问题

- **访问后台白屏 / 500**：确认站点根目录绑定到 `public/`，并执行了 `composer install`。
- **想重新安装**：删除 `config/install.lock` 后再次访问 `install.php`。
- **域名变更后页面链接异常**：登录后台「系统配置」修改站点域名相关项即可。

## 版权与许可

- 本源码开源用于学习与研究。每份文件头部保留了原作者版权与授权声明。
- **商业使用请联系作者（网程科技 / phpwc.com）获得授权，侵权必究。**
- 框架 ThinkPHP 遵循其自带的 Apache-2.0 许可；第三方 SDK 遵循各自原始许可。

---

如果本项目对你有帮助，欢迎 Star 关注，也欢迎提交 Issue 与 PR。
