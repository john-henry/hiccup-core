<?php

use johnhenry\hiccupcore\DbErrorMessage;

describe('DbErrorMessage', function() {
    it('reads a MySQL error with the SQL that ran', function() {
        $message = "SQLSTATE[22003]: Numeric value out of range: 1264 Out of range value for column 'sortOrder' at row 1\n"
            . "The SQL being executed was: INSERT INTO `widgets` (`userId`, `sortOrder`) VALUES (1, -10)";

        expect(DbErrorMessage::parse($message))->toBe([
            'sqlState' => '22003',
            'condition' => 'Numeric value out of range',
            'code' => '1264',
            'driverMessage' => "Out of range value for column 'sortOrder' at row 1",
            'postgres' => false,
            'details' => [],
            'sql' => 'INSERT INTO `widgets` (`userId`, `sortOrder`) VALUES (1, -10)',
            'prepared' => false,
            'operation' => 'INSERT',
            'table' => 'widgets',
            'column' => 'sortOrder',
            'row' => 1,
            'key' => null,
        ]);
    });

    it('reads PostgreSQL, taking ERROR: off and keeping the DETAIL line', function() {
        $message = "SQLSTATE[23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint \"craft_entries_sites_unq\"\n"
            . "DETAIL:  Key (\"entryId\", \"siteId\")=(1204, 2) already exists.\n"
            . 'The SQL being executed was: INSERT INTO "public"."craft_elements_sites" ("elementId") VALUES (1204) RETURNING "id"';
        $parsed = DbErrorMessage::parse($message);

        expect($parsed['driverMessage'])->toBe('duplicate key value violates unique constraint "craft_entries_sites_unq"')
            ->and($parsed['postgres'])->toBeTrue()
            ->and($parsed['code'])->toBe('7')
            ->and($parsed['details'])->toBe(['DETAIL:  Key ("entryId", "siteId")=(1204, 2) already exists.'])
            ->and($parsed['table'])->toBe('public.craft_elements_sites')
            ->and($parsed['key'])->toBe('craft_entries_sites_unq')
            ->and($parsed['column'])->toBeNull();
    });

    it('reads a connection error, which has no condition', function() {
        expect(DbErrorMessage::parse('SQLSTATE[HY000] [2002] Connection refused'))->toMatchArray([
            'sqlState' => 'HY000',
            'condition' => null,
            'code' => '2002',
            'driverMessage' => 'Connection refused',
            'sql' => null,
            'operation' => null,
        ]);
    });

    it('reads a first line with no driver code', function() {
        expect(DbErrorMessage::parse('SQLSTATE[HY093]: Invalid parameter number: parameter was not defined'))->toMatchArray([
            'condition' => 'Invalid parameter number',
            'code' => null,
            'driverMessage' => 'parameter was not defined',
        ]);
    });

    it('marks SQL the database could not prepare', function() {
        $parsed = DbErrorMessage::parse("SQLSTATE[42000]: Syntax error or access violation: 1064 You have an error in your SQL syntax\nFailed to prepare SQL: UPDATE `users` SET `email`=:qp0 WHERE `id`=:qp1");

        expect($parsed['prepared'])->toBeTrue()
            ->and($parsed['sql'])->toBe('UPDATE `users` SET `email`=:qp0 WHERE `id`=:qp1')
            ->and($parsed['operation'])->toBe('UPDATE')
            ->and($parsed['table'])->toBe('users');
    });

    it('names the table of each write and none for other statements', function(string $sql, ?string $operation, ?string $table) {
        $parsed = DbErrorMessage::parse("SQLSTATE[HY000]: General error: 2006 MySQL server has gone away\nThe SQL being executed was: " . $sql);

        expect($parsed['operation'])->toBe($operation)
            ->and($parsed['table'])->toBe($table);
    })->with([
        'insert ignore' => ['INSERT IGNORE INTO `shop`.`orders` (`id`) VALUES (1)', 'INSERT', 'shop.orders'],
        'replace' => ['REPLACE INTO orders (id) VALUES (1)', 'REPLACE', 'orders'],
        'update low priority' => ['UPDATE LOW_PRIORITY `orders` SET `total`=1', 'UPDATE', 'orders'],
        'delete' => ['DELETE FROM `orders` WHERE `id`=1', 'DELETE', 'orders'],
        'select' => ['SELECT * FROM `orders`', 'SELECT', null],
        'bracketed select' => ['(SELECT 1) UNION (SELECT 2)', 'SELECT', null],
        'two statements' => ['DROP SCHEMA public CASCADE; CREATE SCHEMA public', 'DROP', null],
        'unknown word' => ['FROBNICATE `orders`', null, null],
        'unclosed table name' => ['INSERT INTO `ord', 'INSERT', null],
    ]);

    it('takes the column, row and key only from the driver message', function(string $driverMessage, ?string $column, ?int $row, ?string $key) {
        $parsed = DbErrorMessage::parse('SQLSTATE[23000]: Integrity constraint violation: 1062 ' . $driverMessage . "\nThe SQL being executed was: INSERT INTO `t` (`other`) VALUES (1)");

        expect([$parsed['column'], $parsed['row'], $parsed['key']])->toBe([$column, $row, $key]);
    })->with([
        'cannot be null' => ["Column 'email' cannot be null", 'email', null, null],
        'unknown column' => ["Unknown column 'region' in 'where clause'", 'region', null, null],
        'data too long' => ["Data too long for column 'title' at row 3", 'title', 3, null],
        'no default' => ["Field 'uid' doesn't have a default value", 'uid', null, null],
        'duplicate' => ["Duplicate entry '61' for key 'wishlist_items_region_unq'", null, null, 'wishlist_items_region_unq'],
        'postgres not null' => ['ERROR:  null value in column "title" of relation "entries" violates not-null constraint', 'title', null, null],
        'nothing named' => ['MySQL server has gone away', null, null, null],
    ]);

    it('returns null for anything that is not a database error', function(string $message) {
        expect(DbErrorMessage::parse($message))->toBeNull();
    })->with([
        'plain' => ['Something broke'],
        'empty' => [''],
        'SQLSTATE later in the line' => ['Error: SQLSTATE[HY000]: General error: 1 x'],
        'malformed state' => ['SQLSTATE[x]: nope'],
        'left out' => ['[message left out: it could not be checked for credentials]'],
    ]);

    // Byte 0x85 is the second byte of each of these characters, and PCRE's \R without the u flag reads it as a line break.
    it('keeps a driver message whole when it holds a character with the byte 0x85 in it', function(string $character) {
        $said = "Duplicate entry '{$character}sa' for key 'name'";
        $parsed = DbErrorMessage::parse("SQLSTATE[23000]: Integrity constraint violation: 1062 {$said}\nThe SQL being executed was: INSERT INTO `t` (`name`) VALUES ('{$character}sa')");

        expect($parsed['driverMessage'])->toBe($said)
            ->and($parsed['details'])->toBe([])
            ->and($parsed['key'])->toBe('name')
            ->and($parsed['sql'])->toBe("INSERT INTO `t` (`name`) VALUES ('{$character}sa')");
    })->with([
        'Å' => ['Å'],
        'ą' => ['ą'],
        'х' => ['х'],
        'ゅ' => ['ゅ'],
    ]);

    it('takes FATAL: and PANIC: off a PostgreSQL message in either form of first line', function(string $message, string $driverMessage) {
        $parsed = DbErrorMessage::parse($message);

        expect($parsed['driverMessage'])->toBe($driverMessage)
            ->and($parsed['postgres'])->toBeTrue();
    })->with([
        'FATAL in a connection error' => ['SQLSTATE[08006] [7] FATAL:  password authentication failed for user "craft"', 'password authentication failed for user "craft"'],
        'PANIC in a query error' => ['SQLSTATE[XX000]: Internal error: 7 PANIC:  could not write to file "pg_wal/xlogtemp"', 'could not write to file "pg_wal/xlogtemp"'],
    ]);

    it('keeps the SQL exactly as stored, cut or not', function() {
        $sql = "INSERT INTO `t` (`a`) VALUES ('it''s \\' here',\n  'second line'";
        $parsed = DbErrorMessage::parse("SQLSTATE[HY000]: General error: 2006 gone\nThe SQL being executed was: " . $sql);

        expect($parsed['sql'])->toBe($sql);
    });
});
