<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Composes the alert for a new or reopened error, or a test alert, as plain text and as HTML.
 *
 * Both parts run in the same order and use the same words: a brand line with
 * the installation and environment, a tag naming the kind of alert, the
 * headline written from the class with the full class and location under it,
 * a list of facts that depends on the kind and the source, a link to the
 * error with resolve and snooze links under it, and a footer saying what the
 * email leaves out and why it was sent. A test alert names no class, file or
 * count, and links to the inbox only. Neither part carries the error message,
 * anything from the request or anything about a user.
 *
 * [[parts()]] returns those facts as words before any layout, so every alert
 * channel says the same thing.
 *
 * @phpstan-type AlertParts array{kind: 'new'|'reopened'|'test', subject: string, preheader: string, installation: string, environment: string, production: bool, site: string|null, tag: string, headline: string, note: string|null, details: string[], facts: array<int, array{0: string, 1: string}>, primary: array{0: string, 1: string}, secondary: array<string, string>, privacy: string|null, sentBy: string, settingsUrl: string|null}
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
final class AlertMessage
{
    // =========================================================================
    // Const Properties
    // =========================================================================

    /**
     * @var string The name in the brand row and the footer.
     */
    public const BRAND = 'Hiccup';

    /**
     * @var string The headline of a test alert.
     */
    public const TEST_HEADLINE = 'Alerts are reaching this address';

    /**
     * @var string The line under a test alert's headline.
     */
    public const TEST_NOTE = 'This test was sent from the Hiccup settings. No error happened, and nothing in the inbox changed.';

    /**
     * @var string The hidden preview text of a test alert.
     */
    public const TEST_PREHEADER = 'Alerts reach this address. No error happened.';

    /**
     * @var string The footer line of an alert for an error, saying what it leaves out.
     */
    public const PRIVACY_NOTE = 'Exception messages, request details and stack traces are not included in email notifications.';

    /**
     * @var string The fact label for the counts of a new error, which are as they stood when the alert was written.
     */
    public const IMPACT_LABEL = 'Recorded impact';

    /**
     * @var string The fact label for the number of addresses a test alert went to.
     */
    public const RECIPIENTS_LABEL = 'Recipients';

    /**
     * @var string The footer line of a real alert.
     */
    public const SENT_BY = 'Sent by Hiccup.';

    /**
     * @var string The footer line saying why a test alert was sent.
     */
    public const TEST_SENT_BY = 'Sent by Hiccup as a test.';

    /**
     * @var string The label of the footer's link to the alert settings.
     */
    public const SETTINGS_LABEL = 'Manage alerts';

    /**
     * @var string The font stack for the body text.
     */
    private const FONT = 'font-family:Arial,Helvetica,sans-serif;';

    /**
     * @var string The font stack for the class and location lines.
     */
    private const MONO = 'font-family:Consolas,Menlo,monospace;';

    /**
     * @var string The main text colour.
     */
    private const INK = '#1f2933';

    /**
     * @var string The muted text colour.
     */
    private const MUTED = '#52606d';

    /**
     * @var string The link and button colour.
     */
    private const LINK = '#1f5fbf';

    /**
     * @var string The hairline colour.
     */
    private const HAIRLINE = '#e4e7eb';

    /**
     * @var string The page colour around the card.
     */
    private const PAGE = '#f3f4f6';

    /**
     * @var string The card colour.
     */
    private const CARD = '#ffffff';

    /**
     * @var string The footer colour.
     */
    private const FOOTER = '#f9fafb';

    /**
     * @var string The card's border colour.
     */
    private const BORDER = '#d9dde3';

    /**
     * @var array<string, array{band: string, text: string}> The band colour and tag text colour for each kind of alert.
     */
    private const TONES = [
        'new' => ['band' => '#fdf0ef', 'text' => '#8a1c1c'],
        'reopened' => ['band' => '#fdf6e7', 'text' => '#7a4b00'],
        'test' => ['band' => '#edf7ee', 'text' => '#1d5f30'],
    ];

    /**
     * @var array{production: array{background: string, text: string}, other: array{background: string, text: string}} The environment pill's colours: a muted red for production, neutral grey for any other environment.
     */
    private const ENVIRONMENT_TONES = [
        'production' => ['background' => '#fbe9e7', 'text' => '#8a1c1c'],
        'other' => ['background' => '#eceff2', 'text' => '#3e4c59'],
    ];

