<?php

use johnhenry\hiccupcore\MaskedValues;
use johnhenry\hiccupcore\Redactor;

// A session token, a bcrypt hash and an argon2id hash, as Craft stores them.
const REDACTOR_TEST_TOKEN = 'tokP0ison123abcXYZ';
const REDACTOR_TEST_HASH = '$2y$13$abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0';
const REDACTOR_TEST_ARGON = '$argon2id$v=19$m=65536,t=4,p=1$c29tZXNhbHQxMjM$RdescudvJCsgt3ub+b+dWRWJTmaaJObG';
const REDACTOR_TEST_UID = '5f0c1a2b-1c2d-4e3f-8a9b-0c1d2e3f4a5b';
// The random part of an index name Craft creates, as in `craft_idx_<random>`.
const REDACTOR_TEST_INDEX = 'QzWmXbVnChRlKfDgTyPjSuIeOa0918273645';

/**
 * Throws from a closure that was called with a secret argument.
 *
 * @return void
 */
function throwWithSecretArgument(): void
{
    $fn = function(string $password) {
        throw new RuntimeException('boom');
    };

    $fn('hunter2');
}

/**
 * Builds a JWT from one issuer, so two of them share their first 95 bytes.
 *
 * @param string $subject The subject claim.
 * @param string $signature The signature part.
 * @return string
 */
function redactorTestJwt(string $subject, string $signature): string
{
    $part = fn(string $json): string => rtrim(strtr(base64_encode($json), '+/', '-_'), '=');

    return $part('{"alg":"RS256","typ":"JWT"}') . '.' . $part('{"iss":"https://auth.example.test/","sub":"' . $subject . '","exp":1765640000}') . '.' . $signature;
}

/**
 * Returns a base64url token of 250 characters whose 65th character is a `-`.
 *
 * @param string $hyphen What stands at the 65th character.
 * @return string
 */
function redactorTestLongToken(string $hyphen = '-'): string
{
    return 'eyJhbGciOiJSUzI1NiJ9.eyJzdWIiOiI1IiwiZXhwIjoxNzY1NjQwMDAwLCJqdGk' . $hyphen . substr(str_repeat('Qx7_Lm2pR9wE', 20), 0, 185);
}

/**
 * Repeats a piece of text as often as it fits in a number of bytes.
 *
 * @param string $unit The text to repeat.
 * @param int $bytes The most bytes.
 * @return string
 */
function redactorTestRepeat(string $unit, int $bytes): string
{
    return str_repeat($unit, intdiv($bytes, strlen($unit)));
}

/**
 * Returns an insert of 20 credential values that each grow when masked, then nested `Key (` text that takes most of a reading budget, so one message is read for SQL several times.
 *
 * @param int $fill The bytes of nested text.
 * @param int $pad The bytes of plain text after it, past the limit.
 * @return string
 */
function redactorTestManyReads(int $fill, int $pad): string
{
    $head = 'INSERT INTO `t` (`token`) VALUES ' . implode(',', array_map(fn(string $c): string => "('$c')", range('a', 't'))) . "\n";
    $body = substr(str_repeat(str_repeat('Key (', 50) . ')', 100), 0, $fill);

    return $head . $body . ($pad > 0 ? "\n" . str_repeat('x', $pad) : '');
}

