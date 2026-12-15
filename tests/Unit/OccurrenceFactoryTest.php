<?php

use johnhenry\hiccupcore\Fingerprinter;
use johnhenry\hiccupcore\MaskedValues;
use johnhenry\hiccupcore\Occurrence;
use johnhenry\hiccupcore\OccurrenceFactory;
use johnhenry\hiccupcore\Redactor;
use johnhenry\hiccupcore\Source;
use johnhenry\hiccupcore\UserContext;

/**
 * Builds a factory rooted at a fixed base path.
 *
 * @return OccurrenceFactory
 */
function makeFactory(): OccurrenceFactory
{
    return new OccurrenceFactory(new Fingerprinter('/var/www'), '/var/www', 'production');
}

it('redacts the url, referrer and trace and caps the message', function() {
    $e = new RuntimeException(str_repeat('x', 3000));
    $user = new UserContext(5, ['members'], null, null, null, 'POST', 'https://a.test/x?token=abc&page=2');

    $o = makeFactory()->fromThrowable(
        $e,
        Source::WEB,
        'https://a.test/checkout?password=hunter2&a=1',
        500,
        $user,
        new DateTimeImmutable('2026-01-01'),
    );

    expect($o->url)->toBe('https://a.test/checkout?password=%5Bmasked%5D&a=1')
        ->and(mb_strlen($o->message))->toBe(2000)
        ->and($o->userContext->referrer)->toBe('https://a.test/x?token=%5Bmasked%5D&page=2')
        ->and($o->class)->toBe(RuntimeException::class)
        ->and($o->environment)->toBe('production')
        ->and($o->statusCode)->toBe(500);

    foreach ($o->frames as $frame) {
        expect($frame)->not->toHaveKey('args');
    }
});

// The fingerprint of an exception is its class and location, so masking never moves it.
it('masks a route token in the url, the path tag, the referrer and the message, and keeps the fingerprint', function() {
    $token = 'Qm7xT2pLr9Vk4Nw8Zs3B';
    $e = new RuntimeException("Magic link /magic/$token expired (state=Zq8Lm3Xv9Rt2)");
    $user = new UserContext(5, [], null, null, null, 'GET', "https://a.test/reset-password/$token");

    $o = makeFactory()->fromThrowable($e, Source::WEB, "https://a.test/magic/$token?code=c1", 410, $user, new DateTimeImmutable('2026-01-01'));

    expect($o->url)->toBe('https://a.test/magic/[masked]?code=%5Bmasked%5D')
        ->and($o->tags['path'])->toBe(['/magic/[masked]'])
        ->and($o->userContext->referrer)->toBe('https://a.test/reset-password/[masked]')
        ->and($o->message)->toBe('Magic link /magic/[masked] expired (state=[masked])')
        ->and($o->fingerprint)->toBe((new Fingerprinter('/var/www'))->fingerprint($e));
});

// A log message's fingerprint is read from its masked text.
it('changes a log message\'s fingerprint only when it holds a credential', function() {
    $fp = new Fingerprinter('/var/www');
    $plain = 'Order 42 moved to state=processing at /orders/5f0c1a2b-1c2d-4e3f-8a9b-0c1d2e3f4a5b';
    $withToken = 'Magic link /magic/Qm7xT2pLr9Vk4Nw8Zs3B expired';
    $factory = makeFactory();

    expect($factory->fromLogMessage('application', $plain, null, null, new DateTimeImmutable('2026-01-01'))->fingerprint)
        ->toBe($fp->fingerprintLog('application', $plain))
        ->and($factory->fromLogMessage('application', $withToken, null, null, new DateTimeImmutable('2026-01-01'))->fingerprint)
        ->toBe($fp->fingerprintLog('application', 'Magic link /magic/[masked] expired'))
        ->not->toBe($fp->fingerprintLog('application', $withToken));
});

it('masks a stored message and chain again, and changes nothing on what it masked', function() {
    $chain = [
        ['class' => 'PDOException', 'message' => 'Link https://a.test/magic/Qm7xT2pLr9Vk4Nw8Zs3B refused', 'file' => 'a.php', 'line' => 1],
        ['class' => 'Odd'],
    ];

    [$message, $masked] = OccurrenceFactory::remaskMessages('Callback state=Zq8Lm3Xv9Rt2 failed', $chain);

    expect($message)->toBe('Callback state=[masked] failed')
        ->and($masked[0]['message'])->toBe('Link https://a.test/magic/[masked] refused')
        ->and($masked[0]['class'])->toBe('PDOException')
        ->and($masked[1])->toBe(['class' => 'Odd'])
        ->and(OccurrenceFactory::remaskMessages($message, $masked))->toBe([$message, $masked]);
});

