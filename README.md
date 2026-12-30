# WcapiCode

**开源聚合 API 平台 / API 中转售卖系统** —— 部署一套，即拥有自己的接口市场、开发者中心、计费网关与运营后台。

接口产品管理 · 密钥鉴权 · 调用计费 · 用户中心 · 聚合支付 · CMS 内容管理 · 公众号运营 · AI 模块

[![version](https://img.shields.io/badge/version-1.11.0-blue.svg)](https://gitee.com/phpwc/WcapiCode/tags)
[![license](https://img.shields.io/badge/license-Apache--2.0-green.svg)](LICENSE)
[![php](https://img.shields.io/badge/PHP-7.4+-777bb4.svg?logo=php&logoColor=white)](https://www.php.net/)
[![thinkphp](https://img.shields.io/badge/ThinkPHP-5.1-1f9e4a.svg)](https://www.thinkphp.cn/)
[![last commit](https://img.shields.io/github/last-commit/x276884091/WcapiCode.svg)](https://github.com/x276884091/WcapiCode/commits/master)
[![stars](https://img.shields.io/github/stars/x276884091/WcapiCode.svg?style=social)](https://github.com/x276884091/WcapiCode/stargazers)

> 基于 **ThinkPHP 5.1** 的一体化聚合 API 平台源码：接口市场、密钥鉴权、按次计费、代理分销、充值支付、CMS 与 SEO、公众号与 AI 能力，全部开箱即用。内置 Web 在线安装器，**下载即用，无需 Composer**。

- 当前版本：**v1.11.0**（2026-12-30）
- 运行环境：PHP 7.4+ · MySQL 5.7/8.0（utf8mb4）· Nginx/Apache
- 表前缀：`yzn_`（安装器固定）
- 许可证：**Apache-2.0**（见 [LICENSE](LICENSE)；各文件保留原作者版权头）
- 仓库地址：[Gitee](https://gitee.com/phpwc/WcapiCode) · [GitHub](https://github.com/x276884091/WcapiCode) · [更新包](updates/)

## 在线演示

**<https://www.phpwc.com>** —— 由本系统实际运营的演示站点，可直接注册体验「注册 → 申请接口 → 充值 → 在线调用」完整链路。

![演示站首页](screenshots/home.png)

**API 接口大厅**（分类筛选、搜索、按次标价、一键申请）

![API 接口大厅](screenshots/api-market.png)

**Skill 大厅**（即装即用的 AI 技能包，一键复制安装指令）

![Skill 大厅](screenshots/skill-hall.png)

## 它解决什么问题

如果你想做一个「接口聚合 / API 中转 / 接口转售」平台，通常要自己造：接口目录、密钥体系、计费扣点、充值支付、调用日志、用户中心、运营后台……从零开发至少数月。

WcapiCode 把这套系统完整开源：

1. 你部署 WcapiCode，拥有独立域名、独立用户、独立定价的 API 平台；
2. 对接上游数据服务（默认适配「网程聚合数据」，也支持自行适配其他上游），拉取接口目录；
3. 你的用户注册、充值、申请接口，用你平台颁发的 PID + AppKey 调用；
4. 网关验签、按次计费、转发上游，你赚取差价。

## 适合谁

- 想搭建自有 **API 聚合 / 中转 / 售卖**平台的站长与小型团队；
- 需要**接口计费、密钥鉴权、充值体系**的开发者，拿来即用或二次开发；
- 想研究 **ThinkPHP 5.1 大型项目实践**（多应用、事件、中间件、模块化）的开发者；
- 需要 **CMS + 用户中心 + 聚合支付 + 公众号**一体化建站的运营者。

## 核心特性

| 能力 | 说明 |
|---|---|
| 接口市场 | 分类、搜索、详情、按次标价、试用与申请，支持免费/付费/会员组权限 |
| API 网关 | `POST /api/{接口标识}` 统一入口，Bearer AppKey 鉴权、验签、限流、超时控制 |
| 计费体系 | 点数按次扣减、预付费/后付费、余额与充值、调用日志与对账 |
| 上游同步 | 后台一键同步上游分类、接口、产品组，运营无需手工维护目录 |
| 用户中心 | 注册登录、会员组、密钥管理、调用统计、充值记录、工单与消息 |
| 聚合支付 | 支付宝、微信、易支付；订单、回调、对账；可扩展转账代付 |
| CMS 与 SEO | 文章、栏目、标签、文档中心、Sitemap、结构化数据、llms.txt、全站伪静态 |
| 公众号与 AI | 微信公众号运营、AI 模块（多模型、任务编排、定时发布、内容质量门禁） |
| 插件机制 | 滑动验证码、短信、邮件、七牛云、Markdown 编辑器、第三方登录、邀请、收藏等 |
| 在线安装 | Web 安装向导自动建表、导入脱敏数据、生成密钥、创建后台菜单，全程图形化 |

## 五分钟上手

1. 下载本仓库代码（Zip 或 `git clone`），上传到服务器站点目录；
2. 在宝塔/数据库面板**先创建数据库**（utf8mb4）与数据库用户；
3. 站点运行目录设为 `public/`，浏览器访问 `http(s)://你的域名/install.php`；
4. 按向导填写：① 数据库信息 → ② 超级管理员密码（**账号固定为 `admin`**，密码 ≥6 位） → ③ 上游对接（可跳过）；
5. 安装器自动建表、导入初始数据、生成随机加密密钥、创建超管与默认会员组/网关设置/后台菜单，并插入两个体验会员：`admin / 123456`、`ceshi001 / ceshi001`（point=100）；
6. **安装成功后立即删除 `public/install.php`**（重装需先删 `config/install.lock`）；
7. **安全提醒**：体验会员密码为公开初始值，上线运营前请修改密码或删除演示账号。

安装后配置上游：后台「API平台设置」填写上游接口域名（如 `https://www.phpwc.cn`）与 `AppKey`，然后使用「接口同步」拉取产品目录。上游鉴权采用 `Authorization: Bearer` 单载体，无需 PID。

> 没有 Redis 也能跑：默认使用文件缓存与文件会话，站长需要时可在配置中自行启用 Redis。

## 已安装用户如何升级

更新包发布在仓库 [`updates/`](updates/) 目录，命名 `v旧版本-to-v新版本.zip`，内含：

- `files/`：变更文件（保持站点相对路径，整体覆盖即可）
- `upgrade.sql`：数据库增量（可重复执行）
- `UPDATE.md`：该版本的升级步骤
- `manifest.json`：版本区间、文件清单与 MD5、需手动删除的文件列表

升级要点：**先备份站点文件与数据库** → 按 `UPDATE.md` 覆盖文件、导入 SQL → 清理缓存 → 核对后台版本号。**跨版本的请按顺序逐包应用**；全新安装直接使用最新代码，无需更新包。

## 功能模块

| 模块 | 说明 |
|---|---|
| `getapi` | API 网关核心：接口产品/分类、密钥鉴权、调用计费、接口同步、调用日志 |
| `api` | 对外 API 入口（`POST /api/{接口标识}`） |
| `member` | 用户中心：注册登录、会员组、积分点数、API 密钥管理 |
| `pay` | 聚合支付：支付宝/微信/易支付、订单、充值 |
| `transfer` | 转账代付：微信/支付宝商家转账（需自行配置商户凭证） |
| `admin` | 后台：管理员、RBAC 权限、系统配置、模块管理 |
| `cms` `doc` `links` `about` `message` `comments` `formguide` `biaodan` `seotool` `attachment` | 内容管理与站点配套（官网/文档中心/SEO） |
| `wechatgzh` `aimodule` | 微信公众号运营、AI 业务模块（可选能力） |

插件（addons）：滑动验证码（ajcaptcha）、短信（easysms）、邮件（phpmailer）、七牛云（qiniu）、Markdown 编辑器（editormd）、收藏（favorite）、邀请（invite）、第三方登录（synclogin）、消息队列（queue）、数据导出（dataoutput）、网程聚合接口（wcjuiheapi）。

## 环境要求

- PHP ≥ 7.4，扩展：`pdo_mysql` `mbstring` `curl` `gd` `fileinfo` `zip`（PHP 8 尚未充分适配，建议 7.4）；
- MySQL 5.7 / 8.0，字符集 `utf8mb4`；
- Nginx / Apache，站点运行目录指向 `public/`，开启伪静态（`public/.htaccess` 或 Nginx 规则）；
- 磁盘可写：`runtime/`、`config/`、`public/uploads/`。

## 目录结构

```
application/        业务模块（admin/cms/member/pay/getapi/...）
└── install/data/   安装器数据（全库结构/脱敏种子/运行时基础数据）
addons/             可插拔插件
config/             全局配置（database/env 由安装器生成，仓库提供 .example 模板）
extend/             第三方 SDK 与公共类库
public/             Web 根目录（index.php 入口、install.php 安装器、static 资源）
route/              路由定义
templates/          前台模板
thinkphp/ vendor/   框架与依赖（随仓库分发，下载即用）
```

## 常见问题

**Q：必须使用「网程聚合数据」作为上游吗？**
默认适配网程聚合数据（Bearer 鉴权），也保留了适配其他上游的空间；只要按同样协议提供接口目录与转发能力即可对接。

**Q：可以商用吗？**
可以。项目采用 Apache-2.0 许可。接口数据内容、定价与经营合规由平台运营者自行负责。

**Q：需要 Redis / Composer 吗？**
不需要。默认文件缓存与文件会话，依赖随仓库分发；需要更高并发时可自行启用 Redis。

**Q：为什么推荐 PHP 7.4？**
当前代码按 PHP 7.4 验证与运行；PHP 8 的部分行为差异（如类型与错误处理）尚未完整适配。

**Q：后台 / 前台白屏或 500？**
检查运行目录是否为 `public/`、PHP 版本与扩展、`runtime/` 与 `config/` 写权限，以及 Nginx 伪静态是否生效。

**Q：安装后如何重新安装？**
删除 `config/install.lock` 后重新访问 `install.php`（注意会覆盖数据库，先备份）。

**Q：如何获取新版本？**
在 Gitee / GitHub 上 Star、Watch 或关注 Releases；每次发版同时在 `updates/` 提供增量更新包。

## 参与共建

- 遇到 Bug 或有功能建议：欢迎提交 [Issue](https://github.com/x276884091/WcapiCode/issues)（请附版本号、PHP 版本、复现步骤与日志片段，**不要提交任何密钥**）；
- 提交代码：Fork 后新建分支，保持代码风格一致，PR 描述清楚改动目的；
- 如果这个项目对你有帮助，欢迎点一个 **Star**，这是对项目最直接的支持，也能让更多需要它的人看到。

## 安全须知

- 仓库不含任何真实凭据：数据库/环境配置以 `.example` 模板分发，种子数据中的三方密钥均为 `CHANGE_ME` 占位；
- 生产环境务必：① 删除 `public/install.php`；② 使用强管理员密码；③ 在后台/插件配置中填入**你自己的**支付、短信、存储等凭证；
- 上游 AppKey 属于站长凭证，请勿泄露；终端用户使用的是你平台独立颁发的 PID + AppKey。

## 版权与许可

- 本项目以 **Apache-2.0** 许可开源；基于 ThinkPHP 5.1（Apache-2.0）与 YznCMS 体系演进，各文件保留原作者版权声明。
- 上游数据服务「网程聚合数据」由网程科技（[www.phpwc.cn](https://www.phpwc.cn/)）提供，接口调用按其平台规则计费。
