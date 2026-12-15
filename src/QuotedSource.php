<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

/**
 * Masks hard-coded credentials in lines of source code before they are quoted outside the site.
 *
 * A quoted string value is masked when the name it is given to is a
 * credential by `CredentialNames::matchesInSourceCode()`, which leaves out
 * short generic names such as `key` and `code`: an array or JSON key (`'password' => '…'`,
 * `"token": "…"`), an array index (`$_ENV['DB_PASSWORD'] = '…'`), a variable
 * or property (`$apiKey = '…'`, `$this->secret = "…"`) or a constant
 * (`const API_KEY = '…'`, `define('API_SECRET', '…')`). Function call
 * arguments such as `setPassword('…')` and numbers are left alone. Only string literals are masked;
 * a value read from elsewhere, such as `App::env('SMTP_PASSWORD')`, is
 * already not a secret in the code.
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
final class QuotedSource
{
    // =========================================================================
    // Const Properties
    // =========================================================================

    /**
     * @var string The value that stands in for a masked credential.
     */
    public const MASK = Redactor::MASK;

    /**
     * @var string What stands in for a line the patterns could not run over.
     */
    public const UNMASKABLE_LINE = '[line left out: it could not be checked for credentials]';

    /**
     * @var string[] The patterns a line is masked with. Each captures `pre`, `name`, `mid`, the value's quote `q` and the `value`, so one replacement serves them all. Lines are at most 500 characters, which bounds the matching.
     */
    private const PATTERNS = [
        // A quoted key, then `=>` or `:`: `'password' => '…'`, `"token": "…"`.
        '/(?<pre>(?<kq>["\']))(?<name>(?:(?!\k<kq>)[^\\\\\n]){1,100}+)(?<mid>\k<kq>\s*+(?:=>|:)\s*+)(?<q>["\'])(?<value>(?:(?!\k<q>)[^\\\\\n]|\\\\.)*+)\k<q>/',
        // An array index assignment: `$x['password'] = '…'`, `$_ENV['DB_PASSWORD'] = '…'`.
        '/(?<pre>\[\s*+(?<kq>["\']))(?<name>(?:(?!\k<kq>)[^\\\\\n]){1,100}+)(?<mid>\k<kq>\s*+\]\s*+(?:\.|\?\?)?+=(?![=>])\s*+)(?<q>["\'])(?<value>(?:(?!\k<q>)[^\\\\\n]|\\\\.)*+)\k<q>/',
        // A variable, property or constant assigned with `=`, `.=` or `??=`: `$apiKey = '…'`, `const API_KEY = '…'`.
        '/(?<pre>\$|->|\bconst\s++)(?<name>[A-Za-z_][A-Za-z0-9_]{0,100}+)(?<mid>\s*+(?:\.|\?\?)?+=(?![=>])\s*+)(?<q>["\'])(?<value>(?:(?!\k<q>)[^\\\\\n]|\\\\.)*+)\k<q>/',
        // A constant defined by name: `define('API_SECRET', '…')`.
        '/(?<pre>\b(?i:define)\s*+\(\s*+(?<kq>["\']))(?<name>(?:(?!\k<kq>)[^\\\\\n]){1,100}+)(?<mid>\k<kq>\s*+,\s*+)(?<q>["\'])(?<value>(?:(?!\k<q>)[^\\\\\n]|\\\\.)*+)\k<q>/',
    ];

    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * Returns a line with the string values given to credential names masked.
     *
     * @param string $line The line.
     * @return string The masked line, or `UNMASKABLE_LINE` when a pattern could not run over it.
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public static function maskLine(string $line): string
    {
        foreach (self::PATTERNS as $pattern) {
            $line = preg_replace_callback(
                $pattern,
                static fn(array $m) => CredentialNames::matchesInSourceCode($m['name'])
                    ? $m['pre'] . $m['name'] . $m['mid'] . $m['q'] . self::MASK . $m['q']
                    : $m[0],
                $line,
            );

            if ($line === null) {
                return self::UNMASKABLE_LINE;
            }
        }

        return $line;
    }
}
