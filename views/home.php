<?php
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 前台聚合阅读页面模板
 *
 * @var array  $meta        Feed 元信息
 * @var array  $categories  分类聚合数据
 * @var string $siteUrl     站点地址（末尾无斜杠）
 * @var string $siteName    站点名称
 * @var string $pluginBase  插件目录地址（末尾无斜杠）
 * @var string $assetBase   静态资源地址
 * @var string $platformHost RSSOK 平台域名（不含协议）
 * @var string $selfUrl     前台入口地址
 * @var string $articlesUrl 最新文章页地址
 * @var string $ajaxUrl     AJAX 端点
 * @var string $pageTitle   页面标题
 * @var bool   $hasConfig   是否已填写用户名
 * @var int    $perPage     每个分类初始展示的卡片数
 * @var string $styleVer    样式表版本号
 * @var string $scriptVer   脚本版本号
 */
$e = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="zh-CN" data-mode="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= $e($pageTitle) ?></title>
    <?php if (!empty($meta['description'])): ?>
    <meta name="description" content="<?= $e($meta['description']) ?>">
    <?php endif; ?>
    <meta name="theme-color" content="#f14d42">
    <link rel="icon" type="image/x-icon" href="<?= $e($siteUrl) ?>/favicon.ico">
    <link rel="stylesheet" href="<?= $e($assetBase) ?>/style.css?ver=<?= $e($styleVer) ?>">
    <script>
        (() => {
            try {
                const saved = localStorage.getItem('site-mode');
                if (saved === 'light' || saved === 'dark') {
                    document.documentElement.dataset.mode = saved;
                }
            } catch {}
        })();
    </script>
</head>
<body class="site">
<a class="skip-link" href="#main">跳到正文</a>
<header class="topbar">
    <div class="topbar-inner">
        <a class="brand" href="<?= $e($siteUrl) ?>/" `>`
            <span class="brand-ico-wrap">
                <span class="brand-ico-fallback"><?= $e(\TypechoPlugin\rssok\Action::initial($siteName)) ?></span>
                <img class="brand-ico" src="<?= $e($pluginBase) ?>/logo.png" alt=""
                     width="40" height="40" decoding="async"
                     onerror="this.classList.add('is-error');">
            </span>
            <div>
                <div class="brand-name"><?= $e($siteName) ?></div>
                <div class="brand-ver">
                    <?php if (!empty($meta['updated'])): ?>
                        <span class="update-time">RSS内容聚合阅读平台！</span>
                    <?php else: ?>
                        <span class="update-time">聚合阅读中心</span>
                    <?php endif; ?>
                </div>
            </div>
        </a>

        <nav class="topbar-nav" aria-label="主导航">
            <a class="topbar-nav-link" href="<?= $e($siteUrl) ?>/" `>`
                <i aria-hidden="true"></i>首页
            </a>
            <a class="topbar-nav-link is-current" href="<?= $e($selfUrl) ?>" aria-current="page">
                <i aria-hidden="true"></i>RSSOK
            </a>
            <a class="topbar-nav-link" href="<?= $e($articlesUrl) ?>">
                <i aria-hidden="true"></i>最新文章
            </a>
        </nav>

        <div class="topbar-tools">
            <a class="topbar-mobile-link" href="<?= $e($articlesUrl) ?>">最新</a>
            <a class="topbar-icon-btn" href="https://github.com/codesbuff/rssok-typecho"
               target="_blank" rel="noopener noreferrer nofollow"
               title="GitHub 仓库" aria-label="打开 GitHub 仓库">
                <svg class="fi" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true" focusable="false">
                    <path d="M8 0C3.58 0 0 3.58 0 8c0 3.54 2.29 6.53 5.47 7.59.4.07.55-.17.55-.38 0-.19-.01-.82-.01-1.49-2.01.37-2.53-.49-2.69-.94-.09-.23-.48-.94-.82-1.13-.28-.15-.68-.52-.01-.53.63-.01 1.08.58 1.23.82.72 1.21 1.87.87 2.33.66.07-.52.28-.87.51-1.07-1.78-.2-3.64-.89-3.64-3.95 0-.87.31-1.59.82-2.15-.08-.2-.36-1.02.08-2.12 0 0 .67-.21 2.2.82.64-.18 1.32-.27 2-.27.68 0 1.36.09 2 .27 1.53-1.04 2.2-.82 2.2-.82.44 1.1.16 1.92.08 2.12.51.56.82 1.27.82 2.15 0 3.07-1.87 3.75-3.65 3.95.29.25.54.73.54 1.48 0 1.07-.01 1.93-.01 2.2 0 .21.15.46.55.38A8.012 8.012 0 0 0 16 8c0-4.42-3.58-8-8-8Z"/>
                </svg>
            </a>
            <button type="button" class="theme-toggle" id="modeToggle"
                    title="切换日间 / 夜间模式" aria-label="夜间模式" aria-pressed="false">
                <svg class="fi i-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <circle cx="12" cy="12" r="4"/>
                    <path d="M12 2v2"/><path d="M12 20v2"/>
                    <path d="m4.9 4.9 1.4 1.4"/><path d="m17.7 17.7 1.4 1.4"/>
                    <path d="M2 12h2"/><path d="M20 12h2"/>
                    <path d="m4.9 19.1 1.4-1.4"/><path d="m17.7 6.3 1.4-1.4"/>
                </svg>
                <svg class="fi i-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <path d="M21 12.8A9 9 0 1 1 11.2 3 7 7 0 0 0 21 12.8Z"/>
                </svg>
            </button>
        </div>
    </div>
