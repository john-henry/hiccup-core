<?php

use johnhenry\hiccupcore\AlertFacts;
use johnhenry\hiccupcore\AlertMessage;
use johnhenry\hiccupcore\RecordResult;

/**
 * Builds the five action URLs of error 9.
 *
 * @return array<string, string>
 */
function alertMessageTestUrls(): array
{
    return [
        'resolve' => 'https://a.test/admin/hiccup/errors/9/confirm?do=resolve',
        'snooze24' => 'https://a.test/admin/hiccup/errors/9/confirm?do=snooze&hours=24',
        'snooze168' => 'https://a.test/admin/hiccup/errors/9/confirm?do=snooze&hours=168',
        'view' => 'https://a.test/admin/hiccup/errors/9',
        'settings' => 'https://a.test/admin/hiccup/settings#hc-settings-alerts',
    ];
}

/**
 * Returns a UTC time.
 *
 * @param string $time The time, as `Y-m-d H:i:s`.
 * @return DateTimeImmutable
 */
function alertMessageTestAt(string $time): DateTimeImmutable
{
    return new DateTimeImmutable($time, new DateTimeZone('UTC'));
}

/**
 * Builds the facts of a new web error, with any of them replaced.
 *
 * @param array<string, mixed> $overrides Constructor arguments by name.
 * @return AlertFacts
 */
function alertMessageTestFacts(array $overrides = []): AlertFacts
{
    return new AlertFacts(...array_merge([
        'siteName' => 'Acme',
        'class' => 'GuzzleHttp\\Exception\\ConnectException',
        'file' => 'vendor/guzzlehttp/guzzle/src/Handler/CurlFactory.php',
        'line' => 275,
        'count' => 7,
        'userCount' => 3,
        'environment' => 'production',
        'reopened' => false,
        'actionUrls' => alertMessageTestUrls(),
        'heading' => 'Connect exception',
        'installation' => 'Acme',
        'source' => 'web',
        'statusCode' => 500,
        'raisedIn' => null,
        'firstSeen' => alertMessageTestAt('2026-12-13 14:05:00'),
        'now' => alertMessageTestAt('2026-12-13 15:00:00'),
    ], $overrides));
}

/**
 * Builds the facts of a test alert to two addresses with a 60 minute cooldown.
 *
 * @return AlertFacts
 */
function alertMessageTestTestFacts(): AlertFacts
{
    return AlertFacts::test('Acme', 'Acme', 'production', 2, 60, [
        'view' => 'https://a.test/admin/hiccup',
        'settings' => 'https://a.test/admin/hiccup/settings#hc-settings-alerts',
    ]);
}

/**
 * Builds the facts of one named fixture.
 *
 * @param string $name The fixture.
 * @return AlertFacts
 */
function alertMessageTestFixture(string $name): AlertFacts
{
    return match ($name) {
        'test' => alertMessageTestTestFacts(),
        'new web' => alertMessageTestFacts(),
        'new console' => alertMessageTestFacts([
            'class' => 'craft\\errors\\MigrationException',
            'heading' => 'Migration exception',
            'file' => 'modules/sync/console/SyncController.php',
            'line' => 40,
            'count' => 1,
            'userCount' => 0,
            'source' => 'console',
            'statusCode' => null,
            'raisedIn' => 'Module: sync',
        ]),
        'new queue' => alertMessageTestFacts([
            'class' => 'app\\jobs\\WebhookFailed',
            'heading' => 'Webhook failed',
            'file' => 'modules/jobs/DeliverWebhook.php',
            'line' => 61,
            'count' => 3,
            'userCount' => 2,
            'source' => 'queue',
            'statusCode' => null,
            'raisedIn' => 'Commerce 5.7.10',
        ]),
        'new log' => alertMessageTestFacts([
            'class' => 'log:blitz',
            'heading' => 'Logged error: blitz',
            'file' => '',
            'line' => 0,
            'count' => 2,
            'userCount' => 1,
            'source' => 'log',
            'statusCode' => null,
            'raisedIn' => 'Blitz 5.3.0',
        ]),
        'reopened' => alertMessageTestFacts([
            'class' => 'craft\\errors\\InvalidFieldException',
            'heading' => 'Invalid field exception',
            'file' => 'modules/sitemodule/src/services/Reviews.php',
            'line' => 88,
            'count' => 12,
            'userCount' => 4,
            'reopened' => true,
            'resolvedAt' => alertMessageTestAt('2026-12-10 09:00:00'),
            'backSince' => alertMessageTestAt('2026-12-13 13:40:00'),
        ]),
        'many users' => alertMessageTestFacts([
            'class' => 'App\\Checkout\\PaymentFailed',
            'heading' => 'Payment failed',
            'file' => 'modules/shop/Checkout.php',
            'line' => 212,
            'count' => 12345,
            'userCount' => 1234,
            'statusCode' => 502,
        ]),
        'zero users' => alertMessageTestFacts([
            'class' => 'Twig\\Error\\RuntimeError',
            'heading' => 'Runtime error',
            'file' => 'templates/_shop/cart.twig',
            'line' => 14,
            'count' => 1,
            'userCount' => 0,
        ]),
        'bots-only' => alertMessageTestFacts([
            'class' => 'yii\\base\\InvalidArgumentException',
            'heading' => 'Invalid argument exception',
            'file' => 'modules/feeds/FeedController.php',
            'line' => 33,
            'count' => 40,
            'userCount' => 0,
            'raisedIn' => 'Module: feeds',
        ]),
        'long class' => alertMessageTestFacts([
            'class' => 'App\\Integrations\\Warehouse\\Fulfilment\\Carriers\\RegionalCourierNetwork\\Adapters\\Legacy\\Soap\\ConsignmentLabelGenerationFailedException',
            'heading' => 'Consignment label generation failed exception',
            'file' => 'modules/integrations/src/warehouse/fulfilment/carriers/regional-courier-network/adapters/legacy/soap/ConsignmentLabelGenerator.php',
            'line' => 1187,
            'count' => 2,
            'userCount' => 0,
        ]),
        'multisite' => alertMessageTestFacts([
            'siteName' => 'Acme Ireland',
            'installation' => 'Acme Group',
        ]),
        'long site name' => alertMessageTestFacts([
            'siteName' => 'The Cork and Kerry Regional Heritage, Walking Trails and Tourism Information Website',
            'installation' => 'The Cork and Kerry Regional Heritage, Walking Trails and Tourism Information Website',
            'environment' => 'staging',
        ]),
    };
}

/**
 * Returns the plain-text lines of an error alert for error 9, from its head and facts.
 *
 * @param string $brand The installation and environment.
 * @param string $tag The tag.
 * @param string $headline The headline.
 * @param string[] $details The class and location lines.
 * @param array<int, array{0: string, 1: string}> $facts The fact rows.
 * @return string[]
 */
