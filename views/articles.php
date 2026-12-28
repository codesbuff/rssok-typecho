<?php
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 最新文章页模板
 *
 * @var array  $meta             Feed 元信息
 * @var array  $categoryCounts   分类文章数
 * @var array  $pageArticles     当前页文章
 * @var array  $pagination       分页条目
 * @var string $category         当前分类（空字符串表示全部）
 * @var string $siteUrl          站点地址（末尾无斜杠）
 * @var string $homeUrl          站点首页
 * @var string $siteName         站点名称
 * @var string $pluginBase       插件目录地址（末尾无斜杠）
 * @var string $assetBase        静态资源地址
 * @var string $selfUrl          聚合阅读页地址
 * @var string $articlesUrl      最新文章页地址
 * @var string $pageTitle        页面标题
 * @var string $pageDescription  页面描述
 * @var int    $total            当前筛选下的文章总数
 * @var int    $sourceCount      收藏的订阅源数量
 * @var int    $page             当前页码
 * @var int    $totalPages       总页数
 * @var int    $rangeStart       当前页起始序号
 * @var int    $rangeEnd         当前页结束序号
 * @var string $styleVer         样式表版本号
 * @var string $scriptVer        脚本版本号
 */
$e = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$pageUrl = static function (int $page) use ($articlesUrl, $category): string {
    $params = [];

    if ($category !== '') {
        $params['cat'] = $category;
    }

    if ($page > 1) {
        $params['page'] = $page;
    }

    if ($params === []) {
        return $articlesUrl;
    }

    return $articlesUrl
        . (strpos($articlesUrl, '?') === false ? '?' : '&')
        . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
};
$categoryUrl = static function (string $name) use ($articlesUrl): string {
    return $name === ''
        ? $articlesUrl
        : $articlesUrl
            . (strpos($articlesUrl, '?') === false ? '?' : '&')
            . http_build_query(['cat' => $name], '', '&', PHP_QUERY_RFC3986);
};
$canonicalUrl = $pageUrl($page);
$keywords = '最新文章,RSS,文章归档,分类筛选';
?>
<!doctype html>
<html lang="zh-CN" data-mode="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= $e($pageTitle) ?></title>
    <meta name="description" content="<?= $e($pageDescription) ?>">
    <meta name="keywords" content="<?= $e($keywords) ?>">
    <link rel="canonical" href="<?= $e($canonicalUrl) ?>">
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
        <a class="brand" href="<?= $e($homeUrl) ?>">
            <span class="brand-ico-wrap">
                <span class="brand-ico-fallback"><?= $e(\TypechoPlugin\rssok\Action::initial($siteName)) ?></span>
                <img class="brand-ico" src="<?= $e($pluginBase) ?>/logo.png" alt=""
                     width="40" height="40" decoding="async"
                     onerror="this.classList.add('is-error');">
            </span>
            <div>
                <div class="brand-name"><?= $e($siteName) ?></div>
                <div class="brand-ver"><span class="update-time">按时间浏览全部更新</span></div>
            </div>
        </a>

        <nav class="topbar-nav" aria-label="主导航">
            <a class="topbar-nav-link" href="<?= $e($homeUrl) ?>">
                <i aria-hidden="true"></i>首页
            </a>
            <a class="topbar-nav-link" href="<?= $e($selfUrl) ?>">
                <i aria-hidden="true"></i>RSSOK
            </a>
            <a class="topbar-nav-link is-current" href="<?= $e($articlesUrl) ?>" aria-current="page">
                <i aria-hidden="true"></i>最新文章
            </a>
        </nav>

        <div class="topbar-tools">
            <a class="topbar-mobile-link" href="<?= $e($articlesUrl) ?>" aria-current="page">最新</a>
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

