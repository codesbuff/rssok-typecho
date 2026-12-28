<?php

namespace TypechoPlugin\rssok;

use Typecho\Common;
use Widget\ActionInterface;
use Widget\Base;
use Widget\Notice;
use Widget\Options;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 前台 /rssok 页面渲染
 */
class Action extends Base implements ActionInterface
{
    /** 每个分类初始展示的卡片数 */
    public const PER_PAGE = 6;

    /** 最新文章页每页文章数 */
    public const ARTICLES_PER_PAGE = 10;

    /** 单次 AJAX 最多返回的卡片数 */
    private const MAX_LIMIT = 20;

    /** AJAX 限流：每个 IP 每分钟最多请求数（CDN 回源场景下所有用户可能共享出口 IP，故留足余量） */
    private const RATE_LIMIT = 120;

    /** AJAX 限流窗口（秒） */
    private const RATE_WINDOW = 60;

    /** 卡片配色板（图标主色取不到时回落） */
    private const PALETTE = ['#60a5fa', '#f14d42', '#34c17a', '#f59e0b', '#a78bfa', '#06b6d4', '#ec4899', '#84cc16'];

    /** 图标主色有效期：30 天 */
    private const COLOR_TTL = 2592000;

    /** 图标主色失败重试间隔：7 天 */
    private const COLOR_FAIL_TTL = 604800;

    /** 单次请求最多新算几个图标主色（并发预热上限，避免集中请求图标源） */
    private const COLOR_BUDGET = 24;

    /** 单张图标最大字节数 */
    private const COLOR_MAX_BYTES = 1048576;

    /** 下载图标超时（秒） */
    private const COLOR_TIMEOUT = 3;

    /** 首屏主色并发预热的整体时间上限（秒） */
    private const PRIME_TIMEOUT = 5.0;

    /**
     * 前台入口分发
     */
    public function action()
    {
        $do = $this->param('do');

        if ($do === 'clear-cache') {
            $this->clearCache();
            return;
        }

        if ($do === 'page') {
            $this->renderPage();
            return;
        }

        if ($do === 'latest' || $do === 'articles') {
            $this->renderArticles();
            return;
        }

        $this->render();
    }

    /**
     * 手动清空缓存（仅管理员，且校验防伪令牌）
     */
    private function clearCache()
    {
        $user = User::alloc();

        if (!$user->hasLogin() || !$user->pass('administrator', true)) {
            $this->forbidden();
        }

        $expected = Plugin::clearCacheToken($this->options);
        $given = $this->request->get('_');

        if (!is_string($given) || !hash_equals($expected, $given)) {
            $this->forbidden();
        }

        $count = Feed::clearCache();
        Notice::alloc()->set(_t('RSSOK 缓存已清空（%d 个文件）', $count), 'success');
        $this->response->redirect(
            Common::url('admin/options-plugin.php?config=rssok', $this->options->siteUrl)
        );
        exit;
    }

    /**
     * 统一的 403 输出
     */
    private function forbidden(): void
    {
        $this->response->setStatus(403);
        $this->response->setContentType('text/plain');
        $this->response->setHeader('X-Content-Type-Options', 'nosniff');
        exit('Forbidden');
    }