function alertMessageTestErrorText(string $brand, string $tag, string $headline, array $details, array $facts): array
{
    return [
        'Hiccup · ' . $brand,
        '',
        $tag,
        $headline,
        ...$details,
        '',
        ...array_map(fn(array $fact) => "$fact[0]: $fact[1]", $facts),
        '',
        'View error in Craft:',
        'https://a.test/admin/hiccup/errors/9',
        'Resolve:',
        'https://a.test/admin/hiccup/errors/9/confirm?do=resolve',
        'Snooze 24 hours:',
        'https://a.test/admin/hiccup/errors/9/confirm?do=snooze&hours=24',
        'Snooze 7 days:',
        'https://a.test/admin/hiccup/errors/9/confirm?do=snooze&hours=168',
        '',
        'Exception messages, request details and stack traces are not included in email notifications.',
        'Sent by Hiccup.',
        'Manage alerts:',
        'https://a.test/admin/hiccup/settings#hc-settings-alerts',
    ];
}

/**
 * Loads the HTML body into an XPath.
 *
 * @param string $html The HTML body.
 * @return DOMXPath
 */
function alertMessageTestXpath(string $html): DOMXPath
{
    $document = new DOMDocument();
    libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="utf-8"?>' . $html);
    libxml_clear_errors();

    return new DOMXPath($document);
}

/**
 * Returns the text of every element in the HTML body that matches an XPath query, with whitespace collapsed.
 *
 * @param string $html The HTML body.
 * @param string $query The XPath query.
 * @return string[]
 */
function alertMessageTestText(string $html, string $query): array
{
    $texts = [];

    foreach (alertMessageTestXpath($html)->query($query) as $node) {
        $texts[] = trim(preg_replace('/\s+/u', ' ', $node->textContent));
    }

    return $texts;
}

/**
 * Returns the fact rows of the HTML body as label and value pairs.
 *
 * @param string $html The HTML body.
 * @return array<int, array{0: string, 1: string}>
 */
function alertMessageTestHtmlFacts(string $html): array
{
    return array_map(null, alertMessageTestText($html, '//th[@class="hc-fact-label"]'), alertMessageTestText($html, '//td[@class="hc-fact-value"]'));
}

/**
 * Returns the relative luminance of a #rrggbb colour, as WCAG 2.2 defines it.
 *
 * @param string $hex The colour.
 * @return float
 */
function alertMessageTestLuminance(string $hex): float
{
    $channels = array_map(function(string $pair): float {
        $c = hexdec($pair) / 255;

        return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    }, str_split(ltrim($hex, '#'), 2));

    return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
}

/**
 * Returns every text colour in the HTML body with the background it sits on and their contrast ratio.
 *
 * The background is the nearest one set on the element or an ancestor, by
 * `background-color` or `bgcolor`. The hidden preview text is left out.
 *
 * @param string $html The HTML body.
 * @return array<int, array{color: string, background: string, ratio: float}>
 */
function alertMessageTestContrasts(string $html): array
{
    $pairs = [];

    foreach (alertMessageTestXpath($html)->query('//body//*[contains(@style, ";color:") or starts-with(@style, "color:")][not(ancestor-or-self::*[@class="hc-preheader"])]') as $node) {
        preg_match('/(?:^|;)color:(#[0-9a-f]{6})/i', $node->getAttribute('style'), $color);
        $background = null;

        for ($el = $node; $el instanceof DOMElement && $background === null; $el = $el->parentNode) {
            if (preg_match('/background-color:(#[0-9a-f]{6})/i', $el->getAttribute('style'), $match) === 1) {
                $background = $match[1];
            } elseif ($el->hasAttribute('bgcolor')) {
                $background = $el->getAttribute('bgcolor');
            }
        }

        $l1 = alertMessageTestLuminance($color[1]);
        $l2 = alertMessageTestLuminance((string)$background);
        $pairs[strtolower($color[1] . ' on ' . $background)] = [
            'color' => strtolower($color[1]),
            'background' => strtolower((string)$background),
            'ratio' => round((max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05), 2),
        ];
    }

    return array_values($pairs);
}

const ALERT_MESSAGE_TEST_FIXTURES = [
    'test', 'new web', 'new console', 'new queue', 'new log', 'reopened',
    'many users', 'zero users', 'bots-only', 'long class', 'multisite', 'long site name',
];

