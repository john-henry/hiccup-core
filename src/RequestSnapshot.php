<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

/**
 * Builds the stored copy of a web request: method, URL, headers, body, upload metadata and user agent.
 *
 * Only credentials are masked, since they would let anyone who can read the
 * stored copy act as the user: credential headers, and query, body and JSON
 * fields whose name `CredentialNames` marks, including card details under a
 * Commerce payment form. Everything else, including names, email addresses
 * and messages, is kept. A body that can't be parsed is kept only when no
 * credential name appears anywhere in it.
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
final class RequestSnapshot
{
    // =========================================================================
    // Const Properties
    // =========================================================================

    /**
     * @var string The value that stands in for a masked credential.
     */
    public const MASK = Redactor::MASK;

    /**
     * @var int The most bytes of body kept, once serialised.
     */
    public const MAX_BODY_BYTES = 65536;

    /**
     * @var int The longest URL, header value or user agent kept, in characters.
     */
    public const MAX_TEXT_LENGTH = 2000;

    /**
     * @var int The most headers kept.
     */
    public const MAX_HEADERS = 100;

    /**
     * @var int The most uploads listed.
     */
    public const MAX_FILES = 50;

    /**
     * @var string What is stored in place of a body that could not be parsed and names a credential.
     */
    public const UNSTORED_BODY = '[Body not stored: it could not be parsed and may contain credentials]';

    /**
     * @var string What is stored in place of a raw body over `MAX_PROCESSED_BYTES`.
     */
    public const UNSTORED_LARGE_BODY = '[Body not stored: larger than 1 MB]';

    /**
     * @var int The largest raw body that is parsed and masked, in bytes. A larger one is not stored, so the error handler does not decode it all again.
     */
    public const MAX_PROCESSED_BYTES = 1048576;

    /**
     * @var int The fewest characters a field value must have to be read as base64 of JSON.
     */
    public const MIN_ENCODED_JSON_LENGTH = 16;

    /**
     * @var int The most rounds of unicode-escape and percent decoding applied before checking a body for credential names.
     */
    private const MAX_DECODE_PASSES = 3;

    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * Builds the snapshot.
     *
     * The body is the parsed form fields or JSON when there are any, else the
     * raw body decoded as JSON when it is JSON, else the raw text when no
     * credential name appears in it, masked by `Redactor::freeText()`, else
     * `UNSTORED_BODY`. Headers are masked by `Redactor::header()`. It is capped at
     * `MAX_BODY_BYTES` once serialised; a capped body is the serialised text
     * cut short, with `bodyTruncated` set. A raw body over
     * `MAX_PROCESSED_BYTES` is replaced by `UNSTORED_LARGE_BODY` without being
     * parsed. `UNSTORED_BODY` and `UNSTORED_LARGE_BODY` set both
     * `bodyTruncated` and `bodyWithheld`. `bodySize` is the size of the raw
     * body, or of the serialised fields when there is none.
     *
     * @param string $method The HTTP method.
     * @param string $url The absolute request URL.
     * @param array<string, string|list<string>> $headers The request headers, by name.
     * @param string|null $rawBody The raw request body, when it could be read.
     * @param array<array-key, mixed> $parsedBody The parsed body fields.
     * @param array<int, array<string, mixed>> $files The uploads, each with `name`, `size` and `type`; other keys are dropped.
     * @param string|null $userAgent The User-Agent header.
     * @return array{method: string, url: string, headers: array<string, string>, body: mixed, bodyTruncated: bool, bodyWithheld: bool, bodySize: int, files: list<array{name: string, size: int, type: string}>, userAgent: ?string}
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public static function build(
        string $method,
        string $url,
        array $headers,
        ?string $rawBody,
        array $parsedBody,
        array $files,
        ?string $userAgent,
    ): array {
        $rawBody ??= '';
        [$body, $truncated] = self::_body($rawBody, $parsedBody);

        return [
            'method' => self::_method($method),
            'url' => self::_cap(self::maskUrl($url)),
            'headers' => self::_headers($headers),
            'body' => $body,
            'bodyTruncated' => $truncated,
            'bodyWithheld' => $body === self::UNSTORED_BODY || $body === self::UNSTORED_LARGE_BODY,
            'bodySize' => $rawBody !== '' ? strlen($rawBody) : ($parsedBody === [] ? 0 : strlen(self::_encode($parsedBody))),
            'files' => self::_files($files),
            'userAgent' => $userAgent === null ? null : self::_cap($userAgent),
        ];
    }

    /**
     * Masks the values of credential-named query parameters and any user-info password; the rest of the URL is unchanged.
     *
     * The same masking as `Redactor::url()`, so a URL reads the same in the
     * snapshot as it does on the error and occurrence.
     *
     * @param string $url The URL.
     * @return string
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public static function maskUrl(string $url): string
    {
        return Redactor::url($url);
    }

    /**
     * Masks the credentials in a snapshot stored by an earlier version, by the rules [[build()]] masks with now.
     *
     * The URL, every header and the body are masked again; the method,
     * sizes, flags, uploads and user agent are kept as stored. A body
     * stored as text, because it was cut short or could not be parsed, is
     * masked as free text, and a placeholder for a body that was not stored
     * is kept. Masking a snapshot built by [[build()]] changes nothing.
     *
     * @param array<string, mixed> $snapshot The stored snapshot.
     * @return array<string, mixed>
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function remask(array $snapshot): array
    {
        if (is_string($snapshot['url'] ?? null)) {
            $snapshot['url'] = self::_cap(self::maskUrl($snapshot['url']));
        }

        if (is_array($snapshot['headers'] ?? null)) {
            $snapshot['headers'] = self::_headers($snapshot['headers']);
        }

        $body = $snapshot['body'] ?? null;

        if (is_array($body)) {
            $snapshot['body'] = self::_maskFields($body, []);

            return $snapshot;
        }

        if (is_string($body) && $body !== self::UNSTORED_BODY && $body !== self::UNSTORED_LARGE_BODY) {
            $snapshot['body'] = Redactor::freeText($body);
        }

        return $snapshot;
    }

    // =========================================================================
    // Private Methods
    // =========================================================================

    /**
     * Returns the method uppercased, or an empty string when it is not 1 to 10 letters.
     *
     * The method can come from a `_method` body field or an override header,
     * so anything else is dropped rather than stored and shown.
     *
     * @param string $method The HTTP method.
     * @return string
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _method(string $method): string
    {
        $method = strtoupper($method);

        return preg_match('/^[A-Z]{1,10}$/', $method) === 1 ? $method : '';
    }

    /**
     * Returns the headers with credential values masked, repeated values joined and long values cut.
     *
     * Each value is masked by `Redactor::header()`: whole for a credential
     * header or an authentication scheme, as an address for an address
     * (Referer, X-Original-URL, X-Forwarded-Uri and the like), and as free
     * text otherwise.
     *
     * @param array<array-key, mixed> $headers The headers.
     * @return array<string, string>
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _headers(array $headers): array
    {
        $kept = [];

        foreach (array_slice($headers, 0, self::MAX_HEADERS, true) as $name => $value) {
            $name = (string)$name;
            $value = is_array($value) ? implode(', ', array_map('strval', $value)) : (string)$value;
            $kept[$name] = self::_cap(Redactor::header($name, $value));
        }

        return $kept;
    }

    /**
     * Returns the masked body and whether it was cut short.
     *
     * @param string $rawBody The raw body, empty when there is none.
     * @param array<array-key, mixed> $parsedBody The parsed fields.
     * @return array{0: mixed, 1: bool}
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _body(string $rawBody, array $parsedBody): array
    {
        if (strlen($rawBody) > self::MAX_PROCESSED_BYTES) {
            return [self::UNSTORED_LARGE_BODY, true];
        }

        if ($parsedBody !== []) {
            return self::_capStructured(self::_maskFields($parsedBody, []));
        }

        if ($rawBody === '') {
            return [null, false];
        }

        $decoded = json_decode($rawBody, true);

        if (is_array($decoded)) {
            return self::_capStructured(self::_maskFields($decoded, []));
        }

        $kept = strlen($rawBody) <= self::MAX_BODY_BYTES ? $rawBody : mb_strcut($rawBody, 0, self::MAX_BODY_BYTES, 'UTF-8');

        if (self::_namesCredential($kept)) {
            return [self::UNSTORED_BODY, true];
        }

        // Bytes that aren't valid UTF-8 are replaced when the snapshot is stored as JSON anyway.
        return [Redactor::freeText(mb_scrub($kept, 'UTF-8')), $kept !== $rawBody];
    }

    /**
     * Returns whether any credential name appears in text that could not be parsed.
     *
     * The text is checked after decoding JSON `\uXXXX` escapes and then
     * percent encoding, repeated until the text stops changing (at most
     * `MAX_DECODE_PASSES` times) so a name encoded both ways is still found,
     * then lowercased with NUL bytes, `-` and `_` dropped; the NULs go so a
     * UTF-16 body reads as its ASCII names. Fragments match anywhere, with
     * whitespace also ignored. Whole names, and card field names when a
     * payment form is mentioned, match only between characters that are not
     * letters or digits, as they do for parsed field names; they are looked
     * for with whitespace kept and with it dropped, so `card number` counts
     * as `cardnumber`. Any decoding failure counts as a match.
     *
     * @param string $text The raw text.
     * @return bool
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _namesCredential(string $text): bool
    {
        for ($pass = 0; $pass < self::MAX_DECODE_PASSES; $pass++) {
            $decoded = preg_replace_callback(
                '/\\\\u([0-9a-fA-F]{4})/',
                static fn(array $m) => mb_chr((int)hexdec($m[1]), 'UTF-8') ?: '',
                $text,
            );

            if ($decoded === null) {
                return true;
            }

            $decoded = urldecode($decoded);

            if ($decoded === $text) {
                break;
            }

            $text = $decoded;
        }

        $text = str_replace(["\0", '-', '_'], '', strtolower($text));
        $joined = preg_replace('/\s++/', '', $text);

        if ($joined === null) {
            return true;
        }

        foreach (CredentialNames::FRAGMENTS as $fragment) {
            if (str_contains($joined, $fragment)) {
                return true;
            }
        }

        $names = CredentialNames::NAMES;

        if (str_contains($joined, CredentialNames::PAYMENT_FORM)) {
            $names = [...$names, ...CredentialNames::PAYMENT_FORM_FIELDS];
        }

        $pattern = '/(?<![a-z0-9])(?:' . implode('|', $names) . ')(?![a-z0-9])/';

        return preg_match($pattern, $text) !== 0 || preg_match($pattern, $joined) !== 0;
    }

    /**
     * Keeps structured body data as it is when it fits, else its serialised text cut to the cap.
     *
     * @param array<array-key, mixed> $body The masked body.
     * @return array{0: mixed, 1: bool}
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _capStructured(array $body): array
    {
        $encoded = self::_encode($body);

        if (strlen($encoded) <= self::MAX_BODY_BYTES) {
            return [$body, false];
        }

        return [mb_strcut($encoded, 0, self::MAX_BODY_BYTES, 'UTF-8'), true];
    }

    /**
     * Replaces the values under credential names, at any depth.
     *
     * A string value can hold more fields: one that is a JSON object or
     * array, as a webhook's `payload` field is, is masked the same way under
     * its field's name and stored re-encoded when anything in it was masked.
     * So is one that is base64 or base64url of a JSON object or array, and
     * it is encoded again the same way. One that is an address or path, such
     * as a `returnUrl`, goes through [[maskUrl()]], and any other text
     * through `Redactor::freeText()`.
     *
     * @param array<array-key, mixed> $fields The fields.
     * @param array<int, string|int> $path The names of the enclosing fields, outermost first.
     * @return array<array-key, mixed>
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _maskFields(array $fields, array $path): array
    {
        foreach ($fields as $name => $value) {
            $fieldPath = [...$path, $name];

            if (is_string($name) && CredentialNames::matchesPath($fieldPath)) {
                $fields[$name] = self::MASK;
                continue;
            }

            if (is_array($value)) {
                $fields[$name] = self::_maskFields($value, $fieldPath);
                continue;
            }

            if (is_string($value)) {
                $fields[$name] = self::_maskString($value, $fieldPath);
            }
        }

        return $fields;
    }

    /**
     * Masks the credentials in a string field value, as [[_maskFields()]] describes.
     *
     * @param string $value The value.
     * @param array<int, string|int> $path The names of the field and its enclosing fields, outermost first.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _maskString(string $value, array $path): string
    {
        $start = ltrim($value)[0] ?? '';

        if ($start === '{' || $start === '[') {
            $decoded = json_decode($value, true);

            if (is_array($decoded)) {
                $masked = self::_maskFields($decoded, $path);

                return $masked === $decoded ? $value : self::_encode($masked);
            }
        }

        $encoded = self::_maskEncodedJson($value, $path);

        if ($encoded !== null) {
            return $encoded;
        }

        if (preg_match(Redactor::URL_PATTERN, $value) === 1) {
            return self::maskUrl($value);
        }

        return Redactor::freeText($value);
    }

    /**
     * Masks a string value that is base64 or base64url of a JSON object or array, as [[_maskFields()]] describes.
     *
     * @param string $value The value.
     * @param array<int, string|int> $path The names of the field and its enclosing fields, outermost first.
     * @return string|null The value, encoded again the same way when anything in it was masked, or null when it is not encoded JSON.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _maskEncodedJson(string $value, array $path): ?string
    {
        if (strlen($value) < self::MIN_ENCODED_JSON_LENGTH || preg_match('~^[A-Za-z0-9+/_-]+={0,2}$~D', $value) !== 1) {
            return null;
        }

        $urlSafe = strpbrk($value, '-_') !== false || (strpbrk($value, '+/') === false && !str_ends_with($value, '='));
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);
        $start = $decoded === false ? '' : (ltrim($decoded)[0] ?? '');

        if ($start !== '{' && $start !== '[') {
            return null;
        }

        $fields = json_decode((string)$decoded, true);

        if (!is_array($fields)) {
            return null;
        }

        $masked = self::_maskFields($fields, $path);

        if ($masked === $fields) {
            return $value;
        }

        $encoded = base64_encode(self::_encode($masked));

        if ($urlSafe) {
            $encoded = strtr($encoded, '+/', '-_');
        }

        return str_ends_with($value, '=') ? $encoded : rtrim($encoded, '=');
    }

    /**
     * Returns the name, size and type of each upload.
     *
     * @param array<int, array<string, mixed>> $files The uploads.
     * @return list<array{name: string, size: int, type: string}>
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _files(array $files): array
    {
        $kept = [];

        foreach (array_slice(array_values($files), 0, self::MAX_FILES) as $file) {
            $kept[] = [
                'name' => self::_cap(is_scalar($file['name'] ?? null) ? (string)$file['name'] : ''),
                'size' => is_numeric($file['size'] ?? null) ? (int)$file['size'] : 0,
                'type' => self::_cap(is_scalar($file['type'] ?? null) ? (string)$file['type'] : ''),
            ];
        }

        return $kept;
    }

    /**
     * Serialises a value as JSON, substituting invalid UTF-8.
     *
     * @param mixed $value The value.
     * @return string
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _encode(mixed $value): string
    {
        return (string)json_encode($value, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Cuts text to `MAX_TEXT_LENGTH` characters.
     *
     * @param string $text The text.
     * @return string
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _cap(string $text): string
    {
        return mb_substr($text, 0, self::MAX_TEXT_LENGTH);
    }
}
