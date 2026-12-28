<?php

namespace TypechoPlugin\rssok;

use Typecho\Common;
use Typecho\Plugin as TypechoPlugin;
use Typecho\Plugin\PluginInterface;
use Typecho\Widget;
use Typecho\Widget\Helper\Form;
use Typecho\Widget\Helper\Form\Element\Text;
use Utils\Helper;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 您只需简单的填写用户名即可获得一个漂亮专业且免维护的 RSS订阅阅读平台；不依赖主题样式，自适应不同终端。
 *
 * @package RSS聚合阅读器
 * @author 飞鱼
 * @version 1.2.6
 * @license GPL-2.0-or-later
 * @since 1.3.0
 * @link https://rss.xxmd.com
 */
class Plugin implements PluginInterface
{
    /** 插件版本（静态资源兜底版本号同步使用） */
    public const VERSION = '1.2.6';

    /** 路由名（与插件目录名一致） */
    public const ROUTE_NAME = 'rssok';

    /** 最新文章页路由名 */
    public const ROUTE_ARTICLES = 'rssok-latest';

    /** RSSOK！平台站点地址 */
    public const SITE_URL = 'https://rss.xxmd.com';

    /** 项目仓库地址（设置页教程与 GitHub 入口） */
    public const GITHUB_URL = 'https://github.com/codesbuff/rssok-typecho';

    /** RSSOK 收藏夹 Feed 地址模板（%s 为用户名） */
    public const FEED_TEMPLATE = self::SITE_URL . '/favorites/%s/feed.xml';

    /**
     * 启用插件：注册前台 /rssok 路由
     */
    public static function activate()
    {
        if (!extension_loaded('simplexml')) {
            throw new \Typecho\Plugin\Exception(_t('RSS聚合阅读器 需要 PHP 的 simplexml 扩展'));
        }

        // 简洁路由（伪静态开启时使用）
        Helper::addRoute(self::ROUTE_NAME, '/rssok', Action::class, 'render', 'index');
        Helper::addRoute(self::ROUTE_ARTICLES, '/rssok/latest', Action::class, 'renderArticles', self::ROUTE_NAME);
        // 查询兜底（伪静态关闭时通过 index.php?action=rssok 访问）
        Helper::addAction(self::ROUTE_NAME, Action::class);
        // 兼容裸查询参数 index.php?rssok 的早期拦截
        TypechoPlugin::factory('index.php')->begin = [self::class, 'onBegin'];

        return _t('RSS聚合阅读器 已启用，请在设置中填写 RSSOK！平台用户名。');
    }

    /**
     * 禁用插件：撤销前台路由与兜底
     */
    public static function deactivate()
    {
        Helper::removeRoute(self::ROUTE_NAME);
        Helper::removeRoute(self::ROUTE_ARTICLES);
        Helper::removeAction(self::ROUTE_NAME);
    }

    /**
     * index.php 早期钩子：拦截查询兜底 ?rssok 与 ?action=rssok（非伪静态）
     */
    public static function onBegin()
    {
        $action = isset($_GET['action']) && is_string($_GET['action']) ? $_GET['action'] : '';
        $isFallback = isset($_GET[self::ROUTE_NAME]) || $action === self::ROUTE_NAME;

        if (!$isFallback) {
            return;
        }

        $widget = Widget::widget(Action::class);
        $widget->action();
        exit;
    }

