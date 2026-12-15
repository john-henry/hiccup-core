<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

/**
 * Builds the Slack incoming webhook payload for an alert, from the same parts as the email.
 *
 * The payload is Block Kit: a header with the brand, installation and
 * environment, the kind of alert and the headline, the full class and the
 * location, the site when it differs from the installation, the facts, link
 * buttons into the control panel, and a footer saying what the message leaves
 * out. A `text` fallback, the email's subject, is what notifications show.
 * Every value comes from [[AlertMessage::parts()]], so Slack carries the same
 * facts as the email and no more: never the error message, anything from the
 * request or anything about a user.
 *
 * Values that came from the site go out as plain text wherever Slack allows
 * it, and with Slack's three control characters escaped where it doesn't, so
 * a class or site name can never turn into a mention or a link. Link
 * unfurling is off, so Slack doesn't fetch the control panel pages the
 * message links to.
 *
 * @author John Henry Donovan
 * @since 1.0.0
 */
final class SlackMessage
{
    // =========================================================================
    // Const Properties
    // =========================================================================

    /**
     * @var string The pattern a webhook URL must match: Slack's incoming webhook address, over https, and nothing else.
     *
     * The whole URL is matched, so another host, a port, user info, a query,
     * a fragment or a trailing line break is refused.
     */
    public const WEBHOOK_PATTERN = '~^https://hooks\.slack\.com/services/[A-Za-z0-9]+/[A-Za-z0-9]+/[A-Za-z0-9]+\z~';

    /**
     * @var string The headline of a test message.
     */
    public const TEST_HEADLINE = 'Alerts are reaching this channel';

    /**
     * @var string The footer line of an alert for an error, saying what it leaves out.
     */
    public const PRIVACY_NOTE = 'Exception messages, request details and stack traces are not included in Slack notifications.';

    /**
     * @var string[] The fact labels a test message leaves out: the installation and environment are already in its header.
     */
    private const TEST_OMITTED_LABELS = [AlertMessage::RECIPIENTS_LABEL, 'Installation', 'Environment'];

    /**
     * @var int The most characters Slack takes in a header block.
     */
    private const HEADER_MAX = 150;

    /**
     * @var int The most characters a text object is given here, under Slack's smallest limit for one.
     */
    private const TEXT_MAX = 2000;

    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * Returns whether a URL is a Slack incoming webhook address.
     *
     * @param string $url The URL.
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function isWebhookUrl(string $url): bool
    {
        return preg_match(self::WEBHOOK_PATTERN, $url) === 1;
    }

    /**
     * Returns the webhook payload for an alert, ready to encode as JSON.
     *
     * @param AlertFacts $f The facts to report.
     * @return array{text: string, blocks: array<int, array<string, mixed>>, unfurl_links: false, unfurl_media: false}
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function payload(AlertFacts $f): array
    {
        $m = AlertMessage::parts($f);
        $test = $m['kind'] === 'test';
        $brand = array_filter([AlertMessage::BRAND, $m['installation'], $m['environment']], fn(string $name) => $name !== '');
        $headline = $test ? self::TEST_HEADLINE : $m['headline'];
        $lead = ($test ? '' : self::_escape($m['tag']) . "\n") . '*' . self::_escape($headline) . '*';

        if ($m['note'] !== null) {
            $lead .= "\n" . self::_escape($m['note']);
        }

        $blocks = [
            ['type' => 'header', 'text' => self::_plain(implode(' · ', $brand), self::HEADER_MAX)],
            ['type' => 'section', 'text' => self::_mrkdwn($lead)],
        ];

        $context = array_map(fn(string $detail) => self::_plain($detail), $m['details']);

        if ($m['site'] !== null) {
            $context[] = self::_plain('Site: ' . $m['site']);
        }

        if ($context !== []) {
            $blocks[] = ['type' => 'context', 'elements' => $context];
        }

        $fields = [];

        foreach ($m['facts'] as [$label, $value]) {
            if ($test && in_array($label, self::TEST_OMITTED_LABELS, true)) {
                continue;
            }

            $fields[] = self::_mrkdwn('*' . self::_escape($label) . "*\n" . self::_escape($value));
        }

        if ($fields !== []) {
            $blocks[] = ['type' => 'section', 'fields' => $fields];
        }

        $blocks[] = ['type' => 'actions', 'elements' => self::_buttons($m['primary'], $m['secondary'])];

        $footer = $m['privacy'] !== null ? [self::_plain(self::PRIVACY_NOTE)] : [];

        $sentBy = self::_escape($m['sentBy']);

        if ($m['settingsUrl'] !== null) {
            $sentBy .= ' <' . self::_linkUrl($m['settingsUrl']) . '|' . AlertMessage::SETTINGS_LABEL . '>';
        }

        $footer[] = self::_mrkdwn($sentBy);
        $blocks[] = ['type' => 'context', 'elements' => $footer];

        return [
            'text' => self::_escape($m['subject']),
            'blocks' => $blocks,
            'unfurl_links' => false,
            'unfurl_media' => false,
        ];
    }

    // =========================================================================
    // Private Methods
    // =========================================================================

    /**
     * Returns the link buttons: the main link first, styled as primary, then the others.
     *
     * @param array{0: string, 1: string} $primary The main link's label and URL.
     * @param array<string, string> $secondary The other links, by label.
     * @return array<int, array<string, mixed>>
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _buttons(array $primary, array $secondary): array
    {
        $buttons = [[
            'type' => 'button',
            'text' => self::_plain($primary[0]),
            'url' => $primary[1],
            'action_id' => 'hiccup-link-0',
            'style' => 'primary',
        ]];

        foreach ($secondary as $label => $url) {
            $buttons[] = [
                'type' => 'button',
                'text' => self::_plain($label),
                'url' => $url,
                'action_id' => 'hiccup-link-' . count($buttons),
            ];
        }

        return $buttons;
    }

    /**
     * Cuts text to a number of characters, ending a cut one with an ellipsis.
     *
     * @param string $text The text.
     * @param int $max The most characters.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _cut(string $text, int $max): string
    {
        return mb_strlen($text) <= $max ? $text : mb_substr($text, 0, $max - 1) . '…';
    }

    /**
     * Escapes the three characters Slack reads as control characters in formatted text.
     *
     * @param string $value The raw value.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _escape(string $value): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $value);
    }

    /**
     * Returns a URL as it can sit inside a Slack link, where a bar would end the address.
     *
     * @param string $url The URL.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _linkUrl(string $url): string
    {
        return str_replace('|', '%7C', self::_escape($url));
    }

    /**
     * Returns a formatted text object.
     *
     * @param string $text The text, already escaped.
     * @return array{type: 'mrkdwn', text: string, verbatim: true}
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _mrkdwn(string $text): array
    {
        return ['type' => 'mrkdwn', 'text' => self::_cut($text, self::TEXT_MAX), 'verbatim' => true];
    }

    /**
     * Returns a plain text object, which Slack shows as given, with no formatting, mentions or emoji codes.
     *
     * @param string $text The raw text.
     * @param int $max The most characters it may hold.
     * @return array{type: 'plain_text', text: string, emoji: false}
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _plain(string $text, int $max = self::TEXT_MAX): array
    {
        return ['type' => 'plain_text', 'text' => self::_cut($text, $max), 'emoji' => false];
    }
}
