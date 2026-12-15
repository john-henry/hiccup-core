<?php

use johnhenry\hiccupcore\Redactor;
use johnhenry\hiccupcore\RequestSnapshot;

/**
 * Builds a snapshot with defaults for everything not given.
 *
 * @param array<string, mixed> $args Named arguments for `RequestSnapshot::build()`.
 * @return array<string, mixed>
 */
function snapshotOf(array $args = []): array
{
    $args += [
        'method' => 'POST',
        'url' => 'https://site.test/contact',
        'headers' => [],
        'rawBody' => null,
        'parsedBody' => [],
        'files' => [],
        'userAgent' => null,
    ];

    return RequestSnapshot::build(...$args);
}

/**
 * Returns a JSON `\uXXXX` escape for a code point given in hex.
 *
 * @param string $hex Four hex digits.
 * @return string
 */
function jsonEscape(string $hex): string
{
    return '\\' . 'u' . $hex;
}

describe('RequestSnapshot', function() {
    it('returns the documented shape', function() {
        expect(snapshotOf())->toBe([
            'method' => 'POST',
            'url' => 'https://site.test/contact',
            'headers' => [],
            'body' => null,
            'bodyTruncated' => false,
            'bodyWithheld' => false,
            'bodySize' => 0,
            'files' => [],
            'userAgent' => null,
        ]);
    });

    it('keeps the method only when it is letters, uppercased', function(string $method, string $stored) {
        expect(snapshotOf(['method' => $method])['method'])->toBe($stored);
    })->with([
        'GET' => ['GET', 'GET'],
        'lowercase' => ['patch', 'PATCH'],
        'command separator' => [';id', ''],
        'command substitution' => ['$(x)', ''],
        'space' => ['GET X', ''],
        'too long' => ['ABCDEFGHIJK', ''],
        'empty' => ['', ''],
    ]);

    it('masks credential headers and keeps the rest', function(string $name, bool $masked) {
        $headers = snapshotOf(['headers' => [$name => 'value-123']])['headers'];

        expect($headers[$name])->toBe($masked ? RequestSnapshot::MASK : 'value-123');
    })->with([
        'Authorization' => ['Authorization', true],
        'Proxy-Authorization' => ['Proxy-Authorization', true],
        'Cookie' => ['Cookie', true],
        'Set-Cookie' => ['Set-Cookie', true],
        'X-CSRF-Token' => ['X-CSRF-Token', true],
        'X-Api-Key' => ['X-Api-Key', true],
        'name containing token' => ['X-Shopify-Access-Token', true],
        'name containing secret' => ['X-Webhook-Secret', true],
        'name containing api-key' => ['Stripe-Api-Key', true],
        'Accept' => ['Accept', false],
        'Accept-Language' => ['Accept-Language', false],
        'Referer' => ['Referer', false],
        'X-Requested-With' => ['X-Requested-With', false],
    ]);

    it('joins repeated header values', function() {
        expect(snapshotOf(['headers' => ['Accept' => ['text/html', 'application/json']]])['headers'])
            ->toBe(['Accept' => 'text/html, application/json']);
    });

    it('masks credential fields at any depth, by case-insensitive name', function() {
        $body = snapshotOf(['parsedBody' => [
            'CRAFT_CSRF_TOKEN' => 'tok',
            'loginName' => 'jane',
            'Password' => 'hunter2',
            'newPasswd' => 'x',
            'fields' => [
                'apiKey' => 'k1',
                'api_key' => 'k2',
                'clientSecret' => 's',
                'payment' => ['cardNumber' => '4242424242424242', 'CVC' => '123', 'cvv' => '999', 'iban' => 'IE29AIBK'],
                'notes' => ['access_token' => 'at'],
            ],
        ]])['body'];

        expect($body)->toBe([
            'CRAFT_CSRF_TOKEN' => RequestSnapshot::MASK,
            'loginName' => 'jane',
            'Password' => RequestSnapshot::MASK,
            'newPasswd' => RequestSnapshot::MASK,
            'fields' => [
                'apiKey' => RequestSnapshot::MASK,
                'api_key' => RequestSnapshot::MASK,
                'clientSecret' => RequestSnapshot::MASK,
                'payment' => ['cardNumber' => RequestSnapshot::MASK, 'CVC' => RequestSnapshot::MASK, 'cvv' => RequestSnapshot::MASK, 'iban' => RequestSnapshot::MASK],
                'notes' => ['access_token' => RequestSnapshot::MASK],
            ],
        ]);
    });

    it('masks a whole subtree under a credential name', function() {
        expect(snapshotOf(['parsedBody' => ['password' => ['new' => 'a', 'confirm' => 'a']]])['body'])
            ->toBe(['password' => RequestSnapshot::MASK]);
    });

    it('keeps names, emails, phone numbers and messages', function() {
        $body = [
            'fromName' => 'Jane Murphy',
            'fromEmail' => 'jane@example.com',
            'phone' => '+353 87 123 4567',
            'message' => 'My order never arrived.',
            'address' => ['street' => '1 Main St', 'city' => 'Cork'],
        ];

        expect(snapshotOf(['parsedBody' => $body])['body'])->toBe($body);
    });

    it('masks only credential query parameters in the URL', function() {
        $url = snapshotOf(['url' => 'https://site.test/a?email=jane%40example.com&token=abc&page=2&user[password]=pw&apiKey=k#top'])['url'];

        expect($url)->toBe('https://site.test/a?email=jane%40example.com&token=%5Bmasked%5D&page=2&user[password]=%5Bmasked%5D&apiKey=%5Bmasked%5D#top');
    });

    it('masks the names the URL redactor treats as secret, in the URL, the Referer and the body alike', function(string $name) {
        $snapshot = snapshotOf([
            'url' => "https://site.test/a?$name=v1&page=2",
            'headers' => ['Referer' => "https://site.test/b?$name=v2"],
            'parsedBody' => [$name => 'v3', 'page' => '2'],
        ]);

        expect($snapshot['url'])->toBe("https://site.test/a?$name=%5Bmasked%5D&page=2")
            ->and($snapshot['headers']['Referer'])->toBe("https://site.test/b?$name=%5Bmasked%5D")
            ->and($snapshot['body'])->toBe([$name => RequestSnapshot::MASK, 'page' => '2'])
            ->and(Redactor::url("https://site.test/a?$name=v1&page=2"))->toBe("https://site.test/a?$name=%5Bmasked%5D&page=2");
    })->with(['jwt', 'session', 'sessionId', 'sig', 'signature', 'auth', 'code', 'key', 'hash', 'pwd', 'resetToken', 'access_token', 'clientSecret', 'api-key']);

    it('masks Commerce card form fields under paymentForm and keeps the card holder name', function() {
        $body = snapshotOf(['parsedBody' => [
            'gatewayId' => '2',
            'paymentForm' => [
                'dummy' => [
                    'firstName' => 'Jane',
                    'lastName' => 'Murphy',
                    'number' => '4242424242424242',
                    'expiry' => '12/30',
                    'month' => '12',
                    'year' => '2030',
                    'cvv' => '123',
                ],
            ],
            'number' => '42',
        ]])['body'];

        expect($body)->toBe([
            'gatewayId' => '2',
            'paymentForm' => [
                'dummy' => [
                    'firstName' => 'Jane',
                    'lastName' => 'Murphy',
                    'number' => RequestSnapshot::MASK,
                    'expiry' => RequestSnapshot::MASK,
                    'month' => RequestSnapshot::MASK,
                    'year' => RequestSnapshot::MASK,
                    'cvv' => RequestSnapshot::MASK,
                ],
            ],
            'number' => '42',
        ]);
    });

    it('masks a bracketed card field name under paymentForm in a URL', function() {
        expect(snapshotOf(['url' => 'https://site.test/pay?paymentForm[dummy][number]=4242&paymentForm[dummy][firstName]=Jane'])['url'])
            ->toBe('https://site.test/pay?paymentForm[dummy][number]=%5Bmasked%5D&paymentForm[dummy][firstName]=Jane');
    });

    it('masks auth codes, user passes and card CVVs in parsed fields', function(string $name) {
        expect(snapshotOf(['parsedBody' => [$name => 'v', 'note' => 'kept']])['body'])
            ->toBe([$name => RequestSnapshot::MASK, 'note' => 'kept']);
    })->with(['auth_code', 'authCode', 'user_pass', 'userPass', 'card_cvv', 'cardCvv', 'card number']);

    it('masks card number fields by name anywhere', function(string $name) {
        expect(snapshotOf(['parsedBody' => ['order' => [$name => '4242424242424242']]])['body'])
            ->toBe(['order' => [$name => RequestSnapshot::MASK]]);
    })->with(['cardNumber', 'card_number', 'ccNumber']);

    it('masks credential query parameters in the Referer header', function() {
        expect(snapshotOf(['headers' => ['Referer' => 'https://site.test/reset?token=abc&step=2']])['headers']['Referer'])
            ->toBe('https://site.test/reset?token=%5Bmasked%5D&step=2');
    });

    it('masks credential query parameters in any header that carries an address, and leaves other values alone', function() {
        $headers = snapshotOf(['headers' => [
            'X-Original-URL' => '/sso/callback?code=c1&state=s1&page=2',
            'X-Forwarded-Uri' => '/reset?token=t1',
            'Link' => '<https://site.test/next?page=3>; rel="next"',
            'Accept' => 'text/html,application/xhtml+xml;q=0.9',
            'X-Debug' => 'What? Nothing to see.',
        ]])['headers'];

        expect($headers)->toBe([
            'X-Original-URL' => '/sso/callback?code=%5Bmasked%5D&state=%5Bmasked%5D&page=2',
            'X-Forwarded-Uri' => '/reset?token=%5Bmasked%5D',
            'Link' => '<https://site.test/next?page=3>; rel="next"',
            'Accept' => 'text/html,application/xhtml+xml;q=0.9',
            'X-Debug' => 'What? Nothing to see.',
        ]);
    });

    it('masks a sign-in callback\'s state and SAML response, top-level only for state', function() {
        $form = snapshotOf(['parsedBody' => [
            'state' => 's1',
            'SAMLResponse' => 'PHNhbWw+',
            'RelayState' => '/home',
            'address' => ['state' => 'Cork', 'country' => 'IE'],
        ]])['body'];
        $json = snapshotOf(['rawBody' => '{"state":"s2","order":{"state":"paid"}}'])['body'];

        expect($form)->toBe([
            'state' => RequestSnapshot::MASK,
            'SAMLResponse' => RequestSnapshot::MASK,
            'RelayState' => '/home',
            'address' => ['state' => 'Cork', 'country' => 'IE'],
        ])
            ->and($json)->toBe(['state' => RequestSnapshot::MASK, 'order' => ['state' => 'paid']]);
    });

    it('keeps a raw text body that mentions state, since only a field can be one', function() {
        expect(snapshotOf(['rawBody' => 'The order state changed to shipped.'])['body'])->toBe('The order state changed to shipped.');
    });

    // A Slack interaction posts its JSON in a `payload` form field; a sign-in form posts the page to go back to.
    it('masks credentials inside a field that holds JSON, an address or text with an address in it, and keeps the field as it came when nothing is masked', function() {
        $body = snapshotOf(['parsedBody' => [
            'payload' => '{"token":"t1","type":"block_actions","user":{"name":"Jane"}}',
            'items' => '[{"name":"Mug","password":"p1"}]',
            'returnUrl' => 'https://site.test/account?reset_token=r1&tab=profile#top',
            'next' => '/checkout?step=2',
            'plain' => '{"note": "kept as sent"}',
            'message' => 'See https://site.test/x?token=t2 for details',
            'note' => 'Totals: a=1, b=2',
        ]])['body'];

        expect($body)->toBe([
            'payload' => '{"token":"[masked]","type":"block_actions","user":{"name":"Jane"}}',
            'items' => '[{"name":"Mug","password":"[masked]"}]',
            'returnUrl' => 'https://site.test/account?reset_token=%5Bmasked%5D&tab=profile#top',
            'next' => '/checkout?step=2',
            'plain' => '{"note": "kept as sent"}',
            'message' => 'See https://site.test/x?token=[masked] for details',
            'note' => 'Totals: a=1, b=2',
        ]);
    });

    it('decodes and masks a raw JSON body when nothing was parsed', function() {
        $raw = '{"email":"jane@example.com","password":"pw","items":[{"token":"t"}]}';
        $snapshot = snapshotOf(['rawBody' => $raw]);

        expect($snapshot['body'])->toBe(['email' => 'jane@example.com', 'password' => RequestSnapshot::MASK, 'items' => [['token' => RequestSnapshot::MASK]]])
            ->and($snapshot['bodySize'])->toBe(strlen($raw));
    });

    it('keeps other raw text as it is', function() {
        expect(snapshotOf(['rawBody' => "<order>\n  <note>Leave at the door</note>\n</order>"])['body'])
            ->toBe("<order>\n  <note>Leave at the door</note>\n</order>");
    });

    it('caps the serialised body at 64 KB and says so', function() {
        $snapshot = snapshotOf(['parsedBody' => ['message' => str_repeat('a', 70000)]]);

        expect($snapshot['bodyTruncated'])->toBeTrue()
            ->and($snapshot['body'])->toBeString()
            ->and(strlen($snapshot['body']))->toBe(RequestSnapshot::MAX_BODY_BYTES)
            ->and($snapshot['bodySize'])->toBeGreaterThan(70000);
    });

    it('caps a long raw body too', function() {
        $snapshot = snapshotOf(['rawBody' => str_repeat('é', 40000)]);

        expect($snapshot['bodyTruncated'])->toBeTrue()
            ->and($snapshot['bodyWithheld'])->toBeFalse()
            ->and(strlen($snapshot['body']))->toBeLessThanOrEqual(RequestSnapshot::MAX_BODY_BYTES)
            ->and(mb_check_encoding($snapshot['body'], 'UTF-8'))->toBeTrue()
            ->and($snapshot['bodySize'])->toBe(80000);
    });

    it('keeps only metadata for uploads', function() {
        $files = snapshotOf(['files' => [
            ['name' => 'cv.pdf', 'size' => 1024, 'type' => 'application/pdf', 'tempName' => '/tmp/php123', 'contents' => 'PDF-BYTES'],
        ]])['files'];

        expect($files)->toBe([['name' => 'cv.pdf', 'size' => 1024, 'type' => 'application/pdf']]);
    });

    it('keeps the user agent, capped', function() {
        expect(snapshotOf(['userAgent' => 'Mozilla/5.0 Firefox/140.0'])['userAgent'])->toBe('Mozilla/5.0 Firefox/140.0')
            ->and(mb_strlen(snapshotOf(['userAgent' => str_repeat('a', 5000)])['userAgent']))->toBe(RequestSnapshot::MAX_TEXT_LENGTH);
    });

    it('caps header values', function() {
        expect(mb_strlen(snapshotOf(['headers' => ['Accept' => str_repeat('a', 5000)]])['headers']['Accept']))
            ->toBe(RequestSnapshot::MAX_TEXT_LENGTH);
    });
});