    /**
     * @var int How many invisible fillers follow the preview text, so an inbox doesn't pull body text in after it.
     */
    private const PREHEADER_FILL = 60;

    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * Returns the subject, hidden preview text, plain-text body and HTML body for an alert.
     *
     * @param AlertFacts $f The facts to report.
     * @return array{subject: string, preheader: string, body: string, html: string}
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public static function compose(AlertFacts $f): array
    {
        $parts = self::parts($f);

        return [
            'subject' => $parts['subject'],
            'preheader' => $parts['preheader'],
            'body' => self::_text($parts),
            'html' => self::_html($parts),
        ];
    }

    /**
     * Returns what an alert says, in words and before any layout, for any channel that sends alerts.
     *
     * The subject opens with the installation and environment in brackets,
     * then the kind of alert, then the headline: "[Acme · production] New
     * error: Connect exception". When the error happened on a site whose name
     * differs from the installation's, the site follows the kind: "New error
     * on Acme Ireland: ...". Line breaks in the subject become spaces.
     *
     * @param AlertFacts $f The facts to report.
     * @return AlertParts
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function parts(AlertFacts $f): array
    {
        $installation = trim($f->installation !== '' ? $f->installation : $f->siteName);
        $environment = trim($f->environment);
        $parts = $f->test ? self::_testParts($f, $installation, $environment) : self::_errorParts($f, $installation, $environment);
        $parts['subject'] = str_replace(["\r", "\n"], ' ', $parts['subject']);

        return $parts;
    }

    // =========================================================================
    // Private Methods
    // =========================================================================

    /**
     * Returns the parts of an alert for a new or reopened error.
     *
     * @param AlertFacts $f The facts to report.
     * @param string $installation The installation's name.
     * @param string $environment The environment's name, as given.
     * @return AlertParts
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _errorParts(AlertFacts $f, string $installation, string $environment): array
    {
        $isLog = str_starts_with($f->class, MessageSummary::LOG_CLASS_PREFIX);
        $category = $isLog ? substr($f->class, strlen(MessageSummary::LOG_CLASS_PREFIX)) : '';
        $pos = strrpos($f->class, '\\');
        $shortClass = match (true) {
            $isLog => $category === '' ? 'Logged error' : 'Logged error (' . $category . ')',
            $pos === false => $f->class,
            default => substr($f->class, $pos + 1),
        };
        $headline = $f->heading ?? ($isLog ? 'Logged error: ' . $category : $shortClass);
        $description = $isLog ? $shortClass : $headline;
        $siteName = trim($f->siteName);
        $site = $siteName !== '' && $siteName !== $installation ? $siteName : null;
        $details = !$isLog && $f->class !== '' && $f->class !== $headline ? [$f->class] : [];

        if ($f->file !== '') {
            $details[] = "{$f->file}:{$f->line}";
        }

        $now = $f->now ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $source = self::_sourceLabel($f);
        $raisedIn = $f->raisedIn ?? 'Site code';
        $facts = [['Source', $source], ['Raised in', $raisedIn]];

        if ($f->reopened) {
            $resolved = $f->resolvedAt !== null ? 'resolved ' . self::_ago($f->resolvedAt, $now) : null;

            if ($f->backSince !== null) {
                $facts[] = ['Back since', self::_exact($f->backSince)];
            }

            $facts[] = ['In total', self::_counts($f)];
            $tag = $resolved !== null ? "Reopened: it was $resolved" : 'Reopened';
            $type = 'Reopened error';
            $preheader = [$headline, ...($resolved !== null ? [$resolved] : []), self::_plural($f->count, 'occurrence') . ' in total'];
        } else {
            if ($f->firstSeen !== null) {
                $facts[] = ['First seen', self::_exact($f->firstSeen)];
            }

            if ($f->count > 1 || ($f->source === Source::WEB && $f->userCount > 0)) {
                $facts[] = [self::IMPACT_LABEL, self::_counts($f)];
            }

            $tag = 'New error';
            $type = $tag;
            $preheader = [$headline, $source, $raisedIn];
        }

        return [
            'kind' => $f->reopened ? 'reopened' : 'new',
            'subject' => self::_scope($installation, $environment) . $type . ($site !== null ? " on $site" : '') . ": $description",
            'preheader' => implode(' · ', $preheader),
            'installation' => $installation,
            'environment' => $environment,
            'production' => self::_isProduction($environment),
            'site' => $site,
            'tag' => $tag,
            'headline' => $headline,
            'note' => null,
            'details' => $details,
            'facts' => $facts,
            'primary' => ['View error in Craft', $f->actionUrls['view']],
            'secondary' => [
                'Resolve' => $f->actionUrls['resolve'],
                'Snooze 24 hours' => $f->actionUrls['snooze24'],
                'Snooze 7 days' => $f->actionUrls['snooze168'],
            ],
            'privacy' => self::PRIVACY_NOTE,
            'sentBy' => self::SENT_BY,
            'settingsUrl' => $f->actionUrls['settings'] ?? null,
        ];
    }

    /**
     * Returns the parts of a test alert, which names no class, file or count.
     *
     * @param AlertFacts $f The facts to report.
     * @param string $installation The installation's name.
     * @param string $environment The environment's name, as given.
     * @return AlertParts
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _testParts(AlertFacts $f, string $installation, string $environment): array
    {
        $cooldown = max(0, $f->cooldownMinutes);

        return [
            'kind' => 'test',
            'subject' => self::_scope($installation, $environment) . self::BRAND . ' test alert',
            'preheader' => self::TEST_PREHEADER,
            'installation' => $installation,
            'environment' => $environment,
            'production' => self::_isProduction($environment),
            'site' => null,
            'tag' => 'Test alert',
            'headline' => self::TEST_HEADLINE,
            'note' => self::TEST_NOTE,
            'details' => [],
            'facts' => [
                ['Installation', $installation],
                ['Environment', $environment],
                [self::RECIPIENTS_LABEL, self::_plural(max(0, $f->recipientCount), 'address', 'addresses')],
                ['Cooldown', $cooldown === 0 ? 'None' : self::_plural($cooldown, 'minute')],
            ],
            'primary' => ['Open Hiccup', $f->actionUrls['view']],
            'secondary' => [],
            'privacy' => null,
            'sentBy' => self::TEST_SENT_BY,
            'settingsUrl' => $f->actionUrls['settings'] ?? null,
        ];
    }

    /**
     * Returns the subject's opening, the installation and environment in brackets with a space after: "[Acme · production] ".
     *
     * Either name is left out when empty, and the brackets too when both are.
     *
     * @param string $installation The installation's name.
     * @param string $environment The environment's name.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _scope(string $installation, string $environment): string
    {
        $names = array_filter([$installation, $environment], fn(string $name) => $name !== '');

        return $names === [] ? '' : '[' . implode(' · ', $names) . '] ';
    }

    /**
     * Returns whether an environment name reads as production: "production", "prod" or "live", alone or before a separator, in any case.
     *
     * Any other name, including a custom one, gets the neutral pill.
     *
     * @param string $environment The environment's name.
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _isProduction(string $environment): bool
    {
        return preg_match('/^(?:production|prod|live)(?:$|[^a-z0-9])/i', $environment) === 1;
    }

    /**
     * Returns where the error was caught, in words: "Web request, status 500", "Console command", "Queue job" or "Log message".
     *
     * An error caught in more than one source gives each with its count,
     * most first, as "Web 8 · Console 4", then the latest status code, if any,
     * as ", last status 500".
     *
     * @param AlertFacts $f The facts.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _sourceLabel(AlertFacts $f): string
    {
        $mix = Source::mixLabel($f->sourceCounts);

        if ($mix !== null) {
            return $f->statusCode !== null ? "$mix, last status {$f->statusCode}" : $mix;
        }

        return match ($f->source) {
            Source::CONSOLE => 'Console command',
            Source::QUEUE => 'Queue job',
            Source::LOG => 'Log message',
            default => $f->statusCode !== null ? "Web request, status {$f->statusCode}" : 'Web request',
        };
    }

    /**
     * Returns the occurrences, and for a web error the signed-in users, as "7 occurrences · 3 signed-in users".
     *
     * @param AlertFacts $f The facts.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _counts(AlertFacts $f): string
    {
        $occurrences = self::_plural($f->count, 'occurrence');

        if ($f->source !== Source::WEB) {
            return $occurrences;
        }

        return $occurrences . ' · ' . ($f->userCount === 0 ? 'no signed-in users' : self::_plural($f->userCount, 'signed-in user'));
    }

    /**
     * Returns a count with its noun, singular or plural: "1 occurrence", "1,234 occurrences".
     *
     * @param int $count The count.
     * @param string $one The noun for one.
     * @param string|null $many The noun for any other count, or null to add an "s".
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _plural(int $count, string $one, ?string $many = null): string
    {
        return number_format($count) . ' ' . ($count === 1 ? $one : ($many ?? $one . 's'));
    }

    /**
     * Returns a short exact time in UTC: "13 Dec 2026, 14:05 UTC".
     *
     * @param DateTimeImmutable $date The time.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _exact(DateTimeImmutable $date): string
    {
        return $date->setTimezone(new DateTimeZone('UTC'))->format('j M Y, H:i') . ' UTC';
    }

    /**
     * Returns how long before now a time was, in its largest whole unit: "3 days ago".
     *
     * Under a minute reads "under a minute ago"; months count 30 days and
     * years 365. A time after now counts as now.
     *
     * @param DateTimeImmutable $then The earlier time.
     * @param DateTimeImmutable $now The time it is measured from.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _ago(DateTimeImmutable $then, DateTimeImmutable $now): string
    {
        $seconds = max(0, $now->getTimestamp() - $then->getTimestamp());
        $days = intdiv($seconds, 86400);

        $amount = match (true) {
            $seconds < 60 => null,
            $seconds < 3600 => self::_plural(intdiv($seconds, 60), 'minute'),
            $seconds < 86400 => self::_plural(intdiv($seconds, 3600), 'hour'),
            $days < 30 => self::_plural($days, 'day'),
            $days < 365 => self::_plural(intdiv($days, 30), 'month'),
            default => self::_plural(intdiv($days, 365), 'year'),
        };

        return $amount === null ? 'under a minute ago' : "$amount ago";
    }

    /**
     * Builds the plain-text body: the HTML's words in the same order, as labelled lines with each URL on a line of its own.
     *
     * @param AlertParts $m The parts of the message.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _text(array $m): string
    {
        $brand = array_filter([self::BRAND, $m['installation'], $m['environment']], fn(string $name) => $name !== '');
        $lines = [implode(' · ', $brand), '', $m['tag'], $m['headline']];

        if ($m['note'] !== null) {
            $lines[] = $m['note'];
        }

        array_push($lines, ...$m['details']);
        $lines[] = '';

        foreach ($m['facts'] as [$label, $value]) {
            $lines[] = "$label: $value";
        }

        $lines[] = '';

        foreach ([$m['primary'][0] => $m['primary'][1], ...$m['secondary']] as $label => $url) {
            $lines[] = "$label:";
            $lines[] = $url;
        }

        $lines[] = '';

        if ($m['privacy'] !== null) {
            $lines[] = $m['privacy'];
        }

        $lines[] = $m['sentBy'];

        if ($m['settingsUrl'] !== null) {
            $lines[] = self::SETTINGS_LABEL . ':';
            $lines[] = $m['settingsUrl'];
        }

        return implode("\n", $lines);
    }

    /**
     * Builds the HTML body: tables and inline styles only, with no images and no external CSS.
     *
     * The card is 560px at most and narrows with the screen; Outlook on
     * Windows, which ignores `max-width`, gets a fixed, centred 560px table
     * round it instead. The brand row ends with the environment as a pill,
     * muted red for production and grey for any other name. Every cell that
     * holds text sets its own background, so a client that recolours for
     * dark mode changes each text and background pair together. The
     * headline, installation name and fact values use `word-break:break-word`
     * rather than `overflow-wrap:break-word`, because only the first lets a
     * table cell narrow below a long unbroken word, which keeps the card
     * within a phone's width.
     * The colour-scheme meta tags ask clients that read them to keep the light
     * colours; Gmail's apps read only "light only". The format-detection and
     * Apple reformatting tags ask clients not to turn dates and numbers into
     * links or rescale the layout.
     *
     * @param AlertParts $m The parts of the message.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _html(array $m): string
    {
        $font = self::FONT;
        $tone = self::TONES[$m['kind']];

        $preheader = '<div class="hc-preheader" style="display:none;max-height:0;max-width:0;overflow:hidden;mso-hide:all;opacity:0;font-size:1px;line-height:1px;color:' . self::PAGE . ';">'
            . self::_e($m['preheader']) . str_repeat('&#847;&zwnj;&nbsp;', self::PREHEADER_FILL) . '</div>';

        // The pill sits in a table of its own, so a wrapped installation name
        // makes the row taller without stretching the pill's background. The
        // nowrap attribute keeps a hyphenated name on one line in Outlook on
        // Windows, which ignores white-space.
        $environmentCell = '';

        if ($m['environment'] !== '') {
            $pill = self::ENVIRONMENT_TONES[$m['production'] ? 'production' : 'other'];
            $environmentCell = '<td class="hc-environment-cell" align="right" valign="top" width="1" bgcolor="' . self::CARD . '" style="padding-left:8px;background-color:' . self::CARD . ';">'
                . '<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>'
                . '<td class="hc-environment" nowrap bgcolor="' . $pill['background'] . '" style="' . $font . 'padding:0 8px;border-radius:9px;background-color:' . $pill['background'] . ';font-size:12px;font-weight:bold;line-height:18px;color:' . $pill['text'] . ';white-space:nowrap;">' . self::_e($m['environment']) . '</td>'
                . '</tr></table></td>';
        }

        $brandRow = '<tr><td bgcolor="' . self::CARD . '" style="padding:14px 20px;background-color:' . self::CARD . ';border-radius:6px 6px 0 0;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;"><tr>'
            . '<td class="hc-brand" valign="top" bgcolor="' . self::CARD . '" style="' . $font . 'padding-right:12px;background-color:' . self::CARD . ';font-size:13px;font-weight:bold;line-height:18px;color:' . self::INK . ';white-space:nowrap;">' . self::BRAND . '</td>'
            . '<td class="hc-installation" align="right" valign="top" bgcolor="' . self::CARD . '" style="' . $font . 'background-color:' . self::CARD . ';font-size:13px;line-height:18px;color:' . self::MUTED . ';text-align:right;word-break:break-word;">' . self::_e($m['installation']) . '</td>'
            . $environmentCell
            . '</tr></table></td></tr>';

        $band = '<p class="hc-tag" style="' . $font . 'margin:0;font-size:13px;font-weight:bold;line-height:18px;color:' . $tone['text'] . ';">' . self::_e($m['tag']) . '</p>'
            . '<h1 class="hc-headline" style="' . $font . 'margin:6px 0 0;font-size:20px;font-weight:bold;line-height:26px;color:' . self::INK . ';word-break:break-word;">' . self::_e($m['headline']) . '</h1>';

        if ($m['note'] !== null) {
            $band .= '<p class="hc-note" style="' . $font . 'margin:6px 0 0;font-size:14px;line-height:20px;color:' . self::INK . ';">' . self::_e($m['note']) . '</p>';
        }

        // Paths and namespaces break after each separator, so a long one wraps
        // at a segment and keeps its line number whole.
        foreach ($m['details'] as $detail) {
            $band .= '<p class="hc-detail" style="' . self::MONO . 'margin:4px 0 0;font-size:12px;line-height:18px;color:' . self::MUTED . ';overflow-wrap:break-word;">'
                . str_replace(['/', '\\'], ['/<wbr>', '\\<wbr>'], self::_e($detail)) . '</p>';
        }

        $bandRow = '<tr><td class="hc-band" bgcolor="' . $tone['band'] . '" style="padding:18px 20px;background-color:' . $tone['band'] . ';">' . $band . '</td></tr>';

        $factRows = '';

        foreach ($m['facts'] as [$label, $value]) {
            $factRows .= '<tr>'
                . '<th class="hc-fact-label" scope="row" width="96" align="left" valign="top" bgcolor="' . self::CARD . '" style="' . $font . 'width:96px;padding:9px 12px 9px 0;border-bottom:1px solid ' . self::HAIRLINE . ';background-color:' . self::CARD . ';font-size:13px;font-weight:normal;line-height:20px;color:' . self::MUTED . ';text-align:left;">' . self::_e($label) . '</th>'
                . '<td class="hc-fact-value" valign="top" bgcolor="' . self::CARD . '" style="' . $font . 'padding:9px 0;border-bottom:1px solid ' . self::HAIRLINE . ';background-color:' . self::CARD . ';font-size:14px;line-height:20px;color:' . self::INK . ';word-break:break-word;">' . self::_e($value) . '</td>'
                . '</tr>';
        }

        $factsRow = '<tr><td bgcolor="' . self::CARD . '" style="padding:6px 20px 0;background-color:' . self::CARD . ';">'
            . '<table class="hc-facts" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;">' . $factRows . '</table></td></tr>';

        // Outlook desktop ignores padding on a link, so the cell carries the
        // button's padding too, as mso-padding-alt: only Outlook reads it, and
        // other clients keep the padding on the link, where all of it is clickable.
        [$primaryLabel, $primaryUrl] = $m['primary'];
        $actions = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td align="center" bgcolor="' . self::LINK . '" style="mso-padding-alt:12px 16px;mso-line-height-rule:exactly;line-height:20px;border-radius:4px;background-color:' . self::LINK . ';">'
            . '<a class="hc-button" href="' . self::_e($primaryUrl) . '" style="' . $font . 'display:block;padding:12px 16px;border-radius:4px;background-color:' . self::LINK . ';color:#ffffff;font-size:15px;font-weight:bold;line-height:20px;text-align:center;text-decoration:none;">'
            . self::_e($primaryLabel) . '</a></td></tr>';

        // Outlook on Windows drops margins on links and padding on paragraphs,
        // so a dot sets the links apart and cell padding makes the gap above.
        if ($m['secondary'] !== []) {
            $links = [];

            foreach ($m['secondary'] as $label => $url) {
                $links[] = '<a class="hc-link" href="' . self::_e($url) . '" style="' . $font . 'display:inline-block;color:' . self::LINK . ';font-size:14px;line-height:24px;text-decoration:underline;">' . self::_e($label) . '</a>';
            }

            $actions .= '<tr><td class="hc-links" align="center" bgcolor="' . self::CARD . '" style="' . $font . 'padding-top:12px;background-color:' . self::CARD . ';font-size:14px;line-height:24px;color:' . self::MUTED . ';text-align:center;">'
                . implode('&nbsp;&middot; ', $links) . '</td></tr>';
        }

        $actions .= '</table>';

        $actionsRow = '<tr><td bgcolor="' . self::CARD . '" style="padding:20px 20px 18px;background-color:' . self::CARD . ';">' . $actions . '</td></tr>';

        $sentBy = self::_e($m['sentBy']);

        if ($m['settingsUrl'] !== null) {
            $sentBy .= ' <a href="' . self::_e($m['settingsUrl']) . '" style="' . $font . 'color:' . self::MUTED . ';text-decoration:underline;">' . self::SETTINGS_LABEL . '</a>';
        }

        $footer = $m['privacy'] !== null
            ? '<p class="hc-privacy" style="' . $font . 'margin:0 0 6px;font-size:12px;line-height:18px;color:' . self::MUTED . ';">' . self::_e($m['privacy']) . '</p>'
            : '';
        $footer .= '<p class="hc-sent-by" style="' . $font . 'margin:0;font-size:12px;line-height:18px;color:' . self::MUTED . ';">' . $sentBy . '</p>';

        $footerRow = '<tr><td class="hc-footer" bgcolor="' . self::FOOTER . '" style="padding:14px 20px;background-color:' . self::FOOTER . ';border-top:1px solid ' . self::HAIRLINE . ';border-radius:0 0 6px 6px;">' . $footer . '</td></tr>';

        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="x-apple-disable-message-reformatting"><meta name="format-detection" content="telephone=no, date=no, address=no, email=no, url=no">'
            . '<meta name="color-scheme" content="light only"><meta name="supported-color-schemes" content="light">'
            . '<title>' . self::_e($m['subject']) . '</title></head>'
            . '<body style="margin:0;padding:0;background-color:' . self::PAGE . ';">' . $preheader
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . self::PAGE . '" style="width:100%;background-color:' . self::PAGE . ';"><tr><td align="center" style="padding:24px 12px;">'
            . '<!--[if mso]><table role="presentation" width="560" align="center" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . self::CARD . '" style="width:100%;max-width:560px;background-color:' . self::CARD . ';border:1px solid ' . self::BORDER . ';border-radius:6px;">'
            . $brandRow . $bandRow . $factsRow . $actionsRow . $footerRow
            . '</table>'
            . '<!--[if mso]></td></tr></table><![endif]-->'
            . '</td></tr></table></body></html>';
    }

    /**
     * Escapes a value for HTML text and attributes.
     *
     * @param string $value The raw value.
     * @return string
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