describe('Fixtures', function() {
    it('writes the subject, preheader, tag, headline, details and facts of each fixture, in the HTML too', function(string $name, string $subject, string $preheader, string $tag, string $headline, array $details, array $facts) {
        $message = AlertMessage::compose(alertMessageTestFixture($name));
        $html = $message['html'];

        expect($message['subject'])->toBe($subject)
            ->and($message['preheader'])->toBe($preheader)
            ->and(alertMessageTestText($html, '//title'))->toBe([$subject])
            ->and(alertMessageTestText($html, '//p[@class="hc-tag"]'))->toBe([$tag])
            ->and(alertMessageTestText($html, '//h1[@class="hc-headline"]'))->toBe([$headline])
            ->and(alertMessageTestText($html, '//p[@class="hc-detail"]'))->toBe($details)
            ->and(alertMessageTestHtmlFacts($html))->toBe($facts)
            ->and(alertMessageTestXpath($html)->query('//div[@class="hc-preheader"]')->item(0)?->textContent)->toStartWith($preheader . "\u{034F}\u{200C}\u{00A0}");
    })->with([
        'test' => ['test', '[Acme · production] Hiccup test alert', 'Alerts reach this address. No error happened.', 'Test alert', 'Alerts are reaching this address', [], [
            ['Installation', 'Acme'], ['Environment', 'production'], ['Recipients', '2 addresses'], ['Cooldown', '60 minutes'],
        ]],
        'new web' => ['new web', '[Acme · production] New error: Connect exception', 'Connect exception · Web request, status 500 · Site code', 'New error', 'Connect exception', [
            'GuzzleHttp\\Exception\\ConnectException', 'vendor/guzzlehttp/guzzle/src/Handler/CurlFactory.php:275',
        ], [
            ['Source', 'Web request, status 500'], ['Raised in', 'Site code'], ['First seen', '13 Dec 2026, 14:05 UTC'], ['Recorded impact', '7 occurrences · 3 signed-in users'],
        ]],
        'new console' => ['new console', '[Acme · production] New error: Migration exception', 'Migration exception · Console command · Module: sync', 'New error', 'Migration exception', [
            'craft\\errors\\MigrationException', 'modules/sync/console/SyncController.php:40',
        ], [
            ['Source', 'Console command'], ['Raised in', 'Module: sync'], ['First seen', '13 Dec 2026, 14:05 UTC'],
        ]],
        'new queue' => ['new queue', '[Acme · production] New error: Webhook failed', 'Webhook failed · Queue job · Commerce 5.7.10', 'New error', 'Webhook failed', [
            'app\\jobs\\WebhookFailed', 'modules/jobs/DeliverWebhook.php:61',
        ], [
            ['Source', 'Queue job'], ['Raised in', 'Commerce 5.7.10'], ['First seen', '13 Dec 2026, 14:05 UTC'], ['Recorded impact', '3 occurrences'],
        ]],
        'new log' => ['new log', '[Acme · production] New error: Logged error (blitz)', 'Logged error: blitz · Log message · Blitz 5.3.0', 'New error', 'Logged error: blitz', [], [
            ['Source', 'Log message'], ['Raised in', 'Blitz 5.3.0'], ['First seen', '13 Dec 2026, 14:05 UTC'], ['Recorded impact', '2 occurrences'],
        ]],
        'reopened' => ['reopened', '[Acme · production] Reopened error: Invalid field exception', 'Invalid field exception · resolved 3 days ago · 12 occurrences in total', 'Reopened: it was resolved 3 days ago', 'Invalid field exception', [
            'craft\\errors\\InvalidFieldException', 'modules/sitemodule/src/services/Reviews.php:88',
        ], [
            ['Source', 'Web request, status 500'], ['Raised in', 'Site code'], ['Back since', '13 Dec 2026, 13:40 UTC'], ['In total', '12 occurrences · 4 signed-in users'],
        ]],
        'many users' => ['many users', '[Acme · production] New error: Payment failed', 'Payment failed · Web request, status 502 · Site code', 'New error', 'Payment failed', [
            'App\\Checkout\\PaymentFailed', 'modules/shop/Checkout.php:212',
        ], [
            ['Source', 'Web request, status 502'], ['Raised in', 'Site code'], ['First seen', '13 Dec 2026, 14:05 UTC'], ['Recorded impact', '12,345 occurrences · 1,234 signed-in users'],
        ]],
        'zero users' => ['zero users', '[Acme · production] New error: Runtime error', 'Runtime error · Web request, status 500 · Site code', 'New error', 'Runtime error', [
            'Twig\\Error\\RuntimeError', 'templates/_shop/cart.twig:14',
        ], [
            ['Source', 'Web request, status 500'], ['Raised in', 'Site code'], ['First seen', '13 Dec 2026, 14:05 UTC'],
        ]],
        'bots-only' => ['bots-only', '[Acme · production] New error: Invalid argument exception', 'Invalid argument exception · Web request, status 500 · Module: feeds', 'New error', 'Invalid argument exception', [
            'yii\\base\\InvalidArgumentException', 'modules/feeds/FeedController.php:33',
        ], [
            ['Source', 'Web request, status 500'], ['Raised in', 'Module: feeds'], ['First seen', '13 Dec 2026, 14:05 UTC'], ['Recorded impact', '40 occurrences · no signed-in users'],
        ]],
        'long class' => ['long class', '[Acme · production] New error: Consignment label generation failed exception', 'Consignment label generation failed exception · Web request, status 500 · Site code', 'New error', 'Consignment label generation failed exception', [
            'App\\Integrations\\Warehouse\\Fulfilment\\Carriers\\RegionalCourierNetwork\\Adapters\\Legacy\\Soap\\ConsignmentLabelGenerationFailedException',
            'modules/integrations/src/warehouse/fulfilment/carriers/regional-courier-network/adapters/legacy/soap/ConsignmentLabelGenerator.php:1187',
        ], [
            ['Source', 'Web request, status 500'], ['Raised in', 'Site code'], ['First seen', '13 Dec 2026, 14:05 UTC'], ['Recorded impact', '2 occurrences · no signed-in users'],
        ]],
        'multisite' => ['multisite', '[Acme Group · production] New error on Acme Ireland: Connect exception', 'Connect exception · Web request, status 500 · Site code', 'New error', 'Connect exception', [
            'GuzzleHttp\\Exception\\ConnectException', 'vendor/guzzlehttp/guzzle/src/Handler/CurlFactory.php:275',
        ], [
            ['Source', 'Web request, status 500'], ['Raised in', 'Site code'], ['First seen', '13 Dec 2026, 14:05 UTC'], ['Recorded impact', '7 occurrences · 3 signed-in users'],
        ]],
        'long site name' => ['long site name', '[The Cork and Kerry Regional Heritage, Walking Trails and Tourism Information Website · staging] New error: Connect exception', 'Connect exception · Web request, status 500 · Site code', 'New error', 'Connect exception', [
            'GuzzleHttp\\Exception\\ConnectException', 'vendor/guzzlehttp/guzzle/src/Handler/CurlFactory.php:275',
        ], [
            ['Source', 'Web request, status 500'], ['Raised in', 'Site code'], ['First seen', '13 Dec 2026, 14:05 UTC'], ['Recorded impact', '7 occurrences · 3 signed-in users'],
        ]],
    ]);

    it('writes the plain text of each fixture line for line', function(string $name, array $lines) {
        expect(explode("\n", AlertMessage::compose(alertMessageTestFixture($name))['body']))->toBe($lines);
    })->with([
        'test' => ['test', [
            'Hiccup · Acme · production',
            '',
            'Test alert',
            'Alerts are reaching this address',
            'This test was sent from the Hiccup settings. No error happened, and nothing in the inbox changed.',
            '',
            'Installation: Acme',
            'Environment: production',
            'Recipients: 2 addresses',
            'Cooldown: 60 minutes',
            '',
            'Open Hiccup:',
            'https://a.test/admin/hiccup',
            '',
            'Sent by Hiccup as a test.',
            'Manage alerts:',
            'https://a.test/admin/hiccup/settings#hc-settings-alerts',
        ]],
        'new web' => ['new web', [
            'Hiccup · Acme · production',
            '',
            'New error',
            'Connect exception',
            'GuzzleHttp\\Exception\\ConnectException',
            'vendor/guzzlehttp/guzzle/src/Handler/CurlFactory.php:275',
            '',
            'Source: Web request, status 500',
            'Raised in: Site code',
            'First seen: 13 Dec 2026, 14:05 UTC',
            'Recorded impact: 7 occurrences · 3 signed-in users',
            '',
            'View error in Craft:',
            'https://a.test/admin/hiccup/errors/9',
            'Resolve:',
            'https://a.test/admin/hiccup/errors/9/confirm?do=resolve',
            'Snooze 24 hours:',
            'https://a.test/admin/hiccup/errors/9/confirm?do=snooze&hours=24',
            'Snooze 7 days:',
            'https://a.test/admin/hiccup/errors/9/confirm?do=snooze&hours=168',
            '',
            'Exception messages, request details and stack traces are not included in email notifications.',
            'Sent by Hiccup.',
            'Manage alerts:',
            'https://a.test/admin/hiccup/settings#hc-settings-alerts',
        ]],
        'new console' => ['new console', alertMessageTestErrorText('Acme · production', 'New error', 'Migration exception', [
            'craft\\errors\\MigrationException', 'modules/sync/console/SyncController.php:40',
        ], [['Source', 'Console command'], ['Raised in', 'Module: sync'], ['First seen', '13 Dec 2026, 14:05 UTC']])],
        'new queue' => ['new queue', alertMessageTestErrorText('Acme · production', 'New error', 'Webhook failed', [
            'app\\jobs\\WebhookFailed', 'modules/jobs/DeliverWebhook.php:61',
        ], [['Source', 'Queue job'], ['Raised in', 'Commerce 5.7.10'], ['First seen', '13 Dec 2026, 14:05 UTC'], ['Recorded impact', '3 occurrences']])],
        'new log' => ['new log', alertMessageTestErrorText('Acme · production', 'New error', 'Logged error: blitz', [], [
            ['Source', 'Log message'], ['Raised in', 'Blitz 5.3.0'], ['First seen', '13 Dec 2026, 14:05 UTC'], ['Recorded impact', '2 occurrences'],
        ])],
        'reopened' => ['reopened', [
            'Hiccup · Acme · production',
            '',
            'Reopened: it was resolved 3 days ago',
            'Invalid field exception',
            'craft\\errors\\InvalidFieldException',
            'modules/sitemodule/src/services/Reviews.php:88',
            '',
            'Source: Web request, status 500',
            'Raised in: Site code',
            'Back since: 13 Dec 2026, 13:40 UTC',
            'In total: 12 occurrences · 4 signed-in users',
            '',
            'View error in Craft:',
            'https://a.test/admin/hiccup/errors/9',
            'Resolve:',
            'https://a.test/admin/hiccup/errors/9/confirm?do=resolve',
            'Snooze 24 hours:',
            'https://a.test/admin/hiccup/errors/9/confirm?do=snooze&hours=24',
            'Snooze 7 days:',
            'https://a.test/admin/hiccup/errors/9/confirm?do=snooze&hours=168',
            '',
            'Exception messages, request details and stack traces are not included in email notifications.',
            'Sent by Hiccup.',
            'Manage alerts:',
            'https://a.test/admin/hiccup/settings#hc-settings-alerts',
        ]],
        'many users' => ['many users', alertMessageTestErrorText('Acme · production', 'New error', 'Payment failed', [
            'App\\Checkout\\PaymentFailed', 'modules/shop/Checkout.php:212',
        ], [['Source', 'Web request, status 502'], ['Raised in', 'Site code'], ['First seen', '13 Dec 2026, 14:05 UTC'], ['Recorded impact', '12,345 occurrences · 1,234 signed-in users']])],
        'zero users' => ['zero users', alertMessageTestErrorText('Acme · production', 'New error', 'Runtime error', [
            'Twig\\Error\\RuntimeError', 'templates/_shop/cart.twig:14',
        ], [['Source', 'Web request, status 500'], ['Raised in', 'Site code'], ['First seen', '13 Dec 2026, 14:05 UTC']])],
        'bots-only' => ['bots-only', alertMessageTestErrorText('Acme · production', 'New error', 'Invalid argument exception', [
            'yii\\base\\InvalidArgumentException', 'modules/feeds/FeedController.php:33',
        ], [['Source', 'Web request, status 500'], ['Raised in', 'Module: feeds'], ['First seen', '13 Dec 2026, 14:05 UTC'], ['Recorded impact', '40 occurrences · no signed-in users']])],
        'long class' => ['long class', alertMessageTestErrorText('Acme · production', 'New error', 'Consignment label generation failed exception', [
            'App\\Integrations\\Warehouse\\Fulfilment\\Carriers\\RegionalCourierNetwork\\Adapters\\Legacy\\Soap\\ConsignmentLabelGenerationFailedException',
            'modules/integrations/src/warehouse/fulfilment/carriers/regional-courier-network/adapters/legacy/soap/ConsignmentLabelGenerator.php:1187',
        ], [['Source', 'Web request, status 500'], ['Raised in', 'Site code'], ['First seen', '13 Dec 2026, 14:05 UTC'], ['Recorded impact', '2 occurrences · no signed-in users']])],
        'multisite' => ['multisite', alertMessageTestErrorText('Acme Group · production', 'New error', 'Connect exception', [
            'GuzzleHttp\\Exception\\ConnectException', 'vendor/guzzlehttp/guzzle/src/Handler/CurlFactory.php:275',
        ], [['Source', 'Web request, status 500'], ['Raised in', 'Site code'], ['First seen', '13 Dec 2026, 14:05 UTC'], ['Recorded impact', '7 occurrences · 3 signed-in users']])],
        'long site name' => ['long site name', alertMessageTestErrorText('The Cork and Kerry Regional Heritage, Walking Trails and Tourism Information Website · staging', 'New error', 'Connect exception', [
            'GuzzleHttp\\Exception\\ConnectException', 'vendor/guzzlehttp/guzzle/src/Handler/CurlFactory.php:275',
        ], [['Source', 'Web request, status 500'], ['Raised in', 'Site code'], ['First seen', '13 Dec 2026, 14:05 UTC'], ['Recorded impact', '7 occurrences · 3 signed-in users']])],
    ]);

    it('puts the installation and the environment pill in the brand row, apart from the site in the subject', function() {
        $html = AlertMessage::compose(alertMessageTestFixture('multisite'))['html'];

        expect(alertMessageTestText($html, '//td[@class="hc-brand"]'))->toBe(['Hiccup'])
            ->and(alertMessageTestText($html, '//td[@class="hc-installation"]'))->toBe(['Acme Group'])
            ->and(alertMessageTestText($html, '//td[@class="hc-environment"]'))->toBe(['production']);
    });

    it('tints the environment pill muted red for a production name and grey for any other, keeping the name as given', function(string $environment, string $background, string $text) {
        $html = AlertMessage::compose(alertMessageTestFacts(['environment' => $environment]))['html'];
        $pill = alertMessageTestXpath($html)->query('//td[@class="hc-environment"]');

        expect($pill->length)->toBe(1)
            ->and(trim($pill->item(0)->textContent))->toBe($environment)
            ->and($pill->item(0)->getAttribute('bgcolor'))->toBe($background)
            ->and($pill->item(0)->getAttribute('style'))->toContain("background-color:$background;")->toContain("color:$text;");
    })->with([
        'production' => ['production', '#fbe9e7', '#8a1c1c'],
        'Production' => ['Production', '#fbe9e7', '#8a1c1c'],
        'prod' => ['prod', '#fbe9e7', '#8a1c1c'],
        'live' => ['live', '#fbe9e7', '#8a1c1c'],
        'production-eu' => ['production-eu', '#fbe9e7', '#8a1c1c'],
        'dev' => ['dev', '#eceff2', '#3e4c59'],
        'staging' => ['staging', '#eceff2', '#3e4c59'],
        'custom' => ['customer-acceptance', '#eceff2', '#3e4c59'],
        'preproduction' => ['preproduction', '#eceff2', '#3e4c59'],
        'productions' => ['productions', '#eceff2', '#3e4c59'],
    ]);

    it('keeps the pill in a table of its own, so a wrapped installation name cannot stretch it, and on one line', function() {
        $xpath = alertMessageTestXpath(AlertMessage::compose(alertMessageTestFixture('long site name'))['html']);
        $cell = $xpath->query('//td[@class="hc-environment-cell"]')->item(0);

        expect($cell)->toBeInstanceOf(DOMElement::class)
            ->and($cell->getAttribute('valign'))->toBe('top')
            ->and($xpath->query('table/tr/td[@class="hc-environment"][@nowrap]', $cell)->length)->toBe(1);
    });

    it('leaves out the pill and the empty name when there is no environment', function() {
        $message = AlertMessage::compose(alertMessageTestFacts(['environment' => ' ']));

        expect(alertMessageTestXpath($message['html'])->query('//td[starts-with(@class, "hc-environment")]')->length)->toBe(0)
            ->and($message['subject'])->toBe('[Acme] New error: Connect exception')
            ->and(explode("\n", $message['body'])[0])->toBe('Hiccup · Acme');
    });

    it('colours the band and the tag by kind, with the kind always in words', function(string $name, string $band, string $text) {
        $html = AlertMessage::compose(alertMessageTestFixture($name))['html'];

        expect($html)->toContain('class="hc-band" bgcolor="' . $band . '" style="padding:18px 20px;background-color:' . $band . ';"')
            ->and($html)->toMatch('~<p class="hc-tag" style="[^"]*color:' . $text . ';">[^<]+</p>~');
    })->with([
        'new' => ['new web', '#fdf0ef', '#8a1c1c'],
        'reopened' => ['reopened', '#fdf6e7', '#7a4b00'],
        'test' => ['test', '#edf7ee', '#1d5f30'],
    ]);

    it('keeps every text colour at 4.5:1 or more against the background it sits on, in every fixture', function(string $name) {
        $contrasts = alertMessageTestContrasts(AlertMessage::compose(alertMessageTestFixture($name))['html']);

        expect($contrasts)->not->toBeEmpty();

        foreach ($contrasts as $pair) {
            expect($pair['ratio'])->toBeGreaterThanOrEqual(4.5, "{$pair['color']} on {$pair['background']}");
        }
    })->with(ALERT_MESSAGE_TEST_FIXTURES);
});