/**
 * Encodes JSON as base64url without padding, or as base64 with it.
 *
 * @param array<array-key, mixed> $data The data.
 * @param bool $urlSafe Whether to use the base64url alphabet without padding.
 * @return string
 */
function snapshotTestBase64(array $data, bool $urlSafe): string
{
    $encoded = base64_encode((string)json_encode($data, JSON_UNESCAPED_SLASHES));

    return $urlSafe ? rtrim(strtr($encoded, '+/', '-_'), '=') : $encoded;
}

// Synthetic credentials only.
const SNAPSHOT_TEST_TOKEN = 'Qm7xT2pLr9Vk4Nw8Zs3B';
const SNAPSHOT_TEST_UID = '5f0c1a2b-1c2d-4e3f-8a9b-0c1d2e3f4a5b';

describe('RequestSnapshot on route tokens, encoded values and headers', function() {
    it('masks a path token in the URL, the Referer, an address header and an address field alike', function() {
        $snapshot = snapshotOf([
            'url' => 'https://site.test/magic/' . SNAPSHOT_TEST_TOKEN . '?utm=1',
            'headers' => [
                'Referer' => 'https://site.test/reset-password/' . SNAPSHOT_TEST_TOKEN,
                'X-Forwarded-Uri' => '/invite/' . SNAPSHOT_TEST_TOKEN,
                'X-Note' => 'came from /verify-email/42/' . SNAPSHOT_TEST_TOKEN . ' today',
            ],
            'parsedBody' => [
                'returnUrl' => 'https://site.test/unsubscribe/' . SNAPSHOT_TEST_TOKEN,
                'steps' => [['next' => '/activate/' . SNAPSHOT_TEST_TOKEN]],
            ],
        ]);

        expect($snapshot['url'])->toBe('https://site.test/magic/[masked]?utm=1')
            ->and($snapshot['headers'])->toBe([
                'Referer' => 'https://site.test/reset-password/[masked]',
                'X-Forwarded-Uri' => '/invite/[masked]',
                'X-Note' => 'came from /verify-email/42/[masked] today',
            ])
            ->and($snapshot['body'])->toBe([
                'returnUrl' => 'https://site.test/unsubscribe/[masked]',
                'steps' => [['next' => '/activate/[masked]']],
            ])
            ->and(json_encode($snapshot))->not->toContain(SNAPSHOT_TEST_TOKEN);
    });

    it('masks non-standard auth headers whole and keeps the ones that only look like them', function() {
        $headers = snapshotOf(['headers' => [
            'X-Auth-User' => 'ann',
            'X-Session-Id' => 's1',
            'X-Hub-Signature-256' => 'sha256=abc',
            'Ocp-Apim-Subscription-Key' => 'k1',
            'X-Upstream' => 'Bearer ' . SNAPSHOT_TEST_TOKEN,
            'Content-Type' => 'application/json',
            'Sec-WebSocket-Key' => 'dGhlIHNhbXBsZSBub25jZQ==',
            'X-Request-Id' => SNAPSHOT_TEST_UID,
        ]])['headers'];

        expect($headers)->toBe([
            'X-Auth-User' => RequestSnapshot::MASK,
            'X-Session-Id' => RequestSnapshot::MASK,
            'X-Hub-Signature-256' => RequestSnapshot::MASK,
            'Ocp-Apim-Subscription-Key' => RequestSnapshot::MASK,
            'X-Upstream' => RequestSnapshot::MASK,
            'Content-Type' => 'application/json',
            'Sec-WebSocket-Key' => 'dGhlIHNhbXBsZSBub25jZQ==',
            'X-Request-Id' => SNAPSHOT_TEST_UID,
        ]);
    });

    it('masks body fields by name in every spelling', function(string $name) {
        expect(snapshotOf(['parsedBody' => ['form' => [$name => 'v1'], 'id' => '7']])['body'])
            ->toBe(['form' => [$name => RequestSnapshot::MASK], 'id' => '7']);
    })->with(['resetToken', 'reset_token', 'reset-token', 'RESET_TOKEN', 'X-Reset-Token', 'code_verifier', 'codeVerifier', 'clientAssertion', 'oauth_access_token']);

    it('masks credentials inside base64 and base64url JSON in a field, and encodes it back the same way', function(bool $urlSafe) {
        $value = snapshotTestBase64(['token' => SNAPSHOT_TEST_TOKEN, 'return' => '/cart?step=2'], $urlSafe);
        $body = snapshotOf(['parsedBody' => ['data' => $value]])['body'];

        expect($body['data'])->toBe(snapshotTestBase64(['token' => RequestSnapshot::MASK, 'return' => '/cart?step=2'], $urlSafe));
    })->with(['base64url' => [true], 'base64' => [false]]);

    it('keeps base64 that holds no credential, and base64 that is not JSON, as it came', function() {
        $plain = snapshotTestBase64(['page' => 2, 'sort' => 'price'], true);
        $notJson = base64_encode('just some bytes that are not json');

        expect(snapshotOf(['parsedBody' => ['data' => $plain, 'blob' => $notJson]])['body'])
            ->toBe(['data' => $plain, 'blob' => $notJson]);
    });

    it('masks credentials in free text fields: OAuth pairs, tokens after a scheme and JSON Web Tokens', function() {
        $jwt = 'eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIiwiZXhwIjoxfQ.c2lnbmF0dXJl';
        $body = snapshotOf(['parsedBody' => [
            'debug' => 'state=Zq8Lm3Xv9Rt2 then code=4/0AY0e-g7Qx',
            'header' => 'Bearer ' . SNAPSHOT_TEST_TOKEN,
            'blob' => 'saved ' . $jwt,
            'note' => 'Order ' . SNAPSHOT_TEST_UID . ' moved to state=processing',
        ]])['body'];

        expect($body)->toBe([
            'debug' => 'state=[masked] then code=[masked]',
            'header' => 'Bearer [masked]',
            'blob' => 'saved [masked]',
            'note' => 'Order ' . SNAPSHOT_TEST_UID . ' moved to state=processing',
        ]);
    });

    it('masks path tokens in a raw body that names no credential', function() {
        expect(snapshotOf(['rawBody' => '<link href="https://site.test/magic/' . SNAPSHOT_TEST_TOKEN . '"/>'])['body'])
            ->toBe('<link href="https://site.test/magic/[masked]"/>');
    });

    it('masks a snapshot stored before the current rules as a new one would be, and changes nothing on a new one', function() {
        $args = [
            'url' => 'https://site.test/magic/' . SNAPSHOT_TEST_TOKEN . '?code=c1',
            'headers' => ['X-Session-Id' => 's1', 'Referer' => 'https://site.test/invite/' . SNAPSHOT_TEST_TOKEN, 'Accept' => 'text/html'],
            'parsedBody' => ['payload' => '{"state":"s1","token":"t1"}', 'next' => '/reset/' . SNAPSHOT_TEST_TOKEN, 'name' => 'Ann'],
        ];
        $built = snapshotOf($args);
        $old = [
            'method' => 'POST',
            'url' => $args['url'],
            'headers' => $args['headers'],
            'body' => $args['parsedBody'],
            'bodyTruncated' => false,
            'bodyWithheld' => false,
            'bodySize' => 99,
            'files' => [],
            'userAgent' => 'Mozilla/5.0',
        ];
        $remasked = RequestSnapshot::remask($old);

        expect($remasked['url'])->toBe($built['url'])
            ->and($remasked['headers'])->toBe($built['headers'])
            ->and($remasked['body'])->toBe($built['body'])
            ->and($remasked['bodySize'])->toBe(99)
            ->and($remasked['userAgent'])->toBe('Mozilla/5.0')
            ->and(RequestSnapshot::remask($built))->toBe($built)
            ->and(RequestSnapshot::remask($remasked))->toBe($remasked);
    });

    it('masks a body stored as text and keeps a withheld body placeholder', function() {
        expect(RequestSnapshot::remask(['body' => '{"a":"/magic/' . SNAPSHOT_TEST_TOKEN . '","b":'])['body'])->toBe('{"a":"/magic/[masked]","b":')
            ->and(RequestSnapshot::remask(['body' => RequestSnapshot::UNSTORED_BODY])['body'])->toBe(RequestSnapshot::UNSTORED_BODY)
            ->and(RequestSnapshot::remask(['body' => null]))->toBe(['body' => null]);
    });
});