    /**
     * AJAX：按分类分页返回卡片 HTML
     *
     * 请求：POST index.php?action=rssok&do=page，body 带 cat / offset / limit
     * 返回：{success, data:{html, next, total, has_more}}
     */
    private function renderPage()
    {
        if ($this->isRateLimited('page', self::RATE_LIMIT, self::RATE_WINDOW)) {
            $this->json(['success' => false, 'data' => ['message' => '请求过于频繁，请稍后再试']], 429);
            return;
        }

        $settings = Plugin::settings();
        $feedUrl = Plugin::buildFeedUrl((string) ($settings->username ?? ''));

        if ($feedUrl === '') {
            $this->json(['success' => false, 'data' => ['message' => '尚未配置用户名']]);
            return;
        }

        $cat = $this->param('cat');
        $offset = max(0, $this->intParam('offset'));
        $limit = max(1, min(self::MAX_LIMIT, $this->intParam('limit', self::PER_PAGE)));
        $catLength = function_exists('mb_strlen') ? mb_strlen($cat, 'UTF-8') : strlen($cat);

        if ($cat === '' || $catLength > 64) {
            $this->json(['success' => false, 'data' => ['message' => '分类不存在']]);
            return;
        }

        $data = Feed::load($feedUrl);

        if (!isset($data['categories'][$cat]['feeds'])) {
            // 统一用 200 返回业务失败：Typecho 会把 404 状态码接管成主题 404 页面
            $this->json(['success' => false, 'data' => ['message' => '分类不存在']]);
            return;
        }

        $feeds = $data['categories'][$cat]['feeds'];
        $total = count($feeds);
        $slice = array_slice($feeds, $offset, $limit);

        // AJAX 分页同样先并发预热本批卡片图标主色，避免渲染循环里逐张串行抓取
        $iconUrls = [];
        foreach ($slice as $feed) {
            if (!empty($feed['icon'])) {
                $iconUrls[] = (string) $feed['icon'];
            }
        }
        self::primeIconColors($iconUrls);

        $html = '';
        foreach ($slice as $feed) {
            $html .= $this->cardHtml($feed);
        }

        $next = $offset + count($slice);

        $this->json([
            'success' => true,
            'data' => [
                'html' => $html,
                'next' => $next,
                'total' => $total,
                'has_more' => $next < $total,
            ],
        ]);
    }

    /**
     * 输出 JSON 并结束请求
     *
     * @param array $payload 响应体
     * @param int   $status  HTTP 状态码
     */
    private function json(array $payload, int $status = 200)
    {
        $this->response->setStatus($status);
        $this->response->setContentType('application/json');
        $this->response->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $this->response->setHeader('X-Content-Type-Options', 'nosniff');
        echo json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        exit;
    }

    /**
     * 简单的文件级 IP 限流（fail-open：无法写文件时不拦截）
     */
    private function isRateLimited(string $bucket, int $limit, int $window): bool
    {
        $ip = (string) $this->request->getIp();
        $file = Feed::cacheDir() . '/rate-' . md5($bucket . '|' . $ip) . '.json';
        $fp = @fopen($file, 'c+');

        if (!$fp) {
            return false;
        }

        $limited = false;

        if (@flock($fp, LOCK_EX)) {
            $raw = (string) stream_get_contents($fp);
            $now = time();
            $data = json_decode($raw, true);

            if (!is_array($data) || !isset($data['start']) || $now - (int) $data['start'] >= $window) {
                $data = ['start' => $now, 'count' => 0];
            }

            $data['count'] = (int) ($data['count'] ?? 0) + 1;
            $limited = $data['count'] > $limit;

            @rewind($fp);
            @ftruncate($fp, 0);
            @fwrite($fp, (string) json_encode($data));
            @fflush($fp);
            @flock($fp, LOCK_UN);
        }

        fclose($fp);

        return $limited;
    }

    /**
     * 渲染单张卡片 HTML（首屏与 AJAX 共用）
     */
    public function cardHtml(array $feed): string
    {
        ob_start();
        include dirname(__FILE__) . '/views/card.php';

        return (string) ob_get_clean();
    }

    /**
     * 只允许 http / https / mailto / 站内相对地址，阻断 javascript: 等危险链接
     */
    public static function safeUrl(string $url): string
    {
        $url = trim($url);

        if ($url === '' || preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return '';
        }

        $first = $url[0];

        if ($first === '/' || $first === '#') {
            return $url;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        if (in_array($scheme, ['http', 'https', 'mailto'], true)) {
            return $url;
        }

        return '';
    }

    /**
     * 卡片主题色：仅读取已缓存的图标主色，未命中回落配色板
     * 图标下载统一由 primeIconColors() 并发预热，不在卡片渲染循环里同步抓取
     */
    public static function cardColor(string $id, string $icon = ''): string
    {
        if ($icon !== '') {
            $icon = self::safeUrl($icon);
            if ($icon !== '') {
                $color = self::readIconColor(self::iconColorFile($icon));
                if ($color !== null && $color !== '') {
                    return $color;
                }
            }
        }

        $palette = self::PALETTE;

        return $palette[abs(crc32($id)) % count($palette)];
    }

    /**
     * 取名称首字（图标兜底）
     */
    public static function initial(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return 'R';
        }

        if (function_exists('mb_substr')) {
            return mb_substr($text, 0, 1, 'UTF-8');
        }

        // 没有 mbstring 时按 UTF-8 字符截取，避免 substr 截断多字节字符
        return preg_match('/^./us', $text, $match) ? $match[0] : 'R';
    }

    /**
     * 静态资源版本号（文件修改时间）
     */
    public static function assetVersion(string $relative): string
    {
        $file = dirname(__FILE__) . '/' . ltrim($relative, '/');
        $time = is_readable($file) ? (int) filemtime($file) : 0;

        return $time > 0 ? (string) $time : Plugin::VERSION;
    }

    /**
     * 首屏图标主色预热：并发下载未缓存的图标，避免串行等待
     *
     * @param array $urls 图标地址列表
     */
    public static function primeIconColors(array $urls): void
    {
        $pending = [];

        foreach ($urls as $url) {
            $url = self::safeUrl((string) $url);

            if ($url === '' || isset($pending[$url])) {
                continue;
            }

            $file = self::iconColorFile($url);

            if (self::readIconColor($file) !== null) {
                continue;
            }

            $pending[$url] = $file;

            if (count($pending) >= self::COLOR_BUDGET) {
                break;
            }
        }

        if ($pending === []) {
            return;
        }

        if (!function_exists('curl_multi_init')) {
            foreach ($pending as $url => $file) {
                $color = self::extractIconColor($url);

                if ($color !== null) {
                    self::writeIconColor($file, $url, $color);
                }
            }

            return;
        }

        $mh = curl_multi_init();
        $handles = [];

        foreach ($pending as $url => $file) {
            if (!Feed::canFetch($url)) {
                continue;
            }

            $ch = curl_init();

            if (!$ch) {
                continue;
            }

            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_TIMEOUT => self::COLOR_TIMEOUT,
                CURLOPT_USERAGENT => 'RSSOK Plugin/' . Plugin::VERSION . ' (Typecho)',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);

            curl_multi_add_handle($mh, $ch);
            $handles[] = [$ch, $url, $file];
        }

        if ($handles !== []) {
            $deadline = microtime(true) + self::PRIME_TIMEOUT;

            do {
                $status = curl_multi_exec($mh, $running);

                if ($running > 0) {
                    $selected = curl_multi_select($mh, 0.2);
                    if ($selected === -1) {
                        usleep(100000);
                    }
                }
            } while ($running > 0 && microtime(true) < $deadline && $status === CURLM_OK);

            foreach ($handles as [$ch, $url, $file]) {
                $errno = curl_errno($ch);

                // 超时 / 连接失败不写失败缓存，下次访问再试；明确的 4xx/5xx 或坏图才记失败
                if ($errno === 0) {
                    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                    $body = (string) curl_multi_getcontent($ch);

                    $color = ($code >= 200 && $code < 300 && $body !== '' && strlen($body) <= self::COLOR_MAX_BYTES)
                        ? self::colorFromBytes($body)
                        : '';

                    self::writeIconColor($file, $url, $color);
                }

                curl_multi_remove_handle($mh, $ch);
                // PHP 8 起 CurlHandle 自动释放，8.5 起 curl_close() 已弃用
                if (PHP_VERSION_ID < 80000) {
                    curl_close($ch);
                }
            }
        }

