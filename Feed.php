<?php

namespace TypechoPlugin\rssok;

use Typecho\Http\Client;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * RSSOK！收藏夹 Feed 抓取、解析与文件缓存
 */
final class Feed
{
    /** 缓存有效期（秒）：6 小时 */
    private const CACHE_TTL = 21600;

    /** 空结果（未公开 / 解析失败）缓存时间：10 分钟，避免异常被固化 6 小时 */
    private const CACHE_TTL_EMPTY = 600;

    /** 单次响应体上限：2MB，防止超大文件拖垮内存 */
    private const MAX_BODY = 2097152;

    private const NS_RSSOK = 'urn:rssok:favorites:1';
    private const NS_MEDIA = 'http://search.yahoo.com/mrss/';

    /** 缓存结构版本：新增字段时递增，旧缓存会自动失效重抓 */
    private const CACHE_SCHEMA = 2;

    /** 同一请求内解析过的域名，避免重复 DNS 查询 */
    private static array $hostCache = [];

    /**
     * 读取并聚合 Feed 数据
     *
     * @param string $feedUrl 收藏夹 Feed 地址
     * @return array{meta:array, categories:array<string,array{feeds:array}>}
     */
    public static function load(string $feedUrl): array
    {
        $feedUrl = trim($feedUrl);
        if ($feedUrl === '') {
            return self::empty();
        }

        $cacheFile = self::cacheFile($feedUrl);
        $cached = self::readCache($cacheFile);

        if ($cached !== null && self::isFresh($cacheFile, $cached)) {
            return $cached;
        }

        // 刷新锁：只允许一个进程回源，其余请求直接用过期的旧缓存兜底，避免缓存击穿。
        // 缓存目录不可写（只读主机 / 权限异常）时不拿锁，仍然回源并正常出页面，只是不落盘。
        $lockFile = $cacheFile . '.lock';
        $lock = @fopen($lockFile, 'c');

        if ($lock) {
            if (!@flock($lock, LOCK_EX | LOCK_NB)) {
                fclose($lock);
                $stale = self::readCache($cacheFile);

                return $stale ?? self::empty();
            }
        }

        try {
            // 拿到锁后再检查一次：可能已被其他进程刷新
            $cached = self::readCache($cacheFile);
            if ($cached !== null && self::isFresh($cacheFile, $cached)) {
                return $cached;
            }

            $body = self::httpGet($feedUrl);

            if ($body === null) {
                // 抓取失败：优先用已有的过期缓存兜底，避免页面突然变空
                $stale = self::readCache($cacheFile);

                return $stale ?? self::empty();
            }

            $data = self::parse($body);

            // 空结果也缓存，但只缓存 10 分钟（见 CACHE_TTL_EMPTY）
            self::writeCache($cacheFile, $data);

            return $data;
        } finally {
            if ($lock) {
                @flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    /**
     * 读取缓存文件（结构校验通过才返回）
     */
    private static function readCache(string $cacheFile): ?array
    {
        if (!is_file($cacheFile)) {
            return null;
        }

        $cached = json_decode((string) @file_get_contents($cacheFile), true);

        if (
            !is_array($cached)
            || !isset($cached['meta'], $cached['categories'])
            || !is_array($cached['meta'])
            || !is_array($cached['categories'])
            || (int) ($cached['_schema'] ?? 0) !== self::CACHE_SCHEMA
        ) {
            return null;
        }

        // 结构校验：每个分类必须带 feeds 数组，避免损坏的缓存把前台打成 500
        foreach ($cached['categories'] as $category) {
            if (!is_array($category) || !isset($category['feeds']) || !is_array($category['feeds'])) {
                return null;
            }
        }

        return $cached;
    }

    /**
     * 缓存是否仍在有效期内（空结果用短 TTL）
     */
    private static function isFresh(string $cacheFile, array $data): bool
    {
        $ttl = !empty($data['_empty']) ? self::CACHE_TTL_EMPTY : self::CACHE_TTL;
        $mtime = @filemtime($cacheFile);

        return $mtime !== false && (time() - (int) $mtime) < $ttl;
    }

    /**
     * 原子写入缓存（临时文件 + rename，避免并发读到半截 JSON）
     */
    private static function writeCache(string $cacheFile, array $data): void
    {
        $data['_empty'] = empty($data['categories']);
        $data['_time'] = time();
        $data['_schema'] = self::CACHE_SCHEMA;

        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        if ($json === false) {
            return;
        }

        $tmp = $cacheFile . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (@file_put_contents($tmp, $json, LOCK_EX) !== false) {
            @rename($tmp, $cacheFile);
        } else {
            @unlink($tmp);
        }
    }

    /**
     * 下载远程资源（Feed 抓取与图标下载共用）
     *
     * @param string $url     地址
     * @param int    $timeout 超时秒数
     * @param string $accept  Accept 头
     * @return string|null 失败返回 null
     */
    public static function fetch(string $url, int $timeout = 10, string $accept = 'application/rss+xml, application/xml, text/xml, */*'): ?string
    {
        if (!self::canFetch($url)) {
            return null;
        }

        $client = Client::get();

        if ($client) {
            try {
                $client->setHeader('User-Agent', self::userAgent())
                    ->setHeader('Accept', $accept)
                    ->setTimeout($timeout)
                    ->send($url);

                $status = (int) $client->getResponseStatus();
                $length = (int) $client->getResponseHeader('Content-Length');
                $body = (string) $client->getResponseBody();

                if ($length > self::MAX_BODY || strlen($body) > self::MAX_BODY) {
                    return null;
                }

                if ($status >= 200 && $status < 300 && $body !== '') {
                    return $body;
                }

                // 4xx / 5xx 直接失败，不再回退重试一次，避免无意义的双倍请求
                if ($status >= 400) {
                    return null;
                }
            } catch (\Throwable $e) {
                // 继续走 stream 回退
            }
        }

        return self::httpFallback($url, $timeout, $accept);
    }

    /**
     * 是否允许抓取该地址（仅 http/https，且解析到公网 IP，防 SSRF）
     */
    public static function canFetch(string $url): bool
    {
        if ($url === '' || strlen($url) > 2048) {
            return false;
        }

        // 拒绝控制字符与空白，避免 header/URL 注入
        if (preg_match('/[\x00-\x20\x7F]/', $url)) {
            return false;
        }

        $parts = parse_url($url);

        if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }

        $scheme = strtolower((string) $parts['scheme']);

        if ($scheme !== 'http' && $scheme !== 'https') {
            return false;
        }

        if (!empty($parts['user']) || !empty($parts['pass'])) {
            return false;
        }

        $host = strtolower(trim((string) $parts['host'], '[]'));

        if ($host === '' || $host === 'localhost'
            || substr($host, -6) === '.local'
            || substr($host, -9) === '.internal'
            || substr($host, -8) === '.lan') {
            return false;
        }

        if (isset(self::$hostCache[$host])) {
            return self::$hostCache[$host];
        }

        $ips = [];

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips[] = $host;
        } elseif (preg_match('/^[a-z0-9.\-]+$/', $host)) {
            $v4 = @gethostbynamel($host);
            if (is_array($v4)) {
                $ips = $v4;
            }

            if (function_exists('dns_get_record')) {
                $aaaa = @dns_get_record($host, DNS_AAAA);
                if (is_array($aaaa)) {
                    foreach ($aaaa as $record) {
                        if (!empty($record['ipv6'])) {
                            $ips[] = $record['ipv6'];
                        }
                    }
                }
            }
        } else {
            return self::$hostCache[$host] = false;
        }

        if ($ips === []) {
            return self::$hostCache[$host] = false;
        }

        foreach ($ips as $ip) {
            // 私有 / 保留地址（127.0.0.0/8、10/8、172.16/12、192.168/16、169.254/16、::1、fc00::/7 等）
            if (!self::isPublicIp($ip)) {
                return self::$hostCache[$host] = false;
            }
        }

        return self::$hostCache[$host] = true;
    }

    /**
     * 是否为可公网访问的 IP
     *
     * 除 filter_var 的私有 / 保留段判断外，额外处理 IPv4-mapped IPv6（::ffff:127.0.0.1）
     * 与 IPv6 唯一本地 / 链路本地 / 组播地址，避免被当成公网地址绕过 SSRF 校验。
     */
    private static function isPublicIp(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }

        $packed = @inet_pton($ip);

        if ($packed !== false && strlen($packed) === 16) {
            // ::、::1、::ffff:a.b.c.d、::a.b.c.d 等特殊前缀一律拒绝
            $first12 = substr($packed, 0, 12);

            if ($first12 === str_repeat("\0", 12) || $first12 === str_repeat("\0", 10) . "\xff\xff") {
                return false;
            }

            $first = ord($packed[0]);

            // ff00::/8 组播、fc00::/7 唯一本地
            if ($first === 0xff || ($first & 0xfe) === 0xfc) {
                return false;
            }

            // fe80::/10 链路本地
            if ($first === 0xfe && (ord($packed[1]) & 0xc0) === 0x80) {
                return false;
            }
        }

        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }

    /**
     * 通过 Typecho HTTP 客户端抓取，失败回退到 stream
     */
    private static function httpGet(string $url): ?string
    {
        return self::fetch($url, 10);
    }

    private static function httpFallback(string $url, int $timeout = 10, string $accept = 'application/rss+xml, application/xml, text/xml, */*'): ?string
    {
        $current = $url;
        $accept = str_replace(["\r", "\n"], '', $accept);

        // 手动跟随重定向，且每一跳都重新做 SSRF 校验：防止公网地址 302 到 127.0.0.1 / 169.254.169.254
        for ($hop = 0; $hop < 3; $hop++) {
            $context = stream_context_create([
                'http' => [
                    'timeout' => $timeout,
                    'header' => 'User-Agent: ' . self::userAgent() . "\r\n"
                        . 'Accept: ' . $accept . "\r\n",
                    'follow_location' => 0,
                    'ignore_errors' => true,
                ],
                'ssl' => [
                    'verify_peer' => true,
                    'verify_peer_name' => true,
                ],
            ]);

            $body = @file_get_contents($current, false, $context, 0, self::MAX_BODY);

            if ($body === false) {
                return null;
            }

            // PHP 8.4+ 提供 http_get_last_response_headers()；旧版本回退本地预定义变量（8.5 起其已弃用）
            $headers = function_exists('http_get_last_response_headers')
                ? (http_get_last_response_headers() ?? [])
                : (isset($http_response_header) && is_array($http_response_header) ? $http_response_header : []);

            $status = 0;
            $location = '';

            foreach ($headers as $header) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#i', $header, $match)) {
                    $status = (int) $match[1];
                } elseif (stripos($header, 'Location:') === 0) {
                    $location = trim(substr($header, 9));
                } elseif (stripos($header, 'Content-Length:') === 0 && (int) trim(substr($header, 15)) > self::MAX_BODY) {
                    return null;
                }
            }