describe('Test alert', function() {
    it('names no class, file or count, even when the facts were given some', function() {
        $given = new AlertFacts('Acme', 'App\\Boom', 'templates/_test.twig', 7, 41, 6, 'production', false, ['view' => 'https://a.test/admin/hiccup'], true, 'Boom');

        foreach ([AlertMessage::compose($given), AlertMessage::compose(alertMessageTestTestFacts())] as $message) {
            $everything = implode("\n", $message);

            expect($everything)->not->toContain('Boom')
                ->not->toContain('_test.twig')
                ->not->toContain('Exception')
                ->not->toContain('occurrence')
                ->not->toContain('signed-in')
                ->not->toContain(AlertMessage::IMPACT_LABEL)
                ->not->toContain('First seen')
                ->not->toContain('Raised in')
                ->not->toContain('Source');
        }
    });

    it('links to the inbox only, with Open Hiccup as its one button', function() {
        $html = AlertMessage::compose(alertMessageTestTestFacts())['html'];

        expect($html)->not->toContain('Resolve')
            ->and($html)->not->toContain('Snooze')
            ->and($html)->not->toContain('confirm')
            ->and(alertMessageTestText($html, '//a[@class="hc-button"]'))->toBe(['Open Hiccup'])
            ->and(alertMessageTestText($html, '//a/@href'))->toBe(['https://a.test/admin/hiccup', 'https://a.test/admin/hiccup/settings#hc-settings-alerts']);
    });

    it('counts one address and no cooldown in words', function() {
        $message = AlertMessage::compose(AlertFacts::test('Acme', 'Acme', 'dev', 1, 0, ['view' => 'https://a.test/admin/hiccup']));

        expect(alertMessageTestHtmlFacts($message['html']))->toBe([
            ['Installation', 'Acme'], ['Environment', 'dev'], ['Recipients', '1 address'], ['Cooldown', 'None'],
        ]);
    });

    it('needs only the inbox link, and still checks it', function() {
        expect(fn() => AlertFacts::test('Acme', 'Acme', 'dev', 1, 60, ['view' => 'javascript:alert(1)']))
            ->toThrow(InvalidArgumentException::class, 'view')
            ->and(fn() => AlertFacts::test('Acme', 'Acme', 'dev', 1, 60, ['view' => 'https://a.test/admin/hiccup', 'settings' => 'javascript:alert(1)']))
            ->toThrow(InvalidArgumentException::class, 'settings')
            ->and(fn() => new AlertFacts('Acme', 'Exception', 'a.php', 1, 1, 0, 'dev', false, ['view' => 'https://a.test/admin/hiccup']))
            ->toThrow(InvalidArgumentException::class, 'resolve');
    });
});