describe('RequestSnapshot on bodies that cannot be parsed', function() {
    it('does not store a body that names a credential', function(string $raw) {
        $snapshot = snapshotOf(['rawBody' => $raw]);

        expect($snapshot['body'])->toBe(RequestSnapshot::UNSTORED_BODY)
            ->and($snapshot['bodyTruncated'])->toBeTrue()
            ->and($snapshot['bodyWithheld'])->toBeTrue()
            ->and($snapshot['bodySize'])->toBe(strlen($raw));
    })->with([
        'trailing comma' => ['{"email":"jane@example.com","password":"hunter2",}'],
        'unescaped quote inside the secret' => ['{"password":"hun"ter2",}'],
        'escaped backslash before a quote inside the secret' => ['{"password":"hun\\\\"ter2",}'],
        'unescaped quote in an earlier value' => ['{"note":"abc, "password":"hunter2"}'],
        'unicode-escaped first letter' => ['{"' . jsonEscape('0070') . 'assword":"hunter2",}'],
        'unicode-escaped middle letter' => ['{"pass' . jsonEscape('0077') . 'ord":"hunter2",}'],
        'unicode-escaped upper-case key' => ['{"' . jsonEscape('0050') . jsonEscape('0041') . 'SSWORD":"hunter2",}'],
        'block comment before the colon' => ['{"password" /*c*/ : "hunter2",}'],
        'empty comment before the colon' => ['{"password"/**/:"hunter2",}'],
        'array closed by a brace' => ['{"password":["hunter2"}, "hunter3"]}'],
        'object closed by a bracket' => ['{"password":{"a":"x"]"hunter3"}'],
        'bare value with spaces' => ['{"password":hunter2 secret,}'],
        'single-quoted key' => ["{'password':'hunter2',}"],
        'unquoted key' => ['{password:"hunter2",}'],
        'yaml-like line' => ['password: hunter2'],
        'quoted key with equals' => ['"password"="hunter2"'],
        'spaces around equals' => ['x=1&password = hunter2'],
        'credential container' => ['{"token":{"a":{"b":"x"}},"z":1,}'],
        'unterminated string' => ['{"note":"kept","password":"hunter2'],
        'unparsed form body' => ['email=jane%40example.com&password=pw&message=hi'],
        'percent-encoded name' => ['user%5Bpass%77ord%5D=hunter2'],
        'percent-encoded unicode escape' => ['{"%5Cu0070assword":"hunter2",}'],
        'unicode-escaped percent sign' => ['{"pass' . jsonEscape('0025') . '77ord":"hunter2",}'],
        'percent-encoded twice' => ['{"pass%2577ord":"hunter2",}'],
        'name split by underscores' => ['{"api_key": 12345,}'],
        'whole name' => ['{"key":"k1",}'],
        'name with a space' => ['{"card number":"4111111111111111",}'],
        'auth_code' => ['{"auth_code":"123456",}'],
        'user_pass' => ['{"user_pass":"hunter2",}'],
        'card_cvv' => ['{"card_cvv":"737",}'],
        'UTF-16LE' => [mb_convert_encoding('{"token":"abc"}', 'UTF-16LE', 'UTF-8')],
        'UTF-16BE' => [mb_convert_encoding('{"apiKey":"abc"}', 'UTF-16BE', 'UTF-8')],
        'card field after paymentForm' =>['{"paymentForm":{"dummy":{"number":"4111111111111111"}},}'],
        'raw text' => ["login attempt\nuser=jane secret=abc"],
    ]);

    it('stores a body with no credential names as it is', function() {
        $raw = '{"email":"jane@example.com","note":"Leave at the door","qty": 2,}';
        $snapshot = snapshotOf(['rawBody' => $raw]);

        expect($snapshot['body'])->toBe($raw)
            ->and($snapshot['bodyTruncated'])->toBeFalse()
            ->and($snapshot['bodyWithheld'])->toBeFalse()
            ->and($snapshot['bodySize'])->toBe(strlen($raw));
    });

    it('checks only the first 64 KB, which is all that is kept', function() {
        $raw = str_repeat('a', RequestSnapshot::MAX_BODY_BYTES) . '&password=hunter2';
        $snapshot = snapshotOf(['rawBody' => $raw]);

        expect($snapshot['body'])->toBe(str_repeat('a', RequestSnapshot::MAX_BODY_BYTES))
            ->and($snapshot['bodyTruncated'])->toBeTrue()
            ->and($snapshot['bodyWithheld'])->toBeFalse()
            ->and($snapshot['bodySize'])->toBe(strlen($raw));
    });

    it('treats card field names as ordinary without a payment form', function() {
        $raw = '{"number":"7","month":"May",}';

        expect(snapshotOf(['rawBody' => $raw])['body'])->toBe($raw);
    });

    it('matches whole names only as whole words', function() {
        $raw = '{"author":"Jane","keyword":"door","encoder":"x",}';

        expect(snapshotOf(['rawBody' => $raw])['body'])->toBe($raw);
    });

    it('withholds a raw body over 1 MB without parsing it, even when the fields were parsed', function() {
        $raw = '{"note":"' . str_repeat('a', RequestSnapshot::MAX_PROCESSED_BYTES) . '"}';
        $snapshot = snapshotOf(['rawBody' => $raw, 'parsedBody' => ['note' => 'a']]);

        expect($snapshot['body'])->toBe(RequestSnapshot::UNSTORED_LARGE_BODY)
            ->and($snapshot['bodyTruncated'])->toBeTrue()
            ->and($snapshot['bodyWithheld'])->toBeTrue()
            ->and($snapshot['bodySize'])->toBe(strlen($raw));
    });

    it('checks a 64 KB body in linear time', function(string $raw, bool $stored) {
        expect(strlen($raw))->toBeGreaterThan(60000);

        $started = microtime(true);
        $body = snapshotOf(['rawBody' => $raw])['body'];

        expect($body)->toBe($stored ? mb_strcut($raw, 0, RequestSnapshot::MAX_BODY_BYTES, 'UTF-8') : RequestSnapshot::UNSTORED_BODY)
            ->and(microtime(true) - $started)->toBeLessThan(1.0);
    })->with([
        'no credential names' => [str_repeat('{"note":"a', 7000), true],
        'credential at the end' => [str_repeat('a=b&', 16000) . 'password=x', false],
        'unicode escapes' => [str_repeat(jsonEscape('0061'), 11000) . 'x', true],
        'deep nesting under a credential' => ['{"token":' . str_repeat('{"a":', 13000), false],
    ]);
});
