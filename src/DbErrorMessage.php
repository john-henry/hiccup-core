<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

/**
 * Reads the parts of a stored database error message, as PDO and Yii write it.
 *
 * Yii's message is the PDO message, then `The SQL being executed was: ` and
 * the SQL with its values written in, or `Failed to prepare SQL: ` and the SQL
 * with its placeholders. PostgreSQL adds lines such as `DETAIL:` and `HINT:`
 * between them. Every part is read from the stored text only. The column, row
 * and key come from the database's own message and never from the SQL, so
 * they are only ever what the database said.
 *
 * @author John Henry Donovan
 * @since 1.0.0
 */
final class DbErrorMessage
{
    // =========================================================================
    // Const Properties
    // =========================================================================

    /**
     * @var string The line Yii puts before the SQL that ran.
     */
    public const EXECUTED_MARKER = 'The SQL being executed was: ';

    /**
     * @var string The line Yii puts before SQL the database could not prepare.
     */
    public const PREPARE_MARKER = 'Failed to prepare SQL: ';

    /**
     * @var string[] The statements read as the operation, by the SQL's first word.
     */
    public const OPERATIONS = [
        'SELECT',
        'INSERT',
        'UPDATE',
        'DELETE',
        'REPLACE',
        'UPSERT',
        'MERGE',
        'CREATE',
        'ALTER',
        'DROP',
        'TRUNCATE',
        'RENAME',
        'WITH',
        'SHOW',
        'CALL',
        'LOCK',
        'GRANT',
        'REVOKE',
        'SET',
    ];

    /**
     * @var string[] Words that may sit between `INSERT` or `REPLACE`, `UPDATE` or `DELETE` and the table.
     */
    public const MODIFIERS = ['LOW_PRIORITY', 'DELAYED', 'HIGH_PRIORITY', 'QUICK', 'IGNORE', 'INTO', 'FROM', 'ONLY'];

    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * Returns the parts of a database error message, or null when it does not open with `SQLSTATE[`.
     *
     * - `sqlState`: the five-character SQLSTATE.
     * - `condition`: the SQLSTATE's own words, such as "Numeric value out of
     *   range", or null for a connection error, which has none.
     * - `code`: the driver's error number, or null.
     * - `driverMessage`: what the database said, with PostgreSQL's `ERROR:`
     *   taken off, or null.
     * - `postgres`: whether the driver message had PostgreSQL's `ERROR:`,
     *   `FATAL:` or `PANIC:` at its start.
     * - `details`: the lines between the first line and the SQL, such as
     *   PostgreSQL's `DETAIL:` and `HINT:`, without blank lines.
     * - `sql`: the SQL exactly as stored, or null.
     * - `prepared`: whether the SQL is one the database could not prepare,
     *   so it holds placeholders rather than values.
     * - `operation`: the SQL's first word when it is one of [[OPERATIONS]].
     * - `table`: the table of an `INSERT`, `REPLACE`, `UPDATE` or `DELETE`,
     *   without its quotes, or null.
     * - `column`, `row`, `key`: what the driver message names, or null.
     *
     * @param string $message The stored message.
     * @return array{sqlState: string, condition: ?string, code: ?string, driverMessage: ?string, postgres: bool, details: list<string>, sql: ?string, prepared: bool, operation: ?string, table: ?string, column: ?string, row: ?int, key: ?string}|null
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function parse(string $message): ?array
    {
        if (!str_starts_with($message, 'SQLSTATE[')) {
            return null;
        }

        [$head, $sql, $prepared] = self::_splitSql($message);
        $lines = preg_split(MessageSummary::LINE_BREAK, $head) ?: [''];
        $first = self::_firstLine(trim((string)array_shift($lines)));

        if ($first === null) {
            return null;
        }

        $postgres = false;
        $driverMessage = $first['driverMessage'];

        if ($driverMessage !== null && preg_match('/^(?:ERROR|FATAL|PANIC):\s+/', $driverMessage, $matches) === 1) {
            $postgres = true;
            $driverMessage = substr($driverMessage, strlen($matches[0]));
        }

        $details = array_values(array_filter(array_map('rtrim', $lines), fn(string $line) => trim($line) !== ''));
        $operation = $sql !== null ? self::_operation($sql) : null;
        $row = self::_named($driverMessage, ['/\bat row (\d+)\b/']);

        return [
            'sqlState' => $first['sqlState'],
            'condition' => $first['condition'],
            'code' => $first['code'],
            'driverMessage' => $driverMessage !== null && $driverMessage !== '' ? $driverMessage : null,
            'postgres' => $postgres,
            'details' => $details,
            'sql' => $sql,
            'prepared' => $prepared,
            'operation' => $operation,
            'table' => $sql !== null && $operation !== null ? self::_table($sql, $operation) : null,
            'column' => self::_named($driverMessage, ['/\bcolumn \'([^\']+)\'/i', '/\bcolumn "([^"]+)"/i', '/^Field \'([^\']+)\'/']),
            'row' => $row !== null ? (int)$row : null,
            'key' => self::_named($driverMessage, ['/\bfor key \'([^\']+)\'/', '/\bconstraint "([^"]+)"/']),
        ];
    }

    // =========================================================================
    // Private Methods
    // =========================================================================