it('adds source, path, group and plan tags', function() {
    $user = (new UserContext(5, ['members', 'staff']))->withPlan('pro');

    $o = makeFactory()->fromThrowable(
        new RuntimeException('x'),
        Source::WEB,
        'https://a.test/checkout?secret=1',
        null,
        $user,
        new DateTimeImmutable('2026-01-01'),
        ['site' => 'main'],
    );

    expect($o->tags['source'])->toBe(['web'])
        ->and($o->tags['path'])->toBe(['/checkout'])
        ->and($o->tags['group'])->toBe(['members', 'staff'])
        ->and($o->tags['plan'])->toBe(['pro'])
        ->and($o->tags['site'])->toBe(['main']);
});

it('omits path, group and plan when there is nothing to tag', function() {
    $o = makeFactory()->fromThrowable(
        new RuntimeException('x'),
        Source::CONSOLE,
        null,
        null,
        null,
        new DateTimeImmutable('2026-01-01'),
    );

    expect($o->tags)->toBe(['source' => ['console']])
        ->and($o->url)->toBeNull();
});

it('records the unwrapped class and the fingerprint location', function() {
    $e = new LogicException('x');
    $o = makeFactory()->fromThrowable($e, Source::QUEUE, null, null, null, new DateTimeImmutable('2026-01-01'));
    $fp = new Fingerprinter('/var/www');

    expect($o->fingerprint)->toBe($fp->fingerprint($e))
        ->and($o->file)->toBe($fp->location($e)['file'])
        ->and($o->line)->toBe($fp->location($e)['line']);
});

it('builds a log occurrence', function() {
    $o = makeFactory()->fromLogMessage(
        'application',
        str_repeat('y', 2500),
        'https://a.test/p?key=1',
        null,
        new DateTimeImmutable('2026-01-01'),
        ['site' => 'main'],
    );

    expect($o->class)->toBe('log:application')
        ->and($o->file)->toBe('')
        ->and($o->line)->toBe(0)
        ->and($o->frames)->toBe([])
        ->and($o->source)->toBe(Source::LOG)
        ->and(mb_strlen($o->message))->toBe(2000)
        ->and($o->url)->toBe('https://a.test/p?key=%5Bmasked%5D')
        ->and($o->tags['source'])->toBe(['log'])
        ->and($o->tags['path'])->toBe(['/p'])
        ->and($o->fingerprint)->toBe((new Fingerprinter('/var/www'))->fingerprintLog('application', str_repeat('y', 2000)));
});

it('groups log lines that differ only after the stored message ends', function() {
    $now = new DateTimeImmutable('2026-01-01');
    $a = makeFactory()->fromLogMessage('app', str_repeat('a', 2000) . 'tail one', null, null, $now);
    $b = makeFactory()->fromLogMessage('app', str_repeat('a', 2000) . 'tail two', null, null, $now);

    expect($a->fingerprint)->toBe($b->fingerprint);
});

it('caps the url and the referrer', function() {
    $user = new UserContext(1, [], null, null, null, 'GET', 'https://a.test/' . str_repeat('r', 3000));
    $o = makeFactory()->fromLogMessage('app', 'm', 'https://a.test/' . str_repeat('u', 3000), $user, new DateTimeImmutable('2026-01-01'));

    expect(mb_strlen($o->url))->toBe(2000)->and(mb_strlen($o->userContext->referrer))->toBe(2000);
});

it('cuts the class, file and environment to their column sizes', function() {
    $factory = new OccurrenceFactory(new Fingerprinter('/var/www'), '/var/www', str_repeat('e', 80));
    $now = new DateTimeImmutable('2026-01-01');

    $log = $factory->fromLogMessage(str_repeat('c', 300), 'm', null, null, $now);
    $thrown = $factory->fromThrowable(new RuntimeException('m'), Source::CONSOLE, null, null, null, $now);

    expect(mb_strlen($log->class))->toBe(Occurrence::MAX_CLASS_LENGTH)
        ->and(mb_strlen($log->environment))->toBe(Occurrence::MAX_ENVIRONMENT_LENGTH)
        ->and(mb_strlen($thrown->file))->toBeLessThanOrEqual(Occurrence::MAX_FILE_LENGTH);
});