<main id="main" tabindex="-1">
    <div class="articles-page">
        <header class="articles-head">
            <h1 class="articles-title"><strong>最新</strong>文章</h1>
            <div class="articles-sub">
                <span class="articles-count"><span class="site-number"><?= number_format($total) ?></span> 篇</span>
                <?php if ($sourceCount > 0): ?>
                <span class="articles-source-count">来自 <?= (int) $sourceCount ?> 个收藏订阅源</span>
                <?php endif; ?>
            </div>
        </header>

        <?php if (!empty($categoryCounts)): ?>
        <nav class="articles-filters" aria-label="按分类筛选">
            <a class="<?= $category === '' ? 'is-active' : '' ?>" href="<?= $e($categoryUrl('')) ?>"<?= $category === '' ? ' aria-current="true"' : '' ?>>全部</a>
            <?php foreach ($categoryCounts as $catName => $catCount): ?>
            <a class="<?= $category === (string) $catName ? 'is-active' : '' ?>"
               href="<?= $e($categoryUrl((string) $catName)) ?>"<?= $category === (string) $catName ? ' aria-current="true"' : '' ?>
               style="--topic-color: <?= $e(\TypechoPlugin\rssok\Action::categoryColor((string) $catName)) ?>">
                <i class="topic-dot" aria-hidden="true"></i><?= $e($catName) ?>
                <small><?= number_format((int) $catCount) ?></small>
            </a>
            <?php endforeach; ?>
        </nav>
        <?php endif; ?>

        <?php if (empty($pageArticles)): ?>
        <div class="articles-empty">
            <div class="site-empty-ico">RSS</div>
            <?php if (empty($categoryCounts)): ?>
                <?php if (!empty($meta['private'])): ?>
                <p><?= $e($meta['title'] !== '' ? $meta['title'] : '收藏夹暂未公开') ?></p>
                <div class="sub"><?= $e($meta['reason'] !== '' ? $meta['reason'] : '该用户暂未公开收藏，无权访问。') ?></div>
                <?php elseif (empty($hasConfig)): ?>
                <p>本站尚未配置 RSS 源。</p>
                <div class="sub">站点管理员填写 RSSOK！用户名后即可按发布时间浏览全部文章</div>
                <?php else: ?>
                <p>暂时没有读取到文章内容，请检查用户名是否正确，或稍后再试。</p>
                <div class="sub">用户名不存在、收藏页未公开，或网络暂时不可用</div>
                <?php endif; ?>
            <?php else: ?>
                <p>这个分类下暂时没有文章。</p>
                <div class="sub"><a href="<?= $e($categoryUrl('')) ?>">查看全部文章</a></div>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="articles-list">
            <?php foreach ($pageArticles as $article): ?>
            <?php
            $source = isset($article['_source']) && is_array($article['_source']) ? $article['_source'] : [];
            $articleTitle = (string) ($article['title'] ?? '');
            $goUrl = \TypechoPlugin\rssok\Action::safeUrl((string) ($article['go_url'] ?? ''));
            $summaryUrl = \TypechoPlugin\rssok\Action::safeUrl((string) ($article['link'] ?? ''));
            $articleUrl = $goUrl !== '' ? $goUrl : $summaryUrl;
            $cover = \TypechoPlugin\rssok\Action::safeUrl((string) ($article['cover'] ?? ''));

            if ($cover === '') {
                $cover = \TypechoPlugin\rssok\Action::safeUrl((string) ($source['screenshot'] ?? ''));
            }
            if ($cover === '') {
                $cover = \TypechoPlugin\rssok\Action::safeUrl((string) ($source['icon'] ?? ''));
            }

            $sourceName = (string) ($source['name'] ?? '');
            $sourceLink = \TypechoPlugin\rssok\Action::safeUrl((string) ($source['history'] ?? ''));
            $categoryName = (string) ($source['category'] ?? '');
            $categoryColor = \TypechoPlugin\rssok\Action::categoryColor($categoryName);
            $timestamp = (int) ($article['timestamp'] ?? 0);

            if ($timestamp === 0 && !empty($article['time'])) {
                $timestamp = (int) (strtotime((string) $article['time']) ?: 0);
            }

            $dateText = $timestamp > 0 ? date('Y-m-d', $timestamp) : '';
            $description = trim((string) ($article['description'] ?? ''));
            $initial = \TypechoPlugin\rssok\Action::initial($sourceName !== '' ? $sourceName : $articleTitle);
            $showSummary = $summaryUrl !== '' && $summaryUrl !== $articleUrl;
            ?>
            <article class="article-row">
                <time datetime="<?= $e($dateText) ?>"><?= $e($dateText) ?></time>

                <?php if ($articleUrl !== ''): ?>
                <a class="article-shot" href="<?= $e($articleUrl) ?>" target="_blank"
                   rel="noopener noreferrer nofollow" aria-hidden="true"
                   tabindex="-1">
                <?php else: ?>
                <span class="article-shot">
                <?php endif; ?>
                    <span class="article-shot-ph"><?= $e($initial) ?></span>
                    <?php if ($cover !== ''): ?>
                    <img src="<?= $e($cover) ?>" alt="" width="128" height="80"
                         loading="lazy" decoding="async"
                         onerror="this.classList.add('is-error');">
                    <?php endif; ?>
                <?php if ($articleUrl !== ''): ?>
                </a>
                <?php else: ?>
                </span>
                <?php endif; ?>

                <div class="article-body">
                    <div class="article-head">
                        <?php if ($articleUrl !== ''): ?>
                        <a class="article-title" href="<?= $e($articleUrl) ?>" target="_blank"
                           rel="noopener noreferrer nofollow" title="<?= $e($articleTitle) ?>">
                            <?= $e($articleTitle) ?>
                            <svg class="article-ext" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                 stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"
                                 aria-hidden="true" focusable="false">
                                <path d="M14 4h6v6"/>
                                <path d="M20 4 10.5 13.5"/>
                                <path d="M18 14.5V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4.5"/>
                            </svg>
                        </a>
                        <?php else: ?>
                        <span class="article-title"><?= $e($articleTitle) ?></span>
                        <?php endif; ?>

                        <?php if ($showSummary): ?>
                        <div class="article-ops">
                            <a class="article-summary-link" href="<?= $e($summaryUrl) ?>" target="_blank"
                               rel="noopener noreferrer nofollow" title="在站内查看摘要">摘要</a>
                        </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($description !== ''): ?>
                    <p class="article-desc"><?= $e($description) ?></p>
                    <?php endif; ?>

                    <div class="article-meta">
                        <time class="article-date-inline" datetime="<?= $e($dateText) ?>"><?= $e($dateText) ?></time>
                        <div class="article-source">
                            <?php if ($sourceLink !== '' && $sourceName !== ''): ?>
                            <a href="<?= $e($sourceLink) ?>" target="_blank"
                               rel="noopener noreferrer nofollow"><?= $e($sourceName) ?></a>
                            <?php elseif ($sourceName !== ''): ?>
                            <span><?= $e($sourceName) ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ($categoryName !== ''): ?>
                        <span class="topic-label" style="--topic-color: <?= $e($categoryColor) ?>"><?= $e($categoryName) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
            <?php endforeach; ?>
        </div>

        <?php if (!empty($pagination)): ?>
        <nav class="pagination-wrap" aria-label="分页导航">
            <?php foreach ($pagination as $item): ?>
                <?php if (($item['type'] ?? '') === 'gap'): ?>
                <span class="pg-gap" aria-hidden="true">…</span>
                <?php elseif (($item['type'] ?? '') === 'prev'): ?>
                    <?php if (!empty($item['disabled'])): ?>
                    <span class="pg-step is-off" aria-hidden="true">‹</span>
                    <?php else: ?>
                    <a class="pg-step" href="<?= $e($pageUrl((int) $item['page'])) ?>" rel="prev"
                       title="上一页" aria-label="上一页">‹</a>
                    <?php endif; ?>
                <?php elseif (($item['type'] ?? '') === 'next'): ?>
                    <?php if (!empty($item['disabled'])): ?>
                    <span class="pg-step is-off" aria-hidden="true">›</span>
                    <?php else: ?>
                    <a class="pg-step" href="<?= $e($pageUrl((int) $item['page'])) ?>" rel="next"
                       title="下一页" aria-label="下一页">›</a>
                    <?php endif; ?>
                <?php elseif (!empty($item['current'])): ?>
                <span class="cur" aria-current="page"><?= (int) $item['page'] ?></span>
                <?php else: ?>
                <a href="<?= $e($pageUrl((int) $item['page'])) ?>"><?= (int) $item['page'] ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
        <?php endif; ?>

        <p class="articles-result">第 <?= (int) $rangeStart ?>–<?= (int) $rangeEnd ?> 篇 / 共 <?= number_format($total) ?> 篇</p>
        <?php endif; ?>
    </div>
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
