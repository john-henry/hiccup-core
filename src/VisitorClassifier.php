<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

/**
 * Judges whether a request came from a person or a bot.
 *
 * It reads only what it is given, does no I/O, and examines at most the first
 * 512 characters of the user agent, which bounds the matching work on hostile input.
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
final class VisitorClassifier
{
    // =========================================================================
    // Const Properties
    // =========================================================================

    /**
     * @var int How much of the user agent is examined.
     */
    private const MAX_LENGTH = 512;

    /**
     * @var string The crawler words in a user agent that names no known crawler.
     *
     * Shares `UserAgentSummary`'s rule, so a device such as a Cubot phone is not taken for a crawler.
     */
    private const GENERIC_CRAWLER_PATTERN = '~' . UserAgentSummary::CRAWLER_TOKENS . '|scraper~i';

    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * Classifies a request.
     *
     * A non-web source is `system`, and a signed-in user is `user` before any
     * bot rule is tried. Otherwise a missing user agent, a known crawler or a
     * generic crawler word is `bot`; an HTTP tool, a headless browser, or a
     * browser user agent without `accept-language` or `accept` is `possible-bot`;
     * anything else is `likely-human`.
     *
     * @param string $source One of the `Source` constants.
     * @param bool $signedIn Whether a user was signed in.
     * @param string|null $userAgent The user agent header.
     * @param array<string, string|list<string>>|null $headers The request headers, or null when they are not known, which skips the header rules.
     * @return array{verdict: string, reasons: list<string>}
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public static function classify(string $source, bool $signedIn, ?string $userAgent, ?array $headers): array
    {
        if ($source !== Source::WEB) {
            return ['verdict' => Visitor::SYSTEM, 'reasons' => []];
        }

        if ($signedIn) {
            return ['verdict' => Visitor::USER, 'reasons' => []];
        }

        $ua = trim(substr((string)$userAgent, 0, self::MAX_LENGTH));

        if ($ua === '') {
            return ['verdict' => Visitor::BOT, 'reasons' => ['No user agent']];
        }

        $crawler = self::_find(UserAgentSummary::KNOWN_CRAWLERS, $ua);

        if ($crawler !== null) {
            return ['verdict' => Visitor::BOT, 'reasons' => ['User agent names a crawler: ' . $crawler]];
        }

        if (preg_match(self::GENERIC_CRAWLER_PATTERN, $ua) === 1) {
            return ['verdict' => Visitor::BOT, 'reasons' => ['User agent looks like a crawler']];
        }

        $reasons = [];
        $tool = self::_find(UserAgentSummary::TOOLS, $ua);

        if ($tool !== null) {
            $reasons[] = 'User agent is an HTTP library or command-line tool: ' . rtrim($tool, '/');
        }

        $headless = self::_find(UserAgentSummary::HEADLESS, $ua);

        if ($headless !== null) {
            $reasons[] = 'Headless browser: ' . $headless;
        }

        if ($headers !== null && str_starts_with($ua, 'Mozilla/')) {
            $names = array_map('strtolower', array_map('strval', array_keys($headers)));

            if (!in_array('accept-language', $names, true)) {
                $reasons[] = 'No Accept-Language header';
            }

            if (!in_array('accept', $names, true)) {
                $reasons[] = 'No Accept header';
            }
        }

        return [
            'verdict' => $reasons === [] ? Visitor::LIKELY_HUMAN : Visitor::POSSIBLE_BOT,
            'reasons' => $reasons,
        ];
    }

    // =========================================================================
    // Private Methods
    // =========================================================================

    /**
     * Returns the first needle that appears in the user agent as the start of a word, or null.
     *
     * @param string[] $needles The names to look for, compared without regard to case.
     * @param string $ua The user agent.
     * @return string|null The needle as written in the list.
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _find(array $needles, string $ua): ?string
    {
        foreach ($needles as $needle) {
            if (preg_match('~(?<![a-z0-9])' . preg_quote($needle, '~') . '~i', $ua) === 1) {
                return $needle;
            }
        }

        return null;
    }
}
