# WcapiCode —— 开源聚合 API 售卖平台（代理站点系统）

> 基于 **ThinkPHP 5.1** 的聚合 API 平台：接口产品管理 + 密钥鉴权 + 调用计费 + 用户中心 + 聚合支付 + CMS 内容管理，内置一键 Web 在线安装器，**下载即用，无需 Composer**。

- 当前版本：**v1.3.0**
- 运行环境：PHP 7.4+（不建议 8.0+）· MySQL 5.7/8.0（utf8mb4）· Nginx/Apache
- 表前缀：`yzn_`（安装器固定）
- 许可证：**Apache-2.0**（见 LICENSE；各文件保留原作者版权头）

## 演示网站

**在线演示：<https://www.phpwc.com>**（本系统官方运营站点，可直接注册体验「注册 → 申请接口 → 充值 → 在线测试调用」完整流程）

**首页**

![演示站首页](screenshots/home.png)

**API 接口大厅**（分类筛选、搜索、按次标价、一键申请）

![API 接口大厅](screenshots/api-market.png)

**Skill 大厅**（即装即用的 AI 技能包，一键复制安装指令）

![Skill 大厅](screenshots/skill-hall.png)

## 它能帮你做什么

WcapiCode 是 [网程聚合数据（www.phpwc.cn）](https://www.phpwc.cn/) 的开源代理站点系统：

1. 你部署 WcapiCode，拥有自己的聚合 API 平台（独立域名、独立用户、独立定价）；
2. 在网程聚合数据注册账号并少量付费购买 AppKey 额度；
3. 安装时或后台「API平台设置」填入上游域名与 AppKey（`Authorization: Bearer` 鉴权，无需 PID）；
4. 后台「接口同步」一键拉取上游接口分类 / 产品 / 产品组，建立自己的产品目录；
5. 你的用户注册、充值、购买接口套餐，用你平台颁发的 PID+appkey 调用 `POST /api/{接口标识}`；
6. 网关验签计费后转发上游，赚取差价。

## 功能模块

| 模块 | 说明 |
|---|---|
| `getapi` | API 网关核心：接口产品/分类、密钥鉴权、调用计费、接口同步、调用日志 |
| `api` | 对外 API 入口（`POST /api/{接口标识}`） |
| `member` | 用户中心：注册登录、会员组、积分点数、API 密钥管理 |
| `pay` | 聚合支付：支付宝/微信/易支付、订单、充值 |
| `transfer` | 转账代付：微信/支付宝商家转账（需自行配置商户凭证） |
| `admin` | 后台：管理员、RBAC 权限、系统配置、模块管理 |
| `cms` `doc` `links` `about` `message` `comments` `formguide` `biaodan` `seotool` `attachment` | 内容管理与站点配套（可做官网/文档中心/SEO） |
| `wechatgzh` `aimodule` | 微信公众号运营、AI 业务模块（可选能力） |

插件（addons）：滑动验证码（ajcaptcha）、短信（easysms）、邮件（phpmailer）、七牛云（qiniu）、Markdown 编辑器（editormd）、收藏（favorite）、邀请（invite）、第三方登录（synclogin）、消息队列（queue）、数据导出（dataoutput）、网程聚合接口（wcjuiheapi）。

## 环境要求

- PHP ≥ 7.4，扩展：`pdo_mysql` `mbstring` `curl` `gd` `fileinfo` `zip` `openssl`
- MySQL 5.7+ / 8.0，字符集 `utf8mb4`
- Web 服务器站点**运行目录指向 `public/`**
- Redis 可选（缓存/会话/队列）

## 快速安装（在线安装器）

1. 下载本仓库代码（Zip 或 git clone），上传到服务器站点目录；
2. 在宝塔/数据库面板**先创建数据库**（utf8mb4）与数据库用户；
3. 站点运行目录设为 `public/`，浏览器访问 `http(s)://你的域名/install.php`；
4. 按向导填写：① 数据库信息 → ② 超级管理员密码（**账号固定为 `admin`，不可修改**；密码自设，≥6 位）→ ③ 上游对接（可选：网程聚合数据域名 + AppKey，可跳过）；
5. 安装器自动建表、导入初始数据、生成随机加密密钥、创建超管与默认会员组/网关设置/后台菜单，并插入两个默认会员：`admin / 123456`、`ceshi001 / ceshi001`（point=100，供快速体验）；
6. **安装成功后立即删除 `public/install.php`**（重装需先删 `config/install.lock`）；
7. **安全提醒**：默认会员密码为公开初始值，上线运营前请在会员前台修改密码或删除演示账号；后台 `admin` 密码为你安装时自设，请妥善保管。

安装后配置上游：后台「API平台设置」填写上游接口域名（如 `https://www.phpwc.cn`）与 `AppKey`，然后使用「接口同步」拉取产品目录。

## 已安装用户如何升级

更新包发布在仓库 [`updates/`](updates/) 目录，命名 `v旧版本-to-v新版本.zip`，内含：

- `files/`：变更文件（保持站点相对路径，整体覆盖即可）
- `upgrade.sql`：数据库增量（无结构变更时为空操作说明）
- `UPDATE.md`：该版本的图文升级步骤
- `manifest.json`：版本区间、文件清单与 MD5、需手动删除的文件列表

升级要点：**先备份站点文件与数据库** → 按 `UPDATE.md` 覆盖文件、导入 SQL → 清理缓存 → 核对后台版本号。**跳版本的请按顺序逐包应用**；全新安装直接使用仓库最新代码，无需更新包。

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

## 安全须知

- 仓库不含任何真实凭据：数据库/环境配置以 `.example` 模板分发，种子数据中的三方密钥均为 `CHANGE_ME` 占位；
- 生产环境务必：① 删除 `public/install.php`；② 使用强管理员密码；③ 在后台/插件配置中填入**你自己的**支付、短信、存储等凭证；
- 上游 AppKey 属于站长凭证，请勿泄露；终端用户使用的是你平台独立颁发的 PID+appkey。

## 常见问题

- **白屏/500**：确认运行目录指向 `public/`、PHP 7.4、扩展齐全、`runtime/` 与 `config/` 可写；
- **重新安装**：删除 `config/install.lock` 后再访问 `install.php`；
- **接口同步失败**：检查「API平台设置」的上游域名与 AppKey 是否有效、额度是否充足。

## 版权与许可

- 本项目以 **Apache-2.0** 许可开源；基于 ThinkPHP 5.1（Apache-2.0）与 YznCMS 体系演进，各文件保留原作者版权声明。
- 上游数据服务「网程聚合数据」由网程科技（[www.phpwc.cn](https://www.phpwc.cn/)）提供，接口调用按其平台规则计费。
- 欢迎 Star / Issue / PR。