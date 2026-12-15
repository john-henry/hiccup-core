<?php

use johnhenry\hiccupcore\Source;
use johnhenry\hiccupcore\Visitor;
use johnhenry\hiccupcore\VisitorClassifier;

const VISITOR_TEST_CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/129.0.6668.58 Safari/537.36';
const VISITOR_TEST_HEADERS = ['accept' => 'text/html', 'accept-language' => 'en-IE,en;q=0.9'];

describe('VisitorClassifier', function() {
    it('classifies by user agent', function(string $ua, string $verdict) {
        expect(VisitorClassifier::classify(Source::WEB, false, $ua, VISITOR_TEST_HEADERS)['verdict'])->toBe($verdict);
    })->with([
        'Chrome' => [VISITOR_TEST_CHROME, Visitor::LIKELY_HUMAN],
        'Cubot phone' => ['Mozilla/5.0 (Linux; Android 10; CUBOT X30) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/129.0.6668.81 Mobile Safari/537.36', Visitor::LIKELY_HUMAN],
        'Googlebot' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', Visitor::BOT],
        'Bingbot' => ['Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)', Visitor::BOT],
        'DuckDuckBot' => ['DuckDuckBot/1.1; (+http://duckduckgo.com/duckduckbot.html)', Visitor::BOT],
        'Baiduspider' => ['Mozilla/5.0 (compatible; Baiduspider/2.0; +http://www.baidu.com/search/spider.html)', Visitor::BOT],
        'YandexBot' => ['Mozilla/5.0 (compatible; YandexBot/3.0; +http://yandex.com/bots)', Visitor::BOT],
        'Applebot' => ['Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 Version/17.4 Safari/605.1.15 (Applebot/0.1)', Visitor::BOT],
        'facebookexternalhit' => ['facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)', Visitor::BOT],
        'Twitterbot' => ['Twitterbot/1.0', Visitor::BOT],
        'LinkedInBot' => ['LinkedInBot/1.0 (compatible; Mozilla/5.0; Apache-HttpClient +http://www.linkedin.com)', Visitor::BOT],
        'Slackbot' => ['Slackbot-LinkExpanding 1.0 (+https://api.slack.com/robots)', Visitor::BOT],
        'Discordbot' => ['Mozilla/5.0 (compatible; Discordbot/2.0; +https://discordapp.com)', Visitor::BOT],
        'AhrefsBot' => ['Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)', Visitor::BOT],
        'SemrushBot' => ['Mozilla/5.0 (compatible; SemrushBot/7~bl; +http://www.semrush.com/bot.html)', Visitor::BOT],
        'MJ12bot' => ['Mozilla/5.0 (compatible; MJ12bot/v1.4.8; http://mj12bot.com/)', Visitor::BOT],
        'DotBot' => ['Mozilla/5.0 (compatible; DotBot/1.2; +https://opensiteexplorer.org/dotbot)', Visitor::BOT],
        'PetalBot' => ['Mozilla/5.0 (Linux; Android 7.0;) Mobile Safari/537.36 (compatible; PetalBot;+https://webmaster.petalsearch.com/site/petalbot)', Visitor::BOT],
        'GPTBot' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; GPTBot/1.1; +https://openai.com/gptbot', Visitor::BOT],
        'ClaudeBot' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ClaudeBot/1.0; +claudebot@anthropic.com)', Visitor::BOT],
        'CCBot' => ['CCBot/2.0 (https://commoncrawl.org/faq/)', Visitor::BOT],
        'Bytespider' => ['Mozilla/5.0 (Linux; Android 5.0) AppleWebKit/537.36 (KHTML, like Gecko) Mobile Safari/537.36 (compatible; Bytespider; spider-feedback@bytedance.com)', Visitor::BOT],
        'UptimeRobot' => ['Mozilla/5.0 (compatible; UptimeRobot/2.0; http://www.uptimerobot.com/)', Visitor::BOT],
        'Pingdom' => ['Pingdom.com_bot_version_1.4_(http://www.pingdom.com/)', Visitor::BOT],
        'StatusCake' => ['Mozilla/5.0 (compatible; StatusCake)', Visitor::BOT],
        'generic crawler' => ['AcmeCrawler/2.0', Visitor::BOT],
        'generic scraper' => ['my-scraper 1.0', Visitor::BOT],
        'whole word bot' => ['Acme bot', Visitor::BOT],
        'curl' => ['curl/8.5.0', Visitor::POSSIBLE_BOT],
        'wget' => ['Wget/1.21.4', Visitor::POSSIBLE_BOT],
        'python-requests' => ['python-requests/2.31.0', Visitor::POSSIBLE_BOT],
        'python-urllib' => ['Python-urllib/3.11', Visitor::POSSIBLE_BOT],
        'aiohttp' => ['Python/3.11 aiohttp/3.9.1', Visitor::POSSIBLE_BOT],
        'Go-http-client' => ['Go-http-client/2.0', Visitor::POSSIBLE_BOT],
        'Java' => ['Java/17.0.2', Visitor::POSSIBLE_BOT],
        'okhttp' => ['okhttp/4.12.0', Visitor::POSSIBLE_BOT],
        'node-fetch' => ['node-fetch/1.0 (+https://github.com/bitinn/node-fetch)', Visitor::POSSIBLE_BOT],
        'axios' => ['axios/1.6.2', Visitor::POSSIBLE_BOT],
        'libwww-perl' => ['libwww-perl/6.67', Visitor::POSSIBLE_BOT],
        'PostmanRuntime' => ['PostmanRuntime/7.36.0', Visitor::POSSIBLE_BOT],
        'Scrapy' => ['Scrapy/2.11.0 (+https://scrapy.org)', Visitor::POSSIBLE_BOT],
        'HeadlessChrome' => ['Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/129.0.0.0 Safari/537.36', Visitor::POSSIBLE_BOT],
        'PhantomJS' => ['Mozilla/5.0 (Unknown; Linux x86_64) AppleWebKit/538.1 (KHTML, like Gecko) PhantomJS/2.1.1 Safari/538.1', Visitor::POSSIBLE_BOT],
        'Puppeteer' => ['Mozilla/5.0 Puppeteer/22.0', Visitor::POSSIBLE_BOT],
        'Playwright' => ['Mozilla/5.0 Playwright/1.41', Visitor::POSSIBLE_BOT],
        'empty' => ['', Visitor::BOT],
        'blank' => ['   ', Visitor::BOT],
    ]);

    it('treats a missing user agent as a bot', function() {
        expect(VisitorClassifier::classify(Source::WEB, false, null, VISITOR_TEST_HEADERS))
            ->toBe(['verdict' => Visitor::BOT, 'reasons' => ['No user agent']]);
    });

    it('flags a browser user agent with no Accept-Language header', function() {
        $result = VisitorClassifier::classify(Source::WEB, false, VISITOR_TEST_CHROME, ['accept' => 'text/html']);

        expect($result)->toBe(['verdict' => Visitor::POSSIBLE_BOT, 'reasons' => ['No Accept-Language header']]);
    });

    it('flags a browser user agent with no Accept header', function() {
        $result = VisitorClassifier::classify(Source::WEB, false, VISITOR_TEST_CHROME, ['accept-language' => 'en']);

        expect($result)->toBe(['verdict' => Visitor::POSSIBLE_BOT, 'reasons' => ['No Accept header']]);
    });

    it('lists both missing headers as separate reasons', function() {
        $result = VisitorClassifier::classify(Source::WEB, false, VISITOR_TEST_CHROME, []);

        expect($result['verdict'])->toBe(Visitor::POSSIBLE_BOT)
            ->and($result['reasons'])->toBe(['No Accept-Language header', 'No Accept header']);
    });

    it('matches header names whatever their case', function() {
        $result = VisitorClassifier::classify(Source::WEB, false, VISITOR_TEST_CHROME, ['Accept' => '*/*', 'ACCEPT-LANGUAGE' => 'en']);

        expect($result)->toBe(['verdict' => Visitor::LIKELY_HUMAN, 'reasons' => []]);
    });

    it('skips the header rules when the headers are unknown', function() {
        expect(VisitorClassifier::classify(Source::WEB, false, VISITOR_TEST_CHROME, null))
            ->toBe(['verdict' => Visitor::LIKELY_HUMAN, 'reasons' => []]);
    });

    it('does not apply the header rules to a non-browser user agent', function() {
        $result = VisitorClassifier::classify(Source::WEB, false, 'curl/8.5.0', []);

        expect($result['reasons'])->toBe(['User agent is an HTTP library or command-line tool: curl']);
    });

    it('never calls a signed-in user a bot', function() {
        $result = VisitorClassifier::classify(Source::WEB, true, 'Mozilla/5.0 (compatible; Googlebot/2.1)', []);

        expect($result)->toBe(['verdict' => Visitor::USER, 'reasons' => []]);
    });

    it('classifies a signed-in user with no user agent as a user', function() {
        expect(VisitorClassifier::classify(Source::WEB, true, null, null)['verdict'])->toBe(Visitor::USER);
    });

    it('classifies every non-web source as system', function(string $source) {
        expect(VisitorClassifier::classify($source, false, null, null))
            ->toBe(['verdict' => Visitor::SYSTEM, 'reasons' => []]);
    })->with([Source::CONSOLE, Source::QUEUE, Source::LOG]);

    it('classifies a non-web source as system even for a signed-in user', function() {
        expect(VisitorClassifier::classify(Source::QUEUE, true, 'curl/8', [])['verdict'])->toBe(Visitor::SYSTEM);
    });

    it('names the crawler in the reason', function() {
        $result = VisitorClassifier::classify(Source::WEB, false, 'Mozilla/5.0 (compatible; Googlebot/2.1)', VISITOR_TEST_HEADERS);

        expect($result['reasons'])->toBe(['User agent names a crawler: Googlebot']);
    });

    it('explains a generic crawler match', function() {
        $result = VisitorClassifier::classify(Source::WEB, false, 'AcmeCrawler/2.0', VISITOR_TEST_HEADERS);

        expect($result['reasons'])->toBe(['User agent looks like a crawler']);
    });

    it('names the headless browser in the reason', function() {
        $result = VisitorClassifier::classify(Source::WEB, false, 'Mozilla/5.0 HeadlessChrome/129.0', VISITOR_TEST_HEADERS);

        expect($result['reasons'])->toBe(['Headless browser: HeadlessChrome']);
    });

    it('reports a crawler token only, not the weaker rules that also match', function() {
        $result = VisitorClassifier::classify(Source::WEB, false, 'Mozilla/5.0 (compatible; Googlebot/2.1)', []);

        expect($result['verdict'])->toBe(Visitor::BOT)
            ->and($result['reasons'])->toBe(['User agent names a crawler: Googlebot']);
    });

    it('handles a long garbage user agent', function() {
        $ua = str_repeat("\x00\xFFab bo", 400);
        $result = VisitorClassifier::classify(Source::WEB, false, $ua, []);

        expect(strlen($ua))->toBeGreaterThan(2000)
            ->and($result['verdict'])->toBeIn([Visitor::LIKELY_HUMAN, Visitor::POSSIBLE_BOT, Visitor::BOT]);
    });

    it('returns for a 100000 character user agent', function() {
        $ua = 'Mozilla/5.0 ' . str_repeat('bo bot-x spid ', 7500);
        $result = VisitorClassifier::classify(Source::WEB, false, $ua, VISITOR_TEST_HEADERS);

        expect(strlen($ua))->toBeGreaterThan(100000)
            ->and($result['verdict'])->toBeIn([Visitor::LIKELY_HUMAN, Visitor::POSSIBLE_BOT, Visitor::BOT]);
    });

    it('treats a long user agent with no markers as human', function() {
        $result = VisitorClassifier::classify(Source::WEB, false, str_repeat('x', 2000), null);

        expect($result['verdict'])->toBe(Visitor::LIKELY_HUMAN);
    });

    it('groups verdicts into people and bots', function() {
        expect(Visitor::PEOPLE)->toBe([Visitor::USER, Visitor::LIKELY_HUMAN])
            ->and(Visitor::BOTS)->toBe([Visitor::BOT, Visitor::POSSIBLE_BOT]);
    });
});