    /**
     * 插件配置面板：仅一项 RSSOK 用户名 + 教程说明
     *
     * @param Form $form
     */
    public static function config(Form $form)
    {
        $options = Options::alloc();
        $rewrite = (bool) $options->rewrite;
        $previewUrl = $rewrite
            ? Common::url('/rssok', $options->siteUrl)
            : Common::url('index.php?action=rssok', $options->siteUrl);
        $clearUrl = Common::url(
            'index.php?action=rssok&do=clear-cache&_=' . self::clearCacheToken($options),
            $options->siteUrl
        );

        $linkStyle = 'color:var(--primary-text,#c93027);';
        $esc = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

        echo '<div class="rssok-setup-guide" style="margin:0 0 18px;padding:14px 16px;border:1px solid var(--line,#0f172a1a);border-radius:12px;background:var(--surface,#00000008);line-height:1.8;color:var(--text-dim,#5c5c5e);font-size:14px;">';
        echo '<p style="margin:0 0 8px;">只需填写您在 RSSOK！平台的<b>用户名</b>（注意是用户名不是昵称），'
            . '可在<a href="' . $esc(self::SITE_URL . '/user') . '" target="_blank" rel="noopener noreferrer nofollow" style="' . $linkStyle . '">个人中心</a>查看用户名。</p>';
        echo '<p style="margin:0 0 8px;color:var(--text-faint,#5c5c5e);font-size:13px;">'
            . '<a href="' . $esc(self::GITHUB_URL) . '" target="_blank" rel="noopener noreferrer nofollow" style="' . $linkStyle . '">GitHub</a>丨'
            . '记得公开'
            . '<a href="' . $esc(self::SITE_URL . '/favorites') . '" target="_blank" rel="noopener noreferrer nofollow" style="' . $linkStyle . '">收藏夹</a>丨'
            . '<a href="' . $esc(self::GITHUB_URL) . '" target="_blank" rel="noopener noreferrer nofollow" style="' . $linkStyle . '">查看详细教程</a>丨'
            . '<a href="' . $esc(self::SITE_URL . '/user?tab=profile') . '" target="_blank" rel="noopener noreferrer nofollow" style="' . $linkStyle . '">设置用户名</a>丨'
            . '<a href="' . $esc($previewUrl) . '" target="_blank" rel="noopener noreferrer nofollow" style="' . $linkStyle . '">查看前台</a></p>';

        // 伪静态状态与访问地址提示
        if ($rewrite) {
            echo '<p style="margin:0 0 8px;font-size:13px;color:#16803c;">伪静态已开启，前台可直接访问：'
                . '<a href="' . $esc($previewUrl) . '" target="_blank" rel="noopener noreferrer nofollow" style="' . $linkStyle . '">' . $esc($previewUrl) . '</a></p>';
        } else {
            echo '<p style="margin:0 0 8px;font-size:13px;color:#b45309;">伪静态未开启，简洁地址 /rssok 不可用，请使用兜底地址：'
                . '<a href="' . $esc($previewUrl) . '" target="_blank" rel="noopener noreferrer nofollow" style="' . $linkStyle . '">' . $esc($previewUrl) . '</a>（也支持 index.php?rssok）</p>';
        }

        // 缓存说明与手动清理
        echo '<p style="margin:0;font-size:13px;color:var(--text-faint,#5c5c5e);">内容默认缓存 6 小时，避免每次访问都请求源站；如需立即更新，可'
            . '<a href="' . $esc($clearUrl) . '" style="' . $linkStyle . '">清空缓存</a>（仅管理员且需有效令牌）。</p>';
        echo '</div>';

        $username = new Text(
            'username',
            null,
            '',
            _t('RSSOK！平台用户名'),
            _t('')
        );
        $username->addRule('required', _t('请填写 RSSOK！平台用户名'));
        $username->addRule([self::class, 'validateUsername'], _t('用户名只能包含英文字母或数字，不能包含斜杠、空格、中文等字符'));
        $form->addInput($username);
    }

    /**
     * 个人配置（本插件无需个人设置）
     *
     * @param Form $form
     */
    public static function personalConfig(Form $form)
    {
    }

    /**
     * 校验用户名：仅允许英文字母、数字（或二者组合），长度 1-32
     */
    public static function validateUsername(string $username): bool
    {
        $username = trim($username);
        if ($username === '') {
            return true;
        }

        return (bool) preg_match('/^[A-Za-z0-9]{1,32}$/', $username);
    }

    /**
     * 根据用户名拼接收藏夹 Feed 地址
     */
    public static function buildFeedUrl(string $username): string
    {
        $username = trim($username);
        return $username === '' ? '' : sprintf(self::FEED_TEMPLATE, rawurlencode($username));
    }

    /**
     * 清空缓存链接的防伪令牌（依赖站点 secret，外部无法伪造）
     */
    public static function clearCacheToken(Options $options): string
    {
        return md5((string) $options->secret . '|rssok-clear-cache');
    }

    /**
     * 读取插件配置；未配置或配置缺失时返回 null
     */
    public static function settings(): ?\Typecho\Config
    {
        try {
            return Options::alloc()->plugin(self::ROUTE_NAME);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
