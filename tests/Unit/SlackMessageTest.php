<?php

use johnhenry\hiccupcore\AlertFacts;
use johnhenry\hiccupcore\AlertMessage;
use johnhenry\hiccupcore\SlackMessage;

/**
 * Builds the facts of a new web error, with any of them replaced.
 *
 * @param array<string, mixed> $overrides Constructor arguments by name.
 * @return AlertFacts
 */
function slackMessageTestFacts(array $overrides = []): AlertFacts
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
        'actionUrls' => [
            'resolve' => 'https://a.test/admin/hiccup/errors/9/confirm?do=resolve',
            'snooze24' => 'https://a.test/admin/hiccup/errors/9/confirm?do=snooze&hours=24',
            'snooze168' => 'https://a.test/admin/hiccup/errors/9/confirm?do=snooze&hours=168',
            'view' => 'https://a.test/admin/hiccup/errors/9',
            'settings' => 'https://a.test/admin/hiccup/settings#hc-settings-alerts',
        ],
        'heading' => 'Connect exception',
        'installation' => 'Acme',
        'source' => 'web',
        'statusCode' => 500,
        'raisedIn' => null,
        'firstSeen' => new DateTimeImmutable('2026-12-13 14:05:00', new DateTimeZone('UTC')),
        'now' => new DateTimeImmutable('2026-12-13 15:00:00', new DateTimeZone('UTC')),
    ], $overrides));
}

/**
 * Returns every string in a payload, depth first.
 *
 * @param array<mixed> $payload The payload.
 * @return string[]
 */
function slackMessageTestStrings(array $payload): array
{
    $strings = [];

    array_walk_recursive($payload, function($value) use (&$strings) {
        if (is_string($value)) {
            $strings[] = $value;
        }
    });

    return $strings;
}

/**
 * Returns the payload's blocks of one type.
 *
 * @param array<string, mixed> $payload The payload.
 * @param string $type The block type.
 * @return array<int, array<string, mixed>>
 */
function slackMessageTestBlocks(array $payload, string $type): array
{
    return array_values(array_filter($payload['blocks'], fn(array $block) => $block['type'] === $type));
}

describe('Webhook URLs', function() {
    it('accepts a Slack incoming webhook address', function(string $url) {
        expect(SlackMessage::isWebhookUrl($url))->toBeTrue();
    })->with([
        'https://hooks.slack.com/services/T00000000/B00000000/XXXXXXXXXXXXXXXXXXXXXXXX',
        'https://hooks.slack.com/services/TABC123/BDEF456/abcDEF123ghiJKL456mnoPQR',
    ]);

    it('refuses any other address', function(string $url) {
        expect(SlackMessage::isWebhookUrl($url))->toBeFalse();
    })->with([
        'empty' => '',
        'plain http' => 'http://hooks.slack.com/services/T0/B0/X0',
        'another host' => 'https://hooks.example.com/services/T0/B0/X0',
        'a lookalike suffix' => 'https://hooks.slack.com.example.com/services/T0/B0/X0',
        'a lookalike prefix' => 'https://evilhooks.slack.com/services/T0/B0/X0',
        'a subdomain' => 'https://a.hooks.slack.com/services/T0/B0/X0',
        'an IPv4 literal' => 'https://10.0.0.1/services/T0/B0/X0',
        'an IPv6 literal' => 'https://[::1]/services/T0/B0/X0',
        'user info' => 'https://hooks.slack.com@169.254.169.254/services/T0/B0/X0',
        'user info before the host' => 'https://user:pass@hooks.slack.com/services/T0/B0/X0',
        'a port' => 'https://hooks.slack.com:8443/services/T0/B0/X0',
        'a backslash' => 'https://hooks.slack.com\\@evil.test/services/T0/B0/X0',
        'a query' => 'https://hooks.slack.com/services/T0/B0/X0?redirect=https://evil.test',
        'a fragment' => 'https://hooks.slack.com/services/T0/B0/X0#x',
        'a trailing line break' => "https://hooks.slack.com/services/T0/B0/X0\n",
        'a dot segment' => 'https://hooks.slack.com/services/../../api/T0/B0',
        'another path' => 'https://hooks.slack.com/triggers/T0/B0/X0',
        'a missing segment' => 'https://hooks.slack.com/services/T0/B0',
        'an extra segment' => 'https://hooks.slack.com/services/T0/B0/X0/Y0',
        'upper case scheme' => 'HTTPS://hooks.slack.com/services/T0/B0/X0',
        'no scheme' => 'hooks.slack.com/services/T0/B0/X0',
        'leading space' => ' https://hooks.slack.com/services/T0/B0/X0',
        'an environment reference' => '$SLACK_WEBHOOK_URL',
        'an upper case host' => 'https://HOOKS.SLACK.COM/services/T0/B0/X0',
        'a trailing dot on the host' => 'https://hooks.slack.com./services/T0/B0/X0',
        'an encoded @ after the host' => 'https://hooks.slack.com%40evil.test/services/T0/B0/X0',
        'an encoded @ in the path' => 'https://hooks.slack.com/services/T0%40evil.test/B0/X0',
        'an encoded slash in the path' => 'https://hooks.slack.com/services/T0%2F..%2F..%2Fapi/B0/X0',
        'a punycode lookalike host' => 'https://hooks.xn--slck-5qa.com/services/T0/B0/X0',
        'a Unicode lookalike host' => 'https://hooks.slаck.com/services/T0/B0/X0',
    ]);
});