describe('Reopened', function() {
    it('says how long ago it was resolved in the largest whole unit', function(string $resolvedAt, string $ago) {
        $message = AlertMessage::compose(alertMessageTestFacts([
            'reopened' => true,
            'resolvedAt' => alertMessageTestAt($resolvedAt),
            'backSince' => alertMessageTestAt('2026-12-13 14:59:00'),
        ]));

        expect(alertMessageTestText($message['html'], '//p[@class="hc-tag"]'))->toBe(["Reopened: it was resolved $ago"])
            ->and($message['preheader'])->toBe("Connect exception · resolved $ago · 7 occurrences in total");
    })->with([
        'seconds' => ['2026-12-13 14:59:30', 'under a minute ago'],
        'a minute' => ['2026-12-13 14:59:00', '1 minute ago'],
        'minutes' => ['2026-12-13 14:15:00', '45 minutes ago'],
        'an hour' => ['2026-12-13 13:30:00', '1 hour ago'],
        'hours' => ['2026-12-12 16:00:00', '23 hours ago'],
        'a day' => ['2026-12-12 15:00:00', '1 day ago'],
        'days' => ['2026-11-14 15:00:00', '29 days ago'],
        'a month' => ['2026-10-30 15:00:00', '1 month ago'],
        'a year' => ['2025-11-20 15:00:00', '1 year ago'],
        'in the future' => ['2026-12-13 16:00:00', 'under a minute ago'],
    ]);

    it('drops the resolve time when it came back from a snooze, and the back-since row when that is unknown', function() {
        $message = AlertMessage::compose(alertMessageTestFacts(['reopened' => true, 'count' => 12, 'userCount' => 0]));

        expect(alertMessageTestText($message['html'], '//p[@class="hc-tag"]'))->toBe(['Reopened'])
            ->and($message['preheader'])->toBe('Connect exception · 12 occurrences in total')
            ->and(alertMessageTestHtmlFacts($message['html']))->toBe([
                ['Source', 'Web request, status 500'], ['Raised in', 'Site code'], ['In total', '12 occurrences · no signed-in users'],
            ]);
    });

    it('gives the mix of sources for a reopened error caught in more than one, and the one source otherwise', function() {
        $mixed = AlertMessage::compose(alertMessageTestFacts(['reopened' => true, 'count' => 12, 'userCount' => 0, 'sourceCounts' => ['console' => 4, 'web' => 8]]));
        $single = AlertMessage::compose(alertMessageTestFacts(['reopened' => true, 'count' => 12, 'userCount' => 0, 'sourceCounts' => ['web' => 12]]));

        expect(alertMessageTestHtmlFacts($mixed['html'])[0])->toBe(['Source', 'Web 8 · Console 4, last status 500'])
            ->and($mixed['body'])->toContain('Source: Web 8 · Console 4, last status 500')
            ->and(alertMessageTestHtmlFacts($single['html'])[0])->toBe(['Source', 'Web request, status 500']);
    });

    it('omits users from the total of an error with no request', function() {
        $message = AlertMessage::compose(alertMessageTestFacts(['reopened' => true, 'source' => 'queue', 'statusCode' => null, 'userCount' => 5]));

        expect(alertMessageTestHtmlFacts($message['html'])[2])->toBe(['In total', '7 occurrences']);
    });
});

