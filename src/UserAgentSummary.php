<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

/**
 * Reduces a user agent string to a browser name with its major version and an OS family.
 *
 * Only the derived names leave this class: the raw string is never returned,
 * so it can't end up stored. Unknown browsers and systems come back as null,
 * and obvious crawlers and command-line clients as the browser `Crawler`.
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
final class UserAgentSummary
{
    // =========================================================================
    // Const Properties
    // =========================================================================

    /**
     * @var string The browser name given to crawlers and scripted clients.
     */
    public const CRAWLER = 'Crawler';

    /**
     * @var string The pattern body that marks a crawler by name, shared with `VisitorClassifier`.
     */
    public const CRAWLER_TOKENS = '\bbot\b|bot[/;-]|crawler|spider';

    /**
     * @var int How much of the string is examined, which bounds the matching work on a hostile header.
     */
    private const MAX_LENGTH = 512;

    /**
     * @var string[] Crawlers and monitors known by name, shared with `VisitorClassifier`.
     */
    public const KNOWN_CRAWLERS = [
        'Googlebot', 'Bingbot', 'DuckDuckBot', 'Baiduspider', 'YandexBot', 'Applebot', 'facebookexternalhit',
        'Twitterbot', 'LinkedInBot', 'Slackbot', 'Discordbot', 'AhrefsBot', 'SemrushBot', 'MJ12bot', 'DotBot',
        'PetalBot', 'GPTBot', 'ClaudeBot', 'CCBot', 'Bytespider', 'UptimeRobot', 'Pingdom', 'StatusCake',
    ];

    /**
     * @var string[] HTTP libraries and command-line tools, shared with `VisitorClassifier`.
     */
    public const TOOLS = [
        'curl', 'wget', 'python-requests', 'python-urllib', 'aiohttp', 'Go-http-client', 'Java/', 'okhttp',
        'node-fetch', 'axios', 'libwww-perl', 'PostmanRuntime', 'Scrapy',
    ];

    /**
     * @var string[] Headless and automated browsers, shared with `VisitorClassifier`.
     */
    public const HEADLESS = ['HeadlessChrome', 'PhantomJS', 'Puppeteer', 'Playwright'];

    /**
     * @var string|null The compiled bot pattern, built on first use.
     */
    private static ?string $_botPattern = null;

    /**
     * @var array<int, array{0: string, 1: string}> Browser name and the pattern capturing its major version, checked in order.
     */
    private const BROWSERS = [
        // Edge, Opera and Samsung Internet also carry a Chrome token, so they come first.
        ['Edge', '~\bEdg(?:e|A|iOS)?/(\d+)~'],
        ['Opera', '~\b(?:OPR|OPiOS)/(\d+)~'],
        ['Samsung Internet', '~\bSamsungBrowser/(\d+)~'],
        ['Firefox', '~\b(?:Firefox|FxiOS)/(\d+)~'],
        ['Chrome', '~\b(?:CriOS|Chrome)/(\d+)~'],
        ['Safari', '~\bVersion/(\d+)[.\d]*(?: Mobile/\S+)? Safari/~'],
    ];

    /**
     * @var array<int, array{0: string, 1: string}> OS family and the pattern that marks it, checked in order.
     */
    private const SYSTEMS = [
        ['iPadOS', '~\biPad\b~'],
        ['iOS', '~\b(?:iPhone|iPod)\b~'],
        ['Android', '~\bAndroid\b~'],
        ['ChromeOS', '~\bCrOS\b~'],
        ['Windows', '~\bWindows\b~'],
        ['macOS', '~\b(?:Macintosh|Mac OS X)\b~'],
        ['Linux', '~\bLinux\b~'],
    ];

    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * Returns the browser and OS names for a user agent.
     *
     * @param string|null $ua The user agent header.
     * @return array{browser: ?string, os: ?string}
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public static function fromUserAgent(?string $ua): array
    {
        $ua = trim(substr((string)$ua, 0, self::MAX_LENGTH));

        if ($ua === '') {
            return ['browser' => null, 'os' => null];
        }

        if (preg_match(self::_botPattern(), $ua) === 1) {
            return ['browser' => self::CRAWLER, 'os' => null];
        }

        return [
            'browser' => self::_browser($ua),
            'os' => self::_os($ua),
        ];
    }

    // =========================================================================
    // Private Methods
    // =========================================================================

    /**
     * Returns the pattern that marks a crawler or scripted client.
     *
     * `bot` counts as a whole word or as a crawler's product token (`Googlebot/2.1`,
     * `PetalBot;`, `Slackbot-LinkExpanding`), so a device name ending in "bot",
     * such as a Cubot phone, is not taken for a crawler.
     *
     * @return string
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _botPattern(): string
    {
        if (self::$_botPattern === null) {
            $names = array_map(
                fn(string $name) => preg_quote($name, '~'),
                [...self::KNOWN_CRAWLERS, ...self::TOOLS, ...self::HEADLESS],
            );

            self::$_botPattern = '~' . self::CRAWLER_TOKENS . '|slurp|(?<![a-z0-9])(?:' . implode('|', $names) . ')~i';
        }

        return self::$_botPattern;
    }

    /**
     * Returns the browser name with its major version, or null when none is recognised.
     *
     * @param string $ua The user agent.
     * @return string|null
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _browser(string $ua): ?string
    {
        foreach (self::BROWSERS as [$name, $pattern]) {
            if (preg_match($pattern, $ua, $match) === 1) {
                return $name . ' ' . (int)$match[1];
            }
        }

        return null;
    }

    /**
     * Returns the OS family, or null when none is recognised.
     *
     * @param string $ua The user agent.
     * @return string|null
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _os(string $ua): ?string
    {
        foreach (self::SYSTEMS as [$name, $pattern]) {
            if (preg_match($pattern, $ua) === 1) {
                return $name;
            }
        }

        return null;
    }
}