        if (PHP_VERSION_ID < 80000) {
            curl_multi_close($mh);
        }
    }

    /**
     * 图标主色缓存路径
     */
    private static function iconColorFile(string $url): string
    {
        return Feed::cacheDir() . '/icon-color-' . md5($url) . '.json';
    }

    /**
     * 读取有效的图标主色缓存；未命中 / 过期返回 null（'' 表示“已确认取不到色”）
     */
    private static function readIconColor(string $file): ?string
    {
        if (!is_readable($file)) {
            return null;
        }

        $data = json_decode((string) @file_get_contents($file), true);

        if (!is_array($data) || !array_key_exists('color', $data) || !isset($data['time'])) {
            return null;
        }

        $age = time() - (int) $data['time'];
        $limit = (string) $data['color'] === '' ? self::COLOR_FAIL_TTL : self::COLOR_TTL;

        if ($age < 0 || $age >= $limit) {
            return null;
        }

        $color = (string) $data['color'];

        if ($color !== '' && !preg_match('/^#[0-9a-f]{6}$/i', $color)) {
            return null;
        }

        return $color;
    }

    /**
     * 写入图标主色缓存（临时文件 + rename，避免并发读到半截）
     */
    private static function writeIconColor(string $file, string $url, string $color)
    {
        $payload = json_encode([
            'url' => $url,
            'color' => $color,
            'time' => time(),
        ], JSON_UNESCAPED_SLASHES);

        $tmp = $file . '.' . random_int(1000, 9999) . '.tmp';

        if (@file_put_contents($tmp, (string) $payload) !== false) {
            @rename($tmp, $file);
        } else {
            @unlink($tmp);
        }
    }

    /**
     * 下载单张图标并计算主色（仅在没有 curl_multi 时由 primeIconColors 回退调用）
     *
     * @return string|null 网络失败返回 null（不写缓存），图片无效返回 ''
     */
    private static function extractIconColor(string $url): ?string
    {
        $body = Feed::fetch($url, self::COLOR_TIMEOUT, 'image/*');

        if ($body === null || $body === '') {
            return null;
        }

        if (strlen($body) > self::COLOR_MAX_BYTES) {
            return '';
        }

        return self::colorFromBytes($body);
    }

    /**
     * 从图片二进制计算主色（饱和度加权平均，再按明度归一化）
     */
    private static function colorFromBytes(string $body): string
    {
        if (!function_exists('imagecreatefromstring')) {
            return '';
        }

        $image = self::imageFromBytes($body);

        if (!$image) {
            return '';
        }

        $width = imagesx($image);
        $height = imagesy($image);

        if ($width < 2 || $height < 2) {
            // PHP 8 起 GD 图像对象自动释放，8.5 起 imagedestroy() 已弃用
            if (PHP_VERSION_ID < 80000) {
                imagedestroy($image);
            }
            return '';
        }

        $truecolor = imageistruecolor($image);
        $step = max(1, (int) ceil(max($width, $height) / 40));

        $weightSum = 0.0;
        $rSum = 0.0;
        $gSum = 0.0;
        $bSum = 0.0;
        $grayCount = 0;

        for ($y = 0; $y < $height; $y += $step) {
            for ($x = 0; $x < $width; $x += $step) {
                $rgb = imagecolorat($image, $x, $y);

                if ($truecolor) {
                    $alpha = ($rgb >> 24) & 0x7F;
                    $red = ($rgb >> 16) & 0xFF;
                    $green = ($rgb >> 8) & 0xFF;
                    $blue = $rgb & 0xFF;
                } else {
                    $index = imagecolorsforindex($image, $rgb);
                    $alpha = (int) $index['alpha'];
                    $red = (int) $index['red'];
                    $green = (int) $index['green'];
                    $blue = (int) $index['blue'];
                }

                if ($alpha > 62) {
                    continue; // 基本透明，忽略
                }

                [, $sat, $val] = self::rgbToHsl($red, $green, $blue);
                $grayCount++;

                if ($val > 0.99 || $val < 0.06 || $sat < 0.12) {
                    continue; // 接近纯白 / 纯黑 / 灰阶不参与主色
                }

                $weight = $sat * $sat * (1 - abs($val - 0.55));

                $rSum += $red * $weight;
                $gSum += $green * $weight;
                $bSum += $blue * $weight;
                $weightSum += $weight;
            }
        }

        if (PHP_VERSION_ID < 80000) {
            imagedestroy($image);
        }

        if ($weightSum < 1 || $grayCount < 1) {
            return '';
        }

        $red = (int) round($rSum / $weightSum);
        $green = (int) round($gSum / $weightSum);
        $blue = (int) round($bSum / $weightSum);

        [$hue, $sat, $val] = self::rgbToHsl($red, $green, $blue);

        // 归一化：保证在浅色 / 深色卡片上都清晰，同时压掉过艳的荧光色
        $sat = max(0.50, min(0.72, $sat));
        $val = max(0.45, min(0.57, $val));

        [$red, $green, $blue] = self::hslToRgb($hue, $sat, $val);

        return sprintf('#%02x%02x%02x', $red, $green, $blue);
    }

    /**
     * 把图片二进制解析成 GD 资源（GD 不支持 ICO，这里自己拆 ICO）
     *
     * @return \GdImage|resource|null
     */
    private static function imageFromBytes(string $body)
    {
        if ($body === '') {
            return null;
        }

        $image = @imagecreatefromstring($body);

        if ($image) {
            return $image;
        }

        if (substr($body, 0, 4) === "\x00\x00\x01\x00") {
            return self::imageFromIco($body);
        }

        return null;
    }

    /**
     * 解析 ICO：取最大尺寸的一帧，支持 PNG / BMP 两种内嵌格式
     *
     * @return \GdImage|resource|null
     */
    private static function imageFromIco(string $body)
    {
        if (strlen($body) < 22) {
            return null;
        }

        $count = unpack('v', substr($body, 4, 2));

        if ($count === false) {
            return null;
        }

        $count = (int) $count[1];
        $best = null;
        $bestArea = -1;

        for ($i = 0; $i < $count; $i++) {
            $entry = substr($body, 6 + $i * 16, 16);

            if (strlen($entry) < 16) {
                break;
            }

            $width = ord($entry[0]);
            $height = ord($entry[1]);

            if ($width === 0) {
                $width = 256;
            }
            if ($height === 0) {
                $height = 256;
            }

            $size = unpack('V', substr($entry, 8, 4));
            $offset = unpack('V', substr($entry, 12, 4));

            if ($size === false || $offset === false) {
                continue;
            }

            $size = (int) $size[1];
            $offset = (int) $offset[1];

            if ($size < 8 || $offset < 0 || ($offset + $size) > strlen($body)) {
                continue;
            }

            $area = $width * $height;

            if ($area > $bestArea) {
                $bestArea = $area;
                $best = [$offset, $size];
            }
        }

        if ($best === null) {
            return null;
        }

        $payload = substr($body, $best[0], $best[1]);

        if (substr($payload, 0, 8) === "\x89PNG\r\n\x1a\n") {
            $png = @imagecreatefromstring($payload);

            return $png ?: null;
        }

        if (!function_exists('imagecreatefrombmp') || strlen($payload) < 40) {
            return null;
        }

        // 内嵌 BMP（DIB）：ICO 里的高度是双倍（含 AND 掩码），补 BMP 文件头后交给 GD
        $dibSize = unpack('V', substr($payload, 0, 4));
        $height = unpack('l', substr($payload, 8, 4));

        if ($dibSize === false || $height === false) {
            return null;
        }

        $dibSize = (int) $dibSize[1];
        $height = (int) $height[1];

        if ($dibSize <= 0 || $height <= 0) {
            return null;
        }

        $fixed = substr_replace($payload, pack('l', (int) ($height / 2)), 8, 4);
        $header = 'BM' . pack('V', 14 + strlen($fixed)) . pack('vv', 0, 0) . pack('V', 14 + $dibSize);

        // 临时文件放在插件缓存目录：站点 open_basedir 通常不允许系统临时目录
        $tmp = @tempnam(Feed::cacheDir(), 'rssokico');
        $img = null;

        if ($tmp) {
            @file_put_contents($tmp, $header . $fixed);
            $img = @imagecreatefrombmp($tmp);
            @unlink($tmp);
        }

        return $img ?: null;
    }

    /**
     * RGB → HSL（H 0-360，S/V 0-1）
     *
     * @return array{0:float,1:float,2:float}
     */
    private static function rgbToHsl(float $red, float $green, float $blue): array
    {
        $r = $red / 255.0;
        $g = $green / 255.0;
        $b = $blue / 255.0;

        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $val = $max;
        $lit = ($max + $min) / 2.0;

        $hue = 0.0;
        $sat = 0.0;

        if ($max !== $min) {
            $delta = $max - $min;
            $sat = $lit > 0.5 ? $delta / (2.0 - $max - $min) : $delta / ($max + $min);

            if ($max === $r) {
                $hue = ($g - $b) / $delta + ($g < $b ? 6 : 0);
            } elseif ($max === $g) {
                $hue = ($b - $r) / $delta + 2;
            } else {
                $hue = ($r - $g) / $delta + 4;
            }

            $hue *= 60;
        }

        return [$hue, $sat, $val];
    }

    /**
     * HSL → RGB
     *
     * @return array{0:int,1:int,2:int}
     */
    private static function hslToRgb(float $hue, float $sat, float $lit): array
    {
        $hue = fmod($hue, 360.0);
        if ($hue < 0) {
            $hue += 360.0;
        }
        $hue /= 360.0;

        if ($sat <= 0.0 || $lit <= 0.0 || $lit >= 1.0) {
            $value = (int) round($lit * 255);

            return [$value, $value, $value];
        }

        $q = $lit < 0.5 ? $lit * (1 + $sat) : $lit + $sat - $lit * $sat;
        $p = 2 * $lit - $q;

        $toRgb = static function (float $t) use ($p, $q): float {
            if ($t < 0) {
                $t += 1;
            }
            if ($t > 1) {
                $t -= 1;
            }
            if ($t < 1 / 6) {
                return $p + ($q - $p) * 6 * $t;
            }
            if ($t < 1 / 2) {
                return $q;
            }
            if ($t < 2 / 3) {
                return $p + ($q - $p) * (2 / 3 - $t) * 6;
            }

            return $p;
        };

        return [
            (int) round($toRgb($hue + 1 / 3) * 255),
            (int) round($toRgb($hue) * 255),
            (int) round($toRgb($hue - 1 / 3) * 255),
        ];
    }

    /**
     * 最新文章页地址：优先使用已注册的简洁路由，未注册时回退到查询地址
     */
    public static function articlesUrl(Options $options): string
    {
        $siteUrl = rtrim((string) $options->siteUrl, '/');
        $hasRoute = isset($options->routingTable[Plugin::ROUTE_ARTICLES]);

        if ((bool) $options->rewrite && $hasRoute) {
            return $siteUrl . '/rssok/latest';
        }

        return Common::url('index.php?action=rssok&do=latest', $siteUrl);
    }

    /**
     * 分类主题色（与前台最新文章页的分类圆点一致）
     */
    public static function categoryColor(string $name): string
    {
        $fixed = [
            '生活' => '#16a34a',
            '摄影' => '#2563eb',
            '旅行' => '#0891b2',
            '技术' => '#9333ea',
        ];

        if (isset($fixed[$name])) {
            return $fixed[$name];
        }

        $palette = ['#16a34a', '#2563eb', '#0891b2', '#9333ea', '#f59e0b', '#ec4899'];

        return $palette[abs(crc32($name)) % count($palette)];
    }

    /**
     * 路由入口：输出最新文章页（支持分类筛选与服务端分页）
     */
    public function renderArticles()
    {
        // 机会式清理，和聚合首页共用同一套缓存目录
        if (random_int(1, 100) === 1) {
            Feed::gc();
        }

        $settings = Plugin::settings();
        $username = trim((string) ($settings->username ?? ''));
        $hasConfig = $username !== '';
        $feedUrl = Plugin::buildFeedUrl($username);
        $data = Feed::load($feedUrl);

        $options = $this->options;
        $siteUrl = rtrim((string) $options->siteUrl, '/');
        $siteName = trim((string) $options->title) !== '' ? trim((string) $options->title) : 'RSS聚合阅读器';
        $pluginDir = basename(dirname(__FILE__));
        $pluginBase = Common::url('usr/plugins/' . $pluginDir, $siteUrl);
        $assetBase = $pluginBase . '/assets';

        $homeUrl = $siteUrl . '/';
        $selfUrl = (bool) $options->rewrite
            ? $siteUrl . '/rssok'
            : Common::url('index.php?action=rssok', $siteUrl);
        $articlesUrl = self::articlesUrl($options);

        $categories = $data['categories'];
        $meta = $data['meta'];
        $articles = self::flattenArticles($categories);
        $categoryCounts = self::articleCounts($articles, $categories);
        $sourceCount = 0;

        foreach ($categories as $categoryData) {
            $sourceCount += isset($categoryData['feeds']) && is_array($categoryData['feeds'])
                ? count($categoryData['feeds'])
                : 0;
        }

        $category = $this->param('cat');
        $categoryLength = function_exists('mb_strlen') ? mb_strlen($category, 'UTF-8') : strlen($category);

        if ($categoryLength > 64 || ($category !== '' && !isset($categoryCounts[$category]))) {
            $category = '';
        }

        if ($category !== '') {
            $articles = array_values(array_filter(
                $articles,
                static fn(array $article): bool => (string) ($article['_source']['category'] ?? '') === $category
            ));
        }

        $total = count($articles);
        $totalPages = max(1, (int) ceil($total / self::ARTICLES_PER_PAGE));
        $page = max(1, min($totalPages, $this->intParam('page', 1)));
        $offset = ($page - 1) * self::ARTICLES_PER_PAGE;
        $pageArticles = array_slice($articles, $offset, self::ARTICLES_PER_PAGE);
        $pagination = self::buildPagination($page, $totalPages);
        $rangeStart = $total > 0 ? $offset + 1 : 0;
        $rangeEnd = min($offset + self::ARTICLES_PER_PAGE, $total);

        $pageTitle = '最新文章 · ' . $siteName;
        $pageDescription = '按发布时间倒序浏览收藏订阅源的最新文章，支持分类筛选与分页。';

        // 首屏文章封面不需要额外抓取，直接使用 Feed 中的封面 / 站点截图
        $styleVer = self::assetVersion('assets/style.css');
        $scriptVer = self::assetVersion('assets/rssok.js');

        $this->response->setContentType('text/html');
        $this->response->setHeader('Cache-Control', 'no-cache, no-store, must-revalidate, max-age=0');
        $this->response->setHeader('X-Content-Type-Options', 'nosniff');
        $this->response->setHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        include dirname(__FILE__) . '/views/articles.php';
    }

    /**
     * 把按订阅源分组的数据拍平成文章列表，并保留来源信息
     *
     * @param array $categories Feed 分类数据
     * @return array<int,array>
     */
    private static function flattenArticles(array $categories): array
    {
        $articles = [];
        $seen = [];

        foreach ($categories as $categoryName => $category) {
            $feeds = isset($category['feeds']) && is_array($category['feeds']) ? $category['feeds'] : [];

            foreach ($feeds as $feed) {
                if (!is_array($feed)) {
                    continue;
                }

                $feedCategory = (string) ($feed['category'] ?? $categoryName);
                $source = [
                    'id' => (string) ($feed['id'] ?? ''),
                    'name' => (string) ($feed['name'] ?? ''),
                    'icon' => (string) ($feed['icon'] ?? ''),
                    'screenshot' => (string) ($feed['screenshot'] ?? ''),
                    'history' => (string) ($feed['history'] ?? ''),
                    'category' => $feedCategory,
                    'color' => self::categoryColor($feedCategory),
                ];

                foreach (($feed['articles'] ?? []) as $article) {
                    if (!is_array($article)) {
                        continue;
                    }

                    // 同一订阅源偶尔会出现标题与摘要完全相同的重复条目，只保留最新一条
                    $dedupeKey = md5(
                        $source['id']
                        . '|' . (string) ($article['title'] ?? '')
                        . '|' . (string) ($article['description'] ?? '')
                    );

                    if (isset($seen[$dedupeKey])) {
                        continue;
                    }

                    $seen[$dedupeKey] = true;
                    $article['_source'] = $source;
                    $articles[] = $article;
                }
            }
        }

        usort($articles, static function (array $a, array $b): int {
            $timeA = (int) ($a['timestamp'] ?? 0);
            $timeB = (int) ($b['timestamp'] ?? 0);

            if ($timeA === 0 && !empty($a['time'])) {
                $timeA = (int) (strtotime((string) $a['time']) ?: 0);
            }
            if ($timeB === 0 && !empty($b['time'])) {
                $timeB = (int) (strtotime((string) $b['time']) ?: 0);
            }

            if ($timeA === $timeB) {
                return strcmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? ''));
            }

            return $timeB <=> $timeA;
        });

        return $articles;
    }

    /**
     * 统计每个分类的文章总数（用于筛选标签上的数字）
     *
     * @param array $articles   已拍平并去重的文章列表
     * @param array $categories Feed 分类数据（用于保持筛选标签的固定顺序）
     * @return array<string,int>
     */
    private static function articleCounts(array $articles, array $categories): array
    {
        $counts = [];

        foreach ($categories as $categoryName => $category) {
            $counts[(string) $categoryName] = 0;
        }

        foreach ($articles as $article) {
            $categoryName = (string) ($article['_source']['category'] ?? '');

            if ($categoryName === '') {
                continue;
            }

            $counts[$categoryName] = (int) ($counts[$categoryName] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * 生成分页条目（当前页左右各 2 页，首尾页常驻）
     *
     * @return array<int,array{type:string,page?:int,current?:bool,disabled?:bool}>
     */
    private static function buildPagination(int $current, int $totalPages): array
    {
        if ($totalPages <= 1) {
            return [];
        }

        $items = [[
            'type' => 'prev',
            'page' => max(1, $current - 1),
            'disabled' => $current <= 1,
        ]];

        $start = max(1, $current - 2);
        $end = min($totalPages, $current + 2);

        if ($start > 1) {
            $items[] = ['type' => 'page', 'page' => 1];

            if ($start > 2) {
                $items[] = ['type' => 'gap'];
            }
        }

        for ($page = $start; $page <= $end; $page++) {
            $items[] = [
                'type' => 'page',
                'page' => $page,
                'current' => $page === $current,
            ];
        }

        if ($end < $totalPages) {
            if ($end < $totalPages - 1) {
                $items[] = ['type' => 'gap'];
            }

            $items[] = ['type' => 'page', 'page' => $totalPages];
        }

        $items[] = [
            'type' => 'next',
            'page' => min($totalPages, $current + 1),
            'disabled' => $current >= $totalPages,
        ];

        return $items;
    }

    /**
     * 路由入口：输出聚合阅读页面
     */
    public function render()
    {
        // 1% 概率做一次机会式缓存清理，避免限流文件 / 过期图标无限堆积
        if (random_int(1, 100) === 1) {
            Feed::gc();
        }

        $settings = Plugin::settings();
        $username = trim((string) ($settings->username ?? ''));
        $hasConfig = $username !== '';
        $feedUrl = Plugin::buildFeedUrl($username);
        $data = Feed::load($feedUrl);

        $options = $this->options;
        $siteUrl = rtrim((string) $options->siteUrl, '/');
        $siteName = trim((string) $options->title) !== '' ? trim((string) $options->title) : 'RSS聚合阅读器';
        $pluginDir = basename(dirname(__FILE__));
        $pluginBase = Common::url('usr/plugins/' . $pluginDir, $siteUrl);
        $assetBase = $pluginBase . '/assets';
        $platformHost = (string) parse_url(Plugin::SITE_URL, PHP_URL_HOST);

        // 伪静态开启用简洁地址，未开启走查询兜底
        $selfUrl = (bool) $options->rewrite
            ? $siteUrl . '/rssok'
            : Common::url('index.php?action=rssok', $siteUrl);
        $ajaxUrl = Common::url('index.php?action=rssok&do=page', $siteUrl);
        $articlesUrl = self::articlesUrl($options);

        $meta = $data['meta'];
        $categories = $data['categories'];
        $pageTitle = $meta['title'] !== '' ? $meta['title'] : $siteName . ' · RSSOK';
        $perPage = self::PER_PAGE;

        // 首屏图标主色并发预热，避免逐张串行下载拖慢首屏
        $iconUrls = [];
        foreach ($categories as $category) {
            foreach (array_slice($category['feeds'] ?? [], 0, $perPage) as $feed) {
                if ($feed['icon'] !== '') {
                    $iconUrls[] = $feed['icon'];
                }
            }
        }
        self::primeIconColors($iconUrls);

        // 静态资源按文件修改时间做版本号，改动后自动失效浏览器缓存
        $styleVer = self::assetVersion('assets/style.css');
        $scriptVer = self::assetVersion('assets/rssok.js');

        $this->response->setContentType('text/html');
        $this->response->setHeader('Cache-Control', 'no-cache, no-store, must-revalidate, max-age=0');
        $this->response->setHeader('X-Content-Type-Options', 'nosniff');
        $this->response->setHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        include dirname(__FILE__) . '/views/home.php';
    }

    /**
     * 读取字符串型请求参数（数组参数一律回落默认值）
     */
    private function param(string $key, string $default = ''): string
    {
        $value = $this->request->get($key, $default);

        return is_string($value) ? $value : $default;
    }

    /**
     * 读取整型请求参数
     */
    private function intParam(string $key, int $default = 0): int
    {
        $value = $this->request->get($key, $default);

        return is_scalar($value) ? (int) $value : $default;
    }
}
