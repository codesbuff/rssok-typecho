<?php
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 单个订阅源卡片（首屏与 AJAX 加载共用）
 *
 * @var array $feed 订阅源数据
 */
$feedId = (string) ($feed['id'] ?? '');
$feedName = (string) ($feed['name'] ?? '');
$feedColor = \TypechoPlugin\rssok\Action::cardColor($feedId, (string) ($feed['icon'] ?? ''));

if (!preg_match('/^#[0-9a-f]{6}$/i', $feedColor)) {
    $feedColor = '#60a5fa';
}

$feedLatest = (int) ($feed['latest'] ?? 0);
$feedInitial = \TypechoPlugin\rssok\Action::initial($feedName !== '' ? $feedName : 'R');
$feedIcon = \TypechoPlugin\rssok\Action::safeUrl((string) ($feed['icon'] ?? ''));
$feedHistory = \TypechoPlugin\rssok\Action::safeUrl((string) ($feed['history'] ?? ''));
$e = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<article class="feed-card" style="--cc:<?= $e($feedColor) ?>">
    <header class="feed-head">
        <div class="feed-head-left">
            <span class="feed-icon-wrap">
                <span class="feed-icon-fallback"><?= $e($feedInitial) ?></span>
                <?php if ($feedIcon !== ''): ?>
                <img class="feed-icon" width="40" height="40"
                     src="<?= $e($feedIcon) ?>" alt=""
                     loading="lazy" decoding="async"
                     onerror="this.classList.add('is-error');">
                <?php endif; ?>
            </span>
            <div class="feed-titles">
                <div class="feed-name-row">
                    <span class="feed-name" title="<?= $e($feedName) ?>"><?= $e($feedName) ?></span>
                </div>
                <span class="feed-time">
                    <?php if ($feedLatest): ?>
                    <span class="ft-pub"><?= $e(date('Y年n月j日发布', $feedLatest)) ?></span>
                    <?php endif; ?>
                </span>
            </div>
        </div>
        <?php if ($feedHistory !== ''): ?>
        <div class="feed-head-right">
            <a class="more-link" href="<?= $e($feedHistory) ?>" target="_blank" rel="noopener noreferrer" title="查看历史文章" aria-label="查看 <?= $e($feedName) ?> 的历史文章">
                <svg class="fi" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <rect x="3" y="4.5" width="18" height="17" rx="2"/>
                    <path d="M8 2v5"/><path d="M16 2v5"/><path d="M3 10h18"/>
                </svg>
            </a>
        </div>
        <?php endif; ?>
    </header>

    <ul class="article-list">
        <?php foreach (($feed['articles'] ?? []) as $ai => $article): ?>
        <?php
        // 标题优先直达 RSSOK go 跳转页，旧数据没有 go-url 时回退到摘要页
        $articleLink = \TypechoPlugin\rssok\Action::safeUrl((string) ($article['go_url'] ?? ''));
        if ($articleLink === '') {
            $articleLink = \TypechoPlugin\rssok\Action::safeUrl((string) ($article['link'] ?? ''));
        }
        ?>
        <li class="article-item">
            <span class="a-index" aria-hidden="true"><?= (int) $ai + 1 ?></span>
            <?php if ($articleLink !== ''): ?>
            <a href="<?= $e($articleLink) ?>" target="_blank" rel="noopener noreferrer nofollow"
               title="<?= $e($article['title'] ?? '') ?>">
                <span class="a-title"><?= $e($article['title'] ?? '') ?></span>
            </a>
            <?php else: ?>
            <span title="<?= $e($article['title'] ?? '') ?>">
                <span class="a-title"><?= $e($article['title'] ?? '') ?></span>
            </span>
            <?php endif; ?>
            <span class="a-time"><?= ($article['timestamp'] ?? 0) ? $e(date('m-d', $article['timestamp'])) : '' ?></span>
        </li>
        <?php endforeach; ?>
    </ul>
</article>
