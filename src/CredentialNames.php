<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

/**
 * Decides which field, parameter and header names carry credentials.
 *
 * The one list behind every mask: query strings in stored URLs and in the
 * headers and body fields that carry one, and request body fields. Names are compared lowercased with `-`,
 * `_` and spaces removed, so `api_key`, `Api-Key` and `apiKey` are the same.
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
final class CredentialNames
{
    // =========================================================================
    // Const Properties
    // =========================================================================

    /**
     * @var string[] Fragments that mark a name as a credential wherever they appear in it.
     */
    public const FRAGMENTS = ['password', 'passwd', 'secret', 'token', 'apikey', 'jwt', 'session', 'signature', 'cvv', 'recoverycode'];

    /**
     * @var string[] Whole names that mark a credential. Kept whole because, as fragments, they would catch ordinary names such as `author` or `keyword`.
     */
    public const NAMES = ['pass', 'userpass', 'pwd', 'auth', 'authcode', 'sig', 's', 'hash', 'code', 'key', 'privatekey', 'accesskey', 'secretkey', 'cardnumber', 'ccnumber', 'cvc', 'iban', 'verificationcode', 'samlresponse', 'samlart', 'codeverifier', 'clientassertion'];

    /**
     * @var string[] Whole names that mark a credential only as a top-level parameter or field, not nested under another. OAuth's `state` is one, while `address[state]` is a region.
     */
    public const TOP_LEVEL_NAMES = ['state'];

    /**
     * @var string[] Whole names left out when judging quoted source code, where they are mostly ordinary variables and keys such as `$key = 'handle'`.
     */
    public const NAMES_NOT_IN_SOURCE_CODE = ['key', 'code', 's', 'hash', 'sig'];

    /**
     * @var string[] Header names that always carry credentials.
     */
    public const HEADERS = ['authorization', 'proxyauthorization', 'cookie', 'setcookie'];

    /**
     * @var string[] Fragments that mark a header name as a credential wherever they appear in it, on top of `FRAGMENTS`, as in `X-Auth-User`, `X-Client-Credential` or `X-Hub-Signature-256`.
     */
    public const HEADER_FRAGMENTS = ['auth', 'credential'];

    /**
     * @var string The ending that marks a header name as a credential, as in `Ocp-Apim-Subscription-Key` or `X-Functions-Key`.
     */
    public const HEADER_SUFFIX = 'key';

    /**
     * @var string[] Header names never masked whole for their name, as they only look like credentials: the HTTP/2 `:authority` (the host), CORS preflight and response headers that list header names or say whether credentials are allowed, WebSocket's handshake nonce, an idempotency key, and the content and caching headers.
     */
    public const HEADER_ALLOWLIST = [
        'authority',
        'accesscontrolrequestheaders',
        'accesscontrolallowheaders',
        'accesscontrolexposeheaders',
        'accesscontrolallowcredentials',
        'secwebsocketkey',
        'idempotencykey',
        'accept',
        'acceptencoding',
        'acceptlanguage',
        'cachecontrol',
        'contentencoding',
        'contentlanguage',
        'contentlength',
        'contenttype',
    ];

    /**
     * @var string[] Whole names whose `name=value` is masked in free text only when the value looks like a token, since prose and code use them for ordinary things: OAuth's `code` and `state`.
     */
    public const TEXT_PAIR_NAMES = ['code', 'state'];

    /**
     * @var string[] Path segments after which a token-shaped segment is a credential, as in `/magic/<token>` or `/reset-password/<token>`. Compared like names, so `reset-password`, `reset_password` and `resetPassword` are the same. A segment holding one of `FRAGMENTS`, such as `forgot-password` or `session`, counts too.
     */
    public const PATH_KEYWORDS = [
        'magic',
        'magiclink',
        'magiclogin',
        'loginlink',
        'login',
        'signin',
        'auth',
        'reset',
        'resetpassword',
        'setpassword',
        'verify',
        'verifyemail',
        'verification',
        'activate',
        'activation',
        'confirm',
        'confirmemail',
        'confirmation',
        'invite',
        'invitation',
        'unsubscribe',
        'token',
    ];

    /**
     * @var string The parent name of Craft Commerce's card form fields.
     */
    public const PAYMENT_FORM = 'paymentform';

    /**
     * @var string[] Names that are card details when they sit anywhere under a payment form.
     */
    public const PAYMENT_FORM_FIELDS = ['number', 'expiry', 'month', 'year', 'cvv', 'cvc'];

    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * Returns whether a name marks a credential.
     *
     * Bracketed names such as `user[password]` or `paymentForm[stripe][number]`
     * are split into their parts and judged as a path.
     *
     * @param string $name The name.
     * @return bool
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public static function matches(string $name): bool
    {
        return self::matchesPath(preg_split('/[\[\]]+/', $name, -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    /**
     * Returns whether the last name in a path of nested names marks a credential.
     *
     * Every part is tested against the general lists, so a value under a
     * credential name counts too. A card field name counts only below a
     * payment form, and a name in `TOP_LEVEL_NAMES` only on its own.
     *
     * @param array<int, string|int> $path The names from the outermost in.
     * @return bool
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public static function matchesPath(array $path): bool
    {
        if (count($path) === 1 && in_array(self::normalise((string)reset($path)), self::TOP_LEVEL_NAMES, true)) {
            return true;
        }

        $underPaymentForm = false;

        foreach ($path as $part) {
            $normalised = self::normalise((string)$part);

            if (self::_matchesName($normalised)) {
                return true;
            }

            if ($underPaymentForm && in_array($normalised, self::PAYMENT_FORM_FIELDS, true)) {
                return true;
            }

            if ($normalised === self::PAYMENT_FORM) {
                $underPaymentForm = true;
            }
        }

        return false;
    }

    /**
     * Returns whether a name in quoted source code marks a credential.
     *
     * The source-code subset of the list: the same fragments and whole names,
     * less `NAMES_NOT_IN_SOURCE_CODE` and `TOP_LEVEL_NAMES`. Request bodies,
     * headers and URLs keep the full list through `matches()`.
     *
     * @param string $name The key, variable, property or constant name.
     * @return bool
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public static function matchesInSourceCode(string $name): bool
    {
        foreach (preg_split('/[\[\]]+/', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            $normalised = self::normalise($part);

            if (!in_array($normalised, self::NAMES_NOT_IN_SOURCE_CODE, true) && self::_matchesName($normalised)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns whether a header name carries a credential.
     *
     * A name in `HEADER_ALLOWLIST` never does. Otherwise one does when it is
     * in `HEADERS`, matches the general lists, holds one of
     * `HEADER_FRAGMENTS`, or ends in `HEADER_SUFFIX`. A leading `:`, as on an
     * HTTP/2 pseudo-header, is ignored.
     *
     * @param string $name The header name.
     * @return bool
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public static function matchesHeader(string $name): bool
    {
        $normalised = ltrim(self::normalise($name), ':');

        if (in_array($normalised, self::HEADER_ALLOWLIST, true)) {
            return false;
        }

        if (in_array($normalised, self::HEADERS, true) || self::_matchesName($normalised) || str_ends_with($normalised, self::HEADER_SUFFIX)) {
            return true;
        }

        foreach (self::HEADER_FRAGMENTS as $fragment) {
            if (str_contains($normalised, $fragment)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns whether a URL path segment marks the segment after it as a credential, as `magic` does in `/magic/<token>`.
     *
     * Anything after a `;` in the segment, as in `verify;jsessionid=…`, is
     * left out.
     *
     * @param string $segment The path segment, as written.
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function matchesPathKeyword(string $segment): bool
    {
        $normalised = self::normalise(explode(';', rawurldecode($segment), 2)[0]);

        if ($normalised === '') {
            return false;
        }

        if (in_array($normalised, self::PATH_KEYWORDS, true)) {
            return true;
        }

        foreach (self::FRAGMENTS as $fragment) {
            if (str_contains($normalised, $fragment)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Lowercases a name and drops `-`, `_` and spaces.
     *
     * @param string $name The name.
     * @return string
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public static function normalise(string $name): string
    {
        return str_replace(['-', '_', ' '], '', strtolower($name));
    }

    // =========================================================================
    // Private Methods
    // =========================================================================

    /**
     * Tests one normalised name against the whole names and the fragments.
     *
     * @param string $normalised The normalised name.
     * @return bool
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _matchesName(string $normalised): bool
    {
        if (in_array($normalised, self::NAMES, true)) {
            return true;
        }

        foreach (self::FRAGMENTS as $fragment) {
            if (str_contains($normalised, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