describe('Redactor', function() {
    it('redacts sensitive query values', function() {
        expect(Redactor::url('https://x.test/reset?code=abc&page=2'))
            ->toBe('https://x.test/reset?code=%5Bmasked%5D&page=2');
    });

    it('redacts custom *_token keys and keeps the fragment', function() {
        expect(Redactor::url('https://x.test/a?csrf_token=1&q=ok#top'))
            ->toBe('https://x.test/a?csrf_token=%5Bmasked%5D&q=ok#top');
    });

    it('redacts array-style sensitive parameters', function() {
        expect(Redactor::url('https://x.test/a?token[]=x&password[0]=y&auth[key]=z&page[]=1'))
            ->toBe('https://x.test/a?token[]=%5Bmasked%5D&password[0]=%5Bmasked%5D&auth[key]=%5Bmasked%5D&page[]=1');
    });

    it('redacts credential names it once let through, using the shared list', function() {
        expect(Redactor::url('https://x.test/a?resetToken=1&accessToken=2&newPassword=3&clientSecret=4&api-key=5&user[password]=6&q=ok'))
            ->toBe('https://x.test/a?resetToken=%5Bmasked%5D&accessToken=%5Bmasked%5D&newPassword=%5Bmasked%5D&clientSecret=%5Bmasked%5D&api-key=%5Bmasked%5D&user[password]=%5Bmasked%5D&q=ok');
    });

    it('redacts card fields under a payment form, and leaves an ordinary number alone', function() {
        expect(Redactor::url('https://x.test/a?paymentForm[stripe][number]=4242&number=7'))
            ->toBe('https://x.test/a?paymentForm[stripe][number]=%5Bmasked%5D&number=7');
    });

    it('masks a password in the user info and keeps the user name', function() {
        expect(Redactor::url('https://admin:s3cret@x.test/a?q=ok'))
            ->toBe('https://admin:%5Bmasked%5D@x.test/a?q=ok')
            ->and(Redactor::url('https://admin:p@ss@x.test/a?q=ok'))
            ->toBe('https://admin:%5Bmasked%5D@x.test/a?q=ok')
            ->and(Redactor::url('https://x.test/a?next=https://u:p@y.test'))
            ->toBe('https://x.test/a?next=https://u:%5Bmasked%5D@y.test');
    });

    it('masks sign-in callback parameters: OAuth state, tokens and SAML responses', function() {
        expect(Redactor::url('https://x.test/cb?code=c1&state=s1&id_token=i1&access_token=a1&refresh_token=r1&SAMLResponse=PHNhbWw%2B&SAMLart=AAQ&RelayState=%2Fhome&page=2'))
            ->toBe('https://x.test/cb?code=%5Bmasked%5D&state=%5Bmasked%5D&id_token=%5Bmasked%5D&access_token=%5Bmasked%5D&refresh_token=%5Bmasked%5D&SAMLResponse=%5Bmasked%5D&SAMLart=%5Bmasked%5D&RelayState=%2Fhome&page=2');
    });

    it('masks credentials in a fragment written as parameters or as a route with a query, and keeps a plain anchor', function() {
        expect(Redactor::url('https://x.test/cb#access_token=a1&state=s1&token_type=bearer&expires_in=3600'))
            ->toBe('https://x.test/cb#access_token=%5Bmasked%5D&state=%5Bmasked%5D&token_type=%5Bmasked%5D&expires_in=3600')
            ->and(Redactor::url('https://x.test/app?q=1#/callback?code=c1&tab=2'))
            ->toBe('https://x.test/app?q=1#/callback?code=%5Bmasked%5D&tab=2')
            ->and(Redactor::url('https://x.test/a#section-2'))
            ->toBe('https://x.test/a#section-2');
    });

    it('leaves a URL without a query alone', function() {
        expect(Redactor::url('https://x.test/a'))->toBe('https://x.test/a');
    });

    it('returns only the path, capped at 500 characters', function() {
        expect(Redactor::path('https://x.test/a/b?token=1#f'))->toBe('/a/b')
            ->and(Redactor::path(null))->toBeNull()
            ->and(mb_strlen(Redactor::path('/' . str_repeat('a', 600))))->toBe(500);
    });

    it('never includes function arguments in traces', function() {
        try {
            throwWithSecretArgument();
        } catch (Throwable $e) {
            $frames = Redactor::frames($e, dirname(__DIR__, 2));
        }

        expect(json_encode($frames))->not->toContain('hunter2')
            ->and($frames[0])->toHaveKeys(['file', 'line', 'class', 'function'])
            ->and($frames[0]['file'])->toBe('tests/Unit/RedactorTest.php');
    });

    it('limits frames to 100 and 65536 bytes', function() {
        $deep = function(int $n) use (&$deep) {
            if ($n === 0) {
                throw new RuntimeException('deep');
            }
            $deep($n - 1);
        };

        try {
            $deep(150);
        } catch (Throwable $e) {
            $frames = Redactor::frames($e, __DIR__);
        }

        expect(count($frames))->toBe(100)
            ->and(strlen(json_encode($frames)))->toBeLessThanOrEqual(65536);
    });

    it('truncates text and passes null through', function() {
        expect(Redactor::text(null))->toBeNull()
            ->and(mb_strlen(Redactor::text(str_repeat('a', 3000))))->toBe(2000)
            ->and(Redactor::text('abcdef', 3))->toBe('abc');
    });

    it('masks credential query values in a message, on the first line and on later ones', function(string $message, string $expected) {
        expect(Redactor::message($message))->toBe($expected);
    })->with([
        'token on the first line' => [
            'Reset failed for https://shop.test/reset?token=abc123XYZ',
            'Reset failed for https://shop.test/reset?token=[masked]',
        ],
        'an OAuth code and state' => [
            'OAuth callback https://shop.test/cb?code=4/0AY0e-g7&state=af0ifjsldkj rejected',
            'OAuth callback https://shop.test/cb?code=[masked]&state=[masked] rejected',
        ],
        'api_key on a later line' => [
            "Request failed\nGET https://api.test/v1/items?format=json&api_key=sk_live_123 returned 401",
            "Request failed\nGET https://api.test/v1/items?format=json&api_key=[masked] returned 401",
        ],
        'token and code on a later line' => [
            "Could not verify\nCallback: https://a.test/x?code=zz9&token=t0k3n&page=2",
            "Could not verify\nCallback: https://a.test/x?code=[masked]&token=[masked]&page=2",
        ],
        'a full stop after the value' => [
            'Link https://a.test/reset?token=abc123.',
            'Link https://a.test/reset?token=[masked].',
        ],
        'a closing bracket after the value' => [
            'Failed (https://a.test/x?password=hunter2)',
            'Failed (https://a.test/x?password=[masked])',
        ],
        'HTML-escaped ampersands' => [
            'Bad link https://a.test/x?a=1&amp;secret=s3cr3t&amp;b=2',
            'Bad link https://a.test/x?a=1&amp;secret=[masked]&amp;b=2',
        ],
        'a URL-encoded name' => [
            'Bad https://a.test/x?user%5Bpassword%5D=hunter2',
            'Bad https://a.test/x?user%5Bpassword%5D=[masked]',
        ],
        'an empty value' => [
            'Missing https://a.test/x?token=&page=2',
            'Missing https://a.test/x?token=&page=2',
        ],
    ]);

    it('masks Bearer and Basic credentials in a message', function(string $message, string $expected) {
        expect(Redactor::message($message))->toBe($expected);
    })->with([
        'a bearer token' => [
            'Upstream said 401 for Authorization: Bearer eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.sig',
            'Upstream said 401 for Authorization: Bearer [masked]',
        ],
        'basic credentials on a later line' => [
            "Proxy refused\nAuthorization: Basic dXNlcjpwYXNzd29yZA==",
            "Proxy refused\nAuthorization: Basic [masked]",
        ],
        'lower-case scheme' => ['header was bearer abcdef123456', 'header was bearer [masked]'],
        'an ordinary word after Basic' => ['Basic authentication is required', 'Basic authentication is required'],
        'a short value' => ['Bearer abc1', 'Bearer abc1'],
        'an all lower-case bearer token' => ['Rejected bearer abcdefghijklmnop', 'Rejected bearer [masked]'],
        'a colon after Bearer' => ['Sent Bearer: abcdefgh12345', 'Sent Bearer: [masked]'],
        'a double-quoted bearer token' => ['Sent Bearer "abcdefgh12345" upstream', 'Sent Bearer "[masked]" upstream'],
        'a single-quoted bearer token' => ["Sent Bearer 'abcdefghijklmn' upstream", "Sent Bearer '[masked]' upstream"],
        'the Token scheme' => ['Authorization: Token 9f8e7d6c5b4a', 'Authorization: Token [masked]'],
        'an ordinary word after Token' => ['Token mismatch on the form', 'Token mismatch on the form'],
        'a word after Bearer, masked as it may be a token' => ['Bearer token-expired', 'Bearer [masked]'],
    ]);

    it('masks a password in a URL\'s user info in a message and keeps the user name', function(string $message, string $expected) {
        expect(Redactor::message($message))->toBe($expected);
    })->with([
        'a database DSN' => [
            'Could not connect to mysql://craft:hunter2@db:3306/craft',
            'Could not connect to mysql://craft:[masked]@db:3306/craft',
        ],
        'a URL on a later line' => [
            "Fetch failed\nGET https://deploy:s3cr3t-pass@git.example.test/repo.git",
            "Fetch failed\nGET https://deploy:[masked]@git.example.test/repo.git",
        ],
        'a password holding an @' => [
            'Could not connect to mysql://craft:p@ss@word@db:3306/craft',
            'Could not connect to mysql://craft:[masked]@db:3306/craft',
        ],
        'a host and port with no user info' => [
            'Timed out on http://localhost:8080/health then gave up',
            'Timed out on http://localhost:8080/health then gave up',
        ],
    ]);

    it('masks a credential name and its value written in plain text', function(string $message, string $expected) {
        expect(Redactor::message($message))->toBe($expected);
    })->with([
        'password=' => ['Login failed with password=hunter2 for admin', 'Login failed with password=[masked] for admin'],
        'spaces around =' => ['Config had db_password = s3cret', 'Config had db_password = [masked]'],
        'api_key: and a token' => ['Request failed, api_key: sk_live_9f8e7d', 'Request failed, api_key: [masked]'],
        'a full stop after the value' => ['Rejected secret=abc123.', 'Rejected secret=[masked].'],
        'a quoted JSON pair' => ['Body was {"password":"hunter2","user":"ann"}', 'Body was {"password":"[masked]","user":"ann"}'],
        'a quoted value after a colon' => ["Got access_token: 'opensesame'", "Got access_token: '[masked]'"],
        'a session cookie pair' => ['Cookie: session=4f2a9c', 'Cookie: session=[masked]'],
        'a double-quoted value with a space' => ['Login failed with password="two words" for admin', 'Login failed with password="[masked]" for admin'],
        'a single-quoted value with a space' => ["Login failed with password='two words' for admin", "Login failed with password='[masked]' for admin"],
        'a JSON value with spaces' => ['Body was {"password":"my pass phrase","user":"ann"}', 'Body was {"password":"[masked]","user":"ann"}'],
        'a pair joined by a semicolon' => ['Bad config a=1;password=x', 'Bad config a=1;password=[masked]'],
        'a PDO DSN' => ['Could not use mysql:host=db;dbname=craft;password=s3cret;port=3306', 'Could not use mysql:host=db;dbname=craft;password=[masked];port=3306'],
        'a password after a bare colon' => ['Rejected password: hunter2', 'Rejected password: [masked]'],
        'an api_key after a bare colon' => ['Rejected api_key: abc123def', 'Rejected api_key: [masked]'],
        'a long word in capitals after a bare colon' => ['Rejected secret: ABCDEFGHIJKLMNOPQRSTUVWX', 'Rejected secret: [masked]'],
        'nine capitals after a bare colon' => ['Rejected secret: ABCDEFGHI', 'Rejected secret: [masked]'],
        'an escaped quote inside a JSON value' => ['Body was {"password":"ab\\"cd ef","user":"ann"}', 'Body was {"password":"[masked]","user":"ann"}'],
        'an escaped quote inside a single-quoted value' => ["Got secret='it\\'s here' then", "Got secret='[masked]' then"],
        'a double-quoted value with no closing quote' => ['Login failed with password="abc def', 'Login failed with password="[masked]'],
        'a single-quoted value with no closing quote' => ["Got secret: 'abc def", "Got secret: '[masked]"],
        'a value with no closing quote, to the end of its line' => ["Login failed with password=\"abc def\nRetrying", "Login failed with password=\"[masked]\nRetrying"],
    ]);

    it('leaves a message with no credentials as it is', function(string $message) {
        expect(Redactor::message($message))->toBe($message);
    })->with([
        'a URL with no credential parameters' => ['Not found: https://shop.test/products?page=2&sort=price&category=shoes#top'],
        'a plain sentence' => ['The shelf collapsed under the weight of the atlas, again.'],
        'a question mark in prose' => ['Why? Nobody knows = nothing to mask'],
        'a sentence about tokens' => ['The token has expired; ask for a new one.'],
        'state with a word for its value' => ['Order moved to state=processing and no code'],
        'prose about a password' => ['The password you entered is wrong. Reset your password and try again.'],
        'a password rule after a colon' => ['Invalid password: must be at least 6 characters'],
        'key inside a longer word' => ['Lookup failed for monkey=banana and turkey: roast12'],
        'an exit code' => ['Process exited with code: 127 and code=2'],
        'a password at the end of a sentence' => ['Could not check the password.'],
        'MySQL access denied' => ["SQLSTATE[HY000] [1045] Access denied for user 'x'@'localhost' (using password: YES)"],
        'a word in capitals after a colon' => ['Lookup ran with token: NULL and secret: TRUE'],
        'eight capitals after a colon' => ['Lookup ran with secret: DISABLED'],
        'a short word after a colon' => ['Asked for a password: aBc'],
    ]);

    it('keeps the readable text of a message that isn\'t valid UTF-8, and still masks it', function() {
        $message = "Caf\xE9 sync failed for https://a.test/x?token=abc123 and password=hunter2 \xFF\xFE done";
        $masked = (string)Redactor::message($message);

        expect(mb_check_encoding($masked, 'UTF-8'))->toBeTrue()
            ->and($masked)->not->toBe(Redactor::UNMASKABLE_MESSAGE)
            ->and($masked)->toContain('sync failed for https://a.test/x?token=[masked] and password=[masked]')
            ->and($masked)->toContain(' done')
            ->and($masked)->not->toContain('abc123')
            ->and($masked)->not->toContain('hunter2')
            ->and(Redactor::text("ab\xFFcd"))->toBe('ab?cd');
    });

    it('cuts a message to its limit before and after masking, and passes null through', function() {
        $long = 'x?token=' . str_repeat('a', 30);

        expect(Redactor::message(null))->toBeNull()
            ->and(mb_strlen((string)Redactor::message(str_repeat('a', 3000))))->toBe(2000)
            ->and(Redactor::message($long, 20))->toBe('x?token=[masked]')
            ->and(Redactor::message('see ?token=abcdef', 14))->toBe('see ?token=[ma');
    });

    it('masks a quoted value whose closing quote the limit cuts off, to the end of the kept text', function() {
        $message = 'Login failed with password="' . str_repeat('pass phrase ', 300) . '" for admin';

        expect(Redactor::message($message))->toBe('Login failed with password="[masked]');
    });

    it('masks credentials in SQL in a message, and masking again changes nothing', function(string $message, string $expected) {
        $masked = Redactor::message($message);

        expect($masked)->toBe($expected)
            ->and(Redactor::message($masked))->toBe($expected);
    })->with([
        'E1, MySQL session insert' => [
            "SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column 'userId' at row 1\nThe SQL being executed was: INSERT INTO `craft_sessions` (`userId`, `token`, `dateCreated`, `dateUpdated`, `uid`) VALUES (1, '" . REDACTOR_TEST_TOKEN . "', '2026-12-13 10:00:00', '2026-12-13 10:00:00', '" . REDACTOR_TEST_UID . "')",
            "SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column 'userId' at row 1\nThe SQL being executed was: INSERT INTO `craft_sessions` (`userId`, `token`, `dateCreated`, `dateUpdated`, `uid`) VALUES (1, '[masked]', '2026-12-13 10:00:00', '2026-12-13 10:00:00', '" . REDACTOR_TEST_UID . "')",
        ],
        'E2, MySQL user insert, keeping the user name and email' => [
            "INSERT INTO `craft_users` (`username`, `email`, `password`, `active`, `dateCreated`) VALUES ('siobhan', 'siobhan@example.test', '" . REDACTOR_TEST_HASH . "', TRUE, '2026-12-13 10:00:00')",
            "INSERT INTO `craft_users` (`username`, `email`, `password`, `active`, `dateCreated`) VALUES ('siobhan', 'siobhan@example.test', '[masked]', TRUE, '2026-12-13 10:00:00')",
        ],
        'E2, PostgreSQL user insert, keeping the user name and email' => [
            'INSERT INTO "craft_users" ("username", "email", "password", "active", "dateCreated") VALUES (\'siobhan\', \'siobhan@example.test\', \'' . REDACTOR_TEST_HASH . '\', TRUE, \'2026-12-13 10:00:00\') RETURNING "id"',
            'INSERT INTO "craft_users" ("username", "email", "password", "active", "dateCreated") VALUES (\'siobhan\', \'siobhan@example.test\', \'[masked]\', TRUE, \'2026-12-13 10:00:00\') RETURNING "id"',
        ],
        'E3, MySQL password update, keeping the date column' => [
            "UPDATE `craft_users` SET `password`='" . REDACTOR_TEST_HASH . "', `lastPasswordChangeDate`='2026-12-13 10:00:00' WHERE `id`=5",
            "UPDATE `craft_users` SET `password`='[masked]', `lastPasswordChangeDate`='2026-12-13 10:00:00' WHERE `id`=5",
        ],
        'E4, MySQL logout' => [
            "DELETE FROM `craft_sessions` WHERE (`token`='" . REDACTOR_TEST_TOKEN . "') AND (`userId`=1)",
            "DELETE FROM `craft_sessions` WHERE (`token`='[masked]') AND (`userId`=1)",
        ],
        'E5, a bare qualified name' => [
            "SELECT * FROM craft_sessions s WHERE s.token = '" . REDACTOR_TEST_TOKEN . "'",
            "SELECT * FROM craft_sessions s WHERE s.token = '[masked]'",
        ],
        'E6, PostgreSQL password update, keeping the date column' => [
            'UPDATE "craft_users" SET "password"=\'' . REDACTOR_TEST_HASH . '\', "lastPasswordChangeDate"=\'2026-12-13 10:00:00\' WHERE "id"=5',
            'UPDATE "craft_users" SET "password"=\'[masked]\', "lastPasswordChangeDate"=\'2026-12-13 10:00:00\' WHERE "id"=5',
        ],
        'E7, PostgreSQL quoted qualifier' => [
            'SELECT "s".* FROM "craft_sessions" "s" WHERE "s"."token"=\'' . REDACTOR_TEST_TOKEN . '\'',
            'SELECT "s".* FROM "craft_sessions" "s" WHERE "s"."token"=\'[masked]\'',
        ],
        'E7, MySQL quoted qualifiers' => [
            "SELECT * FROM `craft_sessions` `s` WHERE `craft`.`s`.`token`='" . REDACTOR_TEST_TOKEN . "'",
            "SELECT * FROM `craft_sessions` `s` WHERE `craft`.`s`.`token`='[masked]'",
        ],
        'E8, PostgreSQL session insert' => [
            "SQLSTATE[22001]: String data, right truncated: 7 ERROR:  value too long for type character varying(100)\nThe SQL being executed was: INSERT INTO \"craft_sessions\" (\"userId\", \"token\", \"dateCreated\", \"dateUpdated\", \"uid\") VALUES (1, '" . REDACTOR_TEST_TOKEN . "', '2026-12-13 10:00:00', '2026-12-13 10:00:00', '" . REDACTOR_TEST_UID . "') RETURNING \"id\"",
            "SQLSTATE[22001]: String data, right truncated: 7 ERROR:  value too long for type character varying(100)\nThe SQL being executed was: INSERT INTO \"craft_sessions\" (\"userId\", \"token\", \"dateCreated\", \"dateUpdated\", \"uid\") VALUES (1, '[masked]', '2026-12-13 10:00:00', '2026-12-13 10:00:00', '" . REDACTOR_TEST_UID . "') RETURNING \"id\"",
        ],
        'E9, PostgreSQL duplicate key detail' => [
            "SQLSTATE[23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint \"craft_sessions_token_key\"\nDETAIL:  Key (token)=(" . REDACTOR_TEST_TOKEN . ") already exists.\nThe SQL being executed was: INSERT INTO \"craft_sessions\" (\"userId\", \"token\") VALUES (1, '" . REDACTOR_TEST_TOKEN . "')",
            "SQLSTATE[23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint \"craft_sessions_token_key\"\nDETAIL:  Key (token)=([masked]) already exists.\nThe SQL being executed was: INSERT INTO \"craft_sessions\" (\"userId\", \"token\") VALUES (1, '[masked]')",
        ],
        'E9, PostgreSQL duplicate key detail over two columns' => [
            'DETAIL:  Key ("userId", token)=(5, ' . REDACTOR_TEST_TOKEN . ') already exists.',
            'DETAIL:  Key ("userId", token)=(5, [masked]) already exists.',
        ],
        'E10, PostgreSQL failing row' => [
            "SQLSTATE[23502]: Not null violation: 7 ERROR:  null value in column \"email\" of relation \"craft_users\" violates not-null constraint\nDETAIL:  Failing row contains (5, siobhan, null, " . REDACTOR_TEST_HASH . ', 2026-12-13 10:00:00).',
            "SQLSTATE[23502]: Not null violation: 7 ERROR:  null value in column \"email\" of relation \"craft_users\" violates not-null constraint\nDETAIL:  Failing row contains (5, siobhan, null, [masked], 2026-12-13 10:00:00).",
        ],
        'E11, MySQL project config rows, one leaf per row' => [
            'INSERT INTO `craft_projectconfig` (`path`, `value`) VALUES (\'plugins.shop.edition\', \'\"standard\"\'), (\'plugins.shop.settings.apiKey\', \'\"sk_live_abc123\"\'), (\'plugins.shop.settings.mode\', \'\"live\"\')',
            'INSERT INTO `craft_projectconfig` (`path`, `value`) VALUES (\'plugins.shop.edition\', \'\"standard\"\'), (\'plugins.shop.settings.apiKey\', \'[masked]\'), (\'plugins.shop.settings.mode\', \'\"live\"\')',
        ],
        'E11, PostgreSQL project config rows, one leaf per row' => [
            'INSERT INTO "craft_projectconfig" ("path", "value") VALUES (\'plugins.shop.edition\', \'"standard"\'), (\'plugins.shop.settings.apiKey\', \'"sk_live_abc123"\'), (\'plugins.shop.settings.mode\', \'"live"\')',
            'INSERT INTO "craft_projectconfig" ("path", "value") VALUES (\'plugins.shop.edition\', \'"standard"\'), (\'plugins.shop.settings.apiKey\', \'[masked]\'), (\'plugins.shop.settings.mode\', \'"live"\')',
        ],
        'MySQL JSON with backslash-escaped quotes' => [
            'UPDATE `craft_plugins` SET `settings`=\'{\"apiKey\":\"sk_live_abc123\",\"mode\":\"live\"}\' WHERE `id`=3',
            'UPDATE `craft_plugins` SET `settings`=\'{\"apiKey\":\"[masked]\",\"mode\":\"live\"}\' WHERE `id`=3',
        ],
        'MySQL JSON whose credential value holds a JSON-escaped quote' => [
            'UPDATE `craft_plugins` SET `settings`=\'{\"apiKey\":\"sk_live\\\\\\"abc123\",\"mode\":\"live\"}\' WHERE `id`=3',
            'UPDATE `craft_plugins` SET `settings`=\'{\"apiKey\":\"[masked]\",\"mode\":\"live\"}\' WHERE `id`=3',
        ],
        'PostgreSQL JSON' => [
            'UPDATE "craft_plugins" SET "settings"=\'{"apiKey":"sk_live_abc123","mode":"live"}\' WHERE "id"=3',
            'UPDATE "craft_plugins" SET "settings"=\'{"apiKey":"[masked]","mode":"live"}\' WHERE "id"=3',
        ],
        'E12, MySQL IN list' => [
            "SELECT * FROM `craft_sessions` WHERE `token` IN ('" . REDACTOR_TEST_TOKEN . "', 'second123') AND `userId`=1",
            "SELECT * FROM `craft_sessions` WHERE `token` IN ('[masked]', '[masked]') AND `userId`=1",
        ],
        'E12, PostgreSQL NOT IN list with a qualifier and a NULL' => [
            'SELECT * FROM "craft_sessions" "s" WHERE "s"."token" NOT IN (\'' . REDACTOR_TEST_TOKEN . '\', NULL)',
            'SELECT * FROM "craft_sessions" "s" WHERE "s"."token" NOT IN (\'[masked]\', NULL)',
        ],
        'E13, MySQL duplicate entry on a Craft index name, masked by the value in the SQL' => [
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '" . REDACTOR_TEST_TOKEN . "' for key 'craft_tokens.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_tokens` (`token`, `route`, `usageLimit`) VALUES ('" . REDACTOR_TEST_TOKEN . "', NULL, 1)",
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '[masked]' for key 'craft_tokens.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_tokens` (`token`, `route`, `usageLimit`) VALUES ('[masked]', NULL, 1)",
        ],
        'E13, MySQL duplicate entry on a Craft index name, masked by the value in an update' => [
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'gqlAccess98765abc' for key 'craft_gqltokens.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: UPDATE `craft_gqltokens` SET `accessToken`='gqlAccess98765abc' WHERE `id`=1",
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '[masked]' for key 'craft_gqltokens.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: UPDATE `craft_gqltokens` SET `accessToken`='[masked]' WHERE `id`=1",
        ],
        'MySQL duplicate entry on an index named for a credential' => [
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '" . REDACTOR_TEST_TOKEN . "' for key 'craft_sessions.craft_sessions_token_unq_idx'",
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '[masked]' for key 'craft_sessions.craft_sessions_token_unq_idx'",
        ],
        'a PostgreSQL detail in another language, masked by the value in the SQL' => [
            "DETAIL:  Schlüssel »(token)=(" . REDACTOR_TEST_TOKEN . ")« existiert bereits.\nThe SQL being executed was: INSERT INTO \"craft_tokens\" (\"token\") VALUES ('" . REDACTOR_TEST_TOKEN . "')",
            "DETAIL:  Schlüssel »(token)=([masked])« existiert bereits.\nThe SQL being executed was: INSERT INTO \"craft_tokens\" (\"token\") VALUES ('[masked]')",
        ],
        'a PostgreSQL failing row with a token, masked by the value in the SQL' => [
            "DETAIL:  Failing row contains (5, " . REDACTOR_TEST_TOKEN . ", null).\nThe SQL being executed was: INSERT INTO \"craft_tokens\" (\"id\", \"token\", \"route\") VALUES (5, '" . REDACTOR_TEST_TOKEN . "', NULL)",
            "DETAIL:  Failing row contains (5, [masked], null).\nThe SQL being executed was: INSERT INTO \"craft_tokens\" (\"id\", \"token\", \"route\") VALUES (5, '[masked]', NULL)",
        ],
        'a PostgreSQL key detail whose value holds a bracket' => [
            "DETAIL:  Key (token)=(tok)P0ison123) already exists.\nThe SQL being executed was: INSERT INTO \"craft_tokens\" (\"token\") VALUES ('tok)P0ison123')",
            "DETAIL:  Key (token)=([masked]) already exists.\nThe SQL being executed was: INSERT INTO \"craft_tokens\" (\"token\") VALUES ('[masked]')",
        ],
        'a MySQL multi-row insert' => [
            "INSERT INTO `t` (`id`, `token`) VALUES (1, 'a1b2c3'), (2, 'd4e5f6')",
            "INSERT INTO `t` (`id`, `token`) VALUES (1, '[masked]'), (2, '[masked]')",
        ],
        'a MySQL REPLACE with a backslash-escaped quote in the value' => [
            "REPLACE INTO `t` (`id`, `apiKey`) VALUES (1, 'it\\'s,secret')",
            "REPLACE INTO `t` (`id`, `apiKey`) VALUES (1, '[masked]')",
        ],
        'a PostgreSQL value with a doubled quote and a cast' => [
            'INSERT INTO "t" ("id", "secret") VALUES (1, \'it\'\'s,secret\'::text)',
            'INSERT INTO "t" ("id", "secret") VALUES (1, \'[masked]\'::text)',
        ],
        'a recovery codes insert' => [
            "INSERT INTO `craft_recoverycodes` (`userId`, `recoveryCodes`) VALUES (1, '[\\\"abcd-1234\\\",\\\"efgh-5678\\\"]')",
            "INSERT INTO `craft_recoverycodes` (`userId`, `recoveryCodes`) VALUES (1, '[masked]')",
        ],
        'a verification code update' => [
            "UPDATE `craft_users` SET `verificationCode`='" . REDACTOR_TEST_HASH . "' WHERE `id`=5",
            "UPDATE `craft_users` SET `verificationCode`='[masked]' WHERE `id`=5",
        ],
        'a tuple cut inside the flagged value, masked from its first value' => [
            "INSERT INTO `t` (`id`, `token`, `name`) VALUES (1, 'abc123",
            "INSERT INTO `t` (`id`, `token`, `name`) VALUES ([masked]",
        ],
        'a tuple cut after the flagged value, masked from its first value' => [
            "INSERT INTO `t` (`id`, `token`, `name`) VALUES (1, 'a1', 'ann'), (2, 'b2', 'na",
            "INSERT INTO `t` (`id`, `token`, `name`) VALUES (1, '[masked]', 'ann'), ([masked]",
        ],
        'a tuple cut before the flagged value' => [
            "INSERT INTO `t` (`name`, `token`) VALUES ('siob",
            "INSERT INTO `t` (`name`, `token`) VALUES ('[masked]",
        ],
        'a tuple whose count does not match its columns' => [
            "INSERT INTO `t` (`id`, `token`) VALUES (1, 'a', 'b'), (2, 'c')",
            "INSERT INTO `t` (`id`, `token`) VALUES ([masked]), (2, '[masked]')",
        ],
        'a PostgreSQL key detail with no closing bracket' => [
            'DETAIL:  Key (token)=(abc123',
            'DETAIL:  Key (token)=([masked]',
        ],
        'a PostgreSQL value ending in a backslash, which shifts the items of a tuple that never closes' => [
            "INSERT INTO \"t\" (\"a\",\"token\",\"b\",\"c\") VALUES ('x\\', '" . REDACTOR_TEST_TOKEN . "', 'p,q', 'r')",
            "INSERT INTO \"t\" (\"a\",\"token\",\"b\",\"c\") VALUES ('[masked]",
        ],
        'a closed tuple with an item that holds two strings' => [
            "INSERT INTO \"t\" (\"a\", \"token\") VALUES ('x\\', '" . REDACTOR_TEST_TOKEN . "', 'p,q'')",
            'INSERT INTO "t" ("a", "token") VALUES ([masked])',
        ],
        'a mismatched tuple that closes early, masked to the end of the text' => [
            "INSERT INTO \"t\" (\"id\", \"x\", \"token\") VALUES (1, \$\$a)b\$\$, '" . REDACTOR_TEST_TOKEN . "')\nNext line",
            "INSERT INTO \"t\" (\"id\", \"x\", \"token\") VALUES ([masked]",
        ],
        'a tuple that closes early with a bracket on a later line' => [
            "INSERT INTO \"t\" (\"id\", \"x\", \"token\") VALUES (1, \$\$a)b\$\$, 'tokSecret12345')\nHint: see the docs) for more",
            "INSERT INTO \"t\" (\"id\", \"x\", \"token\") VALUES ([masked]",
        ],
        'a tuple that closes early with a key on the lines after it' => [
            "INSERT INTO \"t\" (\"path\",\"note\",\"privateKey\") VALUES ('C:\\', 'a) b', '-----BEGIN PRIVATE KEY-----\nMIIEvQIBADANBgkqhkiG9w0BAQEFAASC\n-----END PRIVATE KEY-----')",
            "INSERT INTO \"t\" (\"path\",\"note\",\"privateKey\") VALUES ([masked]",
        ],
        'a tuple that never closes, with a comma inside the credential' => [
            "INSERT INTO \"t\" (\"a\",\"token\",\"b\") VALUES ('x\\', 'tokSecret,Tail98765', 'q')",
            "INSERT INTO \"t\" (\"a\",\"token\",\"b\") VALUES ('[masked]",
        ],
        'a PostgreSQL pair value ending in a backslash before a credential pair' => [
            "UPDATE \"t\" SET \"password\"='x\\', \"token\"='tokSecret12345' WHERE \"id\"=1",
            "UPDATE \"t\" SET \"password\"='[masked]' WHERE \"id\"=1",
        ],
        'a MySQL duplicate entry cut to 192 characters' => [
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '" . substr('jwt' . str_repeat('A1b2C3d4', 31), 0, 192) . "' for key 'craft_oauth.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_oauth` (`accessToken`) VALUES ('" . 'jwt' . str_repeat('A1b2C3d4', 31) . "')",
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '[masked]' for key 'craft_oauth.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_oauth` (`accessToken`) VALUES ('[masked]')",
        ],
        'a PostgreSQL failing row with a value cut to 64 bytes' => [
            "DETAIL:  Failing row contains (12, null, " . substr(str_repeat('k9Zq', 25), 0, 64) . "..., 2026-12-13 10:00:00, " . REDACTOR_TEST_UID . ").\nThe SQL being executed was: INSERT INTO \"craft_sessions\" (\"userId\", \"token\", \"dateCreated\", \"uid\") VALUES (NULL, '" . str_repeat('k9Zq', 25) . "', '2026-12-13 10:00:00', '" . REDACTOR_TEST_UID . "') RETURNING \"id\"",
            "DETAIL:  Failing row contains (12, null, [masked]..., 2026-12-13 10:00:00, " . REDACTOR_TEST_UID . ").\nThe SQL being executed was: INSERT INTO \"craft_sessions\" (\"userId\", \"token\", \"dateCreated\", \"uid\") VALUES (NULL, '[masked]', '2026-12-13 10:00:00', '" . REDACTOR_TEST_UID . "') RETURNING \"id\"",
        ],
        'a short credential as one part of a duplicate entry' => [
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '5-a7Q2x9' for key 'craft_otp.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_otp` (`userId`, `otpToken`) VALUES (5, 'a7Q2x9')",
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '5-[masked]' for key 'craft_otp.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_otp` (`userId`, `otpToken`) VALUES (5, '[masked]')",
        ],
        'a long credential in a MySQL composite key, cut to 192 characters with the part before it' => [
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '" . substr('5-jwt' . str_repeat('A1b2C3d4', 31), 0, 192) . "' for key 'craft_oauth.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_oauth` (`userId`, `accessToken`) VALUES (5, '" . 'jwt' . str_repeat('A1b2C3d4', 31) . "')",
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '5-[masked]' for key 'craft_oauth.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_oauth` (`userId`, `accessToken`) VALUES (5, '[masked]')",
        ],
        'a short credential as one item of a key detail' => [
            "DETAIL:  Key (ref)=(a7Q2x9) already exists.\nThe SQL being executed was: INSERT INTO \"craft_otp\" (\"otpToken\") VALUES ('a7Q2x9')",
            "DETAIL:  Key (ref)=([masked]) already exists.\nThe SQL being executed was: INSERT INTO \"craft_otp\" (\"otpToken\") VALUES ('[masked]')",
        ],
        'a duplicate entry whose value sits past the limit' => [
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'tokSecret12345' for key 'craft_t.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_t` (`notes`, `token`) VALUES ('" . str_repeat('n', 2100) . "', 'tokSecret12345')",
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '[masked]' for key 'craft_t.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_t` (`notes`, `token`) VALUES ('[masked]",
        ],
        'a hex literal under a credential column' => [
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'tokSecret12345' for key 'craft_t.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_t` (`token`) VALUES (0x" . bin2hex('tokSecret12345') . ')',
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '[masked]' for key 'craft_t.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_t` (`token`) VALUES ([masked])",
        ],
        'a MySQL value with an escaped newline' => [
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'tokSecret\n12345' for key 'craft_t.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_t` (`token`) VALUES ('tokSecret\\n12345')",
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '[masked]' for key 'craft_t.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_t` (`token`) VALUES ('[masked]')",
        ],
        'a pair value that is an ordinary word' => [
            'Login form posted password=undefined; field undefined is not allowed',
            'Login form posted password=[masked]; field undefined is not allowed',
        ],
        'a PostgreSQL upsert that sets a credential from EXCLUDED' => [
            "INSERT INTO \"craft_x\" (\"id\", \"token\", \"dateUpdated\") VALUES (1, 'tokSecret12345', '2026-12-13 10:00:00') ON CONFLICT (\"id\") DO UPDATE SET \"token\"=EXCLUDED.\"token\", \"dateUpdated\"=EXCLUDED.\"dateUpdated\"",
            "INSERT INTO \"craft_x\" (\"id\", \"token\", \"dateUpdated\") VALUES (1, '[masked]', '2026-12-13 10:00:00') ON CONFLICT (\"id\") DO UPDATE SET \"token\"=[masked].\"token\", \"dateUpdated\"=EXCLUDED.\"dateUpdated\"",
        ],
        'a PostgreSQL key detail whose value holds a quote' => [
            "SQLSTATE[23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint \"craft_idx_" . REDACTOR_TEST_INDEX . "\"\nDETAIL:  Key (\"accessToken\")=(it's-secret-123) already exists.\nThe SQL being executed was: INSERT INTO \"craft_gqltokens\" (\"name\", \"accessToken\") VALUES ('x', 'it''s-secret-123') RETURNING \"id\"",
            "SQLSTATE[23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint \"craft_idx_" . REDACTOR_TEST_INDEX . "\"\nDETAIL:  Key (\"accessToken\")=([masked]) already exists.\nThe SQL being executed was: INSERT INTO \"craft_gqltokens\" (\"name\", \"accessToken\") VALUES ('x', '[masked]') RETURNING \"id\"",
        ],
        'a credential sharing its start with a longer one masked in SQL, as JWTs from one issuer do' => [
            'OIDC callback failed for id_token=' . redactorTestJwt('7', 'SigZZZZzzzz9999yyyyXXXXwwww8888vvvv') . "\nThe SQL being executed was: INSERT INTO `craft_oauth` (`accessToken`) VALUES ('" . redactorTestJwt('5', 'SigAAAAaaaa1111bbbbCCCCdddd2222eeee') . "')",
            "OIDC callback failed for id_token=[masked]\nThe SQL being executed was: INSERT INTO `craft_oauth` (`accessToken`) VALUES ('[masked]')",
        ],
        'a credential in an upsert sharing its start with the value inserted' => [
            "SQLSTATE[23000]: Integrity constraint violation\nThe SQL being executed was: INSERT INTO `craft_oauth` (`accessToken`) VALUES ('" . redactorTestJwt('5', 'SigAAAAaaaa1111bbbbCCCCdddd2222eeee') . "') ON DUPLICATE KEY UPDATE `refreshToken`='" . redactorTestJwt('7', 'SigZZZZzzzz9999yyyyXXXXwwww8888vvvv') . "'",
            "SQLSTATE[23000]: Integrity constraint violation\nThe SQL being executed was: INSERT INTO `craft_oauth` (`accessToken`) VALUES ('[masked]') ON DUPLICATE KEY UPDATE `refreshToken`='[masked]'",
        ],
        'a pair value that starts with a value masked in SQL' => [
            "INSERT INTO `craft_t` (`token`) VALUES ('tokSecret12345')\nLogin with password=tokSecret12345Tail99 failed",
            "INSERT INTO `craft_t` (`token`) VALUES ('[masked]')\nLogin with password=[masked] failed",
        ],
        'a Bearer value that starts with a value masked in SQL' => [
            "INSERT INTO `craft_t` (`token`) VALUES ('tokSecret12345')\nUpstream said: Bearer tokSecret12345Tail99 is not valid",
            "INSERT INTO `craft_t` (`token`) VALUES ('[masked]')\nUpstream said: Bearer [masked] is not valid",
        ],
        'a misread tuple that closes early, with its credential repeated in a failing row' => [
            "SQLSTATE[23502]: Not null violation: 7 ERROR:  null value in column \"userId\" of relation \"craft_t\" violates not-null constraint\nDETAIL:  Failing row contains (null, C:\\, a) b, tokSecret12345).\nThe SQL being executed was: INSERT INTO \"craft_t\" (\"userId\", \"path\", \"note\", \"token\") VALUES (NULL, 'C:\\', 'a) b', 'tokSecret12345') RETURNING \"id\"",
            "SQLSTATE[23502]: Not null violation: 7 ERROR:  null value in column \"userId\" of relation \"craft_t\" violates not-null constraint\nDETAIL:  Failing row contains (null, C:\\, a) b, [masked]).\nThe SQL being executed was: INSERT INTO \"craft_t\" (\"userId\", \"path\", \"note\", \"token\") VALUES ([masked]",
        ],
        'a long credential in a MySQL composite key, cut where a hyphen follows its first 64 bytes' => [
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '" . mb_substr('5-' . redactorTestLongToken(), 0, 192) . "' for key 'craft_oauth.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_oauth` (`userId`, `accessToken`) VALUES (5, '" . redactorTestLongToken() . "')",
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '5-[masked]' for key 'craft_oauth.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_oauth` (`userId`, `accessToken`) VALUES (5, '[masked]')",
        ],
        'a long credential in a MariaDB duplicate entry, cut to 61 characters and an ellipsis' => [
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '" . mb_substr(redactorTestLongToken('Z'), 0, 61) . "...' for key 'craft_oauth.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_oauth` (`accessToken`) VALUES ('" . redactorTestLongToken('Z') . "')",
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '[masked]' for key 'craft_oauth.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_oauth` (`accessToken`) VALUES ('[masked]')",
        ],
        'a MySQL duplicate entry of 192 characters over 400 bytes, with a multibyte part before a cut credential' => [
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '" . mb_substr(str_repeat('名', 140) . '-' . redactorTestLongToken('Z'), 0, 192) . "' for key 'craft_t.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_t` (`title`, `accessToken`) VALUES ('" . str_repeat('名', 140) . "', '" . redactorTestLongToken('Z') . "')",
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '" . str_repeat('名', 140) . "-[masked]' for key 'craft_t.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_t` (`title`, `accessToken`) VALUES ('" . str_repeat('名', 140) . "', '[masked]')",
        ],
        'a duplicate entry holding an address with a masked query value, keeping the rest of the address' => [
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'https://example.test/offer?token=abc123def&page=2' for key 'craft_redirects.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_redirects` (`sourceUrl`, `apiToken`) VALUES ('https://example.test/offer?token=abc123def&page=2', 'zz9secretZZ9')",
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'https://example.test/offer?token=[masked]&page=2' for key 'craft_redirects.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_redirects` (`sourceUrl`, `apiToken`) VALUES ('https://example.test/offer?token=[masked]&page=2', '[masked]')",
        ],
        'masked query values followed by another parameter or a full stop' => [
            'Could not fetch https://example.test/a?token=abc123def&page=2 or https://example.test/b?token=xyz789abc.',
            'Could not fetch https://example.test/a?token=[masked]&page=2 or https://example.test/b?token=[masked].',
        ],
        'a PostgreSQL key detail whose credential runs over two lines, with no SQL after it' => [
            "DETAIL:  Key (\"token\")=(tokPartOne\ntokPartTwoSecret99) already exists.",
            'DETAIL:  Key ("token")=([masked]',
        ],
        'a credential of 1, which is not looked for in a duplicate entry' => [
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'siobhan-1' for key 'craft_users.craft_idx_username'\nThe SQL being executed was: INSERT INTO `craft_users` (`username`, `hasApiToken`) VALUES ('siobhan-1', 1)",
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'siobhan-1' for key 'craft_users.craft_idx_username'\nThe SQL being executed was: INSERT INTO `craft_users` (`username`, `hasApiToken`) VALUES ('siobhan-1', [masked])",
        ],
        'a credential of TRUE, which is not looked for in a key detail' => [
            "DETAIL:  Key (ref, flag)=(siobhan, TRUE) already exists.\nThe SQL being executed was: INSERT INTO \"craft_x\" (\"ref\", \"tokenSet\") VALUES ('siobhan', TRUE)",
            "DETAIL:  Key (ref, flag)=(siobhan, TRUE) already exists.\nThe SQL being executed was: INSERT INTO \"craft_x\" (\"ref\", \"tokenSet\") VALUES ('siobhan', [masked])",
        ],
        'a MySQL user save, keeping the user name, flags and timestamps' => [
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'siobhan-1' for key 'craft_users.craft_idx_username'\nThe SQL being executed was: INSERT INTO `craft_users` (`username`, `email`, `password`, `passwordResetRequired`, `lastPasswordChangeDate`, `dateCreated`, `dateUpdated`, `id`) VALUES ('siobhan-1', 'siobhan@example.test', '" . REDACTOR_TEST_HASH . "', 1, '2026-12-13 10:00:00', '2026-12-13 10:00:00', '2026-12-13 10:00:00', 5)",
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'siobhan-1' for key 'craft_users.craft_idx_username'\nThe SQL being executed was: INSERT INTO `craft_users` (`username`, `email`, `password`, `passwordResetRequired`, `lastPasswordChangeDate`, `dateCreated`, `dateUpdated`, `id`) VALUES ('siobhan-1', 'siobhan@example.test', '[masked]', 1, '2026-12-13 10:00:00', '2026-12-13 10:00:00', '2026-12-13 10:00:00', 5)",
        ],
        'a PostgreSQL user save, keeping the user name, flags and timestamps' => [
            "SQLSTATE[23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint \"craft_idx_" . REDACTOR_TEST_INDEX . "\"\nDETAIL:  Key (email)=(siobhan@example.test) already exists.\nThe SQL being executed was: INSERT INTO \"craft_users\" (\"username\", \"email\", \"password\", \"passwordResetRequired\", \"invalidLoginCount\", \"lastPasswordChangeDate\", \"dateCreated\", \"id\") VALUES ('siobhan', 'siobhan@example.test', '" . REDACTOR_TEST_HASH . "', FALSE, 0, '2026-12-13 10:00:00', '2026-12-13 10:00:00', 5)",
            "SQLSTATE[23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint \"craft_idx_" . REDACTOR_TEST_INDEX . "\"\nDETAIL:  Key (email)=(siobhan@example.test) already exists.\nThe SQL being executed was: INSERT INTO \"craft_users\" (\"username\", \"email\", \"password\", \"passwordResetRequired\", \"invalidLoginCount\", \"lastPasswordChangeDate\", \"dateCreated\", \"id\") VALUES ('siobhan', 'siobhan@example.test', '[masked]', FALSE, 0, '2026-12-13 10:00:00', '2026-12-13 10:00:00', 5)",
        ],
        'a bracket inside a block comment' => [
            "INSERT INTO `t` (`id`, `token`) VALUES (1 /* ) */, '" . REDACTOR_TEST_TOKEN . "')",
            "INSERT INTO `t` (`id`, `token`) VALUES (1 /* ) */, '[masked]')",
        ],
        'a PostgreSQL doubled quote in a pair value' => [
            'UPDATE "craft_users" SET "password"=\'ab\'\'cd' . REDACTOR_TEST_TOKEN . '\', "x"=1',
            'UPDATE "craft_users" SET "password"=\'[masked]\', "x"=1',
        ],
        'an empty pair value before another pair' => [
            'UPDATE "t" SET "password"=\'\', "token"=\'' . REDACTOR_TEST_TOKEN . '\'',
            'UPDATE "t" SET "password"=\'\', "token"=\'[masked]\'',
        ],
        'a PostgreSQL pair value over several lines' => [
            "UPDATE \"t\" SET \"privateKey\"='-----BEGIN PRIVATE KEY-----\nMIIEvQIBADANBgkqhkiG9w0BAQEFAASC\n-----END PRIVATE KEY-----' WHERE \"id\"=1",
            "UPDATE \"t\" SET \"privateKey\"='[masked]' WHERE \"id\"=1",
        ],
        'a bcrypt hash in prose' => [
            'Hash ' . REDACTOR_TEST_HASH . ' did not verify',
            'Hash [masked] did not verify',
        ],
        'a bcrypt hash cut short' => [
            'Stored $2y$13$abcdefghij',
            'Stored [masked]',
        ],
        'an argon2id hash in a binding list' => [
            'select * from users where password = ? (bindings: ' . REDACTOR_TEST_ARGON . ')',
            'select * from users where password = ? (bindings: [masked])',
        ],
    ]);

    it('leaves personal data, placeholders and ordinary SQL in a message as they are', function(string $message) {
        expect(Redactor::message($message))->toBe($message);
    })->with([
        'NULL and DEFAULT for credential columns' => ['INSERT INTO `t` (`id`, `token`, `apiKey`) VALUES (1, NULL, DEFAULT)'],
        'NULL for credential columns in an update' => ['UPDATE `craft_users` SET `password`=NULL, "token"=null WHERE `id`=5'],
        'project config rows with no credential path' => ["INSERT INTO `craft_projectconfig` (`path`, `value`) VALUES ('system.name', '\\\"Shop\\\"'), ('plugins.shop.settings.mode', '\\\"live\\\"')"],
        'placeholders in SQL that failed to prepare' => ["Failed to prepare SQL: INSERT INTO `t` (`id`, `token`) VALUES (:qp0, :qp1)"],
        'key, code and handle columns in an insert' => ["INSERT INTO `craft_x` (`key`, `code`, `handle`) VALUES ('k1', 'c1', 'h1')"],
        'key, code and handle columns in an update' => ["UPDATE `craft_x` SET `key`='k1', `code`='c1', `handle`='h1' WHERE `id`=2"],
        'a user name and email in a PostgreSQL update' => ['UPDATE "craft_users" SET "username"=\'siobhan\', "email"=\'siobhan@example.test\' WHERE "id"=5'],
        'a duplicate entry on an ordinary key' => ["SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'siobhan' for key 'craft_users.craft_idx_username'"],
        'a mismatched tuple with no credential column' => ["INSERT INTO `t` (`id`, `name`) VALUES (1, 'a', 'b')"],
        'an IN list on an ordinary column' => ["SELECT * FROM `t` WHERE `id` IN (1, 2, 3)"],
        'a PostgreSQL key detail on an ordinary column' => ['DETAIL:  Key (email)=(siobhan@example.test) already exists.'],
        'a qualified ordinary column' => ['WHERE "s"."userId"=5 AND `s`.`uid`=\'x\''],
        'prose about inserting values' => ["Could not insert into the cart (items) values (3) for o'brien"],
    ]);

    it('masks values given by the caller wherever they appear, and collects every quoted value it masked', function() {
        $values = new MaskedValues();
        $values->add('givenValue123');
        $values->add('short');
        $masked = Redactor::chainMessage("Duplicate entry 'givenValue123' for key 'x'; short stays\nUPDATE `t` SET `apiKey`='pairValue4567', `token`='tok1' WHERE `id`=1", 2000, $values);

        expect($masked)->toBe("Duplicate entry '[masked]' for key 'x'; short stays\nUPDATE `t` SET `apiKey`='[masked]', `token`='[masked]' WHERE `id`=1")
            ->and($values->all())->toBe(['givenValue123', 'short', 'pairValue4567', 'tok1'])
            ->and($values->repeatable())->toBe(['givenValue123', 'pairValue4567']);
    });

    it('collects SQL values with their escapes undone, and masks repeats of either form', function() {
        $values = new MaskedValues();
        $masked = Redactor::chainMessage("REPLACE INTO `t` (`id`, `apiKey`) VALUES (1, 'it\\'s,secret')\nKey was it's,secret and it\\'s,secret", 2000, $values);

        expect($masked)->toBe("REPLACE INTO `t` (`id`, `apiKey`) VALUES (1, '[masked]')\nKey was [masked] and [masked]")
            ->and($values->all())->toBe(["it\\'s,secret", "it's,secret"]);
    });

    it('does not collect an unquoted pair value', function() {
        $values = new MaskedValues();
        $masked = Redactor::chainMessage('Login form posted password=undefined; token: abc123XYZ', 2000, $values);

        expect($masked)->toBe('Login form posted password=[masked]; token: [masked]')
            ->and($values->all())->toBe([]);
    });

    it('keeps each value once, and the starts a database shortens a long one to for the last repeat step only', function() {
        $long = 'jwt' . str_repeat('A1b2C3d4', 31);
        $values = new MaskedValues();
        $values->add($long);
        $values->add($long);
        $values->add('short123');
        $values->add('');
        $values->add('ab[masked]cdefghijk');

        expect($values->all())->toBe([$long, 'short123'])
            ->and($values->has('short123'))->toBeTrue()
            ->and($values->has('12345678'))->toBeFalse()
            ->and($values->repeatable())->toBe([$long, 'short123'])
            ->and($values->repeatable(true))->toBe([$long, mb_substr($long, 0, 192), mb_strcut($long, 0, 64), 'short123'])
            ->and($values->hasStartingWith(substr($long, 0, 61)))->toBeTrue()
            ->and($values->hasStartingWith('short12'))->toBeTrue()
            ->and($values->hasStartingWith('short1234'))->toBeFalse()
            ->and($values->hasStartingWith('jwtX'))->toBeFalse();
    });

    it('masks a credential whole where an earlier link masked a value that shares its start or that it starts with', function() {
        $first = redactorTestJwt('5', 'SigAAAAaaaa1111bbbbCCCCdddd2222eeee');
        $second = redactorTestJwt('7', 'SigZZZZzzzz9999yyyyXXXXwwww8888vvvv');
        $values = new MaskedValues();
        Redactor::chainMessage("The SQL being executed was: INSERT INTO `craft_oauth` (`accessToken`) VALUES ('$first'), ('tokSecret12345')", 2000, $values);

        expect(Redactor::chainMessage("The SQL being executed was: INSERT INTO `craft_oauth` (`accessToken`) VALUES ('$second')", 500, $values))
            ->toBe("The SQL being executed was: INSERT INTO `craft_oauth` (`accessToken`) VALUES ('[masked]')")
            ->and(Redactor::chainMessage("Duplicate entry 'tokSecret12345TailPart99' for key 'craft_t.craft_idx_" . REDACTOR_TEST_INDEX . "'\nINSERT INTO `t` (`apiKey`) VALUES ('tokSecret12345TailPart99')", 500, $values))
            ->toBe("Duplicate entry '[masked]' for key 'craft_t.craft_idx_" . REDACTOR_TEST_INDEX . "'\nINSERT INTO `t` (`apiKey`) VALUES ('[masked]')");
    });

    it('masks a credential whole where it holds a value an earlier link masked, in its own link and the next', function(string $message, string $next, string $credential) {
        $values = new MaskedValues();
        Redactor::chainMessage("Could not refresh the access token\nThe SQL being executed was: UPDATE `craft_oauth` SET `accessToken`='tokSecret12345' WHERE `id`=5", 2000, $values);

        expect(Redactor::chainMessage($message, 500, $values))->toBe(str_replace($credential, Redactor::MASK, $message))
            ->and(Redactor::chainMessage($next, 500, $values))->toBe(str_replace($credential, Redactor::MASK, $next));
    })->with([
        'a PostgreSQL failing row, the credential starting with it' => [
            "SQLSTATE[23502]: Not null violation: 7 ERROR:  null value in column \"userId\"\nDETAIL:  Failing row contains (null, tokSecret12345TailPart99).\nThe SQL being executed was: INSERT INTO \"craft_keys\" (\"userId\", \"apiKey\") VALUES (NULL, 'tokSecret12345TailPart99')",
            "SQLSTATE[23502]: Not null violation: 7 ERROR:  null value in column \"userId\"\nDETAIL:  Failing row contains (null, tokSecret12345TailPart99).",
            'tokSecret12345TailPart99',
        ],
        'a MySQL duplicate entry, the credential ending with it' => [
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'HeadPart99tokSecret12345' for key 'craft_keys.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_keys` (`apiKey`) VALUES ('HeadPart99tokSecret12345')",
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'HeadPart99tokSecret12345' for key 'craft_keys.craft_idx_" . REDACTOR_TEST_INDEX . "'",
            'HeadPart99tokSecret12345',
        ],
        'a MySQL duplicate entry, the credential holding it in the middle' => [
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '5-Head99tokSecret12345Tail99' for key 'craft_keys.craft_idx_" . REDACTOR_TEST_INDEX . "'\nThe SQL being executed was: INSERT INTO `craft_keys` (`userId`, `apiKey`) VALUES (5, 'Head99tokSecret12345Tail99')",
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '5-Head99tokSecret12345Tail99' for key 'craft_keys.craft_idx_" . REDACTOR_TEST_INDEX . "'",
            'Head99tokSecret12345Tail99',
        ],
    ]);

    it('leaves out every later link once a message is left out, as a value it held was never collected', function() {
        $values = new MaskedValues();
        $left = Redactor::chainMessage(redactorTestRepeat(str_repeat('Key (', 50) . ')=(', 32768), 2000, $values);

        expect($left)->toBe(Redactor::UNMASKABLE_MESSAGE)
            ->and($values->isAbandoned())->toBeTrue()
            ->and(Redactor::chainMessage('Nothing to mask here', 500, $values))->toBe(Redactor::UNMASKABLE_MESSAGE)
            ->and(Redactor::chainMessage(null, 500, $values))->toBeNull()
            ->and((new MaskedValues())->isAbandoned())->toBeFalse();
    });

    it('stays the same when masked again, wherever the limit cuts a batch the masks have grown', function() {
        $rows = implode(', ', array_map(fn(int $i): string => "($i, 'a$i', 'name $i')", range(1, 140)));
        $changed = [];

        foreach (range(0, 59) as $pad) {
            $once = (string)Redactor::message('INSERT INTO `t` (`id`, `token`, `name`) VALUES ' . str_repeat(' ', $pad) . $rows);

            if (Redactor::message($once) !== $once) {
                $changed[] = $pad;
            }
        }

        expect($changed)->toBe([]);
    });

    it('keeps message() free of any argument it could hand values back through', function() {
        $parameters = (new ReflectionMethod(Redactor::class, 'message'))->getParameters();

        expect(array_map(fn(ReflectionParameter $p): string => $p->getName(), $parameters))->toBe(['text', 'max'])
            ->and(array_filter($parameters, fn(ReflectionParameter $p): bool => $p->isPassedByReference()))->toBe([]);
    });

    it('takes as many known values as it allows without slowing down', function() {
        $values = new MaskedValues();
        $start = microtime(true);

        foreach (range(1, MaskedValues::MAX_VALUES) as $i) {
            $values->add(sprintf('given%07d', $i));
        }

        $values->add('given0000001');
        $masked = Redactor::chainMessage('short text with given0000042 in it', 2000, $values);

        expect($masked)->toBe('short text with [masked] in it')
            ->and(count($values->all()))->toBe(MaskedValues::MAX_VALUES)
            ->and(microtime(true) - $start)->toBeLessThan(0.25);
    });

    it('leaves out a message once more values are known than it allows', function() {
        $values = new MaskedValues();

        foreach (range(1, MaskedValues::MAX_VALUES + 1) as $i) {
            $values->add(sprintf('given%07d', $i));
        }

        expect(Redactor::chainMessage('short text with given0000042 in it', 2000, $values))->toBe(Redactor::UNMASKABLE_MESSAGE);
    });

    it('keeps the duplicate entry path of a project config batch the limit cuts', function(int $shift) {
        $quote = fn(string $s): string => "'" . addcslashes($s, "\\'\"") . "'";
        $rows = [];

        foreach (range(1, 40) as $i) {
            $rows[] = '(' . $quote("fields.uid-$i.type") . ', ' . $quote((string)json_encode('craft\\fields\\PlainText')) . ')';
            $rows[] = '(' . $quote("plugins.seomatic.settings.option$i") . ', ' . $quote((string)json_encode("value $i")) . ')';
        }

        $pdo = "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'plugins.seomatic.settings.option1' for key 'craft_projectconfig.PRIMARY'";
        $full = $pdo . "\nThe SQL being executed was: INSERT INTO `craft_projectconfig` (`path`, `value`) VALUES " . implode(', ', $rows);
        $message = substr($full, 0, $shift) . substr($full, 2000);
        $masked = (string)Redactor::message($message);
        $values = new MaskedValues();
        Redactor::chainMessage($message, 2000, $values);

        expect(strtok($masked, "\n"))->toBe($pdo)
            ->and(substr_count($masked, 'PlainText'))->toBeGreaterThanOrEqual(substr_count(substr($message, 0, 2000), 'PlainText') - 1)
            ->and(Redactor::message($masked))->toBe($masked)
            ->and(Redactor::chainMessage($pdo, 500, $values))->toBe($pdo);
    })->with([
        'cut inside a path' => [1980],
        'cut inside a field type value' => [2000],
    ]);

    it('masks a credential value the limit cuts in half', function() {
        $start = "INSERT INTO `t` (`name`, `token`) VALUES ('" . str_repeat('x', 1940);
        $message = $start . "', 'secretValue123456')";
        $kept = 2000 - strlen($start) - 4;

        expect($kept)->toBeGreaterThan(0)->toBeLessThan(17)
            ->and(Redactor::message($message))->toBe("INSERT INTO `t` (`name`, `token`) VALUES ('[masked]")
            ->and(Redactor::message($message))->not->toContain(substr('secretValue123456', 0, $kept));
    });

    it('stays fast and does not throw on pathological input', function(string $input) {
        $start = microtime(true);
        $masked = Redactor::message($input);

        expect($masked)->toBeString()
            ->and($masked)->not->toBe(Redactor::UNMASKABLE_MESSAGE)
            ->and(microtime(true) - $start)->toBeLessThan(0.05);
    })->with([
        'key details with escaped quotes' => [str_repeat("Key (\\'", 300)],
        'bare pairs' => [str_repeat('a=', 1000)],
        'open block comments' => [str_repeat("INSERT INTO `t` (`token`) VALUES (/*", 50)],
        'line comments in a tuple' => ["INSERT INTO `t` (`token`) VALUES (" . str_repeat("--\n", 600)],
        'repeated masked values' => ["INSERT INTO `t` (`token`) VALUES " . implode(', ', array_map(fn(int $i): string => "('value{$i}abcdefgh')", range(1, 70)))],
        'repeated insert heads' => [str_repeat("INSERT INTO `t` (`token`) VALUES ('", 100)],
        'repeated quoted qualifiers' => [str_repeat('`a`.', 1000)],
        'repeated PostgreSQL qualifiers' => [str_repeat('"s".', 1000)],
        'open brackets' => [str_repeat('(', 5000)],
        'open quotes after a credential name' => [str_repeat("password='\\", 500)],
        'escaped JSON quotes' => [str_repeat('\\"apiKey\\":\\"', 500)],
        'hash prefixes' => [str_repeat('$2y$10$', 500)],
        'key details' => [str_repeat('Key (token)=(', 300)],
        'IN lists' => [str_repeat('`token` IN (', 300)],
        'duplicate entries' => [str_repeat("Duplicate entry '", 300)],
        'one long word' => [str_repeat('a', 5000)],
        'key details on an ordinary column' => [redactorTestRepeat('Key (a)=(', 2000)],
        'key details on a quoted ordinary column' => [redactorTestRepeat('Key ("a")=(', 2000)],
        'key details whose values open a string' => [redactorTestRepeat("Key (a)=('", 2000)],
        'key details whose values open a block comment' => [redactorTestRepeat('Key (a)=(/*', 2000)],
        'key column lists that never close' => [redactorTestRepeat('Key (', 2000)],
        'key column lists with a comma that never close' => [redactorTestRepeat('Key (a, ', 2000)],
    ]);

    it('stays fast on text whose SQL takes too long to read, masking it or leaving it out', function(string $unit, int $bytes, float $seconds) {
        $start = microtime(true);
        $masked = Redactor::message(redactorTestRepeat($unit, $bytes));

        expect($masked)->toBeString()
            ->and(microtime(true) - $start)->toBeLessThan($seconds);
    })->with([
        'line comments after insert, 2 KB' => ['INSERT --', 2000, 0.05],
        'block comments after insert, 2 KB' => ['INSERT /*', 2000, 0.05],
        'block comments in a column list, 2 KB' => ['INSERT t (/*', 2000, 0.05],
        'line comments in a column list, 2 KB' => ['INSERT t (a, --', 2000, 0.05],
        'line comments after insert, 32 KB' => ['INSERT --', 32768, 0.1],
        'block comments after insert, 32 KB' => ['INSERT /*', 32768, 0.1],
        'block comments in a column list, 32 KB' => ['INSERT t (/*', 32768, 0.1],
        'line comments in a column list, 32 KB' => ['INSERT t (a, --', 32768, 0.1],
    ]);

    it('stays fast when one message is read for SQL several times, and masking again changes nothing', function(string $input, float $seconds) {
        $start = microtime(true);
        $masked = Redactor::message($input);
        $took = microtime(true) - $start;

        expect($masked)->toBeString()
            ->and($took)->toBeLessThan($seconds)
            ->and(Redactor::message($masked))->toBe($masked);
    })->with([
        'collected values and nested key text, 2 KB' => [redactorTestManyReads(1500, 0), 0.05],
        'collected values whose masks push the text past the limit, 2 KB' => [redactorTestManyReads(1760, 0), 0.05],
        'collected values and nested key text, 32 KB' => [redactorTestManyReads(1500, 30000), 0.1],
        'collected values whose masks push the text past the limit, 32 KB' => [redactorTestManyReads(1760, 30000), 0.1],
    ]);

    it('leaves out a message whose SQL would take too long to read', function(string $unit) {
        $start = microtime(true);
        $masked = Redactor::message(redactorTestRepeat($unit, 32768));

        expect($masked)->toBe(Redactor::UNMASKABLE_MESSAGE)
            ->and(microtime(true) - $start)->toBeLessThan(0.1);
    })->with([
        'nested key column lists' => [str_repeat('Key (', 50) . ')=('],
        'line comments after insert' => ['INSERT --'],
    ]);

    it('stays fast on a long message whose values are read past the limit', function(string $input) {
        $start = microtime(true);
        $masked = Redactor::message($input);

        expect($masked)->toBeString()
            ->and($masked)->not->toBe(Redactor::UNMASKABLE_MESSAGE)
            ->and(microtime(true) - $start)->toBeLessThan(0.1);
    })->with([
        'a long batch insert' => ["INSERT INTO `t` (`id`, `token`) VALUES " . implode(', ', array_map(fn(int $i): string => "($i, 'value{$i}abcdefgh')", range(1, 5000)))],
        'repeated insert heads' => [str_repeat("INSERT INTO `t` (`token`) VALUES ('", 3000)],
        'IN lists' => [str_repeat('`token` IN (', 8000)],
        'key details on their own lines' => [str_repeat("Key (token)=(x)\n", 6000)],
        'key details on one line' => [str_repeat('Key (token)=(x) ', 6000)],
        'key details on one line, with a known short value' => ["INSERT INTO `t` (`token`) VALUES ('x')\n" . str_repeat('Key (ref)=(x) ', 6000)],
        'key details with escaped quotes' => [str_repeat("Key (\\'", 15000)],
        'duplicate entries' => [str_repeat("Duplicate entry '5-a-b-c-d-e-f' for key 'k'\n", 2000)],
        'duplicate entries, with a known value' => ["INSERT INTO `t` (`token`) VALUES ('tokSecret12345')\n" . str_repeat("Duplicate entry '5-a-b-c-d-e-f-g-h-i-j-k-l-m-n' for key 'k'\n", 2000)],
        'open brackets' => [str_repeat('(', 100000)],
        'key details on an ordinary column' => [redactorTestRepeat('Key (a)=(', 32768)],
        'key details on a quoted ordinary column' => [redactorTestRepeat('Key ("a")=(', 32768)],
        'key details whose values open a string' => [redactorTestRepeat("Key (a)=('", 32768)],
        'key details whose values open a block comment' => [redactorTestRepeat('Key (a)=(/*', 32768)],
        'key column lists that never close' => [redactorTestRepeat('Key (', 32768)],
        'key column lists with a comma that never close' => [redactorTestRepeat('Key (a, ', 32768)],
    ]);

    it('cuts an anonymous class name after @anonymous and leaves other names alone', function() {
        $anonymous = get_class(new class extends Exception {
        });
        $global = get_class(new class {
        });

        expect($anonymous)->toContain("\0")
            ->and(Redactor::className($anonymous))->toBe('Exception@anonymous')
            ->and(Redactor::className($global))->toBe('class@anonymous')
            ->and(Redactor::className('App\\Error\\ShelfException'))->toBe('App\\Error\\ShelfException');
    });
});

