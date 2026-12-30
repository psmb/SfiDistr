<?php
declare(strict_types=1);

namespace Sfi\Sfi\Service;

use DOMDocument;
use DOMXPath;
use Neos\Flow\Annotations as Flow;
use RuntimeException;

/**
 * Warm the public homepage, its direct links and the disclosure submenu.
 * @Flow\Proxy(false)
 */
final class HomepageWarmer
{
    private static function path(string $href): ?string
    {
        $url = parse_url(trim($href));
        if (!$url || isset($url['user']) || isset($url['port'])
            || !in_array(strtolower($url['scheme'] ?? 'https'), ['http', 'https'], true)
            || !in_array(strtolower($url['host'] ?? 'sfi.ru'), ['sfi.ru', 'www.sfi.ru'], true)) {
            return null;
        }

        // Only canonical document paths. Drop fragments and query parameters.
        $path = '/' . ltrim($url['path'] ?? '', '/');
        if (!preg_match('~^/(?:[a-z0-9_-]+/)*[a-z0-9_-]+(?:\.html)?$~iD', $path)
            || preg_match('~^/(?:neos|_resources|docs|umo|newsletter|sber)(?:/|$)~i', $path)) {
            return null;
        }
        return $path;
    }

    /** @return list<string> */
    private static function links(string $html, bool $disclosure = false): array
    {
        $dom = new DOMDocument();
        if ($html === '' || !@$dom->loadHTML($html, LIBXML_NONET)) {
            return [];
        }
        $xpath = new DOMXPath($dom);
        $paths = [];
        $queries = $disclosure ? ['//*[@id="SubSectionMenu"]//a[@href]'] : ['//header//a[@href]', '//a[@href]'];
        foreach ($queries as $query) {
            foreach ($xpath->query($query) as $link) {
                $path = self::path($link->getAttribute('href'));
                if ($path !== null && (!$disclosure || preg_match('~^/(?:about/)?sveden/~', $path))) {
                    $paths[$path] = true;
                }
            }
        }
        return array_keys($paths);
    }

    private static function fetch(string $path): array
    {
        $request = curl_init('http://sfi.ru' . $path);
        curl_setopt_array($request, [
            CURLOPT_RESOLVE => ['sfi.ru:80:127.0.0.1'],
            CURLOPT_USERAGENT => 'SFI-Homepage-Warmer/1.0',
            CURLOPT_PROXY => '',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 45,
        ]);
        $body = curl_exec($request);
        $status = $body === false ? 0 : curl_getinfo($request, CURLINFO_RESPONSE_CODE);
        $redirect = curl_getinfo($request, CURLINFO_REDIRECT_URL);
        $duration = curl_getinfo($request, CURLINFO_TOTAL_TIME);
        // Keep one request in flight at most. Give slow pages extra breathing room.
        usleep((int)(1e6 * max(0.5, $duration)));
        return [$status, $body, $redirect];
    }

    public static function run(?callable $fetch = null, bool $homepageOnly = false): string
    {
        $fetch ??= self::fetch(...);
        [$status, $home] = $fetch('/');
        if ($status !== 200 || !($paths = self::links($home))) {
            throw new RuntimeException("Cannot read homepage links (HTTP $status)");
        }

        if ($homepageOnly) {
            return 'Warmed homepage after news publication';
        }

        // Allow one internal redirect hop per page. Never follow off-site redirects.
        $direct = $seen = array_fill_keys($paths, true);
        $errors = $failures = $ok = $redirects = 0;
        for ($i = 0; $i < count($paths); ++$i) {
            $path = $paths[$i];
            [$status, $body, $redirect] = $fetch($path);
            if ($status === 200) {
                ++$ok;
                if ($path === '/about/sveden/common.html') {
                    // Only follow the official section menu, never crawl whole inner pages.
                    $extra = array_values(array_diff(self::links($body, true), array_keys($seen)));
                    array_splice($paths, $i + 1, 0, $extra);
                    $direct += array_fill_keys($extra, true);
                    $seen += $direct;
                }
            } elseif ($status >= 300 && $status < 400) {
                ++$redirects;
                $target = self::path($redirect ?: '');
                if (isset($direct[$path]) && $target && !isset($seen[$target])) {
                    $seen[$target] = true;
                    $paths[] = $target;
                }
            } else {
                ++$errors;
                error_log("Homepage warmer HTTP $status on $path");
            }
            $failures = ($status === 0 || $status === 429 || $status >= 500) ? $failures + 1 : 0;
            if ($failures >= 3) {
                throw new RuntimeException('Stopping after three consecutive server failures');
            }
        }
        return "Homepage warmer finished. $ok OK, $redirects redirects, $errors errors.";
    }
}
