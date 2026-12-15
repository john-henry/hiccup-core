<?php

use johnhenry\hiccupcore\SqlTokens;

describe('SqlTokens', function() {
    it('rebuilds its input exactly from the tokens', function(string $sql) {
        $tokens = SqlTokens::tokenise($sql);
        $offset = 0;

        foreach ($tokens as $token) {
            expect($token['offset'])->toBe($offset);
            $offset += strlen($token['text']);
        }

        expect(implode('', array_column($tokens, 'text')))->toBe($sql);
    })->with([
        'empty' => [''],
        'a MySQL insert' => ["INSERT INTO `craft_sessions` (`userId`, `token`) VALUES (1, 'it\\'s'), (2, 'b')"],
        'a PostgreSQL insert with a cast' => ['INSERT INTO "t" ("a", "b") VALUES (1, \'x\'\'y\'::jsonb) RETURNING "id"'],
        'an unterminated string' => ["VALUES (1, 'abc"],
        'an unterminated identifier' => ['SELECT "abc'],
        'a trailing backslash' => ["'abc\\"],
        'multibyte text and stray bytes' => ["Café 'naïve' \xFF\xFE `x`"],
        'punctuation runs' => ['((,,)) :: = <> ;'],
        'new lines inside a string' => ["'a\nb'\r\n\t x"],
        'comments' => ["SELECT 1 -- note\n/* block ) */ x /* open"],
        'a dash and a slash that open no comment' => ['5-3 / 2 -'],
    ]);

    it('reads a line comment to the end of its line and a block comment to its close, or to the end of the text', function() {
        $tokens = SqlTokens::tokenise("a -- b ' c\n/* d */ /* e");

        expect(array_map(fn(array $t) => [$t['type'], $t['text'], $t['closed']], $tokens))->toBe([
            [SqlTokens::WORD, 'a', true],
            [SqlTokens::SPACE, ' ', true],
            [SqlTokens::COMMENT, "-- b ' c", true],
            [SqlTokens::SPACE, "\n", true],
            [SqlTokens::COMMENT, '/* d */', true],
            [SqlTokens::SPACE, ' ', true],
            [SqlTokens::COMMENT, '/* e', false],
        ]);
    });

    it('reads a backslash as an ordinary byte inside a PostgreSQL string', function() {
        $sql = "VALUES ('x\\', 'y')";
        $on = SqlTokens::tokenise($sql);
        $off = SqlTokens::tokenise($sql, SqlTokens::DIALECT_POSTGRES);

        expect($on[3])->toBe(['type' => SqlTokens::STRING, 'text' => "'x\\', '", 'offset' => 8, 'closed' => true])
            ->and(SqlTokens::tokenise($sql, SqlTokens::DIALECT_MYSQL)[3])->toBe($on[3])
            ->and($off[3])->toBe(['type' => SqlTokens::STRING, 'text' => "'x\\'", 'offset' => 8, 'closed' => true])
            ->and($off[6])->toBe(['type' => SqlTokens::STRING, 'text' => "'y'", 'offset' => 14, 'closed' => true])
            ->and(SqlTokens::next($sql, 8, SqlTokens::DIALECT_POSTGRES))->toBe($off[3])
            ->and(implode('', array_column($off, 'text')))->toBe($sql);
    });

    it('reads double quotes as a string and # as a comment in MySQL, and as a name and a byte otherwise', function() {
        $sql = "SELECT \"a\\\"b\" # note\n FROM `t`";
        $types = fn(string $dialect) => array_map(fn(array $t) => [$t['type'], $t['text']], SqlTokens::tokenise($sql, $dialect));

        expect($types(SqlTokens::DIALECT_MYSQL))->toBe([
            [SqlTokens::WORD, 'SELECT'],
            [SqlTokens::SPACE, ' '],
            [SqlTokens::STRING, '"a\\"b"'],
            [SqlTokens::SPACE, ' '],
            [SqlTokens::COMMENT, '# note'],
            [SqlTokens::SPACE, "\n "],
            [SqlTokens::WORD, 'FROM'],
            [SqlTokens::SPACE, ' '],
            [SqlTokens::IDENTIFIER, '`t`'],
        ])
            ->and($types(SqlTokens::DIALECT_POSTGRES)[2])->toBe([SqlTokens::IDENTIFIER, '"a\\"'])
            ->and($types(SqlTokens::DIALECT_ANY)[2])->toBe([SqlTokens::IDENTIFIER, '"a\\"'])
            ->and(array_column(SqlTokens::tokenise('x # y', SqlTokens::DIALECT_ANY), 'type'))->not->toContain(SqlTokens::COMMENT);
    });

    it('reads -- as a MySQL comment only when whitespace follows it', function() {
        expect(array_column(SqlTokens::tokenise('SELECT 1--1', SqlTokens::DIALECT_MYSQL), 'type'))->not->toContain(SqlTokens::COMMENT)
            ->and(SqlTokens::tokenise("SELECT 1 -- x\n", SqlTokens::DIALECT_MYSQL)[4])->toBe(['type' => SqlTokens::COMMENT, 'text' => '-- x', 'offset' => 9, 'closed' => true])
            ->and(SqlTokens::tokenise('SELECT 1 --', SqlTokens::DIALECT_MYSQL)[4]['type'])->toBe(SqlTokens::COMMENT)
            ->and(array_column(SqlTokens::tokenise('SELECT 1--1', SqlTokens::DIALECT_POSTGRES), 'type'))->toContain(SqlTokens::COMMENT);
    });

    it('rebuilds its input exactly in every dialect', function(string $dialect) {
        $sql = "INSERT INTO `t` (\"a\", 'b') VALUES ('it\\'s', \"x\"\"y\") # c\n-- d\n/* e";

        expect(implode('', array_column(SqlTokens::tokenise($sql, $dialect), 'text')))->toBe($sql);
    })->with([SqlTokens::DIALECT_ANY, SqlTokens::DIALECT_MYSQL, SqlTokens::DIALECT_POSTGRES]);

    it('says when SQL stops inside a string, name or comment, or with a bracket open', function(string $sql, string $dialect, bool $unfinished) {
        expect(SqlTokens::isUnfinished($sql, $dialect))->toBe($unfinished);
    })->with([
        'whole' => ["INSERT INTO `t` (`a`) VALUES ('x')", SqlTokens::DIALECT_ANY, false],
        'inside a string' => ["INSERT INTO `t` (`a`) VALUES ('x", SqlTokens::DIALECT_ANY, true],
        'inside a name' => ['SELECT `a', SqlTokens::DIALECT_ANY, true],
        'inside a block comment' => ['SELECT 1 /* note', SqlTokens::DIALECT_ANY, true],
        'a bracket open' => ["INSERT INTO `t` (`a`, `b`) VALUES ('[masked]'", SqlTokens::DIALECT_ANY, true],
        'a bracket open after a closed row' => ["INSERT INTO `t` (`a`) VALUES ('x'), ('y'", SqlTokens::DIALECT_ANY, true],
        'a bracket inside a string' => ["SELECT '('", SqlTokens::DIALECT_ANY, false],
        'a stray closing bracket' => ['SELECT 1)', SqlTokens::DIALECT_ANY, false],
        'inside a MySQL double-quoted string' => ['UPDATE `t` SET `a`="x', SqlTokens::DIALECT_MYSQL, true],
        'a PostgreSQL backslash before the close' => ["SELECT 'C:\\'", SqlTokens::DIALECT_POSTGRES, false],
        'the same backslash in MySQL' => ["SELECT 'C:\\'", SqlTokens::DIALECT_MYSQL, true],
        'a line comment' => ['SELECT 1 -- (', SqlTokens::DIALECT_ANY, false],
    ]);

    it('types each token', function() {
        $tokens = SqlTokens::tokenise("INSERT `t` (\"c\", 'v''s') 12");

        expect(array_map(fn(array $t) => [$t['type'], $t['text']], $tokens))->toBe([
            [SqlTokens::WORD, 'INSERT'],
            [SqlTokens::SPACE, ' '],
            [SqlTokens::IDENTIFIER, '`t`'],
            [SqlTokens::SPACE, ' '],
            [SqlTokens::PUNCT, '('],
            [SqlTokens::IDENTIFIER, '"c"'],
            [SqlTokens::PUNCT, ','],
            [SqlTokens::SPACE, ' '],
            [SqlTokens::STRING, "'v''s'"],
            [SqlTokens::PUNCT, ')'],
            [SqlTokens::SPACE, ' '],
            [SqlTokens::WORD, '12'],
        ]);
    });

    it('reads a backslash-escaped quote as part of the string, and marks a string with no closing quote', function() {
        $escaped = SqlTokens::tokenise("'a\\'b' x");
        $open = SqlTokens::tokenise("x 'abc");

        expect($escaped[0])->toBe(['type' => SqlTokens::STRING, 'text' => "'a\\'b'", 'offset' => 0, 'closed' => true])
            ->and($open[2])->toBe(['type' => SqlTokens::STRING, 'text' => "'abc", 'offset' => 2, 'closed' => false]);
    });

    it('returns the one token at an offset, and null at the end', function() {
        expect(SqlTokens::next('ab cd', 3))->toBe(['type' => SqlTokens::WORD, 'text' => 'cd', 'offset' => 3, 'closed' => true])
            ->and(SqlTokens::next('ab cd', 5))->toBeNull();
    });

    it('tokenises a long run of quotes and brackets quickly', function() {
        $start = microtime(true);

        foreach (["'" . str_repeat("\\'", 20000), str_repeat('(', 40000), str_repeat('`a`.', 10000), str_repeat("''", 20000), str_repeat('/*', 20000), str_repeat("--\n", 20000)] as $sql) {
            expect(implode('', array_column(SqlTokens::tokenise($sql), 'text')))->toBe($sql);
        }

        expect(microtime(true) - $start)->toBeLessThan(1.0);
    });
});
