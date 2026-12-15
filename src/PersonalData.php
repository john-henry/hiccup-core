<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

/**
 * Masks personal information in text, URLs, request headers and request fields, for a viewer who may not see it.
 *
 * Personal information here is:
 *
 * - email addresses, written plainly or with the `@` percent-encoded
 * - public IPv4 and IPv6 addresses; private, loopback and link-local ones
 *   are kept, since they name servers rather than people
 * - phone numbers written in international form (`+353 87 123 4567`) or as
 *   a `tel:` address
 * - the values of fields, parameters and headers whose names say they hold
 *   personal details, as [[matchesName()]] decides
 *
 * Masking is for display only: callers mask a copy of what they read, and
 * what is stored never changes. Credentials are masked at capture by
 * `Redactor`, whoever looks, and their masks are left as they are.
 *
 * Patterns only go so far. A name or username written in prose, a phone
 * number in national form outside a named field, a value under a personal
 * column in a SQL statement, and personal details in an encoding other than
 * plain or percent-encoded text are not recognised.
 *
 * @author John Henry Donovan
 * @since 1.0.0
 */
final class PersonalData
{
    // =========================================================================
    // Const Properties
    // =========================================================================

    /**
     * @var string What stands in for an email address.
     */
    public const EMAIL = '[email masked]';

    /**
     * @var string What stands in for an IP address.
     */
    public const IP = '[IP masked]';

    /**
     * @var string What stands in for a phone number.
     */
    public const PHONE = '[phone masked]';

    /**
     * @var string What stands in for the value of a personal field, parameter or header.
     */
    public const VALUE = '[personal data masked]';

    /**
     * @var string[] Every mask this class writes.
     */
    public const MARKERS = [self::EMAIL, self::IP, self::PHONE, self::VALUE];

    /**
     * @var string[] Fragments that mark a name as personal wherever they appear in it, as in `customerEmail`, `billingAddress` or `dateOfBirth`.
     */
    public const NAME_FRAGMENTS = [
        'email',
        'phone',
        'firstname',
        'lastname',
        'fullname',
        'surname',
        'givenname',
        'familyname',
        'address',
        'postcode',
        'postalcode',
        'zipcode',
        'birth',
    ];

    /**
     * @var string[] Whole names that mark a personal value. Kept whole because, as fragments, they would catch ordinary names such as `filename` or `cellPadding`.
     */
    public const NAMES = [
        'name',
        'fname',
        'lname',
        'middlename',
        'nickname',
        'username',
        'loginname',
        'contactname',
        'customername',
        'billingname',
        'shippingname',
        'recipientname',
        'sendername',
        'fromname',
        'toname',
        'user',
        'userid',
        'tel',
        'mobile',
        'mobilenumber',
        'cell',
        'fax',
        'street',
        'city',
        'town',
        'locality',
        'county',
        'zip',
        'dob',
        'ssn',
        'ppsn',
        'nationalid',
        'nino',
        'passport',
        'passportnumber',
        'ip',
        'remoteip',
        'clientip',
        'userip',
    ];

    /**
     * @var string[] Endings that keep a name holding a fragment from counting as personal, since such a name holds an ID, a count or a setting: `addressId`, `emailCount`, `emailVerified`.
     */
    public const KEPT_SUFFIXES = ['id', 'ids', 'uid', 'uids', 'count', 'enabled', 'verified', 'required', 'format'];

    /**
     * @var string[] Whole names whose `name=value` is not masked in free text, where prose and code use them for ordinary things: a section's `name`, a `city` in an address format, an `ip` the address pattern covers anyway.
     */
    public const TEXT_PAIR_NAMES_KEPT = ['name', 'user', 'city', 'town', 'county', 'locality', 'street', 'cell', 'zip', 'tel', 'fax', 'ip'];

    /**
     * @var string[] Header names that always carry a personal value: `From` carries the sender's email address.
     */
    public const HEADERS = ['from'];

    /**
     * @var string[] Header names whose value is never masked, as it names the site's own host: `Host` and HTTP/2's `:authority`.
     */
    public const KEPT_HEADERS = ['host', 'authority'];

    /**
     * @var int The fewest digits a number written in international form needs to count as a phone number.
     */
    public const MIN_PHONE_DIGITS = 8;

    /**
     * @var int The most digits a phone number can have, as E.164 allows.
     */
    public const MAX_PHONE_DIGITS = 15;

