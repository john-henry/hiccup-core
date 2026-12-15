<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

/**
 * Turns a stored error message into a plain-language heading and the code parts that belong beside the class name.
 *
 * Every rule reads the stored message only; nothing is inferred. Each rule
 * is its own method and the first one that matches wins, so a new pattern
 * gets a new method without touching the others.
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
final class MessageSummary
{
    // =========================================================================
    // Const Properties
    // =========================================================================

    /**
     * @var int The longest summary, in characters, including the ellipsis.
     */
    public const MAX_LENGTH = 140;

    /**
     * @var string The class prefix of errors recorded from log messages.
     */
    public const LOG_CLASS_PREFIX = 'log:';

    /**
     * @var string The pattern that splits a message into lines.
     *
     * Only `\r\n`, `\n` and `\r` end a line. PCRE's `\R` without the `u`
     * flag also matches the byte 0x85, which is the second byte of UTF-8
     * characters such as `Å`, `ą`, `х` and `ゅ`, so it would split them.
     */
    public const LINE_BREAK = '/\r\n|\n|\r/';

    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * Returns the summary of a message and the code parts taken out of it.
     *
     * A null summary means the class itself is the heading: the message is
     * empty or only repeats the class name.
     *
     * With `$max` null the summary is not cut, so a caller that blanks
     * personal data can blank it first and cut it with [[clamp()]] after: a
     * cut made before blanking can leave part of an email address that no
     * longer reads as one.
     *
     * @param string $class The error class, or `log:<category>` for a log error.
     * @param string $message The stored message.
     * @param int|null $max The longest summary, ellipsis included, or null for the whole first line.
     * @return array{summary: ?string, parts: list<string>}
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public static function summarise(string $class, string $message, ?int $max = self::MAX_LENGTH): array
    {
        $parts = self::_logParts($class);
        $lines = preg_split(self::LINE_BREAK, $message, 2) ?: [''];
        $line = trim($lines[0]);

        if ($line === '' || $line === $class) {
            return ['summary' => null, 'parts' => $parts];
        }

        $rule = self::_sqlState($line)
            ?? self::_sqlConnect($line)
            ?? self::_twig($line)
            ?? self::_curl($line)
            ?? ['summary' => $line, 'parts' => []];

        $summary = trim($rule['summary']);

        if ($max !== null) {
            $summary = self::clamp($summary, $max);
        }

        return [
            'summary' => $summary !== '' ? $summary : null,
            'parts' => array_merge($parts, $rule['parts']),
        ];
    }

    /**
     * Shortens text to at most `$max` characters, cutting at the last word boundary and appending an ellipsis.
     *
     * Lengths are counted in characters, not bytes, so a multibyte character
     * is never split. When the character at the cut is a space, the text is
     * cut there; otherwise it is cut at the last space inside the limit.
     * Text with no space inside the limit, such as Chinese or Japanese
     * written without spaces, is cut at the limit. The ellipsis counts
     * towards `$max`.
     *
     * @param string $text The text.
     * @param int $max The most characters to return, ellipsis included. At least 1.
     * @return string
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public static function clamp(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }

        $cut = mb_substr($text, 0, $max - 1);

        if (mb_substr($text, $max - 1, 1) !== ' ') {
            $space = mb_strrpos($cut, ' ');

            if ($space !== false && $space > 0) {
                $cut = mb_substr($cut, 0, $space);
            }
        }

        return rtrim($cut) . '…';
    }

    // =========================================================================
    // Private Methods
    // =========================================================================

    /**
     * Returns the log category part for a log error's class.
     *
     * @param string $class The error class.
     * @return list<string>
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _logParts(string $class): array
    {
        if (!str_starts_with($class, self::LOG_CLASS_PREFIX)) {
            return [];
        }

        $category = substr($class, strlen(self::LOG_CLASS_PREFIX));

        return $category !== '' ? ['Log category ' . $category] : [];
    }

    /**
     * Reads `SQLSTATE[<state>]: <text>: <code> <driver message>`, taking PostgreSQL's `ERROR:`, `FATAL:` or `PANIC:` off the driver message.
     *
     * @param string $line The first line of the message.
     * @return array{summary: string, parts: list<string>}|null
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _sqlState(string $line): ?array
    {
        if (!preg_match('/^SQLSTATE\[([0-9A-Z]+)\]: [^:]+: (\d+) (.+)$/', $line, $matches)) {
            return null;
        }

        return ['summary' => self::_withoutSeverity($matches[3]), 'parts' => ['SQLSTATE ' . $matches[1], $matches[2]]];
    }

    /**
     * Reads a PDO connection error, `SQLSTATE[<state>] [<code>] <driver message>`, taking PostgreSQL's `FATAL:` off the driver message.
     *
     * @param string $line The first line of the message.
     * @return array{summary: string, parts: list<string>}|null
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _sqlConnect(string $line): ?array
    {
        if (!preg_match('/^SQLSTATE\[([0-9A-Z]+)\] \[(\d+)\] (.+)$/', $line, $matches)) {
            return null;
        }

        return ['summary' => self::_withoutSeverity($matches[3]), 'parts' => ['SQLSTATE ' . $matches[1], $matches[2]]];
    }

    /**
     * Reads a Twig error ending in ` in "<template>" at line <n>`, keeping a trailing full stop.
     *
     * @param string $line The first line of the message.
     * @return array{summary: string, parts: list<string>}|null
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _twig(string $line): ?array
    {
        if (!preg_match('/^(.+) in "([^"]+)" at line (\d+)(\.?)$/', $line, $matches)) {
            return null;
        }

        return ['summary' => $matches[1] . $matches[4], 'parts' => [$matches[2] . ':' . $matches[3]]];
    }

    /**
     * Reads a Guzzle error `cURL error <n>: <text> (see <link>) for <url>`, dropping only the link to the libcurl docs.
     *
     * The URL the request went to stays, as it is the one part of the
     * message that says which service failed.
     *
     * @param string $line The first line of the message.
     * @return array{summary: string, parts: list<string>}|null
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _curl(string $line): ?array
    {
        if (!preg_match('/^cURL error (\d+): (.+)$/', $line, $matches)) {
            return null;
        }

        $summary = (string)preg_replace('/ \(see [^\s)]*libcurl[^\s)]*\)/', '', $matches[2], 1);

        return ['summary' => $summary !== '' ? $summary : $matches[2], 'parts' => ['cURL error ' . $matches[1]]];
    }

    /**
     * Returns a driver message without the `ERROR:`, `FATAL:` or `PANIC:` PostgreSQL puts in front of it, or the message as it is when nothing is left after it.
     *
     * Only the English words are taken off. A server set to write its
     * messages in another language puts its own word there, which stays.
     *
     * @param string $driverMessage The driver message.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _withoutSeverity(string $driverMessage): string
    {
        $stripped = (string)preg_replace('/^(?:ERROR|FATAL|PANIC):\s+/', '', $driverMessage);

        return $stripped !== '' ? $stripped : $driverMessage;
    }
}
