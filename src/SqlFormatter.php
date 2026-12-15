<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

/**
 * Lays SQL out over several lines for reading, without changing what it says.
 *
 * The SQL is split with [[SqlTokens]], and only whitespace between tokens
 * outside any brackets is changed: the run of whitespace before a clause
 * keyword becomes a line break, as does the run after a `;` or, in a
 * `VALUES` list, after the comma between two rows, which also gets an indent.
 * Strings, names, comments and everything inside brackets are kept byte for
 * byte, and no whitespace is added where there was none, so the tokens with
 * their whitespace collapsed read the same as the input.
 *
 * @author John Henry Donovan
 * @since 1.0.0
 */
final class SqlFormatter
{
    // =========================================================================
    // Const Properties
    // =========================================================================

    /**
     * @var string[] Words that start a new line when they come outside brackets, after the first word.
     */
    public const CLAUSE_WORDS = [
        'SELECT',
        'FROM',
        'WHERE',
        'VALUES',
        'SET',
        'GROUP',
        'ORDER',
        'HAVING',
        'LIMIT',
        'OFFSET',
        'UNION',
        'RETURNING',
        'INTERSECT',
        'EXCEPT',
    ];

    /**
     * @var string[] Words that start a new line when `JOIN` or `OUTER` follows them. A `JOIN` after one of them stays on its line; any other `JOIN` starts one.
     */
    public const JOIN_WORDS = ['LEFT', 'RIGHT', 'INNER', 'OUTER', 'CROSS', 'FULL', 'NATURAL'];

    /**
     * @var string[] Words shown as keywords.
     */
    public const KEYWORDS = [
        'ADD', 'ALL', 'ALTER', 'AND', 'AS', 'ASC', 'BETWEEN', 'BY', 'CASCADE', 'CASE', 'COLUMN', 'CONFLICT',
        'CONSTRAINT', 'CREATE', 'CROSS', 'DEFAULT', 'DELETE', 'DESC', 'DISTINCT', 'DO', 'DROP', 'DUPLICATE',
        'ELSE', 'END', 'EXCEPT', 'EXISTS', 'FALSE', 'FOREIGN', 'FROM', 'FULL', 'GROUP', 'HAVING', 'IGNORE',
        'IN', 'INDEX', 'INNER', 'INSERT', 'INTERSECT', 'INTO', 'IS', 'JOIN', 'KEY', 'LEFT', 'LIKE', 'LIMIT',
        'NATURAL', 'NOT', 'NOTHING', 'NULL', 'OFFSET', 'ON', 'OR', 'ORDER', 'OUTER', 'PRIMARY', 'REFERENCES',
        'REPLACE', 'RETURNING', 'RIGHT', 'SCHEMA', 'SELECT', 'SET', 'TABLE', 'THEN', 'TRUE', 'TRUNCATE',
        'UNION', 'UNIQUE', 'UPDATE', 'USING', 'VALUES', 'WHEN', 'WHERE', 'WITH',
    ];

    /**
     * @var string The indent for each row after the first in a `VALUES` list.
     */
    public const ROW_INDENT = '  ';

    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * Returns the SQL's tokens with the whitespace between them laid out over lines.
     *
     * Each token keeps its `type` and `text` from [[SqlTokens]], plus
     * `keyword`, true for a word in [[KEYWORDS]].
     *
     * @param string $sql The SQL.
     * @param string $dialect How quotes and comments read, one of the `SqlTokens::DIALECT_*` constants.
     * @return list<array{type: string, text: string, keyword: bool}>
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function format(string $sql, string $dialect = SqlTokens::DIALECT_ANY): array
    {
        $tokens = SqlTokens::tokenise($sql, $dialect);
        $count = count($tokens);
        $depth = 0;
        $inValues = false;
        $seenWord = false;
        $out = [];

        foreach ($tokens as $i => $token) {
            $text = $token['text'];
            $upper = $token['type'] === SqlTokens::WORD ? strtoupper($text) : '';

            if ($token['type'] === SqlTokens::PUNCT) {
                $depth = match ($text) {
                    '(' => $depth + 1,
                    ')' => max(0, $depth - 1),
                    default => $depth,
                };
            }

            if ($token['type'] === SqlTokens::SPACE && $depth === 0 && $i > 0 && $i + 1 < $count && $seenWord) {
                $before = $tokens[$i - 1];
                $after = $tokens[$i + 1];

                if (self::_startsClause($tokens, $i + 1)) {
                    $text = "\n";
                } elseif ($before['text'] === ';') {
                    $text = "\n";
                } elseif ($inValues && $before['text'] === ',' && $after['text'] === '(') {
                    $text = "\n" . self::ROW_INDENT;
                }
            }

            if ($upper !== '') {
                $seenWord = true;

                if ($depth === 0) {
                    $inValues = $upper === 'VALUES' || $upper === 'VALUE' || ($inValues && !in_array($upper, ['ON', 'RETURNING', 'AS'], true));
                }
            }

            $out[] = [
                'type' => $token['type'],
                'text' => $text,
                'keyword' => $upper !== '' && in_array($upper, self::KEYWORDS, true),
            ];
        }

        return $out;
    }

    // =========================================================================
    // Private Methods
    // =========================================================================

    /**
     * Returns whether the token at an index, which follows whitespace, is a word that starts a clause.
     *
     * That is a word in [[CLAUSE_WORDS]], a `JOIN` that doesn't follow one of
     * the [[JOIN_WORDS]], one of the [[JOIN_WORDS]] other than `OUTER` with
     * `JOIN` or `OUTER` after it, or an `ON` with `DUPLICATE` or `CONFLICT`
     * after it.
     *
     * @param list<array{type: string, text: string, offset: int, closed: bool}> $tokens The tokens.
     * @param int $index The index.
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _startsClause(array $tokens, int $index): bool
    {
        if ($tokens[$index]['type'] !== SqlTokens::WORD) {
            return false;
        }

        $word = strtoupper($tokens[$index]['text']);

        if (in_array($word, self::CLAUSE_WORDS, true)) {
            return true;
        }

        $previous = self::_word($tokens, $index - 2, $index - 1);
        $next = self::_word($tokens, $index + 2, $index + 1);

        return match ($word) {
            'JOIN' => !in_array($previous, self::JOIN_WORDS, true),
            'ON' => $next === 'DUPLICATE' || $next === 'CONFLICT',
            'OUTER' => false,
            default => in_array($word, self::JOIN_WORDS, true) && ($next === 'JOIN' || $next === 'OUTER'),
        };
    }

    /**
     * Returns the word at an index, upper-cased, when whitespace separates it from its neighbour, or an empty string.
     *
     * @param list<array{type: string, text: string, offset: int, closed: bool}> $tokens The tokens.
     * @param int $index The word's index.
     * @param int $between The index of the whitespace between it and its neighbour.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _word(array $tokens, int $index, int $between): string
    {
        $token = $tokens[$index] ?? null;

        if ($token === null || $token['type'] !== SqlTokens::WORD || ($tokens[$between]['type'] ?? null) !== SqlTokens::SPACE) {
            return '';
        }

        return strtoupper($token['text']);
    }
}
