<?php

use johnhenry\hiccupcore\SqlFormatter;
use johnhenry\hiccupcore\SqlTokens;

/**
 * Joins formatted tokens back into text.
 *
 * @param list<array{type: string, text: string, keyword: bool}> $tokens The tokens.
 * @return string
 */
function sqlFormatterText(array $tokens): string
{
    return implode('', array_column($tokens, 'text'));
}

describe('SqlFormatter', function() {
    it('breaks an insert before VALUES and puts each row on its own indented line', function() {
        $sql = "INSERT INTO `widgets` (`userId`, `type`) VALUES (1, 'a'), (2, 'b') ON DUPLICATE KEY UPDATE `type`=VALUES(`type`)";

        expect(sqlFormatterText(SqlFormatter::format($sql)))->toBe(
            "INSERT INTO `widgets` (`userId`, `type`)\nVALUES (1, 'a'),\n  (2, 'b')\nON DUPLICATE KEY UPDATE `type`=VALUES(`type`)",
        );
    });

    it('breaks a select before each clause and each join, keeping the join words together', function() {
        $sql = 'SELECT `a`.`id` FROM `a` LEFT OUTER JOIN `b` ON `b`.`id` = `a`.`id` INNER JOIN `c` ON 1 JOIN `d` ON 1 WHERE `a`.`x` IN (SELECT 1 FROM `e` WHERE 1) ORDER BY `a`.`id` LIMIT 1';

        expect(sqlFormatterText(SqlFormatter::format($sql)))->toBe(
            "SELECT `a`.`id`\nFROM `a`\nLEFT OUTER JOIN `b` ON `b`.`id` = `a`.`id`\nINNER JOIN `c` ON 1\nJOIN `d` ON 1\nWHERE `a`.`x` IN (SELECT 1 FROM `e` WHERE 1)\nORDER BY `a`.`id`\nLIMIT 1",
        );
    });

    it('breaks after a semicolon between statements', function() {
        expect(sqlFormatterText(SqlFormatter::format('DROP SCHEMA public CASCADE; CREATE SCHEMA public')))
            ->toBe("DROP SCHEMA public CASCADE;\nCREATE SCHEMA public");
    });

    it('never changes a string, a quoted name or a comment, and only replaces whitespace', function(string $sql) {
        $tokens = SqlFormatter::format($sql);
        $collapse = fn(string $text) => (string)preg_replace('/\s+/', ' ', $text);
        $kept = fn(array $list) => array_values(array_map(
            fn(array $token) => $token['text'],
            array_filter($list, fn(array $token) => $token['type'] !== SqlTokens::SPACE),
        ));

        expect($kept($tokens))->toBe($kept(SqlTokens::tokenise($sql)))
            ->and($collapse(sqlFormatterText($tokens)))->toBe($collapse($sql));
    })->with([
        'keywords inside a string' => ["UPDATE `t` SET `a`='x FROM y WHERE z' WHERE `id`=1"],
        'escaped quotes' => ["INSERT INTO `t` (`a`) VALUES ('it\\'s'), ('it''s')"],
        'comment holding a keyword' => ["SELECT 1 -- WHERE nothing\nFROM `t`"],
        'block comment' => ['SELECT /* FROM x */ 1 FROM `t`'],
        'unclosed string at a cut' => ["INSERT INTO `t` (`a`) VALUES ('never closed FROM"],
        'masked value' => ["UPDATE `users` SET `password`='[masked]' WHERE `id`=1"],
        'no whitespace before a keyword' => ['SELECT(1)FROM`t`'],
        'tabs and newlines' => ["SELECT\t1\n\nFROM\t`t`"],
    ]);

    it('marks keywords but not names or strings that spell one', function() {
        $tokens = SqlFormatter::format("SELECT `from` FROM t WHERE x = 'select'");
        $keywords = array_values(array_map(fn(array $token) => $token['text'], array_filter($tokens, fn(array $token) => $token['keyword'])));

        expect($keywords)->toBe(['SELECT', 'FROM', 'WHERE']);
    });

    it('reads a PostgreSQL backslash as an ordinary byte when told to', function() {
        $tokens = SqlFormatter::format("INSERT INTO t (a) VALUES ('C:\\'), ('b')", SqlTokens::DIALECT_POSTGRES);

        expect(sqlFormatterText($tokens))->toBe("INSERT INTO t (a)\nVALUES ('C:\\'),\n  ('b')");
    });

    it('reads a MySQL double-quoted string as a string, so a keyword inside it starts no line', function() {
        $tokens = SqlFormatter::format('UPDATE `t` SET `a`="x WHERE y" WHERE `id`=1', SqlTokens::DIALECT_MYSQL);

        expect(sqlFormatterText($tokens))->toBe("UPDATE `t`\nSET `a`=\"x WHERE y\"\nWHERE `id`=1")
            ->and($tokens[array_key_last(array_filter($tokens, fn(array $token) => str_starts_with($token['text'], '"')))]['type'])->toBe(SqlTokens::STRING);
    });
});