    /**
     * Splits a message into the text before the SQL, the SQL, and whether it is SQL the database could not prepare.
     *
     * The SQL starts after the first marker that begins a line, and runs to
     * the end of the message.
     *
     * @param string $message The stored message.
     * @return array{0: string, 1: ?string, 2: bool}
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _splitSql(string $message): array
    {
        $found = null;

        foreach ([self::EXECUTED_MARKER => false, self::PREPARE_MARKER => true] as $marker => $prepared) {
            $at = strpos($message, "\n" . $marker);

            if ($at !== false && ($found === null || $at < $found[0])) {
                $found = [$at, $marker, $prepared];
            }
        }

        if ($found === null) {
            return [$message, null, false];
        }

        [$at, $marker, $prepared] = $found;
        $sql = substr($message, $at + 1 + strlen($marker));

        return [rtrim(substr($message, 0, $at)), trim($sql) !== '' ? $sql : null, $prepared];
    }

    /**
     * Reads the first line: `SQLSTATE[<state>]: <condition>: <code> <message>`, its forms without a code or message, or the connection form `SQLSTATE[<state>] [<code>] <message>`.
     *
     * @param string $line The first line.
     * @return array{sqlState: string, condition: ?string, code: ?string, driverMessage: ?string}|null
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _firstLine(string $line): ?array
    {
        if (preg_match('/^SQLSTATE\[([0-9A-Z]{5})\] \[(\d+)\] (.*)$/', $line, $m) === 1) {
            return ['sqlState' => $m[1], 'condition' => null, 'code' => $m[2], 'driverMessage' => $m[3]];
        }

        if (preg_match('/^SQLSTATE\[([0-9A-Z]{5})\]: ([^:]+): (\d+) (.*)$/', $line, $m) === 1) {
            return ['sqlState' => $m[1], 'condition' => trim($m[2]), 'code' => $m[3], 'driverMessage' => $m[4]];
        }

        if (preg_match('/^SQLSTATE\[([0-9A-Z]{5})\]: ([^:]+)(?:: (.*))?$/', $line, $m) === 1) {
            return ['sqlState' => $m[1], 'condition' => trim($m[2]), 'code' => null, 'driverMessage' => $m[3] ?? null];
        }

        return null;
    }

    /**
     * Returns the SQL's first word, upper-cased, when it is one of [[OPERATIONS]].
     *
     * Whitespace, comments and opening brackets before it are skipped.
     *
     * @param string $sql The SQL.
     * @return string|null
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _operation(string $sql): ?string
    {
        $offset = 0;

        while (($token = SqlTokens::next($sql, $offset)) !== null) {
            $offset += strlen($token['text']);

            if ($token['type'] === SqlTokens::SPACE || $token['type'] === SqlTokens::COMMENT || $token['text'] === '(') {
                continue;
            }

            $word = strtoupper($token['text']);

            return $token['type'] === SqlTokens::WORD && in_array($word, self::OPERATIONS, true) ? $word : null;
        }

        return null;
    }

    /**
     * Returns the table an `INSERT`, `REPLACE`, `UPDATE` or `DELETE` writes to, without quotes, or null.
     *
     * The table is the first name after the operation and any [[MODIFIERS]],
     * with a schema or database in front of it kept, as `shop.orders`.
     *
     * @param string $sql The SQL.
     * @param string $operation The operation.
     * @return string|null
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _table(string $sql, string $operation): ?string
    {
        if (!in_array($operation, ['INSERT', 'REPLACE', 'UPDATE', 'DELETE'], true)) {
            return null;
        }

        $offset = 0;
        $seenOperation = false;
        $parts = [];
        $expectName = true;

        while (($token = SqlTokens::next($sql, $offset)) !== null) {
            $offset += strlen($token['text']);
            $type = $token['type'];

            if ($type === SqlTokens::SPACE || $type === SqlTokens::COMMENT) {
                if ($parts !== []) {
                    break;
                }

                continue;
            }

            if (!$seenOperation) {
                $seenOperation = $type === SqlTokens::WORD && strtoupper($token['text']) === $operation;
                continue;
            }

            if ($parts === [] && $type === SqlTokens::WORD && in_array(strtoupper($token['text']), self::MODIFIERS, true)) {
                continue;
            }

            if ($expectName && ($type === SqlTokens::WORD || ($type === SqlTokens::IDENTIFIER && $token['closed']))) {
                $parts[] = $type === SqlTokens::IDENTIFIER ? str_replace($token['text'][0] . $token['text'][0], $token['text'][0], substr($token['text'], 1, -1)) : $token['text'];
                $expectName = false;
                continue;
            }

            if (!$expectName && $token['text'] === '.') {
                $expectName = true;
                continue;
            }

            break;
        }

        return $parts !== [] && !$expectName ? implode('.', $parts) : null;
    }

    /**
     * Returns the first group of the first pattern that matches the driver message, or null.
     *
     * @param string|null $driverMessage The driver message.
     * @param string[] $patterns The patterns, each with one group.
     * @return string|null
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _named(?string $driverMessage, array $patterns): ?string
    {
        if ($driverMessage === null) {
            return null;
        }

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $driverMessage, $m) === 1 && $m[1] !== '') {
                return $m[1];
            }
        }

        return null;
    }
}