describe('Facts', function() {
    it('shows the recorded impact only after a repeat or a signed-in user', function(string $source, int $count, int $users, ?string $impact) {
        $facts = alertMessageTestHtmlFacts(AlertMessage::compose(alertMessageTestFacts([
            'source' => $source,
            'statusCode' => $source === 'web' ? 500 : null,
            'count' => $count,
            'userCount' => $users,
        ]))['html']);

        expect(array_values(array_filter($facts, fn(array $fact) => $fact[0] === 'Recorded impact')))->toBe($impact === null ? [] : [['Recorded impact', $impact]]);
    })->with([
        'web, once, nobody' => ['web', 1, 0, null],
        'web, once, one user' => ['web', 1, 1, '1 occurrence · 1 signed-in user'],
        'web, twice, nobody' => ['web', 2, 0, '2 occurrences · no signed-in users'],
        'console, once, a user' => ['console', 1, 1, null],
        'console, twice' => ['console', 2, 1, '2 occurrences'],
    ]);

    it('writes a web error without a status code as a web request', function() {
        expect(alertMessageTestHtmlFacts(AlertMessage::compose(alertMessageTestFacts(['statusCode' => null]))['html'])[0])
            ->toBe(['Source', 'Web request']);
    });

    it('writes the first-seen time in UTC whatever zone it was given in', function() {
        $facts = alertMessageTestHtmlFacts(AlertMessage::compose(alertMessageTestFacts([
            'firstSeen' => new DateTimeImmutable('2026-12-13 09:05:00', new DateTimeZone('America/New_York')),
        ]))['html']);

        expect($facts[2])->toBe(['First seen', '13 Dec 2026, 14:05 UTC']);
    });

    it('heads with the short class, and shows an un-namespaced class once, when no heading is given', function() {
        $namespaced = AlertMessage::compose(alertMessageTestFacts(['heading' => null]));
        $bare = AlertMessage::compose(alertMessageTestFacts(['heading' => null, 'class' => 'Exception', 'file' => 'src/Boot.php', 'line' => 3]));
        $log = AlertMessage::compose(alertMessageTestFacts(['heading' => null, 'class' => 'log:blitz', 'file' => '', 'source' => 'log', 'statusCode' => null]));

        expect(alertMessageTestText($namespaced['html'], '//h1'))->toBe(['ConnectException'])
            ->and(alertMessageTestText($bare['html'], '//h1 | //p[@class="hc-detail"]'))->toBe(['Exception', 'src/Boot.php:3'])
            ->and(alertMessageTestText($log['html'], '//h1 | //p[@class="hc-detail"]'))->toBe(['Logged error: blitz']);
    });

    it('writes a source it does not know as a web request, so the alert still goes out', function() {
        $facts = alertMessageTestFacts(['source' => 'cron', 'userCount' => 3]);
        $message = AlertMessage::compose($facts);

        expect($facts->source)->toBe('web')
            ->and(alertMessageTestHtmlFacts($message['html']))->toBe([
                ['Source', 'Web request, status 500'], ['Raised in', 'Site code'], ['First seen', '13 Dec 2026, 14:05 UTC'], ['Recorded impact', '7 occurrences · 3 signed-in users'],
            ])
            ->and(alertMessageTestText($message['html'], '//p[@class="hc-privacy"]'))->toBe([AlertMessage::PRIVACY_NOTE])
            ->and($message['body'])->not->toContain('cron');
    });
});

