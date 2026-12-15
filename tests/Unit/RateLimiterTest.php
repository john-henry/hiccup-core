<?php

use johnhenry\hiccupcore\CounterStore;
use johnhenry\hiccupcore\RateLimiter;
use johnhenry\hiccupcore\tests\Support\ArrayCounterStore;

it('allows 30 of one error per minute', function() {
    $limiter = new RateLimiter(new ArrayCounterStore(), 30, 300);
    $now = new DateTimeImmutable('2026-11-26 10:00:05');
    $allowed = 0;

    for ($i = 0; $i < 40; $i++) {
        if ($limiter->allow('abc', $now)) {
            $allowed++;
        }
    }

    expect($allowed)->toBe(30);
});

it('starts a fresh count next minute', function() {
    $limiter = new RateLimiter(new ArrayCounterStore(), 2, 300);
    $now = new DateTimeImmutable('2026-11-26 10:00:05');

    $limiter->allow('abc', $now);
    $limiter->allow('abc', $now);

    expect($limiter->allow('abc', $now))->toBeFalse()
        ->and($limiter->allow('abc', $now->modify('+1 minute')))->toBeTrue();
});

it('caps the overall rate and does not count refused occurrences', function() {
    $store = new ArrayCounterStore();
    $limiter = new RateLimiter($store, 10, 3);
    $now = new DateTimeImmutable('2026-11-26 10:00:05');

    expect($limiter->allow('a', $now))->toBeTrue()
        ->and($limiter->allow('b', $now))->toBeTrue()
        ->and($limiter->allow('c', $now))->toBeTrue()
        ->and($limiter->allow('d', $now))->toBeFalse()
        ->and($store->values['hiccup:rate:202611261000'])->toBe(3)
        ->and($store->values)->not->toHaveKey('hiccup:rate:202611261000:d')
        ->and($store->ttls['hiccup:rate:202611261000:a'])->toBe(120);
});

it('allows when the store fails', function() {
    $store = new class() implements CounterStore {
        public function get(string $key): ?int
        {
            throw new RuntimeException('down');
        }

        public function set(string $key, int $value, int $ttlSeconds): void
        {
            throw new RuntimeException('down');
        }
    };

    expect((new RateLimiter($store, 1, 1))->allow('abc', new DateTimeImmutable()))->toBeTrue();
});

it('refuses on the per-error cap while the overall cap has room', function() {
    $limiter = new RateLimiter(new ArrayCounterStore(), 1, 300);
    $now = new DateTimeImmutable('2026-11-26 10:00:05');

    expect($limiter->allow('a', $now))->toBeTrue()
        ->and($limiter->allow('a', $now))->toBeFalse()
        ->and($limiter->allow('b', $now))->toBeTrue();
});

it('allows when only set() fails', function() {
    $store = new class() implements CounterStore {
        public function get(string $key): ?int
        {
            return null;
        }

        public function set(string $key, int $value, int $ttlSeconds): void
        {
            throw new RuntimeException('down');
        }
    };

    expect((new RateLimiter($store, 1, 1))->allow('abc', new DateTimeImmutable()))->toBeTrue();
});

it('keys the minute in UTC regardless of the caller timezone', function() {
    $store = new ArrayCounterStore();
    $limiter = new RateLimiter($store, 5, 5);

    $limiter->allow('a', new DateTimeImmutable('2026-11-26 10:00:05', new DateTimeZone('Europe/Dublin')));
    $limiter->allow('a', new DateTimeImmutable('2026-11-26 05:00:30', new DateTimeZone('America/New_York')));

    expect($store->values['hiccup:rate:202611261000'])->toBe(2);
});