    /**
     * @var string An email address, with the `@` written plainly or as `%40`. The domain's first label starts with a letter, so a retina image name such as `logo@2x.png` is kept.
     */
    private const EMAIL_PATTERN = '/[A-Za-z0-9._%+\-]+(?:@|%40)[A-Za-z](?:[A-Za-z0-9\-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9\-]{0,61}[A-Za-z0-9])?)*\.[A-Za-z]{2,63}(?![A-Za-z0-9\-])/';

    /**
     * @var string An email address that stored text was cut short in, after its `@`, at the very end of the text or before a closing ellipsis. As in [[EMAIL_PATTERN]], what follows the `@` starts with a letter; PHP's `@anonymous` class marker is not one.
     */
    private const CUT_EMAIL_PATTERN = '/[A-Za-z0-9._%+\-]+@(?!anonymous)(?:[A-Za-z][A-Za-z0-9.\-]*)?(?=(?:…)?\s*\z)/';

    /**
     * @var string An IPv4 address, not part of a longer dotted number, nor a product version such as the `129.0.0.0` in a user agent's `Chrome/129.0.0.0`.
     */
    private const IPV4_PATTERN = '/(?<![\w.])(?<![A-Za-z]\/)(?:\d{1,3}\.){3}\d{1,3}(?!\w|\.\d)/';

    /**
     * @var string Text that may be an IPv6 address: hex groups and at least two colons. Each match is checked as an address before it is masked.
     */
    private const IPV6_PATTERN = '/(?<![\w:.%])(?:[0-9A-Fa-f]{0,4}:){2,7}[0-9A-Fa-f]{0,4}(?![\w:])/';

    /**
     * @var string A number written in international form: a `+`, a country code and groups of digits split by spaces, dots, hyphens or brackets. Each match is checked for its digit count before it is masked.
     */
    private const PHONE_PATTERN = '/(?<![\w+])\+\d{1,3}(?:[ .\-]?\(?\d{1,5}\)?){1,6}(?!\d)/';

    /**
     * @var string A `tel:` address.
     */
    private const TEL_PATTERN = '/\btel:\s*\+?[\d(). \-]{6,30}\d/i';

    /**
     * @var string A `name=value` or `"name": "value"` pair. The value is quoted, or with `=` runs to whitespace or punctuation. `==`, `::` and `://` are not pairs.
     */
    private const PAIR_PATTERN = '/(?<![\w\-])(["\']?)([A-Za-z_][\w\-]{0,63})\1\s*(=|:)(?![=:\/])\s*(?:"([^"\r\n]{0,500})"|\'([^\'\r\n]{0,500})\'|([^\s&,;\'"<>()\[\]{}]+))/';

    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * Masks email addresses, public IP addresses, phone numbers and personal `name=value` pairs in free text.
     *
     * A pair is masked when its name is personal, as [[matchesName()]]
     * decides, less [[TEXT_PAIR_NAMES_KEPT]]; with `:` only a quoted value
     * counts, as in JSON, so prose such as `Email: is not valid` is kept. A
     * value already masked keeps its mask.
     *
     * @param string $text The text.
     * @return string The masked text, or [[VALUE]] in its place when a pattern cannot run over it.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function text(string $text): string
    {
        if ($text === '') {
            return $text;
        }

        $steps = [
            fn(string $text): ?string => preg_replace(self::EMAIL_PATTERN, self::EMAIL, $text),
            fn(string $text): ?string => preg_replace(self::CUT_EMAIL_PATTERN, self::EMAIL, $text),
            fn(string $text): ?string => preg_replace(self::TEL_PATTERN, 'tel:' . self::PHONE, $text),
            fn(string $text): ?string => preg_replace_callback(self::PHONE_PATTERN, fn(array $match): string => self::_phone($match[0]), $text),
            fn(string $text): ?string => preg_replace_callback(self::IPV4_PATTERN, fn(array $match): string => self::_isPublicIp($match[0]) ? self::IP : $match[0], $text),
            fn(string $text): ?string => preg_replace_callback(self::IPV6_PATTERN, fn(array $match): string => self::_isPublicIp($match[0]) ? self::IP : $match[0], $text),
            fn(string $text): ?string => preg_replace_callback(self::PAIR_PATTERN, fn(array $match): string => self::_pair($match), $text),
        ];

        foreach ($steps as $step) {
            $text = $step($text);

            if ($text === null) {
                return self::VALUE;
            }
        }

        return $text;
    }