it('applies the tag caps to built-in tags', function() {
    $groups = array_map(fn(int $i) => "g$i", range(1, 60));
    $o = makeFactory()->fromThrowable(
        new RuntimeException('x'),
        Source::WEB,
        null,
        null,
        new UserContext(1, $groups),
        new DateTimeImmutable('2026-01-01'),
    );

    expect($o->tags['group'])->toHaveCount(51)->and($o->tags['group'][50])->toBe('(other)');
});

it('keeps trace arguments out of the stored frames', function() {
    ini_set('zend.exception_ignore_args', '0');
    $thrower = function(string $secret) {
        return new RuntimeException('x');
    };
    $e = $thrower('s3cr3t-argument');

    expect(json_encode($e->getTrace()))->toContain('s3cr3t-argument');

    $o = makeFactory()->fromThrowable($e, Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'));

    expect(json_encode($o->frames))->not->toContain('s3cr3t-argument');
});

it('headlines a vendor throw by its in-app caller and keeps the throw site as the first frame', function() {
    $e = exceptionAt('/var/www/vendor/yiisoft/yii2/db/Schema.php', 677, [
        ['file' => '/var/www/vendor/yiisoft/yii2/db/Command.php', 'line' => 1300, 'class' => 'yii\db\Schema', 'function' => 'convertException'],
        ['file' => '/var/www/modules/site/Reports.php', 'line' => 88, 'class' => 'yii\db\Command', 'function' => 'execute'],
    ]);

    $o = makeFactory()->fromThrowable($e, Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'));

    expect($o->file)->toBe('modules/site/Reports.php')
        ->and($o->line)->toBe(88)
        ->and($o->fingerprint)->toBe((new Fingerprinter('/var/www'))->fingerprint($e))
        ->and($o->frames)->toHaveCount(3)
        ->and($o->frames[0])->toBe([
            'file' => 'vendor/yiisoft/yii2/db/Schema.php',
            'line' => 677,
            'class' => null,
            'function' => '',
            'thrown' => true,
        ])
        ->and($o->frames[2]['file'])->toBe('modules/site/Reports.php');
});

it('adds no throw-site frame when the error was thrown in-app', function() {
    $e = exceptionAt('/var/www/modules/site/Thrower.php', 5, [
        ['file' => '/var/www/modules/site/Caller.php', 'line' => 50, 'function' => 'run'],
    ]);

    $o = makeFactory()->fromThrowable($e, Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'));

    expect($o->file)->toBe('modules/site/Thrower.php')
        ->and($o->frames)->toHaveCount(1)
        ->and($o->frames[0])->not->toHaveKey('thrown');
});

it('stores an anonymous class as its parent and @anonymous, without the NUL byte or the path, in the class, the chain and the frames', function() {
    // The exception is built inside an anonymous class's method, so that class is in the trace too.
    $thrower = new class {
        public function fail(LogicException $cause): void
        {
            throw new class('outer', 0, $cause) extends RuntimeException {
            };
        }
    };

    try {
        $thrower->fail(new class('cause') extends LogicException {
        });
    } catch (RuntimeException $e) {
        $o = makeFactory()->fromThrowable($e, Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'));
    }

    $frameClasses = array_values(array_filter(array_column($o->frames, 'class')));

    expect(get_class($e))->toContain("\0")
        ->and($o->class)->toBe('RuntimeException@anonymous')
        ->and($o->chain[0]['class'])->toBe('LogicException@anonymous')
        ->and($frameClasses)->toContain('class@anonymous')
        ->and(json_encode([$o->class, $o->chain, $o->frames]))->not->toContain('\u0000')
        ->and(implode(' ', [$o->class, $o->chain[0]['class'], ...$frameClasses]))->not->toContain('.php');
});

it('masks credentials in the message, the chain and a log message before storing them', function() {
    $e = new RuntimeException(
        "Login failed at https://a.test/cb?code=abc123&state=xyz\nRetry with Bearer abcdef123456",
        0,
        new LogicException('Upstream https://b.test/x?token=t0k3n said no'),
    );

    $o = makeFactory()->fromThrowable($e, Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'));
    $log = makeFactory()->fromLogMessage('application', 'Sync failed for https://api.test/v1?api_key=sk_1', null, null, new DateTimeImmutable('2026-01-01'));
    $sameLog = makeFactory()->fromLogMessage('application', 'Sync failed for https://api.test/v1?api_key=sk_2', null, null, new DateTimeImmutable('2026-01-01'));

    expect($o->message)->toBe("Login failed at https://a.test/cb?code=[masked]&state=[masked]\nRetry with Bearer [masked]")
        ->and($o->chain[0]['message'])->toBe('Upstream https://b.test/x?token=[masked] said no')
        ->and($log->message)->toBe('Sync failed for https://api.test/v1?api_key=[masked]')
        ->and($sameLog->fingerprint)->toBe($log->fingerprint);
});

it('masks the credentials in a database exception\'s SQL and in the PDO exception behind it', function() {
    $token = 'sessP0ison98765abc';
    $hash = '$2y$13$abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0';
    $key = 'craft_tokens.craft_idx_QzWmXbVnChRlKfDgTyPjSuIeOa0918273645';
    $pdo = new PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '$token' for key '$key'");
    $e = new RuntimeException(
        $pdo->getMessage() . "\nThe SQL being executed was: INSERT INTO `craft_tokens` (`token`, `route`) VALUES ('$token', NULL)",
        0,
        $pdo,
    );
    $update = new RuntimeException(
        "SQLSTATE[HY000]: General error: 2006 MySQL server has gone away\nThe SQL being executed was: UPDATE `craft_users` SET `password`='$hash' WHERE `id`=5",
        0,
        new PDOException("Stored hash $hash was rejected"),
    );

    $o = makeFactory()->fromThrowable($e, Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'));
    $p = makeFactory()->fromThrowable($update, Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'));
    $stored = json_encode([$o->message, $o->chain, $p->message, $p->chain]);

    expect($stored)->not->toContain($token)
        ->and($stored)->not->toContain('$2y$13$')
        ->and($o->message)->toBe("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '[masked]' for key '$key'\nThe SQL being executed was: INSERT INTO `craft_tokens` (`token`, `route`) VALUES ('[masked]', NULL)")
        ->and($o->chain[0]['class'])->toBe(PDOException::class)
        ->and($o->chain[0]['message'])->toBe("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '[masked]' for key '$key'")
        ->and($p->message)->toEndWith("SET `password`='[masked]' WHERE `id`=5")
        ->and($p->chain[0]['message'])->toBe('Stored hash [masked] was rejected');
});

it('masks a value found in one link of the chain wherever a later link repeats it', function() {
    $token = 'linkP0ison24680xyz';
    $e = new RuntimeException('Saving the token failed', 0, new RuntimeException(
        "The SQL being executed was: INSERT INTO `craft_tokens` (`token`) VALUES ('$token')",
        0,
        new PDOException("Duplicate entry '$token' for key 'craft_tokens.craft_idx_QzWmXbVnChRlKfDgTyPjSuIeOa0918273645'"),
    ));

    $o = makeFactory()->fromThrowable($e, Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'));

    expect($o->message)->toBe('Saving the token failed')
        ->and($o->chain[0]['message'])->toEndWith("VALUES ('[masked]')")
        ->and($o->chain[1]['message'])->toStartWith("Duplicate entry '[masked]'")
        ->and(json_encode($o->chain))->not->toContain($token);
});

it('masks a shortened long value and a short value in a later link, by the values in the SQL', function() {
    $session = str_repeat('k9Zq', 25);
    $otp = 'a7Q2x9';
    $pdo = new PDOException("SQLSTATE[23502]: Not null violation\nDETAIL:  Failing row contains (12, null, " . substr($session, 0, 64) . '...).');
    $e = new RuntimeException(
        "Saving failed\nThe SQL being executed was: INSERT INTO \"craft_sessions\" (\"userId\", \"token\") VALUES (NULL, '$session')",
        0,
        $pdo,
    );
    $short = new RuntimeException(
        "The SQL being executed was: INSERT INTO `craft_otp` (`userId`, `otpToken`) VALUES (5, '$otp')",
        0,
        new PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '5-$otp' for key 'craft_otp.craft_idx_QzWmXbVnChRlKfDgTyPjSuIeOa0918273645'"),
    );

    $o = makeFactory()->fromThrowable($e, Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'));
    $p = makeFactory()->fromThrowable($short, Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'));

    expect($o->chain[0]['message'])->toEndWith('Failing row contains (12, null, [masked]...).')
        ->and($p->chain[0]['message'])->toContain("Duplicate entry '5-[masked]'")
        ->and(json_encode([$o->chain, $p->chain]))->not->toContain(substr($session, 0, 16))
        ->and(json_encode([$o->chain, $p->chain]))->not->toContain($otp);
});

it('masks a chain of six long messages in bounded time', function(string $unit) {
    $text = str_repeat($unit, intdiv(32768, strlen($unit)));
    $e = null;

    foreach (range(1, 6) as $link) {
        $e = new RuntimeException($text, 0, $e);
    }

    $start = microtime(true);
    $o = makeFactory()->fromThrowable($e, Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'));

    expect($o->chain)->toHaveCount(OccurrenceFactory::MAX_CHAIN)
        ->and(microtime(true) - $start)->toBeLessThan(0.5);
})->with([
    'key details on an ordinary column' => ['Key (a)=('],
    'key details on a quoted ordinary column' => ['Key ("a")=('],
    'key details whose values open a string' => ["Key (a)=('"],
    'key column lists that never close' => ['Key ('],
    'line comments after insert' => ['INSERT --'],
    'line comments in a column list' => ['INSERT t (a, --'],
]);

it('masks a chain of six 32 KB messages that each hold credential values and are read for SQL several times, in bounded time', function() {
    $nest = str_repeat('Key (', 50) . ')';
    $fill = fn(int $bytes): string => substr(str_repeat($nest, 400), 0, $bytes);
    $rows = fn(string $from, string $to): string => 'INSERT INTO `t` (`token`) VALUES ' . implode(',', array_map(fn(string $c): string => "('$c')", range($from, $to))) . "\n";
    $e = null;

    foreach (range(4, 0) as $i) {
        $e = new RuntimeException($rows(chr(ord('A') + $i * 4), chr(ord('A') + $i * 4 + 3)) . $fill(1900) . "\n" . str_repeat('x', 30000), 0, $e);
    }

    $e = new RuntimeException($rows('a', 't') . $fill(1800) . "\n" . str_repeat('x', 30000), 0, $e);
    $start = microtime(true);
    $o = makeFactory()->fromThrowable($e, Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'));

    expect($o->chain)->toHaveCount(OccurrenceFactory::MAX_CHAIN)
        ->and(microtime(true) - $start)->toBeLessThan(0.5);
});

it('leaves out a chain whose messages hold more credential values than can be masked in bounded time', function() {
    $list = function(string $prefix): string {
        $sql = 'SELECT 1 WHERE `token` IN (';

        for ($i = 0; strlen($sql) < 31999; $i++) {
            $sql .= sprintf("'%s\\n%06d',", $prefix, $i);
        }

        return rtrim($sql, ',') . ')';
    };
    $e = null;

    foreach (range(5, 0) as $i) {
        $e = new RuntimeException($list(chr(ord('a') + $i)), 0, $e);
    }

    $start = microtime(true);
    $o = makeFactory()->fromThrowable($e, Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'));

    expect($o->message)->toBe(Redactor::UNMASKABLE_MESSAGE)
        ->and(array_column($o->chain, 'message'))->each->toBe(Redactor::UNMASKABLE_MESSAGE)
        ->and(microtime(true) - $start)->toBeLessThan(0.5);
});

it('keeps a credential value list up to its limit masked as usual', function() {
    $values = new MaskedValues();

    foreach (range(1, MaskedValues::MAX_VALUES) as $i) {
        $values->add('tokSecret' . $i);
    }

    expect($values->isAbandoned())->toBeFalse()
        ->and($values->count())->toBe(MaskedValues::MAX_VALUES);

    $values->add('tokSecretOneTooMany');

    expect($values->isAbandoned())->toBeTrue()
        ->and($values->has('tokSecretOneTooMany'))->toBeFalse();
});

it('leaves out the exceptions behind a message that was left out, so a credential only it held is not stored', function(string $pdoText, string $sql) {
    $e = new RuntimeException($pdoText . "\nThe SQL being executed was: " . $sql, 0, new PDOException($pdoText));
    $o = makeFactory()->fromThrowable($e, Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'));

    expect($o->message)->toBe(Redactor::UNMASKABLE_MESSAGE)
        ->and($o->chain[0]['message'])->toBe(Redactor::UNMASKABLE_MESSAGE)
        ->and(json_encode([$o->message, $o->chain]))->not->toContain('tokSecret12345');
})->with([
    'a MySQL duplicate entry behind an update with a long note' => [
        "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'tokSecret12345' for key 'craft_t.craft_idx_QzWmXbVnChRlKfDgTyPjSuIeOa0918273645'",
        "UPDATE `craft_t` SET `token`='tokSecret12345', `note`='" . str_repeat(str_repeat('Key (', 50) . ')', 10) . "' WHERE `id`=5",
    ],
    'a PostgreSQL failing row behind an update with a long note' => [
        "SQLSTATE[23502]: Not null violation: 7 ERROR:  null value in column \"name\" of relation \"craft_keys\" violates not-null constraint\nDETAIL:  Failing row contains (5, null, tokSecret12345, " . substr(str_repeat('Key (', 50), 0, 64) . '...).',
        "UPDATE \"craft_keys\" SET \"name\"=NULL, \"apiToken\"='tokSecret12345', \"note\"='" . str_repeat(str_repeat('Key (', 50) . ')', 10) . "' WHERE \"id\"=5",
    ],
]);

it('records up to five previous exceptions, outermost first', function() {
    $previous = null;

    for ($i = 7; $i >= 2; $i--) {
        $previous = new RuntimeException($i === 2 ? str_repeat('m', 800) : "level $i", 0, $previous);
        (new ReflectionProperty(Exception::class, 'file'))->setValue($previous, "/var/www/modules/site/Level$i.php");
        (new ReflectionProperty(Exception::class, 'line'))->setValue($previous, $i * 10);
    }

    $e = new LogicException('outer', 0, $previous);
    $o = makeFactory()->fromThrowable($e, Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'));

    expect($o->chain)->toHaveCount(OccurrenceFactory::MAX_CHAIN)
        ->and($o->chain[0])->toBe([
            'class' => RuntimeException::class,
            'message' => str_repeat('m', 500),
            'file' => 'modules/site/Level2.php',
            'line' => 20,
        ])
        ->and($o->chain[1]['message'])->toBe('level 3')
        ->and($o->chain[4]['file'])->toBe('modules/site/Level6.php');
});

it('records an empty chain for a single exception', function() {
    $o = makeFactory()->fromThrowable(new RuntimeException('x'), Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'));

    expect($o->chain)->toBe([]);
});

it('does not change the fingerprint when only the chain differs', function() {
    $plain = exceptionAt('/var/www/modules/site/Thrower.php', 5, []);
    $chained = new RuntimeException('x', 0, new LogicException('cause'));
    (new ReflectionProperty(Exception::class, 'file'))->setValue($chained, '/var/www/modules/site/Thrower.php');
    (new ReflectionProperty(Exception::class, 'line'))->setValue($chained, 5);
    (new ReflectionProperty(Exception::class, 'trace'))->setValue($chained, []);

    $a = makeFactory()->fromThrowable($plain, Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'));
    $b = makeFactory()->fromThrowable($chained, Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'));

    expect($b->chain)->toHaveCount(1)
        ->and($b->fingerprint)->toBe($a->fingerprint);
});

it('keeps the chain when tags are added', function() {
    $e = new RuntimeException('x', 0, new LogicException('cause'));
    $o = makeFactory()->fromThrowable($e, Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'))
        ->withTags(['site' => 'main']);

    expect($o->chain[0]['class'])->toBe(LogicException::class);
});

it('stores the frames and message of the exception a Twig runtime error wraps, led by its throw site and then the template, and keeps the template fingerprint', function() {
    // A plugin's Twig variable throws while a plugin control panel template renders it.
    $inner = exceptionAt('/var/www/plugins/craft-link-audit/src/variables/LinkAuditVariable.php', 41, [
        ['file' => '/var/www/storage/runtime/compiled_templates/ab/cd1234.php', 'line' => 55, 'class' => 'johnhenry\linkaudit\variables\LinkAuditVariable', 'function' => 'brokenLinks'],
        ['file' => '/var/www/vendor/twig/twig/src/Template.php', 'line' => 393, 'class' => '__TwigTemplate_cd1234', 'function' => 'doDisplay'],
        ['file' => '/var/www/vendor/craftcms/cms/src/web/View.php', 'line' => 476, 'class' => 'Twig\Template', 'function' => 'render'],
        ['file' => '/var/www/plugins/craft-link-audit/src/controllers/ReportsController.php', 'line' => 30, 'class' => 'craft\web\Controller', 'function' => 'renderTemplate'],
    ]);
    $e = new Twig\Error\RuntimeError('An exception has been thrown during the rendering of a template ("x").', 12, new Twig\Source('', 'link-audit/index'), $inner);

    $o = makeFactory()->fromThrowable($e, Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'));

    expect($o->class)->toBe(RuntimeException::class)
        ->and($o->message)->toBe('x')
        ->and([$o->file, $o->line])->toBe(['templates:link-audit/index', 12])
        ->and($o->fingerprint)->toBe(sha1(RuntimeException::class . '|templates:link-audit/index|12'))
        ->and($o->frames[0])->toBe([
            'file' => 'plugins/craft-link-audit/src/variables/LinkAuditVariable.php',
            'line' => 41,
            'class' => null,
            'function' => '',
            'thrown' => true,
        ])
        ->and($o->frames[1])->toBe([
            'file' => 'templates:link-audit/index',
            'line' => 12,
            'class' => null,
            'function' => '',
        ])
        ->and(array_column($o->frames, 'file'))->toBe([
            'plugins/craft-link-audit/src/variables/LinkAuditVariable.php',
            'templates:link-audit/index',
            'storage/runtime/compiled_templates/ab/cd1234.php',
            'vendor/twig/twig/src/Template.php',
            'vendor/craftcms/cms/src/web/View.php',
            'plugins/craft-link-audit/src/controllers/ReportsController.php',
        ]);
});

it('keeps the template frame of a wrapped Twig error within the frame limit, ahead of the frames that are dropped', function() {
    $inner = exceptionAt('/var/www/vendor/craftcms/cms/src/helpers/Html.php', 9, array_fill(0, Redactor::MAX_FRAMES + 5, [
        'file' => '/var/www/vendor/twig/twig/src/Template.php',
        'line' => 393,
        'class' => 'Twig\Template',
        'function' => 'display',
    ]));
    $e = new Twig\Error\RuntimeError('wrapped', 4, new Twig\Source('', '_shop/cart'), $inner);

    $o = makeFactory()->fromThrowable($e, Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'));

    expect($o->frames)->toHaveCount(Redactor::MAX_FRAMES)
        ->and($o->frames[0]['thrown'] ?? false)->toBeTrue()
        ->and([$o->frames[1]['file'], $o->frames[1]['line']])->toBe(['templates:_shop/cart', 4])
        ->and(count(array_keys(array_column($o->frames, 'file'), 'templates:_shop/cart', true)))->toBe(1);
});

it('adds no template frame to a Twig error that wraps nothing, whose location already heads its frames', function() {
    $e = new Twig\Error\RuntimeError('Variable "x" does not exist.', 4, new Twig\Source('', '_shop/cart'));

    $o = makeFactory()->fromThrowable($e, Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'));

    expect([$o->file, $o->line])->toBe(['templates:_shop/cart', 4])
        ->and(array_column($o->frames, 'file'))->not->toContain('templates:_shop/cart');
});

it('starts the chain behind the exception a Twig runtime error wraps', function() {
    $inner = new RuntimeException('inner', 0, new LogicException('the cause'));
    $e = new Twig\Error\RuntimeError('An exception has been thrown during the rendering of a template.', -1, null, $inner);

    $o = makeFactory()->fromThrowable($e, Source::WEB, null, null, null, new DateTimeImmutable('2026-01-01'));

    expect($o->class)->toBe(RuntimeException::class)
        ->and($o->chain)->toHaveCount(1)
        ->and($o->chain[0]['class'])->toBe(LogicException::class)
        ->and($o->chain[0]['message'])->toBe('the cause');
});
