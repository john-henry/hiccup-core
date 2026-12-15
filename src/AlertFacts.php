<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * The facts an alert may carry. It has no field for a message, URL, trace or
 * user detail, so none of those can reach an alert.
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
final class AlertFacts
{
    // =========================================================================
    // Const Properties
    // =========================================================================

    /**
     * @var string[] The keys an action URL set must hold.
     */
    public const ACTION_KEYS = ['resolve', 'snooze24', 'snooze168', 'view'];

    /**
     * @var string[] The keys a test alert's action URL set must hold: the inbox link only.
     */
    public const TEST_ACTION_KEYS = ['view'];

    /**
     * @var string[] The sources an alert can name.
     */
    public const SOURCES = [Source::WEB, Source::CONSOLE, Source::QUEUE, Source::LOG];

    // =========================================================================
    // Public Properties
    // =========================================================================

    /**
     * @var string Where the error was caught, one of [[SOURCES]].
     */
    public readonly string $source;

    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * @param string $siteName The name of the site the error happened on, or the installation's main site. The subject names it when it differs from the installation.
     * @param string $class The exception class, or `log:<category>` for a log error.
     * @param string $file The project-relative file the error was raised in, or an empty string.
     * @param int $line The line the error was raised on.
     * @param int $count The total occurrences so far.
     * @param int $userCount The number of signed-in users it hit.
     * @param string $environment The environment name.
     * @param bool $reopened Whether a resolved or snoozed error came back.
     * @param array<string, string> $actionUrls The absolute http(s) links for `resolve`, `snooze24`, `snooze168` and `view`, or only `view` for a test. Either may add `settings`, the alert settings screen the footer links to; the footer drops the link without it, so a missing one never blocks an alert.
     * @param bool $test Whether this is a test alert, which stands for no real error and links to the inbox only.
     * @param string|null $heading The headline written from the class alone, such as "Connect exception", or null to head with the short class. Never the message.
     * @param string $installation The installation's name for the brand row, or an empty string to use the site name.
     * @param string $source Where the error was caught, one of [[SOURCES]]. Any other value is reported as a web error, so a row with an unexpected source still gets its alert.
     * @param int|null $statusCode The HTTP status of a web error, or null.
     * @param string|null $raisedIn The plugin or module the error is blamed on, with its version when known, or null for site code.
     * @param DateTimeImmutable|null $firstSeen When the error was first seen.
     * @param DateTimeImmutable|null $resolvedAt When a reopened error was last resolved, or null when it came back from a snooze or the time is unknown.
     * @param DateTimeImmutable|null $backSince When a reopened error came back.
     * @param int $recipientCount How many addresses a test alert went to.
     * @param int $cooldownMinutes The alert cooldown a test alert reports.
     * @param DateTimeImmutable|null $now The time relative times are measured from, or null for the current time.
     * @param array<string, int> $sourceCounts Occurrences by source, for an error caught in more than one; with fewer than two sources, `$source` alone is shown.
     * @throws InvalidArgumentException If a required action URL is missing, or any given one (including `settings`) is not an absolute http(s) URL.
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function __construct(
        public readonly string $siteName,
        public readonly string $class,
        public readonly string $file,
        public readonly int $line,
        public readonly int $count,
        public readonly int $userCount,
        public readonly string $environment,
        public readonly bool $reopened,
        public readonly array $actionUrls,
        public readonly bool $test = false,
        public readonly ?string $heading = null,
        public readonly string $installation = '',
        string $source = Source::WEB,
        public readonly ?int $statusCode = null,
        public readonly ?string $raisedIn = null,
        public readonly ?DateTimeImmutable $firstSeen = null,
        public readonly ?DateTimeImmutable $resolvedAt = null,
        public readonly ?DateTimeImmutable $backSince = null,
        public readonly int $recipientCount = 0,
        public readonly int $cooldownMinutes = 0,
        public readonly ?DateTimeImmutable $now = null,
        public readonly array $sourceCounts = [],
    ) {
        $this->source = in_array($source, self::SOURCES, true) ? $source : Source::WEB;

        $keys = $test ? self::TEST_ACTION_KEYS : self::ACTION_KEYS;

        if (array_key_exists('settings', $actionUrls)) {
            $keys[] = 'settings';
        }

        foreach ($keys as $key) {
            $url = $actionUrls[$key] ?? null;

            if (!is_string($url) || preg_match('~^https?://[^\s"<>]+$~i', $url) !== 1) {
                throw new InvalidArgumentException("The alert action URL \"$key\" must be an absolute http(s) URL.");
            }
        }
    }

    /**
     * Returns the facts for a test alert, which stand for no error: no class, no file and no counts.
     *
     * @param string $installation The installation's name.
     * @param string $siteName The main site's name, which stands in for an empty installation name.
     * @param string $environment The environment name.
     * @param int $recipientCount How many addresses the test goes to.
     * @param int $cooldownMinutes The alert cooldown.
     * @param array<string, string> $actionUrls The absolute http(s) `view` link to the inbox, and optionally `settings`.
     * @return self
     * @throws InvalidArgumentException If the `view` URL is missing, or a given URL is not an absolute http(s) URL.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function test(
        string $installation,
        string $siteName,
        string $environment,
        int $recipientCount,
        int $cooldownMinutes,
        array $actionUrls,
    ): self {
        return new self(
            siteName: $siteName,
            class: '',
            file: '',
            line: 0,
            count: 0,
            userCount: 0,
            environment: $environment,
            reopened: false,
            actionUrls: $actionUrls,
            test: true,
            installation: $installation,
            recipientCount: $recipientCount,
            cooldownMinutes: $cooldownMinutes,
        );
    }
}
