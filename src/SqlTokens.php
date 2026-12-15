<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

/**
 * Splits SQL text into tokens that join back into the exact input.
 *
 * How quotes and comments read depends on the dialect:
 *
 * - [[DIALECT_ANY]]: a string is single-quoted and may hold doubled quotes
 *   and backslash escapes. A quoted name is in backticks or double quotes.
 *   A comment runs from `--` to the end of its line.
 * - [[DIALECT_MYSQL]]: a string is in single or double quotes and may hold
 *   doubled quotes and backslash escapes. A quoted name is in backticks. A
 *   comment runs from `#`, or from `--` and a space, to the end of its line.
 * - [[DIALECT_POSTGRES]]: a string is single-quoted and may hold doubled
 *   quotes, and a backslash in it is an ordinary byte. A quoted name is in
 *   double quotes or backticks. A comment runs from `--` to the end of its
 *   line.
 *
 * A quoted name may hold a doubled quote. In every dialect a comment also
 * runs from `/*` to the next star and slash. A word is a run of letters,
 * digits, `_`, `$` and non-ASCII bytes, so numbers and keywords are words
 * too. Whitespace runs are one token, and every other byte is a token on its
 * own. A string, name or block comment with no close runs to the end of the
 * text and is marked as not closed.
 *
 * Each byte is read once, so the time taken grows with the length of the
 * text and no pattern can fail on it.
 *
 * @author John Henry Donovan
 * @since 1.0.0
 */
final class SqlTokens
{
    // =========================================================================
    // Const Properties
    // =========================================================================

    /**
     * @var string SQL read the same way whatever database ran it: `'` opens a string, with backslash escapes, and `"` a name.
     */
    public const DIALECT_ANY = 'any';

    /**
     * @var string SQL MySQL or MariaDB ran: `'` and `"` open a string, with backslash escapes, and `#` a comment.
     */
    public const DIALECT_MYSQL = 'mysql';

    /**
     * @var string SQL PostgreSQL ran: `'` opens a string, in which a backslash is an ordinary byte, and `"` a name.
     */
    public const DIALECT_POSTGRES = 'pgsql';

    /**
     * @var string A quoted string.
     */
    public const STRING = 'string';

    /**
     * @var string A name in backticks or double quotes.
     */
    public const IDENTIFIER = 'identifier';

    /**
     * @var string A bare keyword, name or number.
     */
    public const WORD = 'word';

    /**
     * @var string A run of whitespace.
     */
    public const SPACE = 'space';

    /**
     * @var string A `--` or, in MySQL, `#` comment to the end of its line, or a `/*` comment to its closing star and slash.
     */
    public const COMMENT = 'comment';

    /**
     * @var string Any other single byte.
     */
    public const PUNCT = 'punct';

    /**
     * @var string The bytes a whitespace token is made of.
     */
    public const SPACE_BYTES = " \t\r\n\f\v";

    /**
     * @var string The ASCII bytes a word is made of. Bytes from 0x80 up are word bytes too.
     */
    public const WORD_ASCII = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789_$';

    // =========================================================================
    // Static Properties
    // =========================================================================

    /**
     * @var string|null Every byte a word is made of, built on first use.
     */
    private static ?string $_wordBytes = null;

    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * Returns every token in a piece of SQL, in order.
     *
     * @param string $sql The SQL.
     * @param string $dialect How quotes and comments read: [[DIALECT_ANY]], [[DIALECT_MYSQL]] or [[DIALECT_POSTGRES]].
     * @return list<array{type: string, text: string, offset: int, closed: bool}>
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function tokenise(string $sql, string $dialect = self::DIALECT_ANY): array
    {
        $tokens = [];
        $offset = 0;

        while (($token = self::next($sql, $offset, $dialect)) !== null) {
            $tokens[] = $token;
            $offset += strlen($token['text']);
        }

        return $tokens;
    }

