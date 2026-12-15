<?php

use johnhenry\hiccupcore\UserAgentSummary;

describe('UserAgentSummary', function() {
    it('names the browser with its major version and the OS family', function(string $ua, ?string $browser, ?string $os) {
        expect(UserAgentSummary::fromUserAgent($ua))->toBe(['browser' => $browser, 'os' => $os]);
    })->with([
        'Chrome on Windows' => [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/129.0.6668.58 Safari/537.36',
            'Chrome 129',
            'Windows',
        ],
        'Firefox on macOS' => [
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 14.6; rv:140.0) Gecko/20100101 Firefox/140.0',
            'Firefox 140',
            'macOS',
        ],
        'Safari on macOS' => [
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Safari/605.1.15',
            'Safari 18',
            'macOS',
        ],
        'Safari on iPhone' => [
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1',
            'Safari 18',
            'iOS',
        ],
        'Safari on iPad' => [
            'Mozilla/5.0 (iPad; CPU OS 17_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.6 Mobile/15E148 Safari/604.1',
            'Safari 17',
            'iPadOS',
        ],
        'Chrome on iPhone' => [
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/130.0.6723.90 Mobile/15E148 Safari/604.1',
            'Chrome 130',
            'iOS',
        ],
        'Edge on Windows' => [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/129.0.0.0 Safari/537.36 Edg/129.0.2792.79',
            'Edge 129',
            'Windows',
        ],
        'Opera on Windows' => [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0.0.0 Safari/537.36 OPR/114.0.0.0',
            'Opera 114',
            'Windows',
        ],
        'Samsung Internet on Android' => [
            'Mozilla/5.0 (Linux; Android 14; SM-S921B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/27.0 Chrome/125.0.0.0 Mobile Safari/537.36',
            'Samsung Internet 27',
            'Android',
        ],
        'Chrome on Android' => [
            'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36',
            'Chrome 130',
            'Android',
        ],
        'Firefox on Linux' => [
            'Mozilla/5.0 (X11; Linux x86_64; rv:131.0) Gecko/20100101 Firefox/131.0',
            'Firefox 131',
            'Linux',
        ],
        'Chrome on ChromeOS' => [
            'Mozilla/5.0 (X11; CrOS x86_64 14541.0.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/129.0.0.0 Safari/537.36',
            'Chrome 129',
            'ChromeOS',
        ],
        'Googlebot' => [
            'Mozilla/5.0 (Linux; Android 6.0.1; Nexus 5X Build/MMB29P) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/129.0.6668.70 Mobile Safari/537.36 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
            'Crawler',
            null,
        ],
        'Chrome on a Cubot phone' => [
            'Mozilla/5.0 (Linux; Android 10; CUBOT X30) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/129.0.6668.81 Mobile Safari/537.36',
            'Chrome 129',
            'Android',
        ],
        'Slack link expander' => ['Slackbot-LinkExpanding 1.0 (+https://api.slack.com/robots)', 'Crawler', null],
        'Petal crawler' => [
            'Mozilla/5.0 (Linux; Android 7.0;) AppleWebKit/537.36 (KHTML, like Gecko) Mobile Safari/537.36 (compatible; PetalBot;+https://webmaster.petalsearch.com/site/petalbot)',
            'Crawler',
            null,
        ],
        'curl' => ['curl/8.5.0', 'Crawler', null],
        'garbage' => ['not a browser at all', null, null],
        'empty' => ['', null, null],
    ]);

    it('returns nulls for no user agent', function() {
        expect(UserAgentSummary::fromUserAgent(null))->toBe(['browser' => null, 'os' => null]);
    });

    it('never returns any part of the raw string beyond the names', function() {
        $ua = 'Mozilla/5.0 (Windows NT 10.0) Chrome/129.0.6668.58 secret-marker-xyz';

        expect(json_encode(UserAgentSummary::fromUserAgent($ua)))
            ->not->toContain('secret-marker-xyz')
            ->not->toContain('6668');
    });
});
