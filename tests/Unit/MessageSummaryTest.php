<?php

use johnhenry\hiccupcore\MessageSummary;

/**
 * Returns every rule's example as [class, message, summary, parts].
 *
 * @return list<array{0: string, 1: string, 2: ?string, 3: list<string>}>
 */
function messageSummaryRows(): array
{
    return [
        [
            'yii\db\Exception',
            'SQLSTATE[HY000]: General error: 2006 MySQL server has gone away',
            'MySQL server has gone away',
            ['SQLSTATE HY000', '2006'],
        ],
        [
            'yii\db\IntegrityException',
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'x' for key 'y'",
            "Duplicate entry 'x' for key 'y'",
            ['SQLSTATE 23000', '1062'],
        ],
        [
            'yii\db\Exception',
            'SQLSTATE[HY000] [2002] Connection refused',
            'Connection refused',
            ['SQLSTATE HY000', '2002'],
        ],
        [
            'Twig\Error\RuntimeError',
            'Variable "product" does not exist in "_shop/index.twig" at line 12.',
            'Variable "product" does not exist.',
            ['_shop/index.twig:12'],
        ],
        [
            'GuzzleHttp\Exception\ConnectException',
            'cURL error 28: Operation timed out after 5001 milliseconds (see https://curl.haxx.se/libcurl/c/libcurl-errors.html) for https://api.example.com/x',
            'Operation timed out after 5001 milliseconds for https://api.example.com/x',
            ['cURL error 28'],
        ],
        [
            'Error',
            'Call to a member function one() on null',
            'Call to a member function one() on null',
            [],
        ],
        [
            'RuntimeException',
            '',
            null,
            [],
        ],
        [
            'yii\base\Exception',
            'yii\base\Exception',
            null,
            [],
        ],
        [
            'RuntimeException',
            "First line of the message\nSecond line\nThird line",
            'First line of the message',
            [],
        ],
        [
            'log:application',
            'Order 12 could not be synced',
            'Order 12 could not be synced',
            ['Log category application'],
        ],
    ];
}

