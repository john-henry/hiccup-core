<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

use Throwable;

/**
 * Scrubs request and trace data before it is stored.
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
final class Redactor
{
    // =========================================================================
    // Const Properties
    // =========================================================================

    /**
     * @var string The value standing in for a masked credential, in stored URLs, request snapshots and quoted code alike.
     */
    public const MASK = '[masked]';

    /**
     * @var int The longest stored path, in characters.
     */
    public const MAX_PATH_LENGTH = 500;

    /**
     * @var int The most stack frames kept.
     */
    public const MAX_FRAMES = 100;

    /**
     * @var int The most bytes the frames may take once JSON-encoded.
     */
    public const MAX_FRAMES_BYTES = 65536;

    /**
     * @var string What PHP puts after the parent class or interface in an anonymous class's name.
     */
    public const ANONYMOUS_CLASS_MARKER = '@anonymous';

    /**
     * @var string The message stored in place of one the credential patterns could not run over.
     */
    public const UNMASKABLE_MESSAGE = '[message left out: it could not be checked for credentials]';

    /**
     * @var int The fewest characters a `Bearer` or `Basic` value must have to be masked.
     */
    public const MIN_AUTH_VALUE_LENGTH = 8;

    /**
     * @var string Matches a bcrypt or argon2 password hash, or the start of one cut short.
     */
    public const HASH_PATTERN = '/\$2[abxy]?\$\d{2}\$[.\/A-Za-z0-9]+|\$argon2(?:id|i|d)\$[A-Za-z0-9+\/=,$]+/';

    /**
     * @var string Finds where SQL values may need masking: an `INSERT` or `REPLACE`, a PostgreSQL `Key (…)=(…)` detail, and a name before `IN (` or `NOT IN (`.
     */
    public const SQL_ANCHOR_PATTERN = '/(?<insert>\b(?:INSERT|REPLACE)\b)|(?<key>(?-i:\bKey) \()'
        . '|(?<in>(?<![\w\-.\[\]%?&\/:@`"$])(?:[`"]?[A-Za-z_][\w$]*[`"]?\.){0,2}(?<inq>[`"]?)(?<name>[A-Za-z_][\w$]*)\k<inq>\s+(?:NOT\s+)?IN\s*\()/i';

    /**
     * @var string[] Words that may come between `INSERT` or `REPLACE` and the table name.
     */
    public const SQL_INSERT_MODIFIERS = ['IGNORE', 'INTO', 'LOW_PRIORITY', 'DELAYED', 'HIGH_PRIORITY'];

    /**
     * @var string[] Values kept in place of a credential, as they hold none: SQL's `NULL` and `DEFAULT`, and a `?` placeholder.
     */
    public const SQL_KEPT_VALUES = ['NULL', 'DEFAULT', '?'];

    /**
     * @var int The most bytes a PostgreSQL `Key (…)` column list is read for, so text that only looks like one is given up on early.
     */
    public const SQL_KEY_COLUMNS_LIMIT = 256;

    /**
     * @var int The most bytes a PostgreSQL `Key (…)=(…)` value list is read for. A longer list under a credential column is masked to the end of the text.
     */
    public const SQL_KEY_VALUES_LIMIT = 1024;

    /**
     * @var int The most SQL reads for each byte of a message, counting both the text its values are collected from and the text kept, and at least [[SQL_READ_FLOOR]] bytes. Every read of the message draws on that one allowance. A token is one read, and one more for every [[SQL_READ_BYTES]] bytes it spans. A message that takes more reading is left out as [[UNMASKABLE_MESSAGE]].
     */
    public const SQL_READ_FACTOR = 2;

    /**
     * @var int The fewest bytes a message counts as for its SQL reads, as [[SQL_READ_FACTOR]] describes.
     */
    public const SQL_READ_FLOOR = 4096;

    /**
     * @var int The bytes of a token's text that count as one more read, since a long string or comment is scanned far faster than tokens are read one by one.
     */
    public const SQL_READ_BYTES = 32;

    /**
     * @var int The most times masked text cut to its limit is masked again, as [[chainMessage()]] describes.
     */
    public const MAX_CUT_PASSES = 3;

    /**
     * @var string[] What may follow an `INSERT` values tuple: another tuple, the end of the statement, an `ON DUPLICATE KEY` or `ON CONFLICT` clause, or `RETURNING`.
     */
    public const SQL_TUPLE_ENDS = [',', ';', 'ON', 'RETURNING'];

    /**
     * @var string[] The columns Craft writes project config with, one leaf per row.
     */
    public const PROJECT_CONFIG_COLUMNS = ['path', 'value'];

    /**
     * @var int The fewest characters a masked value must have to be masked again wherever it repeats. A shorter one is masked again only where a database repeats it, as `_maskInContext()` describes.
     */
    public const MIN_REPEATED_VALUE_LENGTH = 8;

    /**
     * @var int The most bytes of a message its SQL values are collected from when the message is longer than its limit, so a value past the limit is still masked where it repeats.
     */
    public const SQL_VALUE_WINDOW = 32768;

    /**
     * @var string Matches MySQL's `Duplicate entry '…' for key '…'`. MySQL 8 cuts the value to 192 characters, which may take 768 bytes, and MariaDB to 61 with `...` after, so the value is read up to 800 bytes on its line.
     */
    public const DUPLICATE_ENTRY_PATTERN = '/(?<head>Duplicate entry \')(?<value>[^\r\n]{0,800}?)(?<tail>\' for key \'(?<key>[^\'\r\n]*)\')/';

    /**
     * @var string Matches the start of PostgreSQL's `Key (…)=(…)` detail, up to the bracket that opens its column list.
     */
    public const KEY_DETAIL_PATTERN = '/(?-i:\bKey) \(/';

    /**
     * @var string Matches a column name that ends in a word marking a date, flag or count, such as `lastPasswordChangeDate` or `passwordResetRequired`, which holds no credential whatever the rest of its name says.
     */
    public const NON_CREDENTIAL_COLUMN_PATTERN = '/(?:Date|Required|Count|At|Attempts)$/D';

    /**
     * @var int The fewest characters a path segment must have to be masked as a token after a path keyword.
     */
    public const MIN_PATH_TOKEN_LENGTH = 16;

    /**
     * @var int How many segments after a path keyword are looked at for a token. A numeric segment, such as a user ID before a hash, is passed over and counts towards it.
     */
    public const PATH_TOKEN_SEGMENTS = 2;

    /**
     * @var int The fewest characters the value of a `code=` or `state=` pair in free text must have to be masked.
     */
    public const MIN_TEXT_PAIR_LENGTH = 8;

    /**
     * @var int How many times an address encoded inside a query value is decoded and masked in turn.
     */
    public const MAX_NESTED_URL_DEPTH = 3;

    /**
     * @var string Matches a JSON Web Token: two base64url parts that each decode to a JSON object, and the signature, which may be empty.
     */
    public const JWT_PATTERN = '/\beyJ[A-Za-z0-9_-]{6,}+\.eyJ[A-Za-z0-9_-]{6,}+\.[A-Za-z0-9_-]*+/';

    /**
     * @var string Matches a header value that starts with an HTTP authentication scheme and its credentials, as `Bearer …` or `Basic …` does.
     */
    public const AUTH_SCHEME_VALUE_PATTERN = '/^\s*(?:Bearer\s+\S{8}|Basic\s+[A-Za-z0-9+\/]{8,}={0,2}\s*$|(?:Digest|Negotiate|NTLM|HOBA|Mutual|AWS4-HMAC-SHA256|SCRAM-SHA-(?:1|256)|vapid)\s+\S)/i';

    /**
     * @var string Matches a value that is a whole address or path and nothing else.
     */
    public const URL_PATTERN = '~^(?:[a-z][a-z0-9+.\-]*://|/)\S*$~iD';

    /**
     * @var string Matches a value too common to mask where it stands on its own in a duplicate entry or key detail: a number of up to three digits, `TRUE` or `FALSE`.
     */
    public const COMMON_VALUE_PATTERN = '/^(?:\d{1,3}|true|false)$/iD';

    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * Returns a class name fit to store and show.
     *
     * PHP names an anonymous class `<Parent>@anonymous`, then a NUL byte, the
     * declaring file's path and `:<line>$<n>`. The name is cut after
     * `@anonymous`, so it carries no NUL byte and no server path. Any other
     * name is returned as it is.
     *
     * @param string $class The class name.
     * @return string
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public static function className(string $class): string
    {
        $marker = strpos($class, self::ANONYMOUS_CLASS_MARKER);

        if ($marker === false) {
            return $class;
        }

        return substr($class, 0, $marker + strlen(self::ANONYMOUS_CLASS_MARKER));
    }

    /**
     * Masks credentials written into free text, such as an exception message, and cuts it to a maximum length.
     *
     * These are masked with [[MASK]], and nothing else:
     *
     * - the password in a URL's user info, `scheme://user:password@`, up to
     *   the last `@` before the host, so a password may hold an `@`. The
     *   user name is kept.
     * - the value of a URL query parameter whose name is a credential name
     *   from `CredentialNames`, where the parameter follows `?`, `&` or
     *   `&amp;`.
     * - a token in the path of an address or a bare path, as [[maskPath()]]
     *   describes, so `/magic/<token>` is stored as `/magic/[masked]`.
     * - in SQL, the values under a credential column in an `INSERT` or
     *   `REPLACE` values list or a PostgreSQL `Key (…)=(…)` detail, the value
     *   of a project config row whose path ends in a credential name, and
     *   every value in a credential name's `IN (…)` list, as
     *   `_maskSqlValues()` describes.
     * - the value in MySQL's `Duplicate entry '…' for key '…'` when the
     *   key's index name is a credential name.
     * - a bcrypt or argon2 password hash, wherever it is.
     * - the value of a credential name written as `name=value` or
     *   `name: value` in plain text, where the name starts a word or follows
     *   a `;`, as in `host=db;password=…`. The name may be in backticks or in
     *   MySQL's `\"`, and may follow one or two quoted qualifiers, as in
     *   `"s"."token"`. The names are those
     *   `CredentialNames::matchesInSourceCode()` accepts, which leaves out
     *   words such as `code` and `key` that prose uses for other things. An
     *   unquoted value ends at whitespace or `;`, and an unquoted `NULL` is
     *   kept. A quoted value runs to its closing quote, spaces,
     *   backslash-escaped quotes and doubled single quotes and all, or to the
     *   end of the line or text when it has no closing quote. A
     *   single-quoted value may run over several lines, as a key does in
     *   PostgreSQL, and so runs to the end of the text when it has no closing
     *   quote. A value after `=`, or after a quoted name, or in quotes, is
     *   always masked. One after a bare `name:` only when it looks like a
     *   token and is neither a word of up to three letters nor a word of two
     *   to eight capitals, so "Invalid password: please try again" and
     *   MySQL's "(using password: YES)" are kept. A credential pair that
     *   starts inside a masked value and ends past it is masked to its end.
     *   A name ending in `Date`, `Required`, `Count`, `At` or `Attempts` is
     *   no credential name here or in SQL, so `lastPasswordChangeDate` and
     *   `passwordResetRequired` keep their values.
     * - the value of OAuth's `code` or `state` written as `name=value`, or as
     *   `"name": "value"` with the name in quotes, when the value looks like
     *   a token as `_isTextPairToken()` describes, so `state=processing` and
     *   `code=404` are kept.
     * - the value after `Bearer`, when it is at least
     *   [[MIN_AUTH_VALUE_LENGTH]] characters long, whatever its case.
     * - the value after `Basic` or `Token`, when it is at least
     *   [[MIN_AUTH_VALUE_LENGTH]] characters long and looks like a token, so
     *   an ordinary word after "Basic" is kept.
     * - a JSON Web Token, wherever it is, as [[JWT_PATTERN]] matches it.
     * - every repeat of a credential value masked in SQL or of a quoted value
     *   masked as a pair, when it is at least [[MIN_REPEATED_VALUE_LENGTH]]
     *   characters long, as `MaskedValues` holds it. A SQL value counts both
     *   as written and with its escapes undone, and a hex literal decoded.
     *   This masks the value where the database repeats it in words its
     *   patterns don't read, such as a duplicate entry on an index with a
     *   generated name, a translated PostgreSQL detail, or PostgreSQL's
     *   `Failing row contains (…)`. The last step that masks repeats masks
     *   the starts MySQL and PostgreSQL cut a long value to as well. A
     *   duplicate entry is masked from the part a collected value starts
     *   at, and a shorter value is masked again only in context, as
     *   `_maskInContext()` describes.
     *
     * A value counts as masked already only when it is the mask, with
     * nothing after it but sentence-ending punctuation. A value that starts
     * with the mask and goes on, as where a shorter collected value was
     * masked inside a longer credential, is masked whole.
     *
     * A value looks like a token when it holds a digit, one of `-._~+/=`, or
     * a capital after its first character. The scheme may be followed by a
     * colon, and its value may be quoted. Punctuation that ends a sentence
     * after a parameter's value is kept, and an empty value is left empty.
     *
     * The text is cut to `$max` characters before masking, so the patterns
     * never run over more than that, and cut again after, since a mask can be
     * longer than the value it replaces. Before anything is masked, the
     * credential values in its SQL are collected from up to
     * [[SQL_VALUE_WINDOW]] bytes of the text as it came. So a value past the
     * cut is still masked where it repeats before the cut, and a credential
     * that holds a value masked in an earlier message of the chain is
     * collected whole and masked before the value inside it. If a pattern
     * cannot run, or the SQL takes more reading than [[SQL_READ_FACTOR]]
     * allows, [[UNMASKABLE_MESSAGE]] is returned instead of the unchecked
     * text.
     *
     * @param string|null $text The text.
     * @param int $max The most characters to keep.
     * @return string|null
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public static function message(?string $text, int $max = 2000): ?string
    {
        return self::chainMessage($text, $max, new MaskedValues());
    }

    /**
     * Masks credentials in free text as [[message()]] does, masking the values already in `$values` too and adding the ones masked here.
     *
     * Masking each message in an exception chain with the same `$values`
     * masks a value from one link wherever a later link repeats it, as a PDO
     * exception repeats a duplicate value from the SQL the exception that
     * wraps it quotes.
     *
     * When the masked text is longer than `$max`, the cut can leave a list or
     * quoted value unclosed, which masking the result again would change. So
     * the cut text is masked again, up to [[MAX_CUT_PASSES]] times, until
     * the cut changes nothing.
     *
     * A message left out as [[UNMASKABLE_MESSAGE]] passes on none of its
     * values, so it abandons `$values`, and every later message masked with
     * them is left out too. A chain that collects more than
     * `MaskedValues::MAX_VALUES` values is left out the same way.
     *
     * @internal `$values` holds credentials in plain text, so only `OccurrenceFactory` calls this, and never hands the values on.
     *
     * @param string|null $text The text.
     * @param int $max The most characters to keep.
     * @param MaskedValues $values The values masked so far, which every value masked here is added to.
     * @return string|null
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function chainMessage(?string $text, int $max, MaskedValues $values): ?string
    {
        if ($text === null) {
            return null;
        }

        if ($values->isAbandoned()) {
            return self::UNMASKABLE_MESSAGE;
        }

        $wide = (string)self::text(substr($text, 0, self::SQL_VALUE_WINDOW), self::SQL_VALUE_WINDOW);
        $text = (string)self::text($text, $max);
        $budget = new SqlReadBudget(self::SQL_READ_FACTOR * max(strlen($wide) + strlen($text), self::SQL_READ_FLOOR));

        if (!self::_collectSqlValues($wide, $values, $budget)) {
            $values->abandon();

            return self::UNMASKABLE_MESSAGE;
        }

        $steps = [
            fn(string $text): ?string => self::_maskUserInfo($text),
            fn(string $text): ?string => self::_maskQueryParams($text),
            fn(string $text): ?string => self::_maskPathTokens($text),
            fn(string $text): ?string => self::_maskSqlValues($text, $values, $budget),
            fn(string $text): ?string => self::_maskDuplicateEntry($text),
            fn(string $text): ?string => preg_replace(self::HASH_PATTERN, self::MASK, $text),
            fn(string $text): ?string => self::_maskPairs($text, $values),
            fn(string $text): ?string => self::_maskTextPairs($text),
            fn(string $text): ?string => self::_maskAuthSchemes($text),
            fn(string $text): ?string => preg_replace(self::JWT_PATTERN, self::MASK, $text),
            fn(string $text): string => self::_maskValues($text, $values, true),
            fn(string $text): ?string => self::_maskInContext($text, $values, $budget),
        ];
        $previous = null;

        for ($pass = 0; $pass <= self::MAX_CUT_PASSES; $pass++) {
            foreach ($steps as $step) {
                $text = $step($text);

                if ($text === null) {
                    $values->abandon();

                    return self::UNMASKABLE_MESSAGE;
                }
            }

            $cut = (string)self::text($text, $max);

            if ($cut === $text || $cut === $previous) {
                return $cut;
            }

            $previous = $text = $cut;
        }

        return $text;
    }

    /**
     * Replaces the values of credential-named query parameters, tokens in the path and any password in the URL's user info; the rest of the URL is unchanged.
     *
     * The names are those of `CredentialNames`, the same list the request
     * snapshot masks with. The password runs to the last `@` before the
     * path or query. The path is masked as [[maskPath()]] describes, so
     * `/reset-password/<token>` keeps its route. A fragment written as
     * parameters, as an OAuth implicit grant returns `#access_token=…&state=…`,
     * or as a route with a query, such as `#/callback?code=…`, is masked the
     * same way, and a fragment route such as `#/magic/<token>` as a path.
     *
     * A query value that is an address or a path, as a `redirect_uri` or
     * `next` is, is masked as an address too, percent-encoded or not, up to
     * [[MAX_NESTED_URL_DEPTH]] addresses deep, and a JSON Web Token in any
     * query value is masked. A value is stored as it came when nothing in it
     * is masked.
     *
     * @param string $url The URL.
     * @return string
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public static function url(string $url): string
    {
        return self::_maskUrl($url, 0);
    }

    /**
     * Masks tokens in a URL path, recognised by the route they sit on rather than by their length alone.
     *
     * A segment that `CredentialNames::matchesPathKeyword()` accepts, such
     * as `magic`, `reset-password`, `verify-email`, `invite`, `unsubscribe`
     * or `token`, marks the next [[PATH_TOKEN_SEGMENTS]] segments: each that
     * looks like a token, as `_looksLikePathToken()` describes, is replaced
     * with [[MASK]]. A segment of digits only, such as a user ID before a
     * verification hash, is kept and passed over. The first segment that is
     * neither ends the run, so `/confirm/order/123` is kept whole.
     *
     * A JSON Web Token in any segment, and the value of a credential name
     * written as a `;name=value` segment parameter, as in `;jsessionid=…`,
     * are masked wherever they are. Sentence-ending punctuation after a
     * token is kept.
     *
     * @param string $path The path, with no query or fragment.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function maskPath(string $path): string
    {
        $segments = explode('/', $path);
        $count = count($segments);

        for ($i = 0; $i < $count; $i++) {
            $segments[$i] = (string)preg_replace(self::JWT_PATTERN, self::MASK, self::_maskSegmentParams($segments[$i]));

            if (!CredentialNames::matchesPathKeyword($segments[$i])) {
                continue;
            }

            for ($j = $i + 1; $j < $count && $j <= $i + self::PATH_TOKEN_SEGMENTS; $j++) {
                [$value, $trail] = self::_splitTrail($segments[$j]);

                if ($value !== '' && ctype_digit($value)) {
                    continue;
                }

                if (!self::_looksLikePathToken($value)) {
                    break;
                }

                $segments[$j] = self::MASK . $trail;
            }
        }

        return implode('/', $segments);
    }

    /**
     * Masks credentials in free text that is not an exception message, such as a request field, a header value, a queue job's description or a console argument.
     *
     * Everything [[message()]] masks but the SQL it quotes and the repeats
     * of values masked there: passwords in an address's user info,
     * credential query values, path tokens, password hashes, credential
     * pairs, OAuth `code` and `state` pairs, `Bearer`, `Basic` and `Token`
     * values, and JSON Web Tokens. The text is not cut.
     *
     * @param string $text The text.
     * @return string The masked text, or [[MASK]] in its place when a pattern cannot run over it, as on invalid UTF-8.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function freeText(string $text): string
    {
        $values = new MaskedValues();
        $steps = [
            fn(string $text): ?string => self::_maskUserInfo($text),
            fn(string $text): ?string => self::_maskQueryParams($text),
            fn(string $text): ?string => self::_maskPathTokens($text),
            fn(string $text): ?string => preg_replace(self::HASH_PATTERN, self::MASK, $text),
            fn(string $text): ?string => self::_maskPairs($text, $values),
            fn(string $text): ?string => self::_maskTextPairs($text),
            fn(string $text): ?string => self::_maskAuthSchemes($text),
            fn(string $text): ?string => preg_replace(self::JWT_PATTERN, self::MASK, $text),
        ];

        foreach ($steps as $step) {
            $text = $step($text);

            if ($text === null) {
                return self::MASK;
            }
        }

        return $text;
    }

    /**
     * Masks a request header's value.
     *
     * The whole value is [[MASK]] when the name is a credential header, as
     * `CredentialNames::matchesHeader()` decides, or when the value starts
     * with an authentication scheme and its credentials, as
     * [[AUTH_SCHEME_VALUE_PATTERN]] matches, whatever the header is called.
     * A value that is an address or path is masked as [[url()]] masks one,
     * and any other value as [[freeText()]] does.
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
        if (CredentialNames::matchesHeader($name) || preg_match(self::AUTH_SCHEME_VALUE_PATTERN, $value) === 1) {
            return self::MASK;
        }

        if (preg_match(self::URL_PATTERN, $value) === 1) {
            return self::url($value);
        }

        return self::freeText($value);
    }

    /**
     * Masks the value of each credential-named query parameter written in free text, wherever an address appears in it.
     *
     * The same masking [[message()]] applies to the query parameters in a
     * message, and nothing else: a parameter follows `?`, `&` or `&amp;`, and
     * its value runs to whitespace, `&`, `#` or a quote. Sentence-ending
     * punctuation after a value is kept, and an empty value is left empty.
     *
     * @param string $text The text.
     * @return string The masked text, or [[MASK]] in its place when the pattern cannot run over it, as on invalid UTF-8.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function queryParams(string $text): string
    {
        return self::_maskQueryParams($text) ?? self::MASK;
    }

    /**
     * Returns the path of a URL with no query or fragment, and its tokens masked as [[maskPath()]] masks them.
     *
     * @param string|null $url The URL or path.
     * @return string|null
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public static function path(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH);

        return mb_substr(self::maskPath(is_string($path) ? $path : '/'), 0, self::MAX_PATH_LENGTH);
    }

    /**
     * Returns the stack frames with relative paths and no arguments.
     *
     * A stack trace lists call sites, so the file that threw is not in it. When
     * `$thrownAt` is given it leads the list as a frame marked `thrown`, with no
     * class or function, and counts towards the frame and byte limits.
     *
     * @param Throwable $e The exception.
     * @param string $basePath The project root that file paths are made relative to.
     * @param array{file: string, line: int}|null $thrownAt The throw site, already relative, to put first.
     * @return array<int, array{file: string, line: int, class: ?string, function: string, thrown?: true}>
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public static function frames(Throwable $e, string $basePath, ?array $thrownAt = null): array
    {
        $base = rtrim(str_replace('\\', '/', $basePath), '/');
        $frames = [];

        if ($thrownAt !== null) {
            $frames[] = [
                'file' => $thrownAt['file'],
                'line' => $thrownAt['line'],
                'class' => null,
                'function' => '',
                'thrown' => true,
            ];
        }

        foreach (array_slice($e->getTrace(), 0, self::MAX_FRAMES - count($frames)) as $frame) {
            $file = str_replace('\\', '/', (string)($frame['file'] ?? ''));

            if ($base !== '' && str_starts_with($file, $base . '/')) {
                $file = substr($file, strlen($base) + 1);
            }

            $frames[] = [
                'file' => $file,
                'line' => (int)($frame['line'] ?? 0),
                'class' => isset($frame['class']) ? self::className($frame['class']) : null,
                'function' => $frame['function'],
            ];
        }

        while ($frames !== [] && strlen((string)json_encode($frames, JSON_INVALID_UTF8_SUBSTITUTE)) > self::MAX_FRAMES_BYTES) {
            array_pop($frames);
        }

        return $frames;
    }

    /**
     * Cuts free text to a maximum length.
     *
     * Bytes that aren't valid UTF-8 are replaced first, so the text can be cut
     * by character, stored, and searched with Unicode patterns.
     *
     * @param string|null $text The text.
     * @param int $max The most characters to keep.
     * @return string|null
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public static function text(?string $text, int $max = 2000): ?string
    {
        return $text === null ? null : mb_substr(mb_scrub($text, 'UTF-8'), 0, $max, 'UTF-8');
    }

    // =========================================================================
    // Private Methods
    // =========================================================================

    /**
     * Does the work of [[queryParams()]].
     *
     * @param string $text The text.
     * @return string|null Null when the pattern cannot run.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _maskQueryParams(string $text): ?string
    {
        return preg_replace_callback(
            '/(?<sep>&amp;|[?&])(?<name>[^\s=&#?"\'<>]+)=(?<value>[^\s&#"\'<>]*)/u',
            function(array $m): string {
                [$value, $trail] = self::_splitTrail($m['value']);

                if ($value === '' || self::_isMask($m['value']) || !CredentialNames::matches(urldecode($m['name']))) {
                    return $m[0];
                }

                return $m['sep'] . $m['name'] . '=' . self::MASK . $trail;
            },
            $text,
        );
    }

    /**
     * Does the work of [[url()]], for an address found `$depth` addresses deep in another's query.
     *
     * @param string $url The URL.
     * @param int $depth How many addresses this one is nested in.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _maskUrl(string $url, int $depth): string
    {
        $fragment = '';
        $hashPos = strpos($url, '#');

        if ($hashPos !== false) {
            $fragment = substr($url, $hashPos + 1);
            $fragmentQuery = strpos($fragment, '?');
            $fragment = '#' . match (true) {
                $fragmentQuery !== false => self::maskPath(substr($fragment, 0, $fragmentQuery)) . '?' . self::_maskParams(substr($fragment, $fragmentQuery + 1), $depth),
                str_contains($fragment, '=') => self::_maskParams($fragment, $depth),
                default => self::maskPath($fragment),
            };
            $url = substr($url, 0, $hashPos);
        }

        $url = (string)preg_replace(
            '~^([a-z][a-z0-9+.\-]*://[^/?@:]*):[^/?]*@~i',
            '$1:' . urlencode(self::MASK) . '@',
            $url,
        );

        $queryPos = strpos($url, '?');
        $base = $queryPos === false ? $url : substr($url, 0, $queryPos);
        $authority = preg_match('~^[a-z][a-z0-9+.\-]*://[^/]*~i', $base, $m) === 1 ? $m[0] : '';
        $masked = $authority . self::maskPath(substr($base, strlen($authority)));

        if ($queryPos !== false) {
            $masked .= '?' . self::_maskParams(substr($url, $queryPos + 1), $depth);
        }

        return $masked . $fragment;
    }

    /**
     * Masks the value of each credential-named parameter in `&`-separated `name=value` pairs, and the credentials in the other values, leaving the rest as written.
     *
     * @param string $params The pairs, without the `?` or `#` before them.
     * @param int $depth How many addresses the pairs are nested in.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _maskParams(string $params, int $depth): string
    {
        $parts = explode('&', $params);

        foreach ($parts as $i => $part) {
            $eq = strpos($part, '=');

            if ($eq === false) {
                continue;
            }

            $name = substr($part, 0, $eq);
            $parts[$i] = $name . '=' . (CredentialNames::matches(urldecode($name))
                ? urlencode(self::MASK)
                : self::_maskParamValue(substr($part, $eq + 1), $depth));
        }

        return implode('&', $parts);
    }

    /**
     * Masks a JSON Web Token in a query value, and the credentials in an address or path the value holds, as [[url()]] describes.
     *
     * An address that was percent-encoded is encoded again only when
     * something in it was masked, with the mask written as it is in a query.
     *
     * @param string $value The value, as written.
     * @param int $depth How many addresses the value is nested in.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _maskParamValue(string $value, int $depth): string
    {
        $encodedMask = urlencode(self::MASK);
        $value = (string)preg_replace(self::JWT_PATTERN, $encodedMask, $value);
        $decoded = urldecode($value);

        if ($depth >= self::MAX_NESTED_URL_DEPTH || (!str_contains($decoded, '/') && !str_contains($decoded, '?'))) {
            return $value;
        }

        $masked = self::_maskUrl($decoded, $depth + 1);

        if (str_replace($encodedMask, self::MASK, $masked) === str_replace($encodedMask, self::MASK, $decoded)) {
            return $value;
        }

        if ($decoded === $value) {
            return $masked;
        }

        return str_replace([rawurlencode($encodedMask), rawurlencode(self::MASK)], $encodedMask, rawurlencode($masked));
    }

    /**
     * Masks the value of each credential name written as a `;name=value` parameter of a path segment.
     *
     * @param string $segment The path segment.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _maskSegmentParams(string $segment): string
    {
        if (!str_contains($segment, ';')) {
            return $segment;
        }

        $parts = explode(';', $segment);

        foreach (array_slice($parts, 1, null, true) as $i => $part) {
            $eq = strpos($part, '=');

            if ($eq !== false && CredentialNames::matches(rawurldecode(substr($part, 0, $eq)))) {
                $parts[$i] = substr($part, 0, $eq) . '=' . self::MASK;
            }
        }

        return implode(';', $parts);
    }

    /**
     * Returns whether a path segment after a path keyword looks like a token rather than a word, a slug or a number.
     *
     * It must be at least [[MIN_PATH_TOKEN_LENGTH]] characters of letters,
     * digits and `-._~%+=`, and one of its parts between those symbols must
     * be at least four characters mixing letters and digits, as a hex or
     * random string does, or at least [[MIN_PATH_TOKEN_LENGTH]] characters
     * mixing upper and lower case, as base64url does. So `weekly-digest-2024`
     * and `thank-you` are kept. A UUID right after a path keyword counts as
     * a token.
     *
     * @param string $segment The segment, without trailing punctuation.
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _looksLikePathToken(string $segment): bool
    {
        if (strlen($segment) < self::MIN_PATH_TOKEN_LENGTH || preg_match('/^[A-Za-z0-9\-._~%+=]+$/D', $segment) !== 1) {
            return false;
        }

        foreach (preg_split('/%[0-9A-Fa-f]{2}|[\-._~%+=]+/', $segment) ?: [] as $part) {
            $mixed = preg_match('/[A-Za-z]/', $part) === 1 && preg_match('/\d/', $part) === 1;

            if (strlen($part) >= 4 && $mixed) {
                return true;
            }

            if (strlen($part) >= self::MIN_PATH_TOKEN_LENGTH && preg_match('/[a-z]/', $part) === 1 && preg_match('/[A-Z]/', $part) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Masks the path tokens in every address or bare path written in free text, as [[maskPath()]] describes.
     *
     * A run of text between whitespace, quotes and brackets that holds a `/`
     * is read as an address: its scheme and host are skipped, and its path
     * is masked up to any `?` or `#`.
     *
     * @param string $text The text.
     * @return string|null Null when the pattern cannot run.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _maskPathTokens(string $text): ?string
    {
        return preg_replace_callback(
            '~[^\s"\'<>()\[\]{}`|\\\\,]++~u',
            function(array $m): string {
                $chunk = $m[0];

                if (!str_contains($chunk, '/')) {
                    return $chunk;
                }

                $authority = preg_match('~^[a-z][a-z0-9+.\-]*://[^/?#]*~i', $chunk, $host) === 1 ? $host[0] : '';
                $end = strlen($authority) + strcspn($chunk, '?#', strlen($authority));

                return $authority . self::maskPath(substr($chunk, strlen($authority), $end - strlen($authority))) . substr($chunk, $end);
            },
            $text,
        );
    }

    /**
     * Masks the value of a name in `CredentialNames::TEXT_PAIR_NAMES` written as a pair in free text, when the value looks like a token.
     *
     * The pair is `name=value`, or `"name": "value"` with the name in
     * quotes. The name may not follow a character that makes it part of a
     * word, an address, a query string or a PHP variable or property, so
     * `$code = …` and `?code=…` are left to the other steps.
     *
     * @param string $text The text.
     * @return string|null Null when the pattern cannot run.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _maskTextPairs(string $text): ?string
    {
        $names = implode('|', array_map(fn(string $name): string => preg_quote($name, '/'), CredentialNames::TEXT_PAIR_NAMES));

        return preg_replace_callback(
            '/(?<![\w\-.\[\]%?&\/:@$>])(?<nq>["\']?)(?<name>(?i:' . $names . '))\k<nq>(?<sep>\s*=\s*|(?<=["\'])\s*:\s*)(?<vq>["\']?)(?<value>[A-Za-z0-9\-._~+\/%=]++)(?<vqEnd>\k<vq>)/',
            function(array $m): string {
                [$value, $trail] = $m['vq'] === '' ? self::_splitTrail($m['value']) : [$m['value'], ''];

                if (!self::_isTextPairToken($value)) {
                    return $m[0];
                }

                return $m['nq'] . $m['name'] . $m['nq'] . $m['sep'] . $m['vq'] . self::MASK . $trail . $m['vqEnd'];
            },
            $text,
        );
    }

    /**
     * Returns whether the value of a `code` or `state` pair in free text looks like a token.
     *
     * It must be at least [[MIN_TEXT_PAIR_LENGTH]] characters and not only
     * digits, and either mix letters and digits, or be at least
     * [[MIN_PATH_TOKEN_LENGTH]] characters mixing upper and lower case. So an
     * HTTP status, an exit code, `processing` and `ERR_TIMEOUT` are kept.
     *
     * @param string $value The value.
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _isTextPairToken(string $value): bool
    {
        if (strlen($value) < self::MIN_TEXT_PAIR_LENGTH || ctype_digit($value)) {
            return false;
        }

        if (preg_match('/[A-Za-z]/', $value) === 1 && preg_match('/\d/', $value) === 1) {
            return true;
        }

        return strlen($value) >= self::MIN_PATH_TOKEN_LENGTH && preg_match('/[a-z]/', $value) === 1 && preg_match('/[A-Z]/', $value) === 1;
    }

    /**
     * Masks the password in the user info of every address written in free text, keeping the user name.
     *
     * @param string $text The text.
     * @return string|null Null when the pattern cannot run.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _maskUserInfo(string $text): ?string
    {
        return preg_replace_callback(
            '~\b(?<scheme>[a-z][a-z0-9+.\-]*://)(?<user>[^\s/?#@:]*):(?<password>[^\s/?#]+)@~iu',
            fn(array $m): string => $m['scheme'] . $m['user'] . ':' . self::MASK . '@',
            $text,
        );
    }

    /**
     * Masks the value after `Bearer`, `Basic` or `Token` in free text, as [[message()]] describes.
     *
     * @param string $text The text.
     * @return string|null Null when the pattern cannot run.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _maskAuthSchemes(string $text): ?string
    {
        return preg_replace_callback(
            '/\b(?<scheme>Bearer|Basic|Token)(?<gap>\s*:\s*|\s+)(?<q>["\']?)(?<value>(?:[A-Za-z0-9\-._~+\/]|\[masked\])+=*)\k<q>/iu',
            function(array $m): string {
                $value = $m['value'];
                $bearer = strtolower($m['scheme']) === 'bearer';
                $holdsMask = str_contains($value, self::MASK);

                if ($value === self::MASK || (!$holdsMask && (strlen($value) < self::MIN_AUTH_VALUE_LENGTH || (!$bearer && !self::_looksLikeToken($value))))) {
                    return $m[0];
                }

                return $m['scheme'] . $m['gap'] . $m['q'] . self::MASK . $m['q'];
            },
            $text,
        );
    }

    /**
     * Masks the values of credential names written as `name=value` or `name: value`, as [[message()]] describes.
     *
     * Each candidate pair is read in a lookahead, so a pair whose name is no
     * credential consumes nothing and a credential pair inside its value, as
     * in `Cookie: session=…`, is still found. A credential pair that starts
     * inside a masked value and ends after it, as one does after a PostgreSQL
     * value ending in a backslash, is masked with it to its own end.
     *
     * Each quoted value masked here is added to `$values`. An unquoted one is
     * not, since it may be a word or a column, as in `password=undefined` or
     * `"token"=EXCLUDED."token"`.
     *
     * @param string $text The text.
     * @param MaskedValues $values The values masked so far.
     * @return string|null Null when the pattern cannot run.
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _maskPairs(string $text, MaskedValues $values): ?string
    {
        // A name may not follow a character that makes it part of a word, a URL or a query string.
        // The lookbehinds inside the value tell a quoted value, which may hold spaces and
        // backslash-escaped quotes, from a bare one. A quoted value with no closing quote runs to
        // the end of the line or text, so `vqEnd` is the closing quote or nothing.
        //
        // A single-quoted value is SQL's, so a doubled quote stays inside it and it may run over
        // several lines. Its repeat stops only at a lone quote or the end of the text, where
        // `vqEnd` always matches, so it never gives anything back.
        //
        // A name may sit in backticks, or in `\"` as MySQL writes JSON inside a string, and may
        // follow one or two quoted qualifiers, as in `"s"."token"`. A value in `\"` ends at the
        // next `\"`, so `\\` inside it is a pair and not the closing quote, and `\\\"`, a quote
        // JSON escaped inside the value, stays inside it.
        $pattern = '/(?<![\w\-.\[\]%?&\/:@])(?=(?<pair>(?<qual>(?:(?<qq>[`"])[A-Za-z_][\w$]*\k<qq>\.){1,2})?'
            . '(?<nq>\\\\"|["\'`]|)(?<name>[A-Za-z_][\w\-.\[\]]*)\k<nq>(?<sep>\s*[=:]\s*)(?<vq>\\\\"|["\']|)'
            . '(?<value>(?<=\\\\")(?:\\\\\\\\\\\\"|[^"\\\\\r\n]|\\\\[^"\r\n])++|(?<=")(?:\\\\[^\r\n]?|[^"\\\\\r\n])+'
            . '|(?<=\')(?:\'\'|\\\\[\s\S]?|[^\'\\\\])++|(?<!["\'])[^\s&#"\'<>;]+)'
            . '(?<vqEnd>\k<vq>|(?=[\r\n]|$))))/u';

        if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === false) {
            return null;
        }

        $masked = '';
        $cursor = 0;

        foreach ($matches as $m) {
            $start = $m[0][1];
            $end = $start + strlen($m['pair'][0]);
            $quoted = $m['vq'][0] !== '';
            [$value, $trail] = $quoted ? [$m['value'][0], ''] : self::_splitTrail($m['value'][0]);
            $loose = trim($m['sep'][0]) === ':' && $m['nq'][0] === '' && !$quoted;

            if ($end <= $cursor || $value === '' || self::_isMask($m['value'][0]) || !self::_isCredentialColumn($m['name'][0])) {
                continue;
            }

            // A loose value starting with `:` follows PHP's `::`, as in `SessionStore::read()`, a class and a method.
            if (($loose && (str_starts_with($value, ':') || self::_isPlainWord($value) || !self::_looksLikeToken($value))) || (!$quoted && strtoupper($value) === 'NULL')) {
                continue;
            }

            if ($quoted) {
                $values->add($value);
                $values->add(self::_unescapeSqlString($value));
            }

            $masked .= $start < $cursor
                ? $trail
                : substr($text, $cursor, $start - $cursor) . $m['qual'][0] . $m['nq'][0] . $m['name'][0] . $m['nq'][0] . $m['sep'][0] . $m['vq'][0] . self::MASK . $m['vqEnd'][0] . $trail;
            $cursor = $end;
        }

        return $values->isAbandoned() ? null : $masked . substr($text, $cursor);
    }

    /**
     * Masks credential values in SQL that are placed by position rather than written beside their name.
     *
     * Three shapes are read with `SqlTokens`:
     *
     * - `INSERT` or `REPLACE` with a column list, where every values tuple has
     *   the value under a credential column masked. With Craft's project
     *   config columns, `path` and `value`, a row's value is masked when the
     *   last part of its dotted path is a credential name.
     * - PostgreSQL's `Key (columns)=(values)` detail, read the same way.
     * - a credential name before `IN (` or `NOT IN (`, where every value in
     *   the list is masked.
     *
     * A list can be misread when a value holds what the tokeniser doesn't
     * expect, such as a PostgreSQL string ending in a backslash, which it
     * reads as MySQL's escaped quote. Such a list is masked more widely:
     *
     * - a closed list is masked whole when it has more or fewer values than
     *   columns, or when one of its values holds two strings side by side.
     *   An `INSERT` tuple masked whole that is followed by anything but
     *   [[SQL_TUPLE_ENDS]] or the end of the text closed early, so it is
     *   masked, and its values collected, to the end of the text.
     * - a list with no closing bracket, because the text was cut or a quote
     *   never closed, is masked from its first value to the end of the text.
     *   A `Key (…)=(…)` value list is raw text rather than SQL, so it is read
     *   only to the end of its line, as `_keyEdits()` describes.
     *
     * Column names are judged by `CredentialNames::matchesInSourceCode()`,
     * leaving out a name that [[NON_CREDENTIAL_COLUMN_PATTERN]] matches.
     * `NULL`, `DEFAULT`, placeholders and a value that is the mask, quoted or
     * not, are kept.
     *
     * The values of credential columns, and every value of a list masked
     * whole because it was misread, are added to `$values` as
     * `_collectEditValues()` reads them. A value masked only because it shares a
     * cut list with a credential is not, so it isn't masked anywhere else.
     * When that finds new values, their repeats are masked and the SQL is
     * read again, so a value is masked whole even where a raw bracket inside
     * it cut it short, as in a `Key (…)=(…)` detail. Only whole values are
     * masked before the SQL is read, never the starts a database cuts them
     * to, so a credential that shares its start with another is still read
     * whole.
     *
     * @param string $text The text.
     * @param MaskedValues $values The values masked so far, which are masked first and which every value masked here is added to.
     * @param SqlReadBudget $budget The SQL reads left for the message.
     * @return string|null Null when the pattern cannot run or the budget is spent.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _maskSqlValues(string $text, MaskedValues $values, SqlReadBudget $budget): ?string
    {
        $text = self::_maskValues($text, $values);
        $edits = self::_sqlEdits($text, $budget);

        if ($edits === null) {
            return null;
        }

        $known = $values->count();
        self::_collectEditValues($text, $edits, $values);

        if ($values->count() > $known) {
            $text = self::_maskValues($text, $values);
            $edits = self::_sqlEdits($text, $budget);

            if ($edits === null) {
                return null;
            }

            self::_collectEditValues($text, $edits, $values);
        }

        $masked = '';
        $at = 0;

        foreach ($edits as [$start, $end, $replacement]) {
            if ($start < $at) {
                continue;
            }

            $masked .= substr($text, $at, $start - $at) . $replacement;
            $at = $end;
        }

        return $values->isAbandoned() ? null : $masked . substr($text, $at);
    }

    /**
     * Collects the credential values in the SQL in a piece of text without masking it, as `_maskSqlValues()` would collect them.
     *
     * @param string $text The text.
     * @param MaskedValues $values The values, which every value found is added to.
     * @param SqlReadBudget $budget The SQL reads left for the message.
     * @return bool False when the pattern cannot run, the budget is spent or more values are found than `MaskedValues::MAX_VALUES`.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _collectSqlValues(string $text, MaskedValues $values, SqlReadBudget $budget): bool
    {
        $edits = self::_sqlEdits($text, $budget);

        if ($edits === null) {
            return false;
        }

        self::_collectEditValues($text, $edits, $values);

        return !$values->isAbandoned();
    }

    /**
     * Returns the edits that mask the credential values in the SQL in a piece of text, in order.
     *
     * An edit may start inside an earlier one, which then masks it already.
     *
     * A read that finds no SQL leaves its anchor's place in the text, so the
     * next anchor is read from again. Every token is counted against the
     * budget, so text full of anchors that each read far is given up on in
     * bounded time.
     *
     * @param string $text The text.
     * @param SqlReadBudget $budget The SQL reads left for the message.
     * @return list<array{0: int, 1: int, 2: string, 3: list<array{0: int, 1: int}>}>|null The start offset, end offset and replacement of each edit, and the spans its values are collected from, or null when the pattern cannot run or the budget is spent.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _sqlEdits(string $text, SqlReadBudget $budget): ?array
    {
        if (preg_match_all(self::SQL_ANCHOR_PATTERN, $text, $anchors, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL) === false) {
            return null;
        }

        $edits = [];
        $cursor = 0;

        foreach ($anchors as $m) {
            $offset = $m[0][1];

            if ($budget->isSpent()) {
                return null;
            }

            if ($offset < $cursor) {
                continue;
            }

            $end = $offset + strlen((string)$m[0][0]);
            $found = match (true) {
                $m['insert'][0] !== null => self::_insertEdits($text, $end, $budget),
                $m['key'][0] !== null => self::_keyEdits($text, $end - 1, $budget),
                default => self::_inListEdits($text, $end - 1, (string)$m['name'][0], $budget),
            };

            if ($found === null) {
                continue;
            }

            [$found, $cursor] = $found;

            foreach ($found as $edit) {
                $edits[] = $edit;
            }
        }

        return $budget->isSpent() ? null : $edits;
    }

    /**
     * Returns the token that starts at a byte offset as `SqlTokens::next()` does, counting it against the budget, or null once the budget is spent.
     *
     * @param string $text The text.
     * @param int $offset The byte offset the token starts at.
     * @param SqlReadBudget $budget The SQL reads left for the message.
     * @return array{type: string, text: string, offset: int, closed: bool}|null
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _sqlToken(string $text, int $offset, SqlReadBudget $budget): ?array
    {
        if ($budget->isSpent()) {
            return null;
        }

        $token = SqlTokens::next($text, $offset);

        if ($token !== null) {
            $budget->spend(1 + intdiv(strlen($token['text']), self::SQL_READ_BYTES));
        }

        return $token;
    }

    /**
     * Adds the values in the collected spans of each edit to `$values`: each string's content as written and with its escapes undone, each word, each hex literal decoded, and a bare value whole.
     *
     * A JSON string's content, as project config stores a string, is added
     * without its quotes too.
     *
     * @param string $text The text the edits apply to.
     * @param list<array{0: int, 1: int, 2: string, 3: list<array{0: int, 1: int}>}> $edits The edits.
     * @param MaskedValues $values The values.
     * @return void
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _collectEditValues(string $text, array $edits, MaskedValues $values): void
    {
        foreach ($edits as $edit) {
            foreach ($edit[3] as [$start, $end]) {
                $raw = substr($text, $start, $end - $start);
                $bare = trim($raw, SqlTokens::SPACE_BYTES);

                if (strpbrk($bare, '\'"`,()' . SqlTokens::SPACE_BYTES) === false) {
                    $values->add($bare);
                }

                foreach (SqlTokens::tokenise($raw) as $token) {
                    self::_collectTokenValues($token, $values);
                }
            }
        }
    }

    /**
     * Adds the values one SQL token holds to `$values`, as `_collectEditValues()` describes.
     *
     * @param array{type: string, text: string, offset: int, closed: bool} $token The token.
     * @param MaskedValues $values The values.
     * @return void
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _collectTokenValues(array $token, MaskedValues $values): void
    {
        if ($token['type'] === SqlTokens::WORD) {
            $values->add($token['text']);

            if (preg_match('/^0x(?:[0-9A-Fa-f]{2})+$/D', $token['text']) === 1) {
                $values->add((string)hex2bin(substr($token['text'], 2)));
            }

            return;
        }

        if ($token['type'] !== SqlTokens::STRING && $token['type'] !== SqlTokens::IDENTIFIER) {
            return;
        }

        $content = substr($token['text'], 1, $token['closed'] ? -1 : null);
        $unescaped = self::_unescapeSqlString($content);
        $values->add($content);
        $values->add($unescaped);

        if (strlen($unescaped) > 1 && $unescaped[0] === '"' && str_ends_with($unescaped, '"')) {
            $values->add(substr($unescaped, 1, -1));
        }
    }

    /**
     * Masks every repeat of the values of at least [[MIN_REPEATED_VALUE_LENGTH]] characters in a piece of text, the longest first, so a value inside a longer one doesn't leave the rest of it.
     *
     * @param string $text The text.
     * @param MaskedValues $values The values.
     * @param bool $shortened Whether to mask the starts a database shortens each value to as well, as the last step that masks repeats does.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _maskValues(string $text, MaskedValues $values, bool $shortened = false): string
    {
        $repeatable = $values->repeatable($shortened);

        return $repeatable === [] ? $text : str_replace($repeatable, self::MASK, $text);
    }

    /**
     * Masks a collected value where a database repeats a value on its own: in a MySQL duplicate entry, or as an item of a PostgreSQL `Key (…)=(…)` detail.
     *
     * A value shorter than [[MIN_REPEATED_VALUE_LENGTH]] characters is too
     * likely to turn up as ordinary text to be masked everywhere, so it is
     * masked only where it stands whole in one of those, as
     * `_maskEntryParts()` describes for a duplicate entry. A value that
     * [[COMMON_VALUE_PATTERN]] matches is left out of both, as a flag or
     * small number under a credential column turns up in other columns too.
     *
     * @param string $text The text.
     * @param MaskedValues $values The values.
     * @param SqlReadBudget $budget The SQL reads left for the message.
     * @return string|null Null when a pattern cannot run or the budget is spent.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _maskInContext(string $text, MaskedValues $values, SqlReadBudget $budget): ?string
    {
        if ($values->count() === 0) {
            return $text;
        }

        $text = preg_replace_callback(
            self::DUPLICATE_ENTRY_PATTERN,
            fn(array $m): string => $m['head'] . self::_maskEntryParts($m['value'], $values) . $m['tail'],
            $text,
        );

        if ($text === null || preg_match_all(self::KEY_DETAIL_PATTERN, $text, $anchors, PREG_OFFSET_CAPTURE) === false) {
            return null;
        }

        $edits = [];
        $cursor = 0;

        foreach ($anchors[0] as [$anchor, $offset]) {
            $key = $offset < $cursor ? null : self::_keyList($text, $offset + strlen($anchor) - 1, false, $budget);

            if ($budget->isSpent()) {
                return null;
            }

            if ($key === null) {
                continue;
            }

            foreach ($key['list']['items'] as $item) {
                [$start, $end, $value] = self::_sqlItem($key['line'], $item);

                if (self::_isCollectedInContext($value, $values)) {
                    $edits[] = [$key['offset'] + $start, $key['offset'] + $end];
                }
            }

            $cursor = $key['end'];
        }

        $masked = '';
        $at = 0;

        foreach ($edits as [$start, $end]) {
            $masked .= substr($text, $at, $start - $at) . self::MASK;
            $at = $end;
        }

        return $masked . substr($text, $at);
    }

    /**
     * Masks a duplicate entry value from the first `-`-separated part where a credential starts, to its end.
     *
     * MySQL joins the parts of a composite key with `-`, and cuts the value
     * it prints, so a credential is masked from the start of the part it
     * starts at, together with whatever follows it. A credential starts at a
     * part when:
     *
     * - the part starts with a mask, as where a value masked wherever it
     *   repeats is followed by the rest of a longer one, or by the parts
     *   after it.
     * - the rest of the value, without a `...` MariaDB puts after a cut
     *   value, is at least [[MIN_REPEATED_VALUE_LENGTH]] characters long and
     *   a collected value starts with it, so a value is masked wherever the
     *   database cut it.
     * - a run of whole parts shorter than [[MIN_REPEATED_VALUE_LENGTH]]
     *   characters from there is a collected value, as `_maskInContext()`
     *   describes.
     *
     * A mask inside a part, as in an address whose query value was masked,
     * is kept with the text after it.
     *
     * @param string $value The duplicate entry value.
     * @param MaskedValues $values The values.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _maskEntryParts(string $value, MaskedValues $values): string
    {
        $parts = explode('-', $value);
        $count = count($parts);

        for ($i = 0; $i < $count; $i++) {
            $rest = implode('-', array_slice($parts, $i));
            $cut = str_ends_with($rest, '...') ? substr($rest, 0, -3) : $rest;

            if (str_starts_with($rest, self::MASK) || (strlen($cut) >= self::MIN_REPEATED_VALUE_LENGTH && $values->hasStartingWith($cut))) {
                return implode('-', [...array_slice($parts, 0, $i), self::MASK]);
            }

            $run = '';

            for ($j = $i; $j < $count && strlen($run) < self::MIN_REPEATED_VALUE_LENGTH; $j++) {
                $run .= ($j > $i ? '-' : '') . $parts[$j];

                if (strlen($run) < self::MIN_REPEATED_VALUE_LENGTH && self::_isCollectedInContext($run, $values)) {
                    return implode('-', [...array_slice($parts, 0, $i), self::MASK]);
                }
            }
        }

        return $value;
    }

    /**
     * Returns whether a value standing on its own in a duplicate entry or key detail is a collected value to mask, as `_maskInContext()` describes.
     *
     * @param string $value The value.
     * @param MaskedValues $values The values.
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _isCollectedInContext(string $value, MaskedValues $values): bool
    {
        return $values->has($value) && preg_match(self::COMMON_VALUE_PATTERN, $value) !== 1;
    }

    /**
     * Undoes MySQL's backslash escapes and SQL's doubled single quotes in a string's content.
     *
     * `\0`, `\b`, `\n`, `\r`, `\t` and `\Z` become the bytes MySQL reads them
     * as, and a backslash before any other byte is dropped.
     *
     * @param string $content The content, without its quotes.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _unescapeSqlString(string $content): string
    {
        return (string)preg_replace_callback(
            '/\\\\([\s\S])|\'\'/',
            fn(array $m): string => match ($m[1] ?? '') {
                '' => "'",
                '0' => "\0",
                'b' => "\x08",
                'n' => "\n",
                'r' => "\r",
                't' => "\t",
                'Z' => "\x1A",
                default => $m[1],
            },
            $content,
        );
    }

    /**
     * Masks the value in MySQL's `Duplicate entry '…' for key '…'` when the key's index name is a credential name.
     *
     * MySQL names the key `table.index` or `index`.
     *
     * @param string $text The text.
     * @return string|null Null when the pattern cannot run.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _maskDuplicateEntry(string $text): ?string
    {
        return preg_replace_callback(
            self::DUPLICATE_ENTRY_PATTERN,
            function(array $m): string {
                $dot = strrpos($m['key'], '.');
                $index = $dot === false ? $m['key'] : substr($m['key'], $dot + 1);

                if ($m['value'] === '' || $m['value'] === self::MASK || !CredentialNames::matchesInSourceCode($index)) {
                    return $m[0];
                }

                return $m['head'] . self::MASK . $m['tail'];
            },
            $text,
        );
    }

    /**
     * Reads an `INSERT` or `REPLACE` statement after its keyword and returns the edits that mask its credential values.
     *
     * @param string $text The text.
     * @param int $offset The offset just past `INSERT` or `REPLACE`.
     * @param SqlReadBudget $budget The SQL reads left for the message.
     * @return array{0: list<array{0: int, 1: int, 2: string, 3: list<array{0: int, 1: int}>}>, 1: int}|null The edits and the offset the statement was read to, or null when it has no column list, no credential or project config columns, or no `VALUES`.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _insertEdits(string $text, int $offset, SqlReadBudget $budget): ?array
    {
        $token = self::_nextSqlToken($text, $offset, $budget);

        while ($token !== null && $token['type'] === SqlTokens::WORD && in_array(strtoupper($token['text']), self::SQL_INSERT_MODIFIERS, true)) {
            $token = self::_nextSqlToken($text, $token['offset'] + strlen($token['text']), $budget);
        }

        // The table name: up to three names joined by dots.
        $parts = 0;

        while ($token !== null && ($token['type'] === SqlTokens::WORD || $token['type'] === SqlTokens::IDENTIFIER)) {
            if (++$parts > 3) {
                return null;
            }

            $after = $token['offset'] + strlen($token['text']);
            $dot = self::_sqlToken($text, $after, $budget);

            if ($dot === null || $dot['text'] !== '.') {
                $token = self::_nextSqlToken($text, $after, $budget);
                break;
            }

            $token = self::_sqlToken($text, $after + 1, $budget);
        }

        if ($parts === 0 || $token === null || $token['text'] !== '(') {
            return null;
        }

        $columns = self::_sqlList($text, $token['offset'], true, $budget);

        if ($columns === null || !$columns['closed']) {
            return null;
        }

        $names = array_map(fn(array $item): string => substr($text, $item[0], $item[1] - $item[0]), $columns['items']);
        $flagged = array_map(fn(string $name): bool => self::_namesCredential($name), $names);
        $config = self::_projectConfigColumns($names);
        $keyword = self::_nextSqlToken($text, $columns['end'], $budget);

        if ((!in_array(true, $flagged, true) && $config === null) || $keyword === null || !in_array(strtoupper($keyword['text']), ['VALUES', 'VALUE'], true)) {
            return null;
        }

        $edits = [];
        $end = $keyword['offset'] + strlen($keyword['text']);

        while (($open = self::_nextSqlToken($text, $end, $budget)) !== null && $open['text'] === '(') {
            $tuple = self::_sqlList($text, $open['offset'], false, $budget);

            if ($tuple === null) {
                break;
            }

            $rowFlags = $config === null ? $flagged : self::_projectConfigFlags($text, $tuple, $flagged, $config);
            $next = $tuple['closed'] ? self::_nextSqlToken($text, $tuple['end'], $budget) : null;
            $end = $tuple['end'];

            if ($tuple['closed'] && self::_isMisread($tuple, count($flagged)) && !self::_endsTuple($next)) {
                [$start] = self::_sqlItem($text, $tuple['items'][0]);
                $edits[] = [$start, strlen($text), self::MASK, [[$start, strlen($text)]]];
                $end = strlen($text);
                break;
            }

            foreach (self::_maskSqlList($text, $tuple, $rowFlags, count($flagged)) as $edit) {
                $edits[] = $edit;
            }

            if ($next === null || $next['text'] !== ',') {
                break;
            }

            $end = $next['offset'] + 1;
        }

        return [$edits, $end];
    }

    /**
     * Returns the positions of the `path` and `value` columns when a column list is exactly Craft's project config columns.
     *
     * @param list<string> $names The column names, as written.
     * @return array{0: int, 1: int}|null The position of the path column and of the value column, or null.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _projectConfigColumns(array $names): ?array
    {
        $names = array_map(fn(string $name): string => strtolower(trim($name, SqlTokens::SPACE_BYTES . '`"')), $names);
        $path = array_search(self::PROJECT_CONFIG_COLUMNS[0], $names, true);
        $value = array_search(self::PROJECT_CONFIG_COLUMNS[1], $names, true);

        return count($names) === 2 && is_int($path) && is_int($value) ? [$path, $value] : null;
    }

    /**
     * Flags a project config row's value when the last part of its dotted path is a credential name, or when the path can't be read as one string.
     *
     * @param string $text The text.
     * @param array{items: list<array{0: int, 1: int}>, strings: list<int>, end: int, closed: bool} $tuple The row.
     * @param array<int, bool> $flagged Whether each column is a credential column.
     * @param array{0: int, 1: int} $config The position of the path column and of the value column.
     * @return array<int, bool>
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _projectConfigFlags(string $text, array $tuple, array $flagged, array $config): array
    {
        [$pathAt, $valueAt] = $config;
        $item = $tuple['items'][$pathAt] ?? null;
        $tokens = $item === null ? [] : SqlTokens::tokenise(self::_sqlItem($text, $item)[2]);
        $path = count($tokens) === 1 && $tokens[0]['type'] === SqlTokens::STRING && $tokens[0]['closed']
            ? self::_unescapeSqlString(substr($tokens[0]['text'], 1, -1))
            : null;
        $dot = $path === null ? false : strrpos($path, '.');

        $flagged[$valueAt] = $path === null || CredentialNames::matchesInSourceCode($dot === false ? $path : substr($path, $dot + 1));

        return $flagged;
    }

    /**
     * Returns whether a token may follow an `INSERT` values tuple, as [[SQL_TUPLE_ENDS]] lists, or is the end of the text.
     *
     * @param array{type: string, text: string, offset: int, closed: bool}|null $token The token after the tuple, or null at the end of the text.
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _endsTuple(?array $token): bool
    {
        return $token === null || in_array(strtoupper($token['text']), self::SQL_TUPLE_ENDS, true);
    }

    /**
     * Reads a PostgreSQL `Key (columns)=(values)` detail from its opening bracket and returns the edits that mask its credential values.
     *
     * A value list that doesn't close on its line, or within
     * [[SQL_KEY_VALUES_LIMIT]] bytes, may run on over the lines below, so it
     * is masked from its first value to the end of the text, and none of its
     * values are collected. The SQL after it is still read, so a value
     * collected there is masked in the detail and the detail is read again.
     *
     * @param string $text The text.
     * @param int $open The offset of the bracket that opens the column list.
     * @param SqlReadBudget $budget The SQL reads left for the message.
     * @return array{0: list<array{0: int, 1: int, 2: string, 3: list<array{0: int, 1: int}>}>, 1: int}|null The edits and the offset the detail was read to, or null when it is not that shape or names no credential column.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _keyEdits(string $text, int $open, SqlReadBudget $budget): ?array
    {
        $key = self::_keyList($text, $open, true, $budget);

        if ($key === null) {
            return null;
        }

        $edits = [];
        $closed = $key['list']['closed'];

        foreach (self::_maskSqlList($key['line'], $key['list'], $key['flagged'], count($key['flagged'])) as [$start, $end, $replacement, $spans]) {
            $edits[] = [
                $key['offset'] + $start,
                $closed ? $key['offset'] + $end : strlen($text),
                $replacement,
                $closed ? array_map(fn(array $span): array => [$key['offset'] + $span[0], $key['offset'] + $span[1]], $spans) : [],
            ];
        }

        return [$edits, $key['end']];
    }

    /**
     * Reads a PostgreSQL `Key (columns)=(values)` detail from its opening bracket.
     *
     * The values are raw text rather than SQL, so a quote or bracket in one
     * can throw the reading off. They are read only to the end of their
     * line, and no further than [[SQL_KEY_VALUES_LIMIT]] bytes, from a slice
     * of the text that starts at their opening bracket, so a misread value
     * list never runs on into the SQL below it and many details on one line
     * are each read in bounded time. A list that doesn't close in the slice
     * ends at the end of its line.
     *
     * @param string $text The text.
     * @param int $open The offset of the bracket that opens the column list.
     * @param bool $credential Whether to give up before reading the values when no column is a credential column.
     * @param SqlReadBudget $budget The SQL reads left for the message.
     * @return array{flagged: list<bool>, list: array{items: list<array{0: int, 1: int}>, strings: list<int>, end: int, closed: bool}, line: string, offset: int, end: int}|null Whether each column is a credential column, the value list with offsets into `line`, the slice the list was read from, the slice's offset in the text, and the offset in the text the detail ends at; or null when it is not that shape.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _keyList(string $text, int $open, bool $credential, SqlReadBudget $budget): ?array
    {
        // The column list is read from a slice, so no token, an unclosed quote included, is read past the limit.
        $slice = substr($text, $open, self::SQL_KEY_COLUMNS_LIMIT);
        $columns = str_contains($slice, ')') ? self::_sqlList($slice, 0, false, $budget) : null;

        if ($columns === null || !$columns['closed']) {
            return null;
        }

        $flagged = array_map(fn(array $item): bool => self::_namesCredential(substr($slice, $item[0], $item[1] - $item[0])), $columns['items']);

        if ($credential && !in_array(true, $flagged, true)) {
            return null;
        }

        $equals = self::_sqlToken($text, $open + $columns['end'], $budget);
        $values = $equals !== null && $equals['text'] === '=' ? self::_sqlToken($text, $equals['offset'] + 1, $budget) : null;

        if ($values === null || $values['text'] !== '(') {
            return null;
        }

        $line = substr($text, $values['offset'], strcspn($text, "\r\n", $values['offset'], self::SQL_KEY_VALUES_LIMIT));
        $list = self::_sqlList($line, 0, false, $budget);

        if ($list === null) {
            return null;
        }

        return [
            'flagged' => $flagged,
            'list' => $list,
            'line' => $line,
            'offset' => $values['offset'],
            'end' => $list['closed'] ? $values['offset'] + $list['end'] : $values['offset'] + strcspn($text, "\r\n", $values['offset']),
        ];
    }

    /**
     * Reads the list after a name and `IN (` and returns the edits that mask every value in it, when the name is a credential name.
     *
     * @param string $text The text.
     * @param int $open The offset of the bracket that opens the list.
     * @param string $name The name before `IN`.
     * @param SqlReadBudget $budget The SQL reads left for the message.
     * @return array{0: list<array{0: int, 1: int, 2: string, 3: list<array{0: int, 1: int}>}>, 1: int}|null The edits and the offset the list was read to, or null when the name is no credential name.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _inListEdits(string $text, int $open, string $name, SqlReadBudget $budget): ?array
    {
        if (!self::_isCredentialColumn($name)) {
            return null;
        }

        $list = self::_sqlList($text, $open, false, $budget);

        if ($list === null) {
            return null;
        }

        return [self::_maskSqlList($text, $list, array_fill(0, count($list['items']), true), null), $list['end']];
    }

    /**
     * Reads a bracketed, comma-separated SQL list from its opening bracket.
     *
     * Commas and brackets inside strings, quoted names, comments and nested
     * brackets belong to the item they are in. A list with no closing bracket
     * runs to the end of the text, its last item with it.
     *
     * @param string $text The text.
     * @param int $open The offset of the opening bracket.
     * @param bool $simple Whether every item must be one bare or quoted name, as in a column list.
     * @param SqlReadBudget $budget The SQL reads left for the message.
     * @return array{items: list<array{0: int, 1: int}>, strings: list<int>, end: int, closed: bool}|null The start and end offset of each item, how many strings each holds outside nested brackets, the offset just past the list, and whether it closed; null when `$simple` is broken.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _sqlList(string $text, int $open, bool $simple, SqlReadBudget $budget): ?array
    {
        $items = [];
        $strings = [];
        $start = $open + 1;
        $offset = $start;
        $depth = 0;
        $names = 0;
        $itemStrings = 0;

        while (($token = self::_sqlToken($text, $offset, $budget)) !== null) {
            $offset += strlen($token['text']);
            $punct = $token['type'] === SqlTokens::PUNCT ? $token['text'] : null;

            if ($depth > 0 || $punct === '(') {
                if ($simple) {
                    return null;
                }

                $depth += match ($punct) {
                    '(' => 1,
                    ')' => -1,
                    default => 0,
                };
                continue;
            }

            if ($punct === ',' || $punct === ')') {
                $items[] = [$start, $token['offset']];
                $strings[] = $itemStrings;
                $start = $offset;
                $names = 0;
                $itemStrings = 0;

                if ($punct === ')') {
                    return ['items' => $items, 'strings' => $strings, 'end' => $offset, 'closed' => true];
                }

                continue;
            }

            if ($token['type'] === SqlTokens::STRING) {
                $itemStrings++;
            }

            if ($simple && $token['type'] !== SqlTokens::SPACE && $token['type'] !== SqlTokens::COMMENT && ($punct !== null || $token['type'] === SqlTokens::STRING || ++$names > 1)) {
                return null;
            }
        }

        $items[] = [$start, strlen($text)];
        $strings[] = $itemStrings;

        return ['items' => $items, 'strings' => $strings, 'end' => strlen($text), 'closed' => false];
    }

    /**
     * Returns whether a closed SQL list was misread: it has more or fewer values than columns, or a value holds two strings side by side.
     *
     * @param array{items: list<array{0: int, 1: int}>, strings: list<int>, end: int, closed: bool} $list The list.
     * @param int|null $columns How many values the list must hold, or null for any number.
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _isMisread(array $list, ?int $columns): bool
    {
        return ($columns !== null && count($list['items']) !== $columns) || max($list['strings']) > 1;
    }

    /**
     * Returns the edits that mask the flagged values of one SQL list, as `_maskSqlValues()` describes.
     *
     * Each edit names the spans its values are collected from: a flagged
     * value, or the whole list when it was misread. An unclosed list is
     * masked from its first value, but only its flagged values are
     * collected, unless one of its values holds two strings. An unclosed
     * list that is already only the mask is left alone.
     *
     * @param string $text The text.
     * @param array{items: list<array{0: int, 1: int}>, strings: list<int>, end: int, closed: bool} $list The list.
     * @param array<int, bool> $flagged Whether the value at each position is a credential.
     * @param int|null $columns How many values the list must hold, or null for any number.
     * @return list<array{0: int, 1: int, 2: string, 3: list<array{0: int, 1: int}>}> The start offset, end offset, replacement and collected spans of each edit, in order.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _maskSqlList(string $text, array $list, array $flagged, ?int $columns): array
    {
        $items = $list['items'];
        $last = count($items) - 1;

        if (!$list['closed']) {
            [$start, , $value] = self::_sqlItem($text, [$items[0][0], strlen($text)]);

            if ($value === '' || ltrim($value, '\'"') === self::MASK) {
                return [];
            }

            $misread = max($list['strings']) > 1;
            $spans = array_values(array_filter($items, fn(int $i): bool => $misread || ($flagged[$i] ?? false), ARRAY_FILTER_USE_KEY));

            return [[$start, strlen($text), self::_maskedSqlValue($value, false), $spans]];
        }

        if (self::_isMisread($list, $columns)) {
            [$start, $end, $value] = self::_sqlItem($text, [$items[0][0], $items[$last][1]]);

            return $value === '' || $value === self::MASK ? [] : [[$start, $end, self::MASK, [[$start, $end]]]];
        }

        $edits = [];

        foreach ($items as $i => $item) {
            [$start, $end, $value] = self::_sqlItem($text, $item);

            if (($flagged[$i] ?? false) && !self::_keepsSqlValue($value)) {
                $edits[] = [$start, $end, self::_maskedSqlValue($value, true), [[$start, $end]]];
            }
        }

        return $edits;
    }

    /**
     * Returns an SQL list item with its surrounding whitespace left off.
     *
     * @param string $text The text.
     * @param array{0: int, 1: int} $item The item's start and end offsets.
     * @return array{0: int, 1: int, 2: string} The trimmed start and end offsets, and the trimmed value.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _sqlItem(string $text, array $item): array
    {
        $raw = substr($text, $item[0], $item[1] - $item[0]);
        $lead = strspn($raw, SqlTokens::SPACE_BYTES);
        $value = rtrim(substr($raw, $lead), SqlTokens::SPACE_BYTES);

        return [$item[0] + $lead, $item[0] + $lead + strlen($value), $value];
    }

    /**
     * Returns the mask for an SQL value, inside the value's own quote when it has one.
     *
     * @param string $value The value.
     * @param bool $closed Whether to close the quote, which a value running to the end of the text never had.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _maskedSqlValue(string $value, bool $closed): string
    {
        $quote = $value !== '' && ($value[0] === "'" || $value[0] === '"') ? $value[0] : '';

        return $quote . self::MASK . ($closed ? $quote : '');
    }

    /**
     * Returns whether an SQL value under a credential column is kept: empty, `NULL`, `DEFAULT`, a placeholder, or the mask.
     *
     * The mask may be a quoted string followed by more, as in a PostgreSQL
     * cast such as `'[masked]'::text`. A string that only starts with the
     * mask holds the rest of a credential, so it is not kept.
     *
     * @param string $value The trimmed value.
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _keepsSqlValue(string $value): bool
    {
        return $value === ''
            || in_array(strtoupper($value), self::SQL_KEPT_VALUES, true)
            || $value === self::MASK
            || preg_match('/^([\'"])\[masked\]\1(?!\1)/', $value) === 1
            || preg_match('/^:[A-Za-z_]\w*$/D', $value) === 1;
    }

    /**
     * Returns whether a value is the mask, with nothing after it but sentence-ending punctuation.
     *
     * A value that starts with the mask and goes on holds the rest of a
     * credential, as where a shorter collected value was masked inside it,
     * so it is not taken as masked.
     *
     * @param string $value The value.
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _isMask(string $value): bool
    {
        return str_starts_with($value, self::MASK) && self::_splitTrail(substr($value, strlen(self::MASK)))[0] === '';
    }

    /**
     * Returns whether a column or pair name is a credential name, leaving out a name that ends in a word marking a date, flag or count.
     *
     * @param string $name The name.
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _isCredentialColumn(string $name): bool
    {
        return CredentialNames::matchesInSourceCode($name) && preg_match(self::NON_CREDENTIAL_COLUMN_PATTERN, $name) !== 1;
    }

    /**
     * Returns whether any bare or quoted name in an SQL column item is a credential name.
     *
     * @param string $item The item, a column name or a PostgreSQL key expression.
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _namesCredential(string $item): bool
    {
        foreach (SqlTokens::tokenise($item) as $token) {
            if (($token['type'] === SqlTokens::WORD || $token['type'] === SqlTokens::IDENTIFIER) && self::_isCredentialColumn(trim($token['text'], '`"'))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the next SQL token at or after an offset that is neither whitespace nor a comment.
     *
     * @param string $text The text.
     * @param int $offset The offset to read from.
     * @param SqlReadBudget $budget The SQL reads left for the message.
     * @return array{type: string, text: string, offset: int, closed: bool}|null
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private static function _nextSqlToken(string $text, int $offset, SqlReadBudget $budget): ?array
    {
        $token = self::_sqlToken($text, $offset, $budget);

        while ($token !== null && ($token['type'] === SqlTokens::SPACE || $token['type'] === SqlTokens::COMMENT)) {
            $token = self::_sqlToken($text, $token['offset'] + strlen($token['text']), $budget);
        }

        return $token;
    }

    /**
     * Splits sentence-ending punctuation off the end of a value.
     *
     * @param string $value The value.
     * @return array{0: string, 1: string} The value without the punctuation, and the punctuation.
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _splitTrail(string $value): array
    {
        $trail = preg_match('/[.,;:!?)\]}]+$/', $value, $end) === 1 ? $end[0] : '';

        return [substr($value, 0, strlen($value) - strlen($trail)), $trail];
    }

    /**
     * Returns whether a value is a word of up to three letters, or a word of two to eight capitals such as `YES` or `NULL`.
     *
     * Messages print flags and short answers after a credential name, as in
     * MySQL's "(using password: YES)", and those are not credentials. A
     * longer run of capitals reads as a token.
     *
     * @param string $value The value.
     * @return bool
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _isPlainWord(string $value): bool
    {
        return preg_match('/^(?:[A-Za-z]{1,3}|[A-Z]{2,8})$/', $value) === 1;
    }

    /**
     * Returns whether a value carries the marks of a token or Base64: a digit, one of `-._~+/=`, or a capital after its first character.
     *
     * @param string $value The value.
     * @return bool
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _looksLikeToken(string $value): bool
    {
        return preg_match('/[0-9\-._~+\/=]/', $value) === 1 || preg_match('/^.+[A-Z]/', $value) === 1;
    }
}
