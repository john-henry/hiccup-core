<?php

use johnhenry\hiccupcore\PersonalData;
use johnhenry\hiccupcore\Redactor;

describe('PersonalData::text()', function() {
    it('masks an email address and keeps the rest of the message whole', function() {
        expect(PersonalData::text('Could not send the order confirmation to jane.doe+orders@example.test: SMTP connect() failed.'))
            ->toBe('Could not send the order confirmation to [email masked]: SMTP connect() failed.');
    });

    it('masks an email address quoted in SQL, percent-encoded, or cut short at the end', function(string $text, string $masked) {
        expect(PersonalData::text($text))->toBe($masked);
    })->with([
        'quoted in SQL' => ["Duplicate entry 'jane@example.test' for key 'users.email'", "Duplicate entry '[email masked]' for key 'users.email'"],
        'percent-encoded' => ['/account?next=jane%40example.test', '/account?next=[email masked]'],
        'cut at the end' => ['Mail to siobhan.cut@exam', 'Mail to [email masked]'],
        'cut before an ellipsis' => ['Mail to siobhan.cut@exam…', 'Mail to [email masked]…'],
    ]);

    it('keeps text that only looks like an email address', function(string $text) {
        expect(PersonalData::text($text))->toBe($text);
    })->with([
        'a retina image' => ['Missing image /assets/logo@2x.png'],
        'an anonymous class' => ['Error in class@anonymous'],
        'a Twig namespace' => ["Unable to find template '@hiccup/_layouts/cp'"],
        'a package constraint' => ['craftcms/cms@5.6.1 required'],
    ]);

    it('masks public IP addresses and keeps private, loopback and version numbers', function() {
        expect(PersonalData::text('Blocked 203.0.113.77 and 2a02:8084:1234::42 via 10.0.0.5, 192.168.1.10, 127.0.0.1 and ::1 on PHP 8.2.10'))
            ->toBe('Blocked [IP masked] and [IP masked] via 10.0.0.5, 192.168.1.10, 127.0.0.1 and ::1 on PHP 8.2.10');
    });

    it('keeps times, MAC addresses and PHP static calls that look like IPv6', function(string $text) {
        expect(PersonalData::text($text))->toBe($text);
    })->with([
        'a time' => ['Timed out at 12:30:45'],
        'a MAC address' => ['Device aa:bb:cc:dd:ee:ff'],
        'a static call' => ['SignedInSession::buildPage() failed'],
        'a port' => ['Connection refused to db:3306'],
        'a browser version' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/129.0.0.0 Safari/537.36'],
    ]);

    it('masks a public address after a scheme', function() {
        expect(PersonalData::text('Could not reach tcp://203.0.113.4:3306'))->toBe('Could not reach tcp://[IP masked]:3306');
    });

    it('masks phone numbers in international form and tel: addresses', function(string $text, string $masked) {
        expect(PersonalData::text($text))->toBe($masked);
    })->with([
        'spaced' => ['SMS to +353 87 123 4567 failed', 'SMS to [phone masked] failed'],
        'bracketed' => ['Call +1 (555) 123-4567 now', 'Call [phone masked] now'],
        'compact' => ['Number +447911123456 rejected', 'Number [phone masked] rejected'],
        'tel' => ['<a href="tel:+353871234567">', '<a href="tel:[phone masked]">'],
    ]);

    it('keeps ordinary numbers', function(string $text) {
        expect(PersonalData::text($text))->toBe($text);
    })->with([
        'an order number' => ['Order 2024123456 failed'],
        'a national number outside a field' => ['Call 087 123 4567'],
        'a short signed number' => ['Offset +5 days'],
        'an amount' => ['Total +100.00'],
        'a time zone offset' => ['At 2026-12-15T10:00:00+01:00'],
        'an ID and a UUID' => ['Entry 12345 (a1b2c3d4-e5f6-4a7b-8c9d-0e1f2a3b4c5d)'],
    ]);

    it('masks the values of personal name=value and JSON pairs', function(string $text, string $masked) {
        expect(PersonalData::text($text))->toBe($masked);
    })->with([
        'form pairs' => ['firstName=Jane&lastName=Doe&step=2', 'firstName=[personal data masked]&lastName=[personal data masked]&step=2'],
        'JSON' => ['{"phone":"087 123 4567","dateOfBirth":"1980-01-01"}', '{"phone":"[personal data masked]","dateOfBirth":"[personal data masked]"}'],
        'a username' => ["Invalid login for username='jbloggs'", "Invalid login for username='[personal data masked]'"],
        'a postcode' => ['postcode: "T12 X7Y8"', 'postcode: "[personal data masked]"'],
    ]);

    it('keeps prose, ordinary pairs and names the address patterns cover', function(string $text) {
        expect(PersonalData::text($text))->toBe($text);
    })->with([
        'a section name' => ['name=Blog'],
        'a validation message' => ['Email: is not a valid address.'],
        'a comparison' => ['$email == $other'],
        'a static call on a personal class' => ['Address::find() failed'],
        'an ID' => ['addressId=42'],
        'a status' => ['state=processing'],
    ]);

    it('keeps an email address mask rather than masking it again as a value', function() {
        expect(PersonalData::text('{"email":"jane@example.test"}'))->toBe('{"email":"[email masked]"}');
    });

    it('keeps credential masks', function() {
        expect(PersonalData::text('password=[masked] for jane@example.test'))->toBe('password=[masked] for [email masked]');
    });
});