describe('The payload', function() {
    it('carries the subject as the notification text, the brand line as the header, and the kind and headline', function() {
        $payload = SlackMessage::payload(slackMessageTestFacts());

        expect($payload['text'])->toBe('[Acme · production] New error: Connect exception')
            ->and($payload['unfurl_links'])->toBeFalse()
            ->and($payload['unfurl_media'])->toBeFalse()
            ->and($payload['blocks'][0])->toBe([
                'type' => 'header',
                'text' => ['type' => 'plain_text', 'text' => 'Hiccup · Acme · production', 'emoji' => false],
            ])
            ->and($payload['blocks'][1])->toBe([
                'type' => 'section',
                'text' => ['type' => 'mrkdwn', 'text' => "New error\n*Connect exception*", 'verbatim' => true],
            ]);
    });

    it('lists the full class and location as plain text, and the facts the email lists', function() {
        $payload = SlackMessage::payload(slackMessageTestFacts());
        $context = slackMessageTestBlocks($payload, 'context')[0];
        $fields = slackMessageTestBlocks($payload, 'section')[1]['fields'];

        expect(array_column($context['elements'], 'text'))->toBe([
            'GuzzleHttp\\Exception\\ConnectException',
            'vendor/guzzlehttp/guzzle/src/Handler/CurlFactory.php:275',
        ])
            ->and(array_unique(array_column($context['elements'], 'type')))->toBe(['plain_text'])
            ->and(array_column($fields, 'text'))->toBe([
                "*Source*\nWeb request, status 500",
                "*Raised in*\nSite code",
                "*First seen*\n13 Dec 2026, 14:05 UTC",
                "*Recorded impact*\n7 occurrences · 3 signed-in users",
            ]);
    });

    it('links to the error, its resolve and snooze confirmation pages, and the alert settings', function() {
        $payload = SlackMessage::payload(slackMessageTestFacts());
        $buttons = slackMessageTestBlocks($payload, 'actions')[0]['elements'];
        $footer = end($payload['blocks']);

        expect(array_map(fn(array $button) => [$button['text']['text'], $button['url'], $button['style'] ?? null], $buttons))->toBe([
            ['View error in Craft', 'https://a.test/admin/hiccup/errors/9', 'primary'],
            ['Resolve', 'https://a.test/admin/hiccup/errors/9/confirm?do=resolve', null],
            ['Snooze 24 hours', 'https://a.test/admin/hiccup/errors/9/confirm?do=snooze&hours=24', null],
            ['Snooze 7 days', 'https://a.test/admin/hiccup/errors/9/confirm?do=snooze&hours=168', null],
        ])
            ->and(array_column($buttons, 'action_id'))->toHaveCount(4)
            ->and(array_unique(array_column($buttons, 'action_id')))->toHaveCount(4)
            ->and($footer['type'])->toBe('context')
            ->and(array_column($footer['elements'], 'text'))->toBe([
                SlackMessage::PRIVACY_NOTE,
                'Sent by Hiccup. <https://a.test/admin/hiccup/settings#hc-settings-alerts|Manage alerts>',
            ]);
    });

    it('builds from the same parts as the email, so the two say the same thing', function(array $overrides) {
        $facts = slackMessageTestFacts($overrides);
        $parts = AlertMessage::parts($facts);
        $strings = implode("\n", slackMessageTestStrings(SlackMessage::payload($facts)));

        expect($strings)->toContain($parts['tag'])
            ->toContain($parts['headline'])
            ->toContain($parts['primary'][1]);

        foreach ($parts['details'] as $detail) {
            expect($strings)->toContain($detail);
        }

        foreach ($parts['facts'] as [$label, $value]) {
            expect($strings)->toContain("*$label*\n$value");
        }

        foreach ($parts['secondary'] as $url) {
            expect($strings)->toContain($url);
        }
    })->with([
        'new web' => [[]],
        'console' => [['source' => 'console', 'statusCode' => null, 'raisedIn' => 'Module: sync', 'userCount' => 0]],
        'log' => [['class' => 'log:blitz', 'heading' => 'Logged error: blitz', 'file' => '', 'line' => 0, 'source' => 'log', 'statusCode' => null]],
        'reopened' => [[
            'reopened' => true,
            'resolvedAt' => new DateTimeImmutable('2026-12-10 09:00:00', new DateTimeZone('UTC')),
            'backSince' => new DateTimeImmutable('2026-12-13 13:40:00', new DateTimeZone('UTC')),
        ]],
    ]);

    it('names the site when it differs from the installation', function() {
        $payload = SlackMessage::payload(slackMessageTestFacts(['siteName' => 'Acme Ireland', 'installation' => 'Acme Group']));

        expect($payload['text'])->toBe('[Acme Group · production] New error on Acme Ireland: Connect exception')
            ->and(array_column(slackMessageTestBlocks($payload, 'context')[0]['elements'], 'text'))->toContain('Site: Acme Ireland');
    });

    it('says when a reopened error was resolved', function() {
        $payload = SlackMessage::payload(slackMessageTestFacts([
            'reopened' => true,
            'resolvedAt' => new DateTimeImmutable('2026-12-10 09:00:00', new DateTimeZone('UTC')),
            'backSince' => new DateTimeImmutable('2026-12-13 13:40:00', new DateTimeZone('UTC')),
        ]));

        expect($payload['text'])->toBe('[Acme · production] Reopened error: Connect exception')
            ->and($payload['blocks'][1]['text']['text'])->toBe("Reopened: it was resolved 3 days ago\n*Connect exception*");
    });

    it('escapes Slack control characters, so a name can never become a mention or a link', function() {
        $payload = SlackMessage::payload(slackMessageTestFacts([
            'siteName' => 'Shop <!channel> & <https://evil.test|click>',
            'installation' => 'Acme <!here>',
            'heading' => 'Bad <@U123> heading',
        ]));
        $formatted = [];

        array_walk_recursive($payload, function($value, $key) use (&$formatted) {
            if ($key === 'text' && is_string($value)) {
                $formatted[] = $value;
            }
        });

        $mrkdwn = [$payload['text'], $payload['blocks'][1]['text']['text'], ...array_column(slackMessageTestBlocks($payload, 'section')[1]['fields'], 'text')];

        foreach ($mrkdwn as $text) {
            expect($text)->not->toContain('<!')
                ->not->toContain('<@')
                ->not->toContain('<https://evil');
        }

        expect($payload['text'])->toContain('&lt;!here&gt;')
            ->and($payload['blocks'][1]['text']['text'])->toContain('Bad &lt;@U123&gt; heading')
            ->and($payload['blocks'][0]['text']['type'])->toBe('plain_text')
            ->and(implode("\n", $formatted))->toContain('Shop <!channel> & <https://evil.test|click>');
    });

    // Slack reads <!…>, <@…> and <http…> in formatted text as mentions and
    // links, so the settings link the footer adds is the only one allowed.
    it('leaves no mention or link in any formatted text but the settings link', function(array $overrides) {
        $poison = '<!channel> <!here> <@U123> <https://evil.test|click> <http://evil.test>';
        $payload = SlackMessage::payload(slackMessageTestFacts($overrides + [
            'siteName' => "Shop $poison",
            'installation' => "Acme $poison",
            'environment' => "production $poison",
            'heading' => "Heading $poison",
            'class' => "App\\Bad$poison",
            'file' => "src/$poison.php",
            'raisedIn' => "Plugin $poison",
        ]));
        $settingsLink = '<https://a.test/admin/hiccup/settings#hc-settings-alerts|Manage alerts>';
        $formatted = [$payload['text']];
        $walk = function(array $node) use (&$walk, &$formatted): void {
            if (($node['type'] ?? null) === 'mrkdwn' && is_string($node['text'] ?? null)) {
                $formatted[] = $node['text'];
            }

            foreach ($node as $child) {
                if (is_array($child)) {
                    $walk($child);
                }
            }
        };
        $walk($payload);

        expect(count($formatted))->toBeGreaterThan(5);

        foreach ($formatted as $text) {
            $rest = str_replace($settingsLink, '', $text);

            expect($rest)->not->toContain('<!')
                ->not->toContain('<@')
                ->not->toContain('<http');
        }

        expect(implode("\n", $formatted))->toContain($settingsLink);
    })->with([
        'new' => [[]],
        'reopened' => [[
            'reopened' => true,
            'resolvedAt' => new DateTimeImmutable('2026-12-10 09:00:00', new DateTimeZone('UTC')),
            'backSince' => new DateTimeImmutable('2026-12-13 13:40:00', new DateTimeZone('UTC')),
        ]],
    ]);

    it('cuts a long header to the 150 characters Slack takes', function() {
        $payload = SlackMessage::payload(slackMessageTestFacts(['installation' => str_repeat('Long name ', 30)]));

        expect(mb_strlen($payload['blocks'][0]['text']['text']))->toBe(150)
            ->and($payload['blocks'][0]['text']['text'])->toEndWith('…');
    });

    it('encodes as JSON', function() {
        expect(json_encode(SlackMessage::payload(slackMessageTestFacts()), JSON_THROW_ON_ERROR))->toBeString();
    });
});

