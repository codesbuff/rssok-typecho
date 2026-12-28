# RSS 聚合阅读器（Typecho 插件）

[![Typecho](https://img.shields.io/badge/Typecho-1.3.0%2B-21759b.svg)](https://github.com/typecho/typecho)
[![PHP](https://img.shields.io/badge/PHP-7.4%2B-777bb4.svg)](https://www.php.net/)
[![License](https://img.shields.io/badge/license-GPL--2.0--or--later-green.svg)](LICENSE)

把 RSSOK！平台的公开收藏夹变成一个独立、响应式的聚合阅读页。填写平台用户名即可使用，不依赖主题、不新建数据表，SQLite 与 MySQL 站点都能直接运行。

> 本文是完整教程，配图全部保存在仓库内，不需要跳转第三方页面。

![在 RSSOK 平台准备用户名与公开收藏夹](docs/images/platform-setup.svg)

## 功能

- 读取 RSSOK！公开收藏夹 Feed，按分类生成卡片墙。
- 新增“最新文章”页：按发布时间倒序、分类筛选、每页 10 篇、服务端分页；只展示收藏夹 Feed 内的文章，不抓取源站全部归档。
- 桌面三栏、平板两栏、手机单栏，自动适配。
- 日间 / 夜间模式，记住上次选择。
- 键盘可完成全部操作：首个焦点是“跳到正文”，按钮与筛选会向读屏播报当前状态与加载结果，并尊重系统的“减少动态效果”设置。
- 双主题文字与主色的对比度达到 WCAG AA（正文 ≥ 4.5:1，控件边界 ≥ 3:1）。
- 每个分类独立“加载更多”，AJAX 增量渲染，不整页刷新。
- 卡片标题优先直达 RSSOK 的 `go` 跳转页，不再经过摘要页中转。
- 自动提取订阅源图标主色；取不到时使用内置配色板。
- 服务端文件缓存 6 小时，支持手动清空，避免每次访问都回源。
- 不写数据库、不依赖主题样式，可放在任意 Typecho 1.3 站点。
- 内置 SSRF 防护、链接白名单、转义输出、清缓存令牌与 AJAX 限流。

## 环境要求

| 项目 | 要求 |
| --- | --- |
| Typecho | 1.3.x（使用 1.3 的命名空间与 Widget API） |
| PHP | 7.4 – 8.5 |
| 必需扩展 | `simplexml`、`openssl`（抓取 HTTPS Feed） |
| 可选扩展 | `curl`（更快、并发取图标色）、`gd`（提取图标主色）、`mbstring`（中文截取更准确） |
| 数据库 | 无要求，插件不建表；SQLite / MySQL / MariaDB 均可 |
| 站点 | 建议 HTTPS；插件会请求 `https://rss.xxmd.com` |

已在 Typecho 1.3.0 + SQLite + PHP 8.3、Typecho 1.3.0 + MariaDB 12.3 + PHP 7.4 / 8.3 / 8.5 实测通过。MySQL 5.7 / 8.0 未单独搭环境，但插件不执行任何 SQL，数据库类型不影响兼容性。

## 安装

### 方式一：上传目录（推荐）

1. 下载 [Releases](https://github.com/codesbuff/rssok-typecho/releases) 里的 `RSSOK-Typecho-1.2.6.zip`；如果使用仓库页面的 **Code → Download ZIP**，解压后请先把文件夹重命名为 `rssok`。
2. 解压后，把整个 `rssok` 文件夹上传到 Typecho 的 `usr/plugins/` 目录。
3. 确认目录结构是 `usr/plugins/rssok/Plugin.php`，不要多套一层 `rssok/rssok/`。
4. 给缓存目录写权限（Linux 示例，用户名按主机实际情况替换）：

```bash
chown -R www:www /path/to/typecho/usr/plugins/rssok/cache
chmod -R 775 /path/to/typecho/usr/plugins/rssok/cache
```

5. 登录后台 → **控制台 → 插件** → 找到“RSS 聚合阅读器” → **启用**。

![插件管理里启用](docs/images/install.png)

### 方式二：Git

```bash
cd /path/to/typecho/usr/plugins
git clone https://github.com/codesbuff/rssok-typecho.git rssok
```

然后在后台启用。

> 插件目录名必须为 `rssok`：路由名、配置读取与前台入口都按 `rssok` 固定；静态资源地址虽会按实际目录推导，但不要依赖改名运行。

### 发布包说明

- `RSSOK-Typecho-1.2.6.zip`：完整安装包，解压得到 `rssok/`，新用户可直接上传到 `usr/plugins/`。
- `RSSOK-1.2.6-update.zip`：从 1.2.5 升级用的增量包，只包含本版变动的文件；解压后覆盖到 `usr/plugins/rssok/`（保留 `cache/`），再访问一次前台即可。

## 配置

### 1. 在 RSSOK！平台准备用户名

1. 登录 [https://rss.xxmd.com](https://rss.xxmd.com)。
2. 打开个人中心：[https://rss.xxmd.com/user?tab=profile](https://rss.xxmd.com/user?tab=profile)。
3. 设置**用户名**：只能使用英文字母或数字，5–16 位；平台限制 180 天只能修改一次。
4. 打开收藏夹：[https://rss.xxmd.com/favorites](https://rss.xxmd.com/favorites)，把收藏夹设为**公开**。
5. 收藏几个常看的网站，插件会按平台里的分类展示。

注意：要填的是**用户名**，不是昵称、邮箱或显示名称。收藏夹不公开时，插件只能读到空内容。

### 2. 填写插件设置

后台 → **控制台 → 插件 → RSS 聚合阅读器 → 设置**，填入用户名并保存。

![插件设置页面](docs/images/settings.png)

设置页会显示当前访问地址、伪静态状态和“清空缓存”入口。

### 3. 访问前台

伪静态已开启：

```text
https://你的域名/rssok
```

伪静态未开启（或访问 404）时使用兜底地址：

```text
https://你的域名/index.php?action=rssok
https://你的域名/index.php?rssok
```

可以把地址加到主题导航菜单，或作为独立页面入口。

最新文章页：

```text
https://你的域名/rssok/latest
```

如果是从 1.2.3 直接覆盖升级、没有重新启用插件，新路由可能还没写入 Typecho 路由表；此时插件的“最新文章”导航会自动回退到：

```text
https://你的域名/index.php?action=rssok&do=latest
```

需要简洁地址时，在后台停用再启用一次插件即可注册 `/rssok/latest`。

## 效果

桌面端：

![桌面端效果](docs/images/frontend-desktop.png)

移动端：

![移动端效果](docs/images/frontend-mobile.png)

## 缓存与更新

- Feed 内容默认缓存 **6 小时**；空结果只缓存 **10 分钟**，避免配置错误被锁死 6 小时。
- 图标主色成功缓存 **30 天**，明确失败缓存 **7 天**；网络超时不会写失败缓存，下次访问会重试。首屏与“加载更多”都先并发预热本批图标（单次最多 24 个），卡片渲染只读缓存、不再逐张串行下载，超出上限的图标在后续访问中逐步补齐。
- 设置页的“清空缓存”仅管理员可用，并校验站点密钥生成的令牌。
- 也可以手动删除：

```bash
rm -f usr/plugins/rssok/cache/feed-*.json
rm -f usr/plugins/rssok/cache/icon-color-*.json
rm -f usr/plugins/rssok/cache/rate-*.json
```

- 升级时直接覆盖 PHP / 视图 / 静态资源文件即可，`cache/` 可以保留，不需要停用插件。
- 如果路由异常，可以在后台停用再启用；注意 Typecho 会在停用时清除插件配置，重新启用后要再填一次用户名。

### Nginx 缓存目录保护

插件自带 `cache/.htaccess`，Apache 会拒绝直接访问。Nginx 不读取 `.htaccess`，建议在站点配置里加：

```nginx
location ^~ /usr/plugins/rssok/cache/ {
    deny all;
    return 403;
}
```

重载 Nginx 后，`/usr/plugins/rssok/cache/` 下的缓存文件就不能被外部直接下载。

## 常见问题

**前台空白，提示“暂时没有读取到文章内容”**

依次检查：用户名是否填错、收藏夹是否公开、站点能否访问 `https://rss.xxmd.com/favorites/你的用户名/feed.xml`、服务器是否放行出站 HTTPS。改完设置后清一次缓存。

**`/rssok` 404**

说明 Typecho 伪静态没生效。先用 `index.php?action=rssok` 验证插件本身是否正常，再检查 Nginx / Apache 的 rewrite 规则；也可以一直使用兜底地址。

**图标不显示或颜色都是默认色**

图标由订阅源提供，源站挂了或被防盗链就会失败，此时回落到首字图标与配色板。服务器缺少 `gd` 或 `curl` 时也不会提取主色，但不影响正文。

**提示“请求过于频繁”**

AJAX 接口按 IP 限流，默认 60 秒 120 次。正常阅读不会触发；如果站点前面有 CDN，所有用户可能共享回源 IP，可在 `Action.php` 调整 `RATE_LIMIT` 与 `RATE_WINDOW`。

**缓存目录不可写**

给 `cache/` 写权限即可。即使完全不可写，插件也会正常回源并渲染页面，只是不落盘、每次访问会慢一些。

**从 1.2.3 升级**

覆盖文件后访问一次前台；若样式没更新，清浏览器缓存。静态资源带文件修改时间版本号，一般不需要手动改版本。

## 安全说明

- **SSRF**：只允许 `http` / `https`，拒绝账号密码、控制字符、`localhost`、内网与保留地址（含 IPv4-mapped IPv6）；重定向每一跳都会重新校验，防止 302 到 `127.0.0.1` 或云元数据地址。
- **XSS**：所有 Feed 文本输出前转义；链接只允许 `http` / `https` / `mailto` / 站内相对地址，`javascript:`、`data:` 等会被丢弃。
- **清缓存**：要求管理员权限 + `hash_equals` 校验令牌，失败返回 403。
- **限流**：AJAX 文件级 IP 限流，超限返回 429。
- **缓存**：临时文件 + `rename` 原子写，刷新锁避免并发写坏 JSON；缓存目录建议按上面的 Nginx 规则禁止直接访问。
- 插件不保存密码、Cookie 或平台令牌，只保存一个公开用户名。

## 目录结构

```text
rssok/
├── Plugin.php              # 插件声明、路由、配置表单
├── Action.php              # 前台渲染、AJAX、清缓存、限流、图标主色
├── Feed.php                # Feed 抓取、SSRF 校验、解析、文件缓存
├── views/
│   ├── home.php            # 聚合页模板
│   ├── articles.php        # 最新文章页模板
│   └── card.php            # 单张卡片模板
├── assets/
│   ├── style.css           # 前台样式
│   └── rssok.js            # 主题切换、加载更多、分类导航
├── cache/                  # 运行时缓存（默认不提交内容）
├── docs/images/            # README 配图
├── logo.png
├── favicon.ico
├── README.md
├── readme.txt              # 纯文本说明（安装、配置、更新日志）
├── LICENSE
└── NOTICE
```

## 开发说明

- 启用时注册 `/rssok`、`/rssok/latest` 路由与 `action=rssok` 兜底，并在 `index.php` 的 `begin` 钩子拦截 `?rssok`。
- 最新文章页同样只使用公开收藏夹 Feed 的数据；不会请求源站文章归档，也不会抓取收藏夹之外的内容。
- 数据全部来自远程 Feed，插件不建表、不写 Options 之外的数据；配置只有 `username` 一项。
- 缓存与限流都是文件实现，不依赖 Redis / Memcached。
- 修改前端后不需要改版本号：`assetVersion()` 会用文件修改时间自动刷新浏览器缓存。
- 提交代码前建议跑一遍：

```bash
php -l Plugin.php
php -l Action.php
php -l Feed.php
php -l views/home.php
php -l views/articles.php
php -l views/card.php
node --check assets/rssok.js
```

## 更新日志

### 1.2.6

- 对比度修复：浅色与深色主题的弱化文字、主色文字、悬停链接、分页当前页与“查看历史文章”图标均达到 WCAG AA。
- 尊重 `prefers-reduced-motion`：加载圆点不再弹跳、卡片不再上移、分类跳转改为即时滚动；普通用户动画保持不变。
- 无障碍补齐：新增“跳到正文”快捷链接；主题按钮暴露 `aria-pressed` 状态；分类筛选暴露 `aria-current`；每张卡片的“查看历史文章”带订阅源名称；加载更多结果通过读屏播报。
- 交互完善：切换主题时不再整页颜色过渡；悬停样式仅在支持悬停的设备生效；加载完成后收起多余占位；移动端筛选栏改为自动换行，不再横向截断。
- 移动端布局：320px 下文章标题不再被“摘要”按钮挤窄；顶栏高度与分类导航吸顶位置一致；图标按钮触控热区扩大到 40×40。
- 文案统一：“网站”统一改为“订阅源”；未配置时的空状态不再展示后台菜单路径；摘要按钮字号提升到 12px。
- 设置页内联文字与链接颜色改为对后台白底同样达标的取值，并给外链补上 `nofollow`。
- 代码评审修复：首屏与 AJAX 分页统一并发预热图标主色，消除渲染循环里的同步串行抓取；“加载更多”透出服务端错误提示；跳转正文后不再出现整页焦点框；清空缓存不再删除并发锁文件；补上 PHP 8.5 `$http_response_header` 弃用兼容与 stream 回退的 `Accept` 头；清理未使用的样式选择器。
- 新增 `readme.txt` 纯文本说明。

### 1.2.5

- 顶栏日间/夜间切换左侧新增 GitHub 仓库图标入口，新窗口打开并带 `noopener noreferrer nofollow`。
- 页脚增加 RSSOK！技术支持链接，指向 `https://rss.xxmd.com/`，同样带外链安全属性。
- 页脚技术支持链接补充细下划线与悬停色，保持原页脚轻量风格。

### 1.2.4

- 新增“最新文章”页：按发布时间倒序、分类筛选、每页 10 篇、服务端分页。
- 仅展示用户公开收藏夹 Feed 内的文章，不抓取源站全部归档。
- 标题继续直达 RSSOK `go` 跳转页；“摘要”按钮单独进入站内摘要页。
- 同一订阅源内标题与摘要完全相同的重复条目自动去重。
- 顶部导航新增“最新文章”入口，移动端保留快捷入口。

### 1.2.3

- 卡片标题直接跳转 RSSOK `go` 地址，不再进入摘要页。
- 首屏与“加载更多”使用同一套 `go_url` 逻辑。
- Feed 解析新增 `rssok:go-url`；缓存结构版本升级，旧缓存自动失效。

### 1.2.2

- 重定向抓取改为逐跳校验，堵住“公网 URL 302 到内网”的 SSRF 绕过。
- 缓存目录不可写时仍可正常回源出页面，不再整页空白。
- 缓存结构校验更严格，损坏 JSON 不会把前台打成 500。
- 无 `mbstring` 时按 UTF-8 字符取首字，避免中文被截断。
- 移除设置页的第三方教程链接，教程与配图随仓库提供。
- 许可证改为 GPL-2.0-or-later。
- 新增 `README.md`、`LICENSE`、`.gitignore`、缓存目录保护文件。

### 1.2.1

- 平台地址统一为 `https://rss.xxmd.com`。
- 清缓存改为管理员 + 令牌校验。
- 增加 SSRF 防护、链接白名单、AJAX 限流。
- Feed 缓存改为加锁 + 原子写；图标主色并发预热。
- 修复配置页样式错误、Content-Type 重复 charset、临时目录不可写等问题。

## 许可

GPL-2.0-or-later，见 [LICENSE](LICENSE) 与 [NOTICE](NOTICE)。可自由使用、修改与分发；分发修改版时需保留版权声明，并按 GPL 兼容方式开放对应源码。

---

作者：飞鱼 · 插件主页：[https://rss.xxmd.com](https://rss.xxmd.com)
