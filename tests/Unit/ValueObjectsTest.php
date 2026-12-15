<?php

use johnhenry\hiccupcore\Occurrence;
use johnhenry\hiccupcore\Source;
use johnhenry\hiccupcore\Status;
use johnhenry\hiccupcore\UserContext;

/**
 * Builds an occurrence with sensible defaults.
 *
 * @param array<string, mixed> $overrides Constructor arguments to replace.
 * @return Occurrence
 */
function makeOccurrence(array $overrides = []): Occurrence
{
    return new Occurrence(...array_merge([
        'fingerprint' => 'abc123',
        'class' => 'RuntimeException',
        'message' => 'Boom',
        'file' => '/var/www/html/src/Foo.php',
        'line' => 12,
        'source' => Source::WEB,
        'url' => 'https://example.com/foo',
        'statusCode' => 500,
        'frames' => [],
        'environment' => 'production',
        'occurredAt' => new DateTimeImmutable('2026-11-26 10:00:00', new DateTimeZone('UTC')),
        'userContext' => null,
    ], $overrides));
}

describe('Source and Status', function() {
    it('exposes the four sources', function() {
        expect([Source::WEB, Source::CONSOLE, Source::QUEUE, Source::LOG])
            ->toBe(['web', 'console', 'queue', 'log']);
    });

    it('exposes the three statuses', function() {
        expect([Status::UNRESOLVED, Status::SNOOZED, Status::RESOLVED])
            ->toBe(['unresolved', 'snoozed', 'resolved']);
    });
});

describe('UserContext', function() {
    it('applies the documented defaults', function() {
        $context = new UserContext(7);

        expect($context->userId)->toBe(7)
            ->and($context->groupHandles)->toBe([])
            ->and($context->plan)->toBeNull()
            ->and($context->cartId)->toBeNull()
            ->and($context->orderId)->toBeNull()
            ->and($context->method)->toBe('GET')
            ->and($context->referrer)->toBeNull();
    });

    it('returns a copy with the plan replaced', function() {
        $context = new UserContext(7, ['editors'], null, 3, 9, 'POST', 'https://x.test');
        $copy = $context->withPlan('pro');

        expect($copy)->not->toBe($context)
            ->and($copy->plan)->toBe('pro')
            ->and($context->plan)->toBeNull()
            ->and($copy->userId)->toBe(7)
            ->and($copy->groupHandles)->toBe(['editors'])
            ->and($copy->cartId)->toBe(3)
            ->and($copy->orderId)->toBe(9)
            ->and($copy->method)->toBe('POST')
            ->and($copy->referrer)->toBe('https://x.test');
    });
});

describe('Occurrence', function() {
    it('accepts every known source', function(string $source) {
        expect(makeOccurrence(['source' => $source])->source)->toBe($source);
    })->with(['web', 'console', 'queue', 'log']);

    it('rejects an unknown source', function() {
        makeOccurrence(['source' => 'cron']);
    })->throws(InvalidArgumentException::class);

    it('defaults to no tags', function() {
        expect(makeOccurrence()->tags)->toBe([]);
    });

    it('caps tag values at 100 characters', function() {
        $occurrence = makeOccurrence()->withTags(['path' => [str_repeat('a', 150)]]);

        expect($occurrence->tags['path'])->toBe([str_repeat('a', 100)]);
    });

    it('caps by characters, not bytes', function() {
        $occurrence = makeOccurrence()->withTags(['path' => [str_repeat('é', 150)]]);

        expect(mb_strlen($occurrence->tags['path'][0]))->toBe(100);
    });

    it('collapses values beyond 50 distinct per key into (other)', function() {
        $values = array_map(static fn(int $i): string => 'v' . $i, range(1, 60));
        $occurrence = makeOccurrence()->withTags(['plugin' => $values]);

        expect($occurrence->tags['plugin'])->toHaveCount(51)
            ->and($occurrence->tags['plugin'][0])->toBe('v1')
            ->and($occurrence->tags['plugin'][49])->toBe('v50')
            ->and($occurrence->tags['plugin'][50])->toBe('(other)');
    });

    it('does not count duplicates towards the distinct cap', function() {
        $values = array_merge(array_fill(0, 80, 'same'), ['other']);
        $occurrence = makeOccurrence()->withTags(['plugin' => $values]);

        expect($occurrence->tags['plugin'])->toBe(['same', 'other']);
    });

    it('merges new tags into existing ones without mutating the original', function() {
        $first = makeOccurrence()->withTags(['path' => ['/a'], 'site' => ['en']]);
        $second = $first->withTags(['path' => ['/b'], 'plan' => ['pro']]);

        expect($first->tags)->toBe(['path' => ['/a'], 'site' => ['en']])
            ->and($second->tags)->toBe([
                'path' => ['/a', '/b'],
                'site' => ['en'],
                'plan' => ['pro'],
            ]);
    });

    it('accepts a single string as a one-value list', function() {
        expect(makeOccurrence()->withTags(['site' => 'en'])->tags)->toBe(['site' => ['en']]);
    });

    it('keeps every other field when tags change', function() {
        $context = new UserContext(1);
        $occurrence = makeOccurrence(['userContext' => $context])->withTags(['site' => ['en']]);

        expect($occurrence->fingerprint)->toBe('abc123')
            ->and($occurrence->userContext)->toBe($context)
            ->and($occurrence->line)->toBe(12);
    });
});