describe('PersonalData::url()', function() {
    it('masks personal query parameters and email addresses in the path, keeping the host', function() {
        expect(PersonalData::url('https://203.0.113.9/account/jane@example.test/orders?email=jane%40example.test&first_name=Jane&page=2&token=%5Bmasked%5D#step'))
            ->toBe('https://203.0.113.9/account/[email masked]/orders?email=%5Bpersonal%20data%20masked%5D&first_name=%5Bpersonal%20data%20masked%5D&page=2&token=%5Bmasked%5D#step');
    });

    it('masks a nested personal parameter and a fragment written as parameters', function() {
        expect(PersonalData::url('/checkout?address%5Bpostcode%5D=T12&ok=1#phone=0871234567'))
            ->toBe('/checkout?address%5Bpostcode%5D=%5Bpersonal%20data%20masked%5D&ok=1#phone=%5Bpersonal%20data%20masked%5D');
    });

    it('masks the user name in user info and keeps the password mask and host', function() {
        expect(PersonalData::url('https://jane:[masked]@site.test/'))->toBe('https://%5Bpersonal%20data%20masked%5D:[masked]@site.test/');
    });

    it('leaves a URL with nothing personal as it is', function() {
        $url = 'https://site.test/magic/[masked]?id=a1b2c3d4-e5f6-4a7b-8c9d-0e1f2a3b4c5d&page=2';

        expect(PersonalData::url($url))->toBe($url);
    });
});

describe('PersonalData::header()', function() {
    it('masks personal headers, public addresses and the From header', function(string $name, string $value, string $masked) {
        expect(PersonalData::header($name, $value))->toBe($masked);
    })->with([
        'forwarded for' => ['X-Forwarded-For', '203.0.113.77, 10.0.0.2', '[IP masked], 10.0.0.2'],
        'real IP' => ['X-Real-Ip', '2a02:8084:1234::42', '[IP masked]'],
        'a user email header' => ['X-User-Email', 'jane@example.test', '[personal data masked]'],
        'from' => ['From', 'crawler@example.test', '[personal data masked]'],
        'a referrer' => ['Referer', 'https://site.test/contact?name=Jane', 'https://site.test/contact?name=%5Bpersonal%20data%20masked%5D'],
    ]);

    it('keeps the host, ordinary headers and credential masks', function(string $name, string $value) {
        expect(PersonalData::header($name, $value))->toBe($value);
    })->with([
        'host' => ['Host', '203.0.113.9'],
        'user agent' => ['User-Agent', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0)'],
        'accept language' => ['Accept-Language', 'en-IE,en;q=0.9'],
        'a mobile hint' => ['Sec-CH-UA-Mobile', '?0'],
        'a masked cookie' => ['Cookie', Redactor::MASK],
    ]);
});

describe('PersonalData::fields()', function() {
    it('masks values under personal names at any depth and masks free text in the rest', function() {
        expect(PersonalData::fields([
            'loginName' => 'jane@example.test',
            'password' => Redactor::MASK,
            'rememberMe' => true,
            'shippingAddress' => ['addressLine1' => '1 Main Street', 'locality' => 'Cork', 'countryCode' => 'IE'],
            'fields' => ['phoneNumber' => 871234567, 'notes' => 'Ring jane@example.test first', 'emailVerified' => '1'],
            'userId' => 42,
            'elementId' => 42,
            'redirect' => 'https://site.test/thanks?email=jane%40example.test',
            'empty' => '',
        ]))->toBe([
            'loginName' => '[personal data masked]',
            'password' => Redactor::MASK,
            'rememberMe' => true,
            'shippingAddress' => ['addressLine1' => '[personal data masked]', 'locality' => '[personal data masked]', 'countryCode' => '[personal data masked]'],
            'fields' => ['phoneNumber' => '[personal data masked]', 'notes' => 'Ring [email masked] first', 'emailVerified' => '1'],
            'userId' => '[personal data masked]',
            'elementId' => 42,
            'redirect' => 'https://site.test/thanks?email=%5Bpersonal%20data%20masked%5D',
            'empty' => '',
        ]);
    });
});

describe('PersonalData::matchesName()', function() {
    it('matches personal names however they are cased or joined', function(string $name) {
        expect(PersonalData::matchesName($name))->toBeTrue();
    })->with(['email', 'Email-Address', 'customer_email', 'firstName', 'last-name', 'fullName', 'phone', 'mobile', 'address[postcode]', 'postalCode', 'zip', 'dob', 'dateOfBirth', 'username', 'loginName', 'userId', 'ip', 'ipAddress', 'name']);

    it('keeps IDs, counts, settings and ordinary names', function(string $name) {
        expect(PersonalData::matchesName($name))->toBeFalse();
    })->with(['addressId', 'emailCount', 'emailVerified', 'filename', 'sectionHandle', 'title', 'state', 'siteId', 'userAgent', 'X-Forwarded-For', 'Sec-CH-UA-Mobile']);
});
