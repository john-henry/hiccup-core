<?php

use johnhenry\hiccupcore\CapturePolicy;
use johnhenry\hiccupcore\Fingerprinter;
use johnhenry\hiccupcore\PolicyConfig;

it('decides what to record', function(?int $status, bool $loggedIn, PolicyConfig $config, bool $expected) {
    $policy = new CapturePolicy(new Fingerprinter('/app'));

    expect($policy->shouldRecord(new RuntimeException('x'), $status, $loggedIn, $config))->toBe($expected);
})->with([
    'disabled' => [500, false, new PolicyConfig(enabled: false), false],
    'ignored class' => [500, false, new PolicyConfig(ignoredExceptions: [RuntimeException::class]), false],
    'ignored base class' => [500, false, new PolicyConfig(ignoredExceptions: [Throwable::class]), false],
    'no status' => [null, false, new PolicyConfig(), true],
    '404' => [404, true, new PolicyConfig(), false],
    '403 logged in' => [403, true, new PolicyConfig(), true],
    '403 logged in, 403s off' => [403, true, new PolicyConfig(recordUser403s: false), false],
    '403 anonymous' => [403, false, new PolicyConfig(), false],
    '503' => [503, false, new PolicyConfig(), false],
    'other 4xx' => [422, true, new PolicyConfig(), false],
    '500' => [500, false, new PolicyConfig(), true],
    '502' => [502, false, new PolicyConfig(), true],
]);

it('matches ignored classes against the unwrapped Twig cause', function() {
    $cause = new InvalidArgumentException('inner');
    $wrapped = new Twig\Error\RuntimeError('outer', -1, null, $cause);
    $policy = new CapturePolicy(new Fingerprinter('/app'));

    expect($policy->shouldRecord($wrapped, 500, false, new PolicyConfig(ignoredExceptions: [InvalidArgumentException::class])))->toBeFalse();
});

it('lets an ignored class win over a missing status code', function() {
    $policy = new CapturePolicy(new Fingerprinter('/app'));

    expect($policy->shouldRecord(new RuntimeException('x'), null, false, new PolicyConfig(ignoredExceptions: [RuntimeException::class])))->toBeFalse();
});

it('lets disabled win over everything', function() {
    $policy = new CapturePolicy(new Fingerprinter('/app'));

    expect($policy->shouldRecord(new RuntimeException('x'), null, true, new PolicyConfig(enabled: false)))->toBeFalse()
        ->and($policy->shouldRecord(new RuntimeException('x'), 500, true, new PolicyConfig(enabled: false)))->toBeFalse();
});

it('matches ignored classes written with a leading backslash', function() {
    $policy = new CapturePolicy(new Fingerprinter('/app'));

    expect($policy->shouldRecord(new RuntimeException('x'), 500, false, new PolicyConfig(ignoredExceptions: ['\\' . RuntimeException::class])))->toBeFalse();
});

it('records a 400 only for a failed form submission with the setting on', function(?int $status, bool $isCsrf, PolicyConfig $config, bool $expected) {
    $policy = new CapturePolicy(new Fingerprinter('/app'));

    expect($policy->shouldRecord(new RuntimeException('x'), $status, false, $config, $isCsrf))->toBe($expected);
})->with([
    'csrf, setting on' => [400, true, new PolicyConfig(recordCsrfFailures: true), true],
    'csrf, setting off' => [400, true, new PolicyConfig(), false],
    'other 400, setting on' => [400, false, new PolicyConfig(recordCsrfFailures: true), false],
    'other 400, setting off' => [400, false, new PolicyConfig(), false],
    'csrf flag on a 500 stays recorded' => [500, true, new PolicyConfig(), true],
    'csrf flag on a 404 stays dropped' => [404, true, new PolicyConfig(recordCsrfFailures: true), false],
    'disabled wins' => [400, true, new PolicyConfig(enabled: false, recordCsrfFailures: true), false],
]);

it('lets an ignored class win over a failed form submission', function() {
    $policy = new CapturePolicy(new Fingerprinter('/app'));
    $config = new PolicyConfig(ignoredExceptions: [RuntimeException::class], recordCsrfFailures: true);

    expect($policy->shouldRecord(new RuntimeException('x'), 400, false, $config, true))->toBeFalse();
});