// Synthetic credentials only: a random token, a 40-character hex hash and a base64url token.
const REDACTOR_TEST_ROUTE_TOKEN = 'Qm7xT2pLr9Vk4Nw8Zs3B';
const REDACTOR_TEST_HEX = '9f86d081884c7d659a2feaa0c55ad015a3bf4f1b';
const REDACTOR_TEST_B64URL = 'aGVsbG8tdG9rZW4tMTIzNDU2Nzg5MA';

describe('Redactor on tokens in routes', function() {
    it('masks a token after a path keyword and keeps the route', function(string $path, string $expected) {
        expect(Redactor::maskPath($path))->toBe($expected)
            ->and(Redactor::maskPath($expected))->toBe($expected);
    })->with([
        'magic' => ['/magic/' . REDACTOR_TEST_ROUTE_TOKEN, '/magic/[masked]'],
        'magic-link' => ['/account/magic-link/' . REDACTOR_TEST_ROUTE_TOKEN, '/account/magic-link/[masked]'],
        'reset-password' => ['/reset-password/' . REDACTOR_TEST_HEX, '/reset-password/[masked]'],
        'camelCase keyword' => ['/account/resetPassword/' . REDACTOR_TEST_HEX, '/account/resetPassword/[masked]'],
        'snake_case keyword in capitals' => ['/RESET_PASSWORD/' . REDACTOR_TEST_HEX, '/RESET_PASSWORD/[masked]'],
        'verify-email with a numeric user ID before the hash' => ['/verify-email/42/' . REDACTOR_TEST_HEX . '/', '/verify-email/42/[masked]/'],
        'activate' => ['/activate/' . REDACTOR_TEST_ROUTE_TOKEN . '/done', '/activate/[masked]/done'],
        'confirm' => ['/newsletter/confirm/' . REDACTOR_TEST_HEX, '/newsletter/confirm/[masked]'],
        'invite with a UUID' => ['/invite/' . REDACTOR_TEST_UID, '/invite/[masked]'],
        'unsubscribe with base64url' => ['/unsubscribe/' . REDACTOR_TEST_B64URL, '/unsubscribe/[masked]'],
        'token' => ['/api/token/' . REDACTOR_TEST_ROUTE_TOKEN, '/api/token/[masked]'],
        'a keyword holding a credential fragment' => ['/forgot-password/' . REDACTOR_TEST_ROUTE_TOKEN, '/forgot-password/[masked]'],
        'a session ID' => ['/api/session/abcd1234efgh5678ijkl', '/api/session/[masked]'],
        'a percent-encoded token' => ['/confirm/Ab12%2BCd34%3DEf56Gh78', '/confirm/[masked]'],
        'a token with dots and tildes' => ['/token/abc.def-123_ghi~456jkl', '/token/[masked]'],
        'a session ID as a segment parameter' => ['/shop;jsessionid=ABC123DEF456/cart', '/shop;jsessionid=[masked]/cart'],
        'a JSON Web Token in any segment' => ['/api/' . redactorTestJwt('5', 'c2lnbmF0dXJl') . '/items', '/api/[masked]/items'],
    ]);

    it('keeps ordinary IDs, UUIDs, numbers, slugs and long names in a path', function(string $path) {
        expect(Redactor::maskPath($path))->toBe($path)
            ->and(Redactor::path('https://shop.test' . $path))->toBe($path);
    })->with([
        'a UUID not after a keyword' => ['/orders/' . REDACTOR_TEST_UID],
        'a long numeric ID' => ['/entries/1234567890123456789'],
        'a numeric code after a keyword' => ['/verify-email/123456'],
        'a slug after a keyword' => ['/unsubscribe/weekly-digest-2024'],
        'a word after a keyword' => ['/confirm/order/123'],
        'a short page after a keyword' => ['/reset/thank-you'],
        'a hex file name not after a keyword' => ['/assets/images/' . REDACTOR_TEST_HEX . '.jpg'],
        'a long slug' => ['/blog/a-very-long-article-slug-about-tokens-and-sessions'],
        'a long random-looking name not after a keyword' => ['/downloads/' . REDACTOR_TEST_ROUTE_TOKEN],
        'a keyword at the end' => ['/magic/'],
        'a mask already there' => ['/magic/[masked]'],
    ]);

    it('masks path tokens in a request URL, a fragment route and a nested address, and keeps the rest', function(string $url, string $expected) {
        expect(Redactor::url($url))->toBe($expected)
            ->and(Redactor::url($expected))->toBe($expected);
    })->with([
        'a magic link' => ['https://shop.test/magic/' . REDACTOR_TEST_ROUTE_TOKEN . '?utm_source=email', 'https://shop.test/magic/[masked]?utm_source=email'],
        'an OAuth callback' => ['https://shop.test/auth/callback?code=c0d3Xy12&state=st4teAb9&tab=2', 'https://shop.test/auth/callback?code=%5Bmasked%5D&state=%5Bmasked%5D&tab=2'],
        'Craft\'s verify-email link keeps the user UID' => ['https://shop.test/actions/users/verify-email?code=' . REDACTOR_TEST_ROUTE_TOKEN . '&id=' . REDACTOR_TEST_UID, 'https://shop.test/actions/users/verify-email?code=%5Bmasked%5D&id=' . REDACTOR_TEST_UID],
        'Craft\'s set-password link keeps the user UID' => ['https://shop.test/admin/set-password?code=' . REDACTOR_TEST_ROUTE_TOKEN . '&id=' . REDACTOR_TEST_UID, 'https://shop.test/admin/set-password?code=%5Bmasked%5D&id=' . REDACTOR_TEST_UID],
        'a host that holds a keyword' => ['https://token.example.test/' . REDACTOR_TEST_ROUTE_TOKEN, 'https://token.example.test/' . REDACTOR_TEST_ROUTE_TOKEN],
        'a fragment route' => ['https://app.test/#/magic/' . REDACTOR_TEST_ROUTE_TOKEN, 'https://app.test/#/magic/[masked]'],
        'a fragment route with a query' => ['https://app.test/#/reset-password/' . REDACTOR_TEST_HEX . '?step=2', 'https://app.test/#/reset-password/[masked]?step=2'],
        'a percent-encoded callback in a redirect' => [
            'https://shop.test/login?redirect=https%3A%2F%2Fshop.test%2Fauth%2Fcallback%3Fcode%3Dc0d3Xy12%26state%3Dst4teAb9',
            'https://shop.test/login?redirect=https%3A%2F%2Fshop.test%2Fauth%2Fcallback%3Fcode%3D%5Bmasked%5D%26state%3D%5Bmasked%5D',
        ],
        'a path token in an unencoded next' => ['https://shop.test/login?next=/reset-password/' . REDACTOR_TEST_HEX, 'https://shop.test/login?next=/reset-password/[masked]'],
        'a JSON Web Token under an ordinary name' => ['https://shop.test/a?data=' . redactorTestJwt('5', 'c2lnbmF0dXJl') . '&page=2', 'https://shop.test/a?data=%5Bmasked%5D&page=2'],
        'an encoded address with nothing to mask' => ['https://shop.test/login?redirect=https%3A%2F%2Fshop.test%2Fcart%3Fstep%3D2', 'https://shop.test/login?redirect=https%3A%2F%2Fshop.test%2Fcart%3Fstep%3D2'],
    ]);

    it('masks a path token in the stored page path', function() {
        expect(Redactor::path('https://shop.test/reset-password/' . REDACTOR_TEST_HEX . '?step=2'))->toBe('/reset-password/[masked]')
            ->and(Redactor::path('/magic/' . REDACTOR_TEST_ROUTE_TOKEN))->toBe('/magic/[masked]');
    });

    it('masks path tokens in an address or bare path in a message', function(string $message, string $expected) {
        expect(Redactor::message($message))->toBe($expected)
            ->and(Redactor::message($expected))->toBe($expected);
    })->with([
        'a magic link' => ['Magic link https://shop.test/magic/' . REDACTOR_TEST_ROUTE_TOKEN . ' has expired.', 'Magic link https://shop.test/magic/[masked] has expired.'],
        'a bare path' => ['No route for /reset-password/' . REDACTOR_TEST_HEX, 'No route for /reset-password/[masked]'],
        'a full stop after the token' => ['See /invite/' . REDACTOR_TEST_ROUTE_TOKEN . '.', 'See /invite/[masked].'],
        'a path in brackets' => ['Failed (/unsubscribe/' . REDACTOR_TEST_B64URL . ')', 'Failed (/unsubscribe/[masked])'],
        'a path and its query' => ["Redirect failed\nGET /verify-email/42/" . REDACTOR_TEST_HEX . '?expires=1&signature=abc123', "Redirect failed\nGET /verify-email/42/[masked]?expires=1&signature=[masked]"],
    ]);
});

