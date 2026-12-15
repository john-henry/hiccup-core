<?php

use johnhenry\hiccupcore\CredentialNames;

describe('CredentialNames', function() {
    it('matches a name however it is cased or joined', function(string $name) {
        expect(CredentialNames::matches($name))->toBeTrue()
            ->and(CredentialNames::matchesInSourceCode($name))->toBeTrue();
    })->with([
        'api_key' => ['api_key'],
        'Api-Key' => ['Api-Key'],
        'apiKey' => ['apiKey'],
        'a nested password' => ['user[password]'],
        'a session token column' => ['token'],
        'a password column' => ['password'],
        'a date column named after the password, over-masked on purpose' => ['lastPasswordChangeDate'],
    ]);

    it('matches Craft\'s recovery code and verification code columns', function(string $name) {
        expect(CredentialNames::matches($name))->toBeTrue()
            ->and(CredentialNames::matchesInSourceCode($name))->toBeTrue();
    })->with([
        'recoveryCodes' => ['recoveryCodes'],
        'recovery_code' => ['recovery_code'],
        'verificationCode' => ['verificationCode'],
        'verification-code' => ['verification-code'],
    ]);

    it('keeps verification code as a whole name, so a longer column is no credential', function() {
        expect(CredentialNames::matches('verificationCodeIssuedDate'))->toBeFalse();
    });

    it('matches key and code everywhere but in source code and SQL', function(string $name) {
        expect(CredentialNames::matches($name))->toBeTrue()
            ->and(CredentialNames::matchesInSourceCode($name))->toBeFalse();
    })->with(['key', 'code', 's', 'hash', 'sig']);

    it('matches no personal or ordinary column', function(string $name) {
        expect(CredentialNames::matches($name))->toBeFalse()
            ->and(CredentialNames::matchesInSourceCode($name))->toBeFalse();
    })->with(['username', 'email', 'handle', 'author', 'keyword', 'dateCreated', 'uid', 'userId']);

    it('matches card fields only under a payment form', function() {
        expect(CredentialNames::matches('paymentForm[stripe][number]'))->toBeTrue()
            ->and(CredentialNames::matches('number'))->toBeFalse();
    });

    it('matches SAML responses and artifacts everywhere', function(string $name) {
        expect(CredentialNames::matches($name))->toBeTrue()
            ->and(CredentialNames::matchesInSourceCode($name))->toBeTrue();
    })->with(['SAMLResponse', 'SAMLart', 'saml_response']);

    // OAuth sends `state` as a top-level parameter; nested, as in `address[state]`, it is a region.
    it('matches state only on its own, and never in source code', function() {
        expect(CredentialNames::matches('state'))->toBeTrue()
            ->and(CredentialNames::matches('State'))->toBeTrue()
            ->and(CredentialNames::matchesPath(['state']))->toBeTrue()
            ->and(CredentialNames::matches('address[state]'))->toBeFalse()
            ->and(CredentialNames::matchesPath(['order', 'state']))->toBeFalse()
            ->and(CredentialNames::matches('RelayState'))->toBeFalse()
            ->and(CredentialNames::matches('stateCode'))->toBeFalse()
            ->and(CredentialNames::matchesInSourceCode('state'))->toBeFalse()
            ->and(CredentialNames::matchesHeader('State'))->toBeFalse();
    });

    it('matches credential headers', function() {
        expect(CredentialNames::matchesHeader('Proxy-Authorization'))->toBeTrue()
            ->and(CredentialNames::matchesHeader('Set-Cookie'))->toBeTrue()
            ->and(CredentialNames::matchesHeader('Accept'))->toBeFalse();
    });

    it('matches a header whose name holds a credential word or ends in key, however it is written', function(string $name) {
        expect(CredentialNames::matchesHeader($name))->toBeTrue();
    })->with([
        'X-Auth-Token', 'x-auth-token', 'X_AUTH_TOKEN', 'XAuthToken', 'X-Auth', 'X-Authenticated-User',
        'X-Session', 'X-Hub-Signature-256', 'X-Client-Credentials', 'X-User-Password', 'X-Secret',
        'X-Api-Key', 'X-APIKEY', 'Ocp-Apim-Subscription-Key', 'X-Functions-Key',
    ]);

    it('keeps the headers on the allowlist and ordinary headers', function(string $name) {
        expect(CredentialNames::matchesHeader($name))->toBeFalse();
    })->with([
        ':authority', 'Content-Type', 'Content-Length', 'Accept', 'Accept-Language', 'Cache-Control',
        'Access-Control-Request-Headers', 'Access-Control-Allow-Credentials', 'Sec-WebSocket-Key',
        'Idempotency-Key', 'X-Request-Id', 'X-Forwarded-For', 'Referer', 'User-Agent',
    ]);

    it('matches the path keywords before a token, however they are written', function(string $segment) {
        expect(CredentialNames::matchesPathKeyword($segment))->toBeTrue();
    })->with([
        'magic', 'magic-link', 'Magic_Link', 'reset', 'reset-password', 'resetPassword', 'RESET_PASSWORD',
        'verify', 'verify-email', 'activate', 'confirm', 'invite', 'unsubscribe', 'token',
        'forgot-password', 'sessions', 'verify;jsessionid=x',
    ]);

    it('matches no ordinary path segment as a keyword', function(string $segment) {
        expect(CredentialNames::matchesPathKeyword($segment))->toBeFalse();
    })->with(['', 'orders', 'entries', 'blog', 'account', 'users', 'confirmed-orders', 'code', 'key']);

    it('matches PKCE verifiers and client assertions everywhere', function(string $name) {
        expect(CredentialNames::matches($name))->toBeTrue()
            ->and(CredentialNames::matchesInSourceCode($name))->toBeTrue();
    })->with(['code_verifier', 'codeVerifier', 'client_assertion', 'clientAssertion']);
});