            if ($status >= 300 && $status < 400 && $location !== '') {
                $next = self::resolveUrl($current, $location);

                if ($next === '' || !self::canFetch($next)) {
                    return null;
                }

                $current = $next;
                continue;
            }

            if ($status >= 200 && $status < 300 && $body !== '') {
                return (string) $body;
            }

            return null;
        }

        return null;
    }

    /**
     * 把 Location 解析成绝对地址（支持绝对地址、协议相对、根相对与相对路径）
     */
    private static function resolveUrl(string $base, string $location): string
    {
        $location = trim($location);

        if ($location === '') {
            return '';
        }

        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $location)) {
            return $location;
        }

        $parts = parse_url($base);

        if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }

        $origin = $parts['scheme'] . '://' . $parts['host']
            . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');

        if (substr($location, 0, 2) === '//') {
            return $parts['scheme'] . ':' . $location;
        }

        if (substr($location, 0, 1) === '/') {
            return $origin . $location;
        }

        $path = isset($parts['path']) ? (string) $parts['path'] : '/';
        $slash = strrpos($path, '/');
        $dir = $slash === false ? '/' : substr($path, 0, $slash + 1);

        return $origin . $dir . $location;
    }

    private static function userAgent(): string
    {
        return 'RSSOK Plugin/' . Plugin::VERSION . ' (Typecho)';
    }

    /**
     * 解析 RSS 2.0 / RSSOK 收藏夹 Feed
     */
    private static function parse(string $body): array
    {
        $body = trim($body);
        if ($body === '') {
            return self::empty();
        }

        // 清理非法 UTF-8，避免整份 Feed 解析失败
        if (!preg_match('//u', $body)) {
            $body = function_exists('mb_convert_encoding')
                ? (string) mb_convert_encoding($body, 'UTF-8', 'UTF-8')
                : (string) @iconv('UTF-8', 'UTF-8//IGNORE', $body);
        }

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body, \SimpleXMLElement::class, LIBXML_NOCDATA | LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_use_internal_errors($previous);

        if (!$xml) {
            return self::empty();
        }

        $channel = $xml->channel ?? $xml;

        $rx = $channel->children(self::NS_RSSOK);
        $private = trim((string) $rx->private) === '1';
        $reason = self::decode((string) $rx->reason);

        $meta = [
            'title' => self::decode((string) $channel->title),
            'link' => trim((string) $channel->link),
            'description' => self::decode((string) $channel->description),
            'updated' => trim((string) $channel->lastBuildDate),
            'private' => $private,
            'reason' => $reason,
        ];

        // 订阅源元数据（rssok:feed）
        $feeds = [];
        $historyMap = [];
        foreach ($rx->feed as $feedNode) {
            $attrs = $feedNode->attributes();
            $fid = trim((string) ($attrs['id'] ?? ''));
            if ($fid === '') {
                continue;
            }
            $fx = $feedNode->children(self::NS_RSSOK);
            $history = trim((string) $fx->{'history-url'});
            $feeds[$fid] = [
                'id' => $fid,
                'name' => self::decode((string) $fx->name),
                'history' => $history,
                'icon' => trim((string) $fx->icon),
                'screenshot' => trim((string) $fx->screenshot),
                'category' => trim((string) $fx->category) ?: '未分类',
                'articles' => [],
            ];
            if ($history !== '') {
                $historyMap[$history] = $fid;
            }
        }

        // 文章条目（item）
        foreach ($channel->item as $item) {
            $ix = $item->children(self::NS_RSSOK);
            $feedId = trim((string) $ix->{'feed-id'});
            $sourceNode = $item->source;
            $sourceUrl = $sourceNode ? trim((string) $sourceNode['url']) : '';

            if ($feedId === '' && isset($historyMap[$sourceUrl])) {
                $feedId = $historyMap[$sourceUrl];
            }

            $category = trim((string) $item->category) ?: '未分类';

            if ($feedId === '' || !isset($feeds[$feedId])) {
                // 兜底：无对应源元数据时按分类建一个虚拟源
                $feedId = 'cat:' . $category;
                if (!isset($feeds[$feedId])) {
                    $feeds[$feedId] = [
                        'id' => $feedId,
                        'name' => self::decode((string) ($sourceNode ?? '')),
                        'history' => $sourceUrl,
                        'icon' => '',
                        'screenshot' => '',
                        'category' => $category,
                        'articles' => [],
                    ];
                }
            }

            $cover = trim((string) $ix->cover);
            $goUrl = trim((string) $ix->{'go-url'});

            $thumb = '';
            $media = $item->children(self::NS_MEDIA);
            if (isset($media->thumbnail['url'])) {
                $thumb = trim((string) $media->thumbnail['url']);
            }

            $pubDate = trim((string) $item->pubDate);

            $feeds[$feedId]['articles'][] = [
                'title' => self::decode((string) $item->title),
                'link' => trim((string) $item->link),
                'go_url' => $goUrl,
                'guid' => trim((string) $item->guid),
                'description' => self::decode((string) $item->description),
                'time' => $pubDate,
                'timestamp' => $pubDate ? (strtotime($pubDate) ?: 0) : 0,
                'cover' => $cover !== '' ? $cover : $thumb,
            ];
        }

        // 每个源内文章按时间倒序
        foreach ($feeds as &$feed) {
            usort($feed['articles'], static fn($a, $b) => $b['timestamp'] <=> $a['timestamp']);
        }
        unset($feed);

        // 按分类分组，无源文章的空源不展示
        $categories = [];
        foreach ($feeds as $feed) {
            if ($feed['articles'] === []) {
                continue;
            }
            $latest = 0;
            foreach ($feed['articles'] as $article) {
                $latest = max($latest, $article['timestamp']);
            }
            $feed['latest'] = $latest;
            $categories[$feed['category']]['feeds'][] = $feed;
        }

        foreach ($categories as &$category) {
            usort($category['feeds'], static fn($a, $b) => $b['latest'] <=> $a['latest']);
        }
        unset($category);

        ksort($categories);

        return ['meta' => $meta, 'categories' => $categories];
    }

    private static function cacheFile(string $feedUrl): string
    {
        $dir = self::cacheDir();
        return $dir . '/feed-' . md5($feedUrl) . '.json';
    }

    /**
     * 缓存目录
     */
    public static function cacheDir(): string
    {
        $dir = dirname(__FILE__) . '/cache';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        return $dir;
    }

    /**
     * 机会式清理：过期限流文件、超龄图标缓存与残留临时文件
     */
    public static function gc(): void
    {
        $dir = self::cacheDir();
        $now = time();

        foreach (glob($dir . '/rate-*.json') ?: [] as $file) {
            $mtime = @filemtime($file);
            if ($mtime !== false && $mtime < $now - 3600) {
                @unlink($file);
            }
        }

        foreach (glob($dir . '/icon-color-*.json') ?: [] as $file) {
            $mtime = @filemtime($file);
            if ($mtime !== false && $mtime < $now - 7776000) {
                @unlink($file);
            }
        }

        foreach (glob($dir . '/*.tmp') ?: [] as $file) {
            $mtime = @filemtime($file);
            if ($mtime !== false && $mtime < $now - 3600) {
                @unlink($file);
            }
        }
    }

    /**
     * 清空 Feed 缓存、图标主色缓存与临时文件，返回删除文件数
     * 不删除 *.lock：避免与正在刷新 Feed 的进程互斥失效（锁文件本身为空文件）
     */
    public static function clearCache(): int
    {
        $count = 0;
        $dir = self::cacheDir();
        $files = array_merge(
            glob($dir . '/feed-*.json') ?: [],
            glob($dir . '/icon-color-*.json') ?: [],
            glob($dir . '/rate-*.json') ?: [],
            glob($dir . '/*.tmp') ?: []
        );

        foreach ($files as $file) {
            if (is_file($file) && @unlink($file)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * 解码 Feed 中已有的 HTML 实体（避免输出时双重编码）
     */
    private static function decode(string $text): string
    {
        return trim(htmlspecialchars_decode($text, ENT_QUOTES));
    }

    /**
     * 空数据结构
     */
    private static function empty(): array
    {
        return [
            'meta' => [
                'title' => '',
                'link' => '',
                'description' => '',
                'updated' => '',
                'private' => false,
                'reason' => '',
            ],
            'categories' => [],
        ];
    }
}
