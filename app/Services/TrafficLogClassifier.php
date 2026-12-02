<?php

declare(strict_types=1);

/**
 * Classifies a single Caddy access-log request for the /admin/analytics
 * traffic stats: bot vs. real browser, real app route vs. scanner noise,
 * anonymous vs. returning-session. Pure functions, no I/O — used by both
 * `traffic:sync-stats` and its tests.
 *
 * @author ClubCEP.eu
 */

namespace App\Services;

class TrafficLogClassifier
{
    /**
     * User-Agent substrings and URI patterns seen during a real audit of
     * this app's prod access logs: automated vulnerability scanners probing
     * for common CMS/framework fingerprints, not real visitors.
     */
    private const BOT_USER_AGENT_PATTERN = '/bot|crawl|spider|curl|wget|python-requests|go-http-client|masscan|nmap|zgrab|scanner|uptime-kuma|pingdom|statuscake|uptimerobot/i';

    private const BOT_URI_PATTERN = '#\.env|\.git/|\.svn/|\.hg/|wp-admin|wp-content|wp-login|wp-config|xmlrpc\.php|phpmyadmin|phpinfo|composer\.lock|Pipfile\.lock|Gemfile\.lock|vendor/composer|_ignition|\.vscode|Dockerfile|debug/|joomla#i';

    /**
     * First path segments that correspond to a real route in this app —
     * everything else (scanner probes, legacy /wrapp/* widget calls, stray
     * favicon/apple-touch-icon requests) isn't a "page" for the top-URIs /
     * IP-visits views.
     */
    private const REAL_ROUTE_PREFIXES = [
        'events', 'documents', 'admin', 'profile', 'members', 'login', 'register',
        'calendar', 'gallery', 'classifieds', 'votes', 'api/federation', 'health', 'home',
    ];

    /**
     * Coarse browser family for the /admin/analytics user-agent breakdown.
     * Order matters: Edge/Opera/Samsung UAs also contain "Chrome", and
     * Chrome UAs also contain "Safari", so the more specific tokens must be
     * checked first.
     */
    public static function browserFamily(string $userAgent): string
    {
        return match (true) {
            preg_match('/Edg\//', $userAgent) === 1 => 'Edge',
            preg_match('/OPR\/|Opera/', $userAgent) === 1 => 'Opera',
            preg_match('/SamsungBrowser/', $userAgent) === 1 => 'Samsung Internet',
            preg_match('/Firefox\//', $userAgent) === 1 => 'Firefox',
            preg_match('/Chrome\//', $userAgent) === 1 => 'Chrome',
            preg_match('/Safari\//', $userAgent) === 1 => 'Safari',
            default => 'Other',
        };
    }

    /** Coarse device type for the /admin/analytics user-agent breakdown. */
    public static function deviceType(string $userAgent): string
    {
        return match (true) {
            preg_match('/iPad|Android(?!.*Mobile)/', $userAgent) === 1 => 'Tablet',
            preg_match('/Mobi|iPhone|iPod|Android|Windows Phone/', $userAgent) === 1 => 'Mobile',
            default => 'Desktop',
        };
    }

    /**
     * The referring host, or null for no referrer / a same-site referrer
     * (own-site navigation isn't an external "referrer" worth reporting).
     */
    public static function referrerHost(?string $referer, string $requestHost): ?string
    {
        if (! $referer) {
            return null;
        }

        $host = parse_url($referer, PHP_URL_HOST);
        if (! $host || strcasecmp($host, $requestHost) === 0) {
            return null;
        }

        return mb_strtolower($host);
    }

    public static function isBot(string $userAgent, string $uri): bool
    {
        return preg_match(self::BOT_USER_AGENT_PATTERN, $userAgent) === 1
            || preg_match(self::BOT_URI_PATTERN, $uri) === 1;
    }

    public static function isRealAppRoute(string $uri): bool
    {
        $path = trim((string) parse_url($uri, PHP_URL_PATH), '/');
        if ($path === '') {
            return true; // homepage
        }

        foreach (self::REAL_ROUTE_PREFIXES as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }

    /** True when the request carries no cookie for this app's session — a fresh visitor or a bot, never a returning authenticated browser. */
    public static function isAnonymous(?string $cookieHeader): bool
    {
        if (! $cookieHeader) {
            return true;
        }

        $cookieName = config('session.cookie');

        return ! str_contains($cookieHeader, $cookieName.'=');
    }
}
