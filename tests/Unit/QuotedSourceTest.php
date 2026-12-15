<?php

use johnhenry\hiccupcore\CredentialNames;
use johnhenry\hiccupcore\QuotedSource;

describe('QuotedSource', function() {
    it('masks string values given to credential names', function(string $line, string $masked) {
        expect(QuotedSource::maskLine($line))->toBe($masked);
    })->with([
        'array key' => ["        'password' => 'hunter2',", "        'password' => '[masked]',"],
        'double-quoted key' => ['    "apiKey" => "sk_live_1",', '    "apiKey" => "[masked]",'],
        'JSON pair' => ['{"token": "abc", "page": "2"}', '{"token": "[masked]", "page": "2"}'],
        'variable' => ['$apiKey = \'sk_live_2\';', '$apiKey = \'[masked]\';'],
        'property' => ['$this->clientSecret = "s3";', '$this->clientSecret = "[masked]";'],
        'constant' => ["const API_KEY = 'k';", "const API_KEY = '[masked]';"],
        'escaped quote' => ["'password' => 'it\\'s',", "'password' => '[masked]',"],
    ]);

    it('leaves other lines alone', function(string $line) {
        expect(QuotedSource::maskLine($line))->toBe($line);
    })->with([
        "'title' => 'Home',",
        "'password' => App::env('SMTP_PASSWORD'),",
        'if ($password === \'\') {',
        '$name = "Jane";',
        '{{ entry.title }}',
    ]);
});

describe('QuotedSource names', function() {
    it('keeps short generic names readable in quoted code and still masks credentials', function(string $line, string $expected) {
        expect(QuotedSource::maskLine($line))->toBe($expected);
    })->with([
        'key variable' => ["\$key = 'handle';", "\$key = 'handle';"],
        'code key' => ["'code' => 'X1',", "'code' => 'X1',"],
        's variable' => ["\$s = 'search';", "\$s = 'search';"],
        'hash key' => ["'hash' => 'abc',", "'hash' => 'abc',"],
        'sig variable' => ["\$sig = 'v';", "\$sig = 'v';"],
        'password key' => ["'password' => 'x',", "'password' => '[masked]',"],
    ]);

    it('uses the full list for requests and the subset for source code', function() {
        foreach (CredentialNames::NAMES_NOT_IN_SOURCE_CODE as $name) {
            expect(CredentialNames::matches($name))->toBeTrue()
                ->and(CredentialNames::matchesInSourceCode($name))->toBeFalse();
        }

        expect(CredentialNames::matchesInSourceCode('apiKey'))->toBeTrue()
            ->and(CredentialNames::matchesInSourceCode('pwd'))->toBeTrue();
    });
});

describe('QuotedSource assignment forms', function() {
    it('masks credentials set by array index, define() and key-style names', function(string $line, string $expected) {
        expect(QuotedSource::maskLine($line))->toBe($expected);
    })->with([
        'array index' => ["\$x['password'] = 'v';", "\$x['password'] = '[masked]';"],
        'env index' => ["\$_ENV['DB_PASSWORD'] = \"v\";", "\$_ENV['DB_PASSWORD'] = \"[masked]\";"],
        'define' => ["define('API_SECRET', 'v');", "define('API_SECRET', '[masked]');"],
        'privateKey' => ["'privateKey' => 'v',", "'privateKey' => '[masked]',"],
        'accessKey' => ["\$accessKey = 'v';", "\$accessKey = '[masked]';"],
        'secretKey' => ["\$this->secretKey = 'v';", "\$this->secretKey = '[masked]';"],
        'mixed case' => ["\$SMTP_Passwd = 'v';", "\$SMTP_Passwd = '[masked]';"],
    ]);

    it('leaves function calls, comparisons and numbers alone', function(string $line) {
        expect(QuotedSource::maskLine($line))->toBe($line);
    })->with([
        "\$user->setPassword('x');",
        "setPassword('x');",
        "'password' => 1234,",
        "\$x['password'] = 1234;",
        "if (\$x['password'] == 'v') {",
        "define('API_SECRET', 42);",
        "\$x['title'] = 'Home';",
    ]);
});

describe('QuotedSource compound assignments', function() {
    it('masks .= and ??= assignments to credential names', function(string $line, string $expected) {
        expect(QuotedSource::maskLine($line))->toBe($expected);
    })->with([
        'concat variable' => ["\$password .= 'tail';", "\$password .= '[masked]';"],
        'coalesce variable' => ["\$apiKey ??= 'default';", "\$apiKey ??= '[masked]';"],
        'coalesce property' => ["\$this->token ??= \"t\";", "\$this->token ??= \"[masked]\";"],
        'concat index' => ["\$x['password'] .= 'v';", "\$x['password'] .= '[masked]';"],
    ]);

    it('leaves compound assignments to other names alone', function() {
        expect(QuotedSource::maskLine("\$title .= 'Home';"))->toBe("\$title .= 'Home';")
            ->and(QuotedSource::maskLine("\$key ??= 'handle';"))->toBe("\$key ??= 'handle';");
    });
});