describe('Redactor on OAuth values and tokens in free text', function() {
    it('masks OAuth and token pairs in a message, however they are written', function(string $message, string $expected) {
        expect(Redactor::message($message))->toBe($expected)
            ->and(Redactor::message($expected))->toBe($expected)
            ->and(Redactor::freeText($message))->toBe($expected);
    })->with([
        'state and code in prose' => ['Invalid grant (state=Zq8Lm3Xv9Rt2 code=4/0AY0e-g7Qx)', 'Invalid grant (state=[masked] code=[masked])'],
        'state and code in JSON' => ['Callback body {"code":"Ab12Cd34Ef56","state":"Gh78Ij90Kl12"}', 'Callback body {"code":"[masked]","state":"[masked]"}'],
        'a state in capitals' => ['Bad STATE=Zq8Lm3Xv9Rt2', 'Bad STATE=[masked]'],
        'a state after a semicolon' => ['cb;state=Zq8Lm3Xv9Rt2;x=1', 'cb;state=[masked];x=1'],
        'a mixed-case state with no digits' => ['state=QmxTpLrVkNwZsBaxCd rejected', 'state=[masked] rejected'],
        'access_token' => ['Upstream sent access_token=ya29.a0AfH6SMBx77', 'Upstream sent access_token=[masked]'],
        'id_token' => ['Rejected id_token=' . redactorTestJwt('5', 'c2lnbmF0dXJl'), 'Rejected id_token=[masked]'],
        'refresh_token' => ['Rejected refresh_token=1//0gLx7Qm2Rx9', 'Rejected refresh_token=[masked]'],
        'client_secret' => ['Config client_secret=GOCSPX-x7Yz3Qm', 'Config client_secret=[masked]'],
        'a PKCE code_verifier' => ['Sent code_verifier=dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk', 'Sent code_verifier=[masked]'],
        'a SAML response' => ['Got SAMLResponse=PHNhbWxwOlJlc3BvbnNl', 'Got SAMLResponse=[masked]'],
        'a JSON Web Token on its own' => ['Token ' . redactorTestJwt('5', 'c2lnbmF0dXJl') . ' was refused', 'Token [masked] was refused'],
    ]);

    it('keeps ordinary codes, states, IDs and long strings in a message', function(string $message) {
        expect(Redactor::message($message))->toBe($message)
            ->and(Redactor::freeText($message))->toBe($message);
    })->with([
        'a word for a state' => ['Order moved to state=processing'],
        'a short state' => ['Shipping state=NY10001'],
        'an HTTP status code' => ['Upstream code=404 again'],
        'an exit code' => ['Process exited with code=127'],
        'an error code in capitals' => ['Lookup code=ERR_TIMEOUT failed'],
        'a PHP variable' => ['Undefined $code = "Ab12Cd34Ef56" here'],
        'a property' => ['Read $e->code = "Ab12Cd34Ef56"'],
        'a UUID' => ['Order ' . REDACTOR_TEST_UID . ' failed'],
        'a numeric ID in a path' => ['Entry 1234567 at /entries/1234567 not found'],
        'a hex file name' => ['Asset /assets/' . REDACTOR_TEST_HEX . '.jpg is missing'],
        'a slug after a keyword' => ['Template /unsubscribe/weekly-digest-2024 not found'],
        'a long random string with no keyword' => ['Checksum Qm7xT2pLr9Vk4Nw8Zs3BQm7xT2pLr9 mismatch'],
        'a file path' => ['in /var/www/html/vendor/craftcms/cms/src/controllers/UsersController.php:1234'],
        'a static call on a class named for a session' => ['app\\services\\SignedInSession::buildPage(): Argument #1 ($id) must be of type array, null given'],
        'a method on a class named for tokens' => ['Call to undefined method craft\\services\\Tokens::createPreviewToken()'],
    ]);

    it('masks in free text what a message masks, but not the SQL', function() {
        $text = 'Retry https://u:pw@api.test/v1?api_key=k1 with Bearer abcdefgh12345 and $2y$13$abcdefghijklmnopqrstuv';

        expect(Redactor::freeText($text))->toBe('Retry https://u:[masked]@api.test/v1?api_key=[masked] with Bearer [masked] and [masked]')
            ->and(Redactor::freeText("INSERT INTO `t` (`token`) VALUES ('" . REDACTOR_TEST_TOKEN . "')"))->toContain(REDACTOR_TEST_TOKEN)
            ->and(Redactor::freeText("ab\xFFcd"))->toBe(Redactor::MASK);
    });
});