    /**
     * Masks the personal information in a URL or path.
     *
     * The value of each query or fragment parameter with a personal name is
     * replaced with [[VALUE]], percent-encoded; every other value, and the
     * path, is masked as [[text()]] masks free text. The scheme and host are
     * kept, being the site's own, and so is any credential mask.
     *
     * @param string $url The URL or path.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function url(string $url): string
    {
        if (preg_match('~^([a-z][a-z0-9+.\-]*://[^/?#]*)?([^?#]*)(\?[^#]*)?(#.*)?$~isD', $url, $parts) !== 1) {
            return self::text($url);
        }

        $authority = $parts[1];
        $at = strrpos($authority, '@');

        // The user name in the user info names a person; a password there is already masked, and the host is the site's.
        if ($at !== false) {
            $start = (int)strpos($authority, '://') + 3;
            $userInfo = explode(':', substr($authority, $start, $at - $start), 2);

            if ($userInfo[0] !== '' && !self::isMasked($userInfo[0])) {
                $userInfo[0] = rawurlencode(self::VALUE);
            }

            $authority = substr($authority, 0, $start) . implode(':', $userInfo) . substr($authority, $at);
        }

        $query = $parts[3] ?? '';
        $fragment = $parts[4] ?? '';

        return $authority
            . self::text($parts[2])
            . ($query === '' ? '' : '?' . self::queryString(substr($query, 1)))
            . ($fragment === '' ? '' : '#' . (str_contains($fragment, '=') ? self::queryString(substr($fragment, 1)) : self::text(substr($fragment, 1))));
    }

    /**
     * Masks a query string: each parameter with a personal name gets [[VALUE]], percent-encoded, and every other value is masked as free text.
     *
     * @param string $query The query string, without its `?`.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function queryString(string $query): string
    {
        $pairs = explode('&', $query);

        foreach ($pairs as $i => $pair) {
            $equals = strpos($pair, '=');

            if ($equals === false) {
                $pairs[$i] = self::text($pair);
                continue;
            }

            $name = substr($pair, 0, $equals);
            $value = substr($pair, $equals + 1);

            if ($value !== '' && self::matchesName(urldecode($name)) && !self::isMasked(urldecode($value))) {
                $pairs[$i] = $name . '=' . rawurlencode(self::VALUE);
                continue;
            }

            $pairs[$i] = $name . '=' . self::text($value);
        }

        return implode('&', $pairs);
    }

    /**
     * Masks the personal information in a request header's value.
     *
     * The whole value is [[VALUE]] when the name is personal, as
     * [[matchesName()]] decides, or in [[HEADERS]]. A value that is an
     * address or a path is masked as [[url()]] masks one, and any other as
     * [[text()]] does, which masks the public addresses in a header such as
     * `X-Forwarded-For` and keeps the private hops. [[KEPT_HEADERS]] and a
     * credential mask are kept as they are.
     *
     * @param string $name The header name.
     * @param string $value The header value.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function header(string $name, string $value): string
    {
        $normalised = ltrim(CredentialNames::normalise($name), ':');

        if ($value === '' || trim($value) === Redactor::MASK || in_array($normalised, self::KEPT_HEADERS, true)) {
            return $value;
        }

        if (in_array($normalised, self::HEADERS, true) || self::matchesName($name)) {
            return self::VALUE;
        }

        if (preg_match(Redactor::URL_PATTERN, $value) === 1) {
            return self::url($value);
        }

        return self::text($value);
    }

    /**
     * Masks every header value, as [[header()]] masks one.
     *
     * @param array<string, string> $headers The headers, by name.
     * @return array<string, string>
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function headers(array $headers): array
    {
        foreach ($headers as $name => $value) {
            $headers[$name] = self::header((string)$name, $value);
        }

        return $headers;
    }

    /**
     * Masks the personal information in request fields, at any depth.
     *
     * Every value under a personal name, as [[matchesPath()]] decides for
     * the names from the outermost in, becomes [[VALUE]], except null, a
     * boolean, an empty string and a value already masked. Every other
     * string is masked as an address when it is one, as [[url()]] does, and
     * otherwise as free text. Field names are kept.
     *
     * @param mixed $value The fields, or one value.
     * @param array<int, string|int> $path The names the value sits under, from the outermost in.
     * @return mixed
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function fields(mixed $value, array $path = []): mixed
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = self::fields($item, [...$path, $key]);
            }

            return $value;
        }

        if ($value === null || is_bool($value) || $value === '' || (is_string($value) && self::isMasked($value))) {
            return $value;
        }

        if ($path !== [] && self::matchesPath($path)) {
            return self::VALUE;
        }

        if (!is_string($value)) {
            return $value;
        }

        return preg_match(Redactor::URL_PATTERN, $value) === 1 ? self::url($value) : self::text($value);
    }

    /**
     * Returns whether a field, parameter or header name marks a personal value.
     *
     * Bracketed names such as `address[postcode]` are split into their parts
     * and judged as a path.
     *
     * @param string $name The name.
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function matchesName(string $name): bool
    {
        return self::matchesPath(preg_split('/[\[\]]+/', $name, -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    /**
     * Returns whether any name in a path of nested names marks a personal value, so everything under `shippingAddress` counts.
     *
     * Names are compared as `CredentialNames::normalise()` leaves them. A
     * name counts when it is in [[NAMES]], or holds one of [[NAME_FRAGMENTS]]
     * and does not end in one of [[KEPT_SUFFIXES]].
     *
     * @param array<int, string|int> $path The names from the outermost in.
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function matchesPath(array $path): bool
    {
        foreach ($path as $part) {
            if (self::_matchesNormalised(CredentialNames::normalise((string)$part))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns whether text holds a mask, this class's or a credential mask.
     *
     * @param string $text The text.
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function isMasked(string $text): bool
    {
        foreach ([...self::MARKERS, Redactor::MASK] as $marker) {
            if (str_contains($text, $marker)) {
                return true;
            }
        }

        return false;
    }

    // =========================================================================
    // Private Methods
    // =========================================================================

    /**
     * Tests one normalised name against the whole names, the fragments and the kept endings.
     *
     * @param string $normalised The normalised name.
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _matchesNormalised(string $normalised): bool
    {
        if (in_array($normalised, self::NAMES, true)) {
            return true;
        }

        foreach (self::KEPT_SUFFIXES as $suffix) {
            if (str_ends_with($normalised, $suffix)) {
                return false;
            }
        }

        foreach (self::NAME_FRAGMENTS as $fragment) {
            if (str_contains($normalised, $fragment)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Masks a number in international form when its digits make a phone number's length.
     *
     * @param string $number The number as written.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _phone(string $number): string
    {
        $digits = strlen((string)preg_replace('/\D/', '', $number));

        return $digits >= self::MIN_PHONE_DIGITS && $digits <= self::MAX_PHONE_DIGITS ? self::PHONE : $number;
    }

    /**
     * Returns whether text is a public IP address: a valid address outside the private, loopback, link-local, unspecified and multicast ranges.
     *
     * @param string $candidate The text.
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _isPublicIp(string $candidate): bool
    {
        if (filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) === false) {
            return false;
        }

        $packed = inet_pton($candidate);

        if ($packed === false) {
            return false;
        }

        $first = ord($packed[0]);

        if (strlen($packed) === 4) {
            return $first !== 0 && $first !== 127 && $first < 224 && !($first === 169 && ord($packed[1]) === 254);
        }

        $loopback = str_repeat("\0", 15) . "\1";
        $unspecified = str_repeat("\0", 16);

        // fe80::/10 is link-local and ff00::/8 multicast.
        return $packed !== $loopback && $packed !== $unspecified && !($first === 0xfe && (ord($packed[1]) & 0xc0) === 0x80) && $first !== 0xff;
    }

    /**
     * Masks the value of a `name=value` pair from [[PAIR_PATTERN]] when its name is personal.
     *
     * @param array<int, string> $match The match.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _pair(array $match): string
    {
        $quoted = ($match[4] ?? '') !== '' || ($match[5] ?? '') !== '';
        $value = ($match[4] ?? '') . ($match[5] ?? '') . ($match[6] ?? '');

        if ($value === '' || ($match[3] === ':' && !$quoted) || self::isMasked(rawurldecode($value))) {
            return $match[0];
        }

        $normalised = CredentialNames::normalise($match[2]);

        if (in_array($normalised, self::TEXT_PAIR_NAMES_KEPT, true) || !self::_matchesNormalised($normalised)) {
            return $match[0];
        }

        // The value ends the match, before its closing quote when it has one.
        $end = strlen($match[0]) - ($quoted ? 1 : 0);

        return substr($match[0], 0, $end - strlen($value)) . self::VALUE . substr($match[0], $end);
    }
}