describe('HTML', function() {
    it('is fluid up to 560px, with a fixed-width centred table for Outlook, no images and nothing loaded from elsewhere', function() {
        $html = AlertMessage::compose(alertMessageTestFacts())['html'];

        expect($html)->toContain('style="width:100%;max-width:560px;')
            ->toContain('<!--[if mso]><table role="presentation" width="560" align="center" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->')
            ->not->toContain('<img')
            ->not->toContain('<link')
            ->not->toContain('<script')
            ->not->toContain('<style')
            ->not->toContain('url(')
            ->not->toMatch('~(?:src|background)="~');
    });

    it('declares the language and a light-only colour scheme, and asks clients not to reformat it or link dates and numbers', function() {
        $html = AlertMessage::compose(alertMessageTestFacts())['html'];

        expect($html)->toContain('<html lang="en">')
            ->toContain('<meta name="color-scheme" content="light only">')
            ->toContain('<meta name="supported-color-schemes" content="light">')
            ->toContain('<meta name="x-apple-disable-message-reformatting">')
            ->toContain('<meta name="format-detection" content="telephone=no, date=no, address=no, email=no, url=no">');
    });

    it('gives every cell that holds text its own background, by attribute and by style', function(string $name) {
        $xpath = alertMessageTestXpath(AlertMessage::compose(alertMessageTestFixture($name))['html']);
        $texts = $xpath->query('//body//*[contains(@style, ";color:") or starts-with(@style, "color:")][not(ancestor-or-self::*[@class="hc-preheader"])]');

        expect($texts->length)->toBeGreaterThan(0);

        foreach ($texts as $node) {
            $cell = $xpath->query('ancestor-or-self::*[self::td or self::th][1]', $node)->item(0);

            expect($cell)->toBeInstanceOf(DOMElement::class)
                ->and($cell->getAttribute('bgcolor'))->not->toBe('', $node->getAttribute('class') . ' has a cell without bgcolor')
                ->and($cell->getAttribute('style'))->toContain('background-color:' . $cell->getAttribute('bgcolor') . ';');
        }
    })->with(ALERT_MESSAGE_TEST_FIXTURES);

    it('fixes the fact label column at 96px for clients that ignore the style width', function() {
        $labels = alertMessageTestXpath(AlertMessage::compose(alertMessageTestFacts())['html'])->query('//th[@class="hc-fact-label"]');

        expect($labels->length)->toBe(4);

        foreach ($labels as $label) {
            expect($label->getAttribute('width'))->toBe('96')
                ->and($label->getAttribute('style'))->toContain('width:96px;');
        }
    });

    it('hides the preheader from view and from Outlook', function() {
        $html = AlertMessage::compose(alertMessageTestFacts())['html'];

        expect($html)->toMatch('~<body[^>]*><div class="hc-preheader" style="display:none;max-height:0;max-width:0;overflow:hidden;mso-hide:all;[^"]*">Connect exception · Web request, status 500 · Site code&#847;&zwnj;&nbsp;~');
    });

    it('makes the error link the full-width primary button, padded for Outlook too, with resolve and snooze as text links under it', function() {
        $html = AlertMessage::compose(alertMessageTestFacts())['html'];

        expect($html)->toMatch('~<td align="center" bgcolor="#1f5fbf" style="mso-padding-alt:12px 16px;mso-line-height-rule:exactly;line-height:20px;[^"]*"><a class="hc-button" href="https://a\.test/admin/hiccup/errors/9" style="[^"]*display:block;padding:12px 16px;[^"]*color:#ffffff;[^"]*">View error in Craft</a>~')
            ->and(alertMessageTestText($html, '//a[@class="hc-link"]'))->toBe(['Resolve', 'Snooze 24 hours', 'Snooze 7 days'])
            ->and(substr_count($html, '</a>&nbsp;&middot; <a class="hc-link"'))->toBe(2)
            ->and($html)->toMatch('~<tr><td class="hc-links" align="center" bgcolor="#ffffff" style="[^"]*padding-top:12px;[^"]*"><a class="hc-link"~')
            ->and($html)->not->toMatch('~class="hc-link"[^>]*margin~')
            ->and($html)->toContain('href="https://a.test/admin/hiccup/errors/9/confirm?do=resolve"')
            ->toContain('href="https://a.test/admin/hiccup/errors/9/confirm?do=snooze&amp;hours=24"')
            ->toContain('href="https://a.test/admin/hiccup/errors/9/confirm?do=snooze&amp;hours=168"');
    });

    it('breaks the class and location only after a separator, keeping the line number whole', function() {
        $html = AlertMessage::compose(alertMessageTestFacts())['html'];

        expect($html)->toContain('>GuzzleHttp\<wbr>Exception\<wbr>ConnectException</p>')
            ->and($html)->toContain('>vendor/<wbr>guzzlehttp/<wbr>guzzle/<wbr>src/<wbr>Handler/<wbr>CurlFactory.php:275</p>')
            ->and($html)->toContain('overflow-wrap:break-word;')
            ->and($html)->not->toContain('break-all')
            ->and($html)->not->toContain('overflow-wrap:anywhere');
    });

    it('lets a long headline, installation name or fact break inside a word that would not fit, so the card does not widen', function() {
        $xpath = alertMessageTestXpath(AlertMessage::compose(alertMessageTestFacts())['html']);

        foreach (['//td[@class="hc-installation"]', '//h1[@class="hc-headline"]', '//td[@class="hc-fact-value"]'] as $query) {
            expect($xpath->query($query)->length)->toBeGreaterThan(0);

            foreach ($xpath->query($query) as $node) {
                expect($node->getAttribute('style'))->toContain('word-break:break-word;');
            }
        }
    });

    it('ends with the privacy line and a footer that links to the alert settings, or stops at the sentence without the link', function(string $source) {
        $privacy = 'Exception messages, request details and stack traces are not included in email notifications.';
        $with = AlertMessage::compose(alertMessageTestFacts(['source' => $source, 'statusCode' => null]));
        $urls = alertMessageTestUrls();
        unset($urls['settings']);
        $without = AlertMessage::compose(alertMessageTestFacts(['source' => $source, 'statusCode' => null, 'actionUrls' => $urls]));

        expect(alertMessageTestText($with['html'], '//td[@class="hc-footer"]/p'))->toBe([$privacy, 'Sent by Hiccup. Manage alerts'])
            ->and($with['html'])->toContain('<a href="https://a.test/admin/hiccup/settings#hc-settings-alerts"')
            ->and(alertMessageTestText($without['html'], '//td[@class="hc-footer"]/p'))->toBe([$privacy, 'Sent by Hiccup.'])
            ->and($without['html'])->not->toContain('Manage alerts')
            ->and(array_slice(explode("\n", $without['body']), -3))->toBe(['', $privacy, 'Sent by Hiccup.']);
    })->with(['web', 'log', 'console', 'queue']);

    it('escapes every value in the HTML body', function() {
        $html = AlertMessage::compose(alertMessageTestFacts([
            'siteName' => '<b>Acme</b>',
            'installation' => '<u>Group</u>',
            'class' => 'App\\<i>Boom',
            'heading' => '<em>Boom</em>',
            'file' => 'a"<.php',
            'environment' => '<dev>',
            'raisedIn' => '<s>Plugin</s>',
        ]))['html'];

        expect($html)->not->toContain('<b>Acme')
            ->not->toContain('<u>Group')
            ->not->toContain('<i>Boom')
            ->not->toContain('<em>Boom')
            ->not->toContain('<dev>')
            ->not->toContain('<s>Plugin')
            ->not->toContain('a"<.php')
            ->toContain('&lt;b&gt;Acme')
            ->toContain('&lt;u&gt;Group')
            ->toContain('&lt;i&gt;Boom')
            ->toContain('a&quot;&lt;.php');
    });
});