describe('A test message', function() {
    it('says alerts reach the channel, names no error, and links to the inbox only', function() {
        $payload = SlackMessage::payload(AlertFacts::test('Acme', 'Acme', 'production', 0, 45, [
            'view' => 'https://a.test/admin/hiccup',
            'settings' => 'https://a.test/admin/hiccup/settings#hc-settings-alerts',
        ]));
        $strings = implode("\n", slackMessageTestStrings($payload));
        $buttons = slackMessageTestBlocks($payload, 'actions')[0]['elements'];

        expect($payload['text'])->toBe('[Acme · production] Hiccup test alert')
            ->and($payload['blocks'][0]['text']['text'])->toBe('Hiccup · Acme · production')
            ->and($payload['blocks'][1]['text']['text'])->toBe('*' . SlackMessage::TEST_HEADLINE . "*\n" . AlertMessage::TEST_NOTE)
            ->and(array_column(slackMessageTestBlocks($payload, 'section')[1]['fields'], 'text'))->toBe([
                "*Cooldown*\n45 minutes",
            ])
            ->and(array_map(fn(array $button) => $button['url'], $buttons))->toBe(['https://a.test/admin/hiccup'])
            ->and($strings)->not->toContain('Recipients')
            ->not->toContain('address')
            ->not->toContain('confirm')
            ->not->toContain(SlackMessage::PRIVACY_NOTE)
            ->toContain('Sent by Hiccup as a test.');
    });
});