    /**
     * Returns the token that starts at a byte offset, or null at the end of the text.
     *
     * `closed` is false only for a string, quoted name or block comment that
     * runs to the end of the text without its close.
     *
     * @param string $sql The SQL.
     * @param int $offset The byte offset the token starts at.
     * @param string $dialect How quotes and comments read: [[DIALECT_ANY]], [[DIALECT_MYSQL]] or [[DIALECT_POSTGRES]].
     * @return array{type: string, text: string, offset: int, closed: bool}|null
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function next(string $sql, int $offset, string $dialect = self::DIALECT_ANY): ?array
    {
        if ($offset < 0 || $offset >= strlen($sql)) {
            return null;
        }

        [$type, $end, $closed] = self::_span($sql, $offset, $dialect);

        return [
            'type' => $type,
            'text' => substr($sql, $offset, $end - $offset),
            'offset' => $offset,
            'closed' => $closed,
        ];
    }

    /**
     * Returns whether SQL stops part way: inside a string, quoted name or block comment, or with a bracket still open.
     *
     * SQL that stops like this was cut short, as no statement a database ran
     * can end that way.
     *
     * @param string $sql The SQL.
     * @param string $dialect How quotes and comments read: [[DIALECT_ANY]], [[DIALECT_MYSQL]] or [[DIALECT_POSTGRES]].
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function isUnfinished(string $sql, string $dialect = self::DIALECT_ANY): bool
    {
        $depth = 0;

        foreach (self::tokenise($sql, $dialect) as $token) {
            if (!$token['closed']) {
                return true;
            }

            if ($token['type'] === self::PUNCT) {
                $depth += match ($token['text']) {
                    '(' => 1,
                    ')' => $depth > 0 ? -1 : 0,
                    default => 0,
                };
            }
        }

        return $depth > 0;
    }

    // =========================================================================
    // Private Methods
    // =========================================================================

    /**
     * Reads the type of the token at an offset and where it ends.
     *
     * @param string $sql The SQL.
     * @param int $offset The byte offset the token starts at, inside the text.
     * @param string $dialect How quotes and comments read.
     * @return array{0: string, 1: int, 2: bool} The type, the offset just past the token, and whether it is closed.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _span(string $sql, int $offset, string $dialect): array
    {
        $char = $sql[$offset];
        $pair = substr($sql, $offset, 2);
        $mysql = $dialect === self::DIALECT_MYSQL;

        if ($char === "'" || ($char === '"' && $mysql)) {
            return [self::STRING, ...self::_quotedEnd($sql, $offset, $dialect !== self::DIALECT_POSTGRES)];
        }

        if ($char === '`' || $char === '"') {
            return [self::IDENTIFIER, ...self::_quotedEnd($sql, $offset, false)];
        }

        // MySQL reads `--` as a comment only when whitespace or a control byte follows it, so `1--1` is arithmetic.
        if (($pair === '--' && (!$mysql || ord($sql[$offset + 2] ?? ' ') <= 0x20)) || ($char === '#' && $mysql)) {
            return [self::COMMENT, $offset + strcspn($sql, "\r\n", $offset), true];
        }

        if ($pair === '/*') {
            $close = strpos($sql, '*/', $offset + 2);

            return $close === false ? [self::COMMENT, strlen($sql), false] : [self::COMMENT, $close + 2, true];
        }

        if (str_contains(self::SPACE_BYTES, $char)) {
            return [self::SPACE, $offset + strspn($sql, self::SPACE_BYTES, $offset), true];
        }

        if (str_contains(self::_wordBytes(), $char)) {
            return [self::WORD, $offset + strspn($sql, self::_wordBytes(), $offset), true];
        }

        return [self::PUNCT, $offset + 1, true];
    }

    /**
     * Finds where a quoted string or name that opens at an offset ends.
     *
     * A doubled quote stays inside. In a string, a backslash keeps the byte
     * after it inside too, as MySQL writes `\'`.
     *
     * @param string $sql The SQL.
     * @param int $offset The offset of the opening quote.
     * @param bool $backslash Whether a backslash escapes the byte after it.
     * @return array{0: int, 1: bool} The offset just past the closing quote, or the text's length, and whether the closing quote was found.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _quotedEnd(string $sql, int $offset, bool $backslash): array
    {
        $length = strlen($sql);
        $quote = $sql[$offset];
        $stops = $backslash ? $quote . '\\' : $quote;
        $i = $offset + 1;

        while ($i < $length) {
            $i += strcspn($sql, $stops, $i);

            if ($i >= $length) {
                break;
            }

            if ($sql[$i] === '\\' || ($i + 1 < $length && $sql[$i + 1] === $quote)) {
                $i += 2;
                continue;
            }

            return [$i + 1, true];
        }

        return [$length, false];
    }

    /**
     * Returns every byte a word is made of: the ASCII word bytes and every byte from 0x80 up.
     *
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _wordBytes(): string
    {
        return self::$_wordBytes ??= self::WORD_ASCII . implode('', array_map('chr', range(0x80, 0xFF)));
    }
}