</header>

<?php if (!empty($categories)): ?>
<nav class="catnav" aria-label="分类快速导航">
    <div class="catnav-inner">
        <div class="catnav-track">
            <?php $navI = 0; ?>
            <?php foreach ($categories as $catName => $cat): ?>
            <?php $navI++; ?>
            <a class="catnav-chip" href="#cat-<?= (int) $navI ?>" data-target="cat-<?= (int) $navI ?>"><?= $e($catName) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
</nav>
<?php endif; ?>

<main id="main" tabindex="-1">
    <h1 class="sr-only">RSSOK！ · RSS 订阅与文章归档</h1>

    <?php if (empty($categories)): ?>
        <div class="site-empty">
            <div class="site-empty-ico">RSS</div>
            <?php if (!empty($meta['private'])): ?>
                <p><?= $e($meta['title'] !== '' ? $meta['title'] : '收藏夹暂未公开') ?></p>
                <div class="sub"><?= $e($meta['reason'] !== '' ? $meta['reason'] : '该用户暂未公开收藏，无权访问。') ?></div>
            <?php elseif (!$hasConfig): ?>
                <p>本站尚未配置 RSS 源。</p>
                <div class="sub">站点管理员填写 RSSOK！用户名后即可显示内容，仅支持 <?= $e($platformHost) ?> 平台</div>
            <?php else: ?>
                <p>暂时没有读取到文章内容，请检查用户名是否正确，或稍后再试。</p>
                <div class="sub">用户名不存在、收藏页未公开，或网络暂时不可用</div>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <?php $secI = 0; ?>
        <?php foreach ($categories as $catName => $cat): ?>
            <?php
            $secI++;
            $feeds = isset($cat['feeds']) && is_array($cat['feeds']) ? $cat['feeds'] : [];
            $total = count($feeds);
            ?>
        <section class="category" id="cat-<?= (int) $secI ?>" data-cat="<?= $e($catName) ?>">
            <h2 class="category-title">
                <?= $e($catName) ?>
                <span class="count"><?= (int) $total ?> 个订阅源</span>
            </h2>

            <div class="feed-grid">
                <?php foreach (array_slice($feeds, 0, $perPage) as $feed): ?>
                    <?php include dirname(__FILE__) . '/card.php'; ?>
                <?php endforeach; ?>
            </div>

            <?php if ($total > $perPage): ?>
            <div class="load-more-wrap">
                <button class="load-more-btn" type="button" data-action="category-more"
                        data-ajax="<?= $e($ajaxUrl) ?>"
                        data-cat="<?= $e($catName) ?>"
                        data-offset="<?= (int) $perPage ?>"
                        data-limit="<?= (int) $perPage ?>"
                        data-total="<?= (int) $total ?>">
                    <span class="lm-text">加载更多订阅源</span>
                    <span class="lm-spinner" style="display:none"></span>
                </button>
                <span class="lm-status sr-only" role="status" aria-live="polite"></span>
            </div>
            <?php endif; ?>
        </section>
        <?php endforeach; ?>
    <?php endif; ?>
</main>

<footer class="footer">
    <div class="container">
        <p class="copyright-row"><span>Copyright © <?= date('Y') ?> <?= $e($siteName) ?> 版权所有</span></p>
        <p class="disclaimer">本站为第三方 RSS 内容聚合页面，内容由原作者创作，本站不承担任何相关法律责任。丨由<a href="https://rss.xxmd.com/" target="_blank" rel="noopener noreferrer nofollow">RSSOK！</a>提供技术支持。</p>
    </div>
</footer>

<script src="<?= $e($assetBase) ?>/rssok.js?ver=<?= $e($scriptVer) ?>"></script>
</body>
</html>