describe('Subject', function() {
    it('opens with the installation and environment, then the kind and the headline, naming the site only when it is not the installation', function(array $overrides, string $subject) {
        expect(AlertMessage::compose(alertMessageTestFacts($overrides))['subject'])->toBe($subject);
    })->with([
        'one site' => [[], '[Acme · production] New error: Connect exception'],
        'custom environment' => [['environment' => 'customer-acceptance'], '[Acme · customer-acceptance] New error: Connect exception'],
        'another site' => [['siteName' => 'Acme Ireland', 'installation' => 'Acme Group'], '[Acme Group · production] New error on Acme Ireland: Connect exception'],
        'no installation name' => [['siteName' => 'Acme Ireland', 'installation' => ''], '[Acme Ireland · production] New error: Connect exception'],
        'nothing to bracket' => [['siteName' => '', 'installation' => '', 'environment' => ''], 'New error: Connect exception'],
        'reopened on another site' => [['siteName' => 'Acme Ireland', 'installation' => 'Acme Group', 'reopened' => true], '[Acme Group · production] Reopened error on Acme Ireland: Connect exception'],
        'log without a category' => [['class' => 'log:', 'heading' => null, 'file' => '', 'source' => 'log', 'statusCode' => null], '[Acme · production] New error: Logged error'],
        'no heading' => [['heading' => null], '[Acme · production] New error: ConnectException'],
    ]);

    it('opens a test alert the same way', function() {
        expect(AlertMessage::compose(AlertFacts::test('Craft 5', 'Craft 5', 'dev', 1, 60, ['view' => 'https://a.test/admin/hiccup']))['subject'])
            ->toBe('[Craft 5 · dev] Hiccup test alert');
    });

    it('keeps the installation, environment and kind inside the first 45 characters of a typical subject', function() {
        $subject = AlertMessage::compose(alertMessageTestFacts(['installation' => 'Example website', 'siteName' => 'Example website', 'heading' => 'Twig runtime error']))['subject'];

        expect($subject)->toBe('[Example website · production] New error: Twig runtime error')
            ->and(mb_strpos($subject, 'New error'))->toBeLessThan(45);
    });
});

it('gives every channel the same words through parts()', function() {
    $facts = alertMessageTestFixture('multisite');
    $parts = AlertMessage::parts($facts);
    $message = AlertMessage::compose($facts);

    expect($parts['subject'])->toBe($message['subject'])
        ->and($parts['preheader'])->toBe($message['preheader'])
        ->and($parts['installation'])->toBe('Acme Group')
        ->and($parts['environment'])->toBe('production')
        ->and($parts['production'])->toBeTrue()
        ->and($parts['site'])->toBe('Acme Ireland')
        ->and($parts['headline'])->toBe('Connect exception')
        ->and($parts['facts'])->toBe(alertMessageTestHtmlFacts($message['html']))
        ->and($parts['privacy'])->toBe(AlertMessage::PRIVACY_NOTE)
        ->and(array_keys($parts['secondary']))->toBe(['Resolve', 'Snooze 24 hours', 'Snooze 7 days']);
});

it('strips line breaks from the subject', function() {
    expect(AlertMessage::compose(alertMessageTestFacts(['siteName' => "Ac\r\nme\nBcc: x"]))['subject'])->not->toContain("\r")->not->toContain("\n")
        ->and(AlertMessage::compose(alertMessageTestFacts(['environment' => "prod\r\nBcc: x", 'installation' => "Ac\nme"]))['subject'])->not->toContain("\r")->not->toContain("\n")
        ->and(AlertMessage::compose(AlertFacts::test("Ac\r\nme", "Ac\r\nme", "de\nv", 1, 60, ['view' => 'https://a.test/v']))['subject'])->not->toContain("\n")->not->toContain("\r");
});

it('carries no message, url, trace or user field', function() {
    $params = array_map(
        fn(ReflectionParameter $p) => $p->getName(),
        (new ReflectionClass(AlertFacts::class))->getConstructor()->getParameters(),
    );

    // The heading is written from the class alone, never the message.
    expect($params)->toBe([
        'siteName', 'class', 'file', 'line', 'count', 'userCount', 'environment', 'reopened', 'actionUrls', 'test', 'heading',
        'installation', 'source', 'statusCode', 'raisedIn', 'firstSeen', 'resolvedAt', 'backSince', 'recipientCount', 'cooldownMinutes', 'now',
        'sourceCounts',
    ]);
});

it('refuses an action URL that is missing or not absolute', function(array $urls) {
    new AlertFacts('Acme', 'Boom', 'a.php', 1, 1, 0, 'dev', false, $urls);
})->with([
    'missing key' => [['resolve' => 'https://a.test/r', 'snooze24' => 'https://a.test/s', 'snooze168' => 'https://a.test/t', 'settings' => 'https://a.test/c']],
    'relative' => [['resolve' => '/r', 'snooze24' => 'https://a.test/s', 'snooze168' => 'https://a.test/t', 'view' => 'https://a.test/v', 'settings' => 'https://a.test/c']],
    'script scheme' => [['resolve' => 'javascript:alert(1)', 'snooze24' => 'https://a.test/s', 'snooze168' => 'https://a.test/t', 'view' => 'https://a.test/v', 'settings' => 'https://a.test/c']],
    'script scheme settings' => [['resolve' => 'https://a.test/r', 'snooze24' => 'https://a.test/s', 'snooze168' => 'https://a.test/t', 'view' => 'https://a.test/v', 'settings' => 'javascript:alert(1)']],
])->throws(InvalidArgumentException::class);

it('takes a real alert without the settings link, and checks it when given', function() {
    $urls = alertMessageTestUrls();
    unset($urls['settings']);

    expect((new AlertFacts('Acme', 'Boom', 'a.php', 1, 1, 0, 'dev', false, $urls))->actionUrls)->not->toHaveKey('settings')
        ->and(fn() => new AlertFacts('Acme', 'Boom', 'a.php', 1, 1, 0, 'dev', false, [...$urls, 'settings' => '/admin/hiccup/settings']))
        ->toThrow(InvalidArgumentException::class, 'settings');
});

it('holds a record result', function() {
    $r = new RecordResult(4, true, false);

    expect($r->errorId)->toBe(4)->and($r->isNew)->toBeTrue()->and($r->reopened)->toBeFalse();
});