describe('Redactor on request headers', function() {
    it('masks a header whole by its name, however it is written', function(string $name) {
        expect(Redactor::header($name, 'v4lue-Qm7xT2pLr9'))->toBe(Redactor::MASK);
    })->with([
        'X-Auth-Token' => ['X-Auth-Token'],
        'lower case' => ['x-auth-token'],
        'snake case in capitals' => ['X_AUTH_TOKEN'],
        'camel case' => ['XAuthToken'],
        'X-Auth' => ['X-Auth'],
        'X-Auth-User' => ['X-Auth-User'],
        'X-CSRF-Token' => ['X-CSRF-Token'],
        'X-Session-Id' => ['X-Session-Id'],
        'X-Hub-Signature-256' => ['X-Hub-Signature-256'],
        'X-Client-Credential' => ['X-Client-Credential'],
        'X-Account-Password' => ['X-Account-Password'],
        'X-Webhook-Secret' => ['X-Webhook-Secret'],
        'X-ApiKey' => ['X-ApiKey'],
        'X-Goog-Api-Key' => ['X-Goog-Api-Key'],
        'Ocp-Apim-Subscription-Key' => ['Ocp-Apim-Subscription-Key'],
        'X-Amz-Security-Token' => ['X-Amz-Security-Token'],
        'Cookie' => ['Cookie'],
    ]);

    it('keeps the headers that only look like credentials, and ordinary ones', function(string $name, string $value) {
        expect(Redactor::header($name, $value))->toBe($value);
    })->with([
        'Content-Type' => ['Content-Type', 'application/json'],
        'Accept' => ['Accept', 'text/html,application/xhtml+xml;q=0.9'],
        ':authority' => [':authority', 'shop.test'],
        'Sec-WebSocket-Key' => ['Sec-WebSocket-Key', 'dGhlIHNhbXBsZSBub25jZQ=='],
        'Idempotency-Key' => ['Idempotency-Key', REDACTOR_TEST_UID],
        'Access-Control-Request-Headers' => ['Access-Control-Request-Headers', 'authorization,x-api-key'],
        'X-Request-Id' => ['X-Request-Id', REDACTOR_TEST_UID],
        'If-None-Match' => ['If-None-Match', 'W/"' . REDACTOR_TEST_HEX . '"'],
        'User-Agent' => ['User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'],
        'a plan named Basic' => ['X-Plan', 'Basic tier'],
    ]);

    it('masks a value carrying an authentication scheme whatever the header is called', function(string $value) {
        expect(Redactor::header('X-Upstream', $value))->toBe(Redactor::MASK);
    })->with([
        'Bearer' => ['Bearer abcdefgh12345678'],
        'Basic' => ['Basic dXNlcjpwYXNzd29yZA=='],
        'Digest' => ['Digest username="ann", response="6629fae49393a05397450978507c4ef1"'],
        'NTLM' => ['NTLM TlRMTVNTUAABAAAAB4IIog=='],
        'AWS' => ['AWS4-HMAC-SHA256 Credential=AKIDEXAMPLE/20261215/eu-west-1/s3/aws4_request'],
    ]);

    it('masks credentials inside an ordinary header value', function(string $name, string $value, string $expected) {
        expect(Redactor::header($name, $value))->toBe($expected);
    })->with([
        'a path token in an address header' => ['X-Original-URL', '/magic/' . REDACTOR_TEST_ROUTE_TOKEN, '/magic/[masked]'],
        'a Referer with a path token and a code' => ['Referer', 'https://shop.test/reset-password/' . REDACTOR_TEST_HEX . '?code=c1', 'https://shop.test/reset-password/[masked]?code=%5Bmasked%5D'],
        'a token pair with no address' => ['X-Trace', 'token=abc123def; region=eu', 'token=[masked]; region=eu'],
        'an OAuth state in text' => ['X-Debug', 'callback state=Zq8Lm3Xv9Rt2', 'callback state=[masked]'],
        'a JSON Web Token' => ['X-Data', redactorTestJwt('5', 'c2lnbmF0dXJl'), Redactor::MASK],
    ]);
});
