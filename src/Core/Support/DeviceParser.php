<?php

declare(strict_types=1);

namespace Core\Support;

/**
 * Analyse légère d'un User-Agent : navigateur, plateforme, type d'appareil
 * et libellé lisible (« Chrome sur Windows »).
 *
 * Volontairement sans dépendance. L'ordre des tests compte : beaucoup de
 * navigateurs se déclarent « Chrome » ou « Safari » dans leur UA, il faut donc
 * tester les plus spécifiques (Edge, Opera...) avant.
 */
final class DeviceParser
{
    public const TYPE_DESKTOP = 'desktop';
    public const TYPE_MOBILE = 'mobile';
    public const TYPE_TABLET = 'tablet';
    public const TYPE_BOT = 'bot';
    public const TYPE_UNKNOWN = 'unknown';

    /** @var array<string, string> motif => nom du navigateur (ordre = priorité) */
    private const BROWSERS = [
        '/Edg(?:e|A|iOS)?\//i' => 'Edge',
        '/OPR\/|Opera/i' => 'Opera',
        '/SamsungBrowser\//i' => 'Samsung Internet',
        '/Vivaldi\//i' => 'Vivaldi',
        '/Brave\//i' => 'Brave',
        '/Firefox\/|FxiOS\//i' => 'Firefox',
        '/Chrome\/|CriOS\//i' => 'Chrome',
        '/Safari\//i' => 'Safari',
        '/MSIE |Trident\//i' => 'Internet Explorer',
    ];

    /** @var array<string, string> motif => nom de la plateforme (ordre = priorité) */
    private const PLATFORMS = [
        '/Windows Phone/i' => 'Windows Phone',
        '/Windows/i' => 'Windows',
        '/Android/i' => 'Android',
        '/iPhone|iPad|iPod/i' => 'iOS',
        '/CrOS/i' => 'ChromeOS',
        '/Macintosh|Mac OS X/i' => 'macOS',
        '/Linux|X11/i' => 'Linux',
    ];

    private const BOT_PATTERN = '/bot|crawl|spider|slurp|curl|wget|python-requests|httpclient|postman|insomnia|headless/i';

    /**
     * @return array{name: string, type: string, browser: ?string, platform: ?string}
     */
    public static function parse(?string $userAgent): array
    {
        $ua = trim((string) $userAgent);

        if ($ua === '') {
            return self::result(null, null, self::TYPE_UNKNOWN);
        }

        if (preg_match(self::BOT_PATTERN, $ua) === 1) {
            return self::result(self::firstMatch(self::BROWSERS, $ua), self::firstMatch(self::PLATFORMS, $ua), self::TYPE_BOT);
        }

        return self::result(
            self::firstMatch(self::BROWSERS, $ua),
            self::firstMatch(self::PLATFORMS, $ua),
            self::detectType($ua),
        );
    }

    private static function detectType(string $ua): string
    {
        // iPad (les iPad récents en mode « site de bureau » se déclarent Macintosh : indétectable côté serveur).
        if (preg_match('/iPad|Tablet|PlayBook|Silk/i', $ua) === 1) {
            return self::TYPE_TABLET;
        }

        // Android sans le mot « Mobile » = tablette.
        if (preg_match('/Android/i', $ua) === 1) {
            return preg_match('/Mobile/i', $ua) === 1 ? self::TYPE_MOBILE : self::TYPE_TABLET;
        }

        if (preg_match('/iPhone|iPod|Mobile|Windows Phone|BlackBerry|Opera Mini/i', $ua) === 1) {
            return self::TYPE_MOBILE;
        }

        if (preg_match('/Windows|Macintosh|Mac OS X|Linux|X11|CrOS/i', $ua) === 1) {
            return self::TYPE_DESKTOP;
        }

        return self::TYPE_UNKNOWN;
    }

    /**
     * @param array<string, string> $map
     */
    private static function firstMatch(array $map, string $ua): ?string
    {
        foreach ($map as $pattern => $name) {
            if (preg_match($pattern, $ua) === 1) {
                return $name;
            }
        }

        return null;
    }

    /**
     * @return array{name: string, type: string, browser: ?string, platform: ?string}
     */
    private static function result(?string $browser, ?string $platform, string $type): array
    {
        if ($type === self::TYPE_BOT) {
            $name = 'Robot / client automatisé';
        } elseif ($browser !== null && $platform !== null) {
            $name = "$browser sur $platform";
        } elseif ($browser !== null || $platform !== null) {
            $name = $browser ?? $platform;
        } else {
            $name = 'Appareil inconnu';
        }

        return [
            'name' => mb_substr($name, 0, 100),   // device_name  string(100)
            'type' => $type,                      // device_type  string(20)
            'browser' => $browser,                // browser      string(50)
            'platform' => $platform,              // platform     string(50)
        ];
    }
}