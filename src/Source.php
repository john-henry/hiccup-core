<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

/**
 * Where an error was caught.
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
final class Source
{
    // =========================================================================
    // Const Properties
    // =========================================================================

    /**
     * @var string A web request.
     */
    public const WEB = 'web';

    /**
     * @var string A console command.
     */
    public const CONSOLE = 'console';

    /**
     * @var string A queue job.
     */
    public const QUEUE = 'queue';

    /**
     * @var string A message written to the log.
     */
    public const LOG = 'log';

    /**
     * @var array<string, string> The short name of each source, for a mix of them.
     */
    public const SHORT_LABELS = [
        self::WEB => 'Web',
        self::CONSOLE => 'Console',
        self::QUEUE => 'Queue',
        self::LOG => 'Log',
    ];

    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * Returns the sources an error was caught in, each with its count, as "Web 4 · Console 2", or null for fewer than two.
     *
     * Sources are listed most occurrences first, ties in [[SHORT_LABELS]]
     * order. Sources with no occurrences are left out; one this class does
     * not know is named as given.
     *
     * @param array<string, int> $counts Occurrences by source.
     * @param array<string, string> $labels The name to give each source, by source; [[SHORT_LABELS]] fills any left out.
     * @return string|null
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function mixLabel(array $counts, array $labels = []): ?string
    {
        $counts = array_filter($counts, fn(int $count) => $count > 0);

        if (count($counts) < 2) {
            return null;
        }

        $order = array_flip(array_keys(self::SHORT_LABELS));
        uksort($counts, fn(string $a, string $b) => [$counts[$b], $order[$a] ?? PHP_INT_MAX, $a] <=> [$counts[$a], $order[$b] ?? PHP_INT_MAX, $b]);
        $labels += self::SHORT_LABELS;
        $parts = [];

        foreach ($counts as $source => $count) {
            $parts[] = ($labels[$source] ?? $source) . ' ' . number_format($count);
        }

        return implode(' · ', $parts);
    }
}