describe('MessageSummary', function() {
    it('takes the driver message from a SQLSTATE error and puts the codes on the class line', function() {
        expect(MessageSummary::summarise('yii\db\Exception', 'SQLSTATE[HY000]: General error: 2006 MySQL server has gone away'))
            ->toBe(['summary' => 'MySQL server has gone away', 'parts' => ['SQLSTATE HY000', '2006']]);
    });

    it('keeps the quoted values of a SQLSTATE driver message', function() {
        expect(MessageSummary::summarise('yii\db\IntegrityException', "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'x' for key 'y'"))
            ->toBe(['summary' => "Duplicate entry 'x' for key 'y'", 'parts' => ['SQLSTATE 23000', '1062']]);
    });

    it('takes PostgreSQL\'s ERROR: off the driver message', function() {
        expect(MessageSummary::summarise('yii\db\IntegrityException', "SQLSTATE[23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint \"x\"\nDETAIL:  Key (id)=(1) already exists."))
            ->toBe(['summary' => 'duplicate key value violates unique constraint "x"', 'parts' => ['SQLSTATE 23505', '7']]);
    });

    it('takes PostgreSQL\'s FATAL: and PANIC: off the driver message, in either form of first line', function(string $message, string $summary) {
        expect(MessageSummary::summarise('yii\db\Exception', $message)['summary'])->toBe($summary);
    })->with([
        'FATAL in a query error' => ['SQLSTATE[57P01]: Admin shutdown: 7 FATAL:  terminating connection due to administrator command', 'terminating connection due to administrator command'],
        'PANIC in a query error' => ['SQLSTATE[XX000]: Internal error: 7 PANIC:  could not write to file "pg_wal/xlogtemp"', 'could not write to file "pg_wal/xlogtemp"'],
        'FATAL in a connection error' => ['SQLSTATE[08006] [7] FATAL:  password authentication failed for user "craft"', 'password authentication failed for user "craft"'],
        'PANIC in a connection error' => ['SQLSTATE[08006] [7] PANIC:  could not locate a valid checkpoint record', 'could not locate a valid checkpoint record'],
        'nothing after the word' => ['SQLSTATE[08006] [7] FATAL: ', 'FATAL:'],
        'a translated word, which stays' => ['SQLSTATE[08006] [7] ВАЖНО:  пользователь "craft" не прошёл проверку подлинности', 'ВАЖНО:  пользователь "craft" не прошёл проверку подлинности'],
    ]);

    // Byte 0x85 is the second byte of each of these characters, and PCRE's \R without the u flag reads it as a line break.
    it('keeps a first line whole when it holds a character with the byte 0x85 in it', function(string $character) {
        $line = "Shelf {$character}lpha could not be loaded";

        expect(MessageSummary::summarise('RuntimeException', $line . "\nsecond line", null)['summary'])->toBe($line)
            ->and(MessageSummary::summarise('yii\db\Exception', "SQLSTATE[HY000]: General error: 1 {$line}")['summary'])->toBe($line);
    })->with([
        'Å' => ['Å'],
        'ą' => ['ą'],
        'х' => ['х'],
        'ゅ' => ['ゅ'],
    ]);

    it('takes the driver message from a PDO connection error and puts the codes on the class line', function() {
        expect(MessageSummary::summarise('yii\db\Exception', 'SQLSTATE[HY000] [2002] Connection refused'))
            ->toBe(['summary' => 'Connection refused', 'parts' => ['SQLSTATE HY000', '2002']]);
    });

    it('moves the template and line of a Twig error to the class line', function() {
        expect(MessageSummary::summarise('Twig\Error\RuntimeError', 'Variable "product" does not exist in "_shop/index.twig" at line 12.'))
            ->toBe(['summary' => 'Variable "product" does not exist.', 'parts' => ['_shop/index.twig:12']]);
    });

    it('takes the text of a cURL error and the URL it went to, without the link to the libcurl docs', function() {
        expect(MessageSummary::summarise('GuzzleHttp\Exception\ConnectException', 'cURL error 28: Operation timed out after 5001 milliseconds (see https://curl.haxx.se/libcurl/c/libcurl-errors.html) for https://api.example.com/x'))
            ->toBe(['summary' => 'Operation timed out after 5001 milliseconds for https://api.example.com/x', 'parts' => ['cURL error 28']])
            ->and(MessageSummary::summarise('GuzzleHttp\Exception\ConnectException', 'cURL error 7: Failed to connect to api.example.com port 443 (see https://curl.se/libcurl/c/libcurl-errors.html) for https://api.example.com/v1/orders?page=2')['summary'])
            ->toBe('Failed to connect to api.example.com port 443 for https://api.example.com/v1/orders?page=2')
            ->and(MessageSummary::summarise('GuzzleHttp\Exception\ConnectException', 'cURL error 35: OpenSSL SSL_connect: SSL_ERROR_SYSCALL (see the server log)')['summary'])
            ->toBe('OpenSSL SSL_connect: SSL_ERROR_SYSCALL (see the server log)');
    });

    it('uses any other message as it is', function() {
        expect(MessageSummary::summarise('Error', 'Call to a member function one() on null'))
            ->toBe(['summary' => 'Call to a member function one() on null', 'parts' => []]);
    });

    it('has no summary for an empty message', function() {
        expect(MessageSummary::summarise('RuntimeException', ''))
            ->toBe(['summary' => null, 'parts' => []])
            ->and(MessageSummary::summarise('RuntimeException', "  \n "))
            ->toBe(['summary' => null, 'parts' => []]);
    });

    it('has no summary when the message is the class name', function() {
        expect(MessageSummary::summarise('yii\base\Exception', 'yii\base\Exception'))
            ->toBe(['summary' => null, 'parts' => []]);
    });

    it('uses only the first line of a multi-line message', function() {
        expect(MessageSummary::summarise('RuntimeException', "First line of the message\nSecond line\r\nThird line"))
            ->toBe(['summary' => 'First line of the message', 'parts' => []]);
    });

    it('applies the SQLSTATE rule to the first line when the SQL follows', function() {
        expect(MessageSummary::summarise('yii\db\Exception', "SQLSTATE[HY000]: General error: 2006 MySQL server has gone away\nThe SQL being executed was: SELECT 1"))
            ->toBe(['summary' => 'MySQL server has gone away', 'parts' => ['SQLSTATE HY000', '2006']]);
    });

    it('names the log category of a log error and summarises its message as usual', function() {
        expect(MessageSummary::summarise('log:application', 'Order 12 could not be synced'))
            ->toBe(['summary' => 'Order 12 could not be synced', 'parts' => ['Log category application']])
            ->and(MessageSummary::summarise('log:commerce', 'cURL error 6: Could not resolve host: x.test (see https://curl.haxx.se/libcurl/c/libcurl-errors.html)'))
            ->toBe(['summary' => 'Could not resolve host: x.test', 'parts' => ['Log category commerce', 'cURL error 6']]);
    });

    it('clamps long messages to 140 characters on a word boundary', function() {
        $message = str_repeat('word ', 40) . 'end';
        $result = MessageSummary::summarise('RuntimeException', $message);
        $summary = (string)$result['summary'];

        expect(mb_strlen($summary))->toBeLessThanOrEqual(MessageSummary::MAX_LENGTH)
            ->and($summary)->toEndWith('word…')
            ->and(mb_substr($summary, 0, -1))->toBe(rtrim(mb_substr($summary, 0, -1)))
            ->and(str_starts_with($message, mb_substr($summary, 0, -1)))->toBeTrue();
    });

    it('cuts a long message with no spaces at the limit', function() {
        $summary = (string)MessageSummary::summarise('RuntimeException', str_repeat('é', 200))['summary'];

        expect(mb_strlen($summary))->toBe(MessageSummary::MAX_LENGTH)
            ->and($summary)->toEndWith('é…');
    });

    // Lengths are characters, so a cut never leaves half of a multibyte character.
    it('clamps multibyte text by characters, never splitting one', function(string $text, int $max, string $expected) {
        $clamped = MessageSummary::clamp($text, $max);

        expect($clamped)->toBe($expected)
            ->and(mb_strlen($clamped))->toBeLessThanOrEqual($max)
            ->and(mb_check_encoding($clamped, 'UTF-8'))->toBeTrue();
    })->with([
        'accented words' => ['Café crème brûlée déjà vu', 12, 'Café crème…'],
        'accents with no space' => [str_repeat('é', 20), 10, str_repeat('é', 9) . '…'],
        'an emoji at the cut' => ['Deploy 🔥🔥🔥 failed', 10, 'Deploy…'],
        'only emoji' => [str_repeat('🔥', 20), 5, '🔥🔥🔥🔥…'],
        'Chinese with no spaces' => ['数据库连接失败请稍后再试一次', 8, '数据库连接失败…'],
        'Japanese with no spaces' => ['データベースに接続できませんでした', 6, 'データベー…'],
        'short enough' => ['数据库', 3, '数据库'],
    ]);

    // Text that leaves the site is blanked before it is cut, so a cut can't leave part of an address.
    it('returns the whole first line, rules applied, when no length is given', function() {
        $long = str_repeat('word ', 60) . 'end';

        expect(MessageSummary::summarise('RuntimeException', $long . "\nsecond line", null))
            ->toBe(['summary' => $long, 'parts' => []])
            ->and(MessageSummary::summarise('PDOException', 'SQLSTATE[HY000] [2002] ' . $long, null))
            ->toBe(['summary' => $long, 'parts' => ['SQLSTATE HY000', '2002']])
            ->and(MessageSummary::summarise('RuntimeException', $long, 50)['summary'])
            ->toBe(MessageSummary::clamp($long, 50))
            ->and(MessageSummary::summarise('RuntimeException', '   ', null)['summary'])->toBeNull();
    });

    it('leaves a message of exactly 140 characters alone', function() {
        $message = str_repeat('a', 140);

        expect(MessageSummary::summarise('RuntimeException', $message)['summary'])->toBe($message);
    });

    it('leaves other rules alone when a new pattern matches', function() {
        $actual = array_map(
            fn(array $row) => MessageSummary::summarise($row[0], $row[1]),
            messageSummaryRows(),
        );
        $expected = array_map(
            fn(array $row) => ['summary' => $row[2], 'parts' => $row[3]],
            messageSummaryRows(),
        );

        expect($actual)->toBe($expected);
    });
});
