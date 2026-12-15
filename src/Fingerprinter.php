<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

use PDOException;
use Throwable;
use Twig\Error\Error as TwigError;
use Twig\Error\RuntimeError as TwigRuntimeError;

/**
 * Computes the grouping hash for an error or a log message.
 *
 * An exception groups by its class and its [[location()]], the first place in
 * the site's own code (or, failing that, an installed plugin's) it passed
 * through, so errors thrown inside shared vendor code split by the code that
 * called it. With neither in the trace, the group also takes the first caller
 * outside the throwing package and the database error kind; see
 * [[fingerprint()]].
 *
 * Twig errors are located by template name and template line rather than by
 * the compiled cache file, so a cleared template cache does not split a group.
 * Twig support is optional: every Twig reference is guarded.
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
final class Fingerprinter
{
    // =========================================================================
    // Const Properties
    // =========================================================================

    /**
     * @var string[] Entry scripts, relative to the base path, that every request passes through.
     */
    public const ENTRY_SCRIPTS = ['bootstrap.php', 'craft', 'web/index.php', 'public/index.php'];

    // =========================================================================
    // Private Properties
    // =========================================================================

    /**
     * @var string The base path with forward slashes and no trailing slash.
     */
    private string $_basePath;

    /**
     * @var string[] Entry scripts, relative to the base path, that are never used as a location.
     */
    private array $_entryScripts;

    /**
     * @var string[] Installed plugins' folders, with forward slashes and no trailing slash.
     */
    private array $_pluginPaths = [];

    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * @param string $basePath The project root that file paths are made relative to.
     * @param string|null $webRoot The web root folder, whose `index.php` is an entry script too.
     * @param string[] $pluginPaths Installed plugins' folders, relative to the base path.
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function __construct(string $basePath, ?string $webRoot = null, array $pluginPaths = [])
    {
        $this->_basePath = rtrim(str_replace('\\', '/', $basePath), '/');
        $this->_entryScripts = self::ENTRY_SCRIPTS;

        if ($webRoot !== null && $webRoot !== '') {
            $this->_entryScripts[] = $this->_relativePath(rtrim(str_replace('\\', '/', $webRoot), '/') . '/index.php');
        }

        foreach ($pluginPaths as $path) {
            $path = rtrim(str_replace('\\', '/', $path), '/');

            if ($path !== '') {
                $this->_pluginPaths[] = $path;
            }
        }
    }

    /**
     * Returns the exception that actually caused a Twig runtime error, or the exception itself.
     *
     * @param Throwable $e The caught exception.
     * @return Throwable
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function unwrap(Throwable $e): Throwable
    {
        if (class_exists(TwigRuntimeError::class) && $e instanceof TwigRuntimeError && $e->getPrevious() !== null) {
            return $e->getPrevious();
        }

        return $e;
    }

    /**
     * Returns where an error came from in the site's own code.
     *
     * Twig errors are located by template name and line. Otherwise the throw
     * site is used when it is in-app; when it is not, the innermost in-app
     * frame of the stack trace is used, so an exception thrown inside shared
     * vendor code is located by the code that called it. With no in-app frame
     * at all, the innermost frame under one of the plugin paths is used, so
     * plugins installed under `vendor/` split too; failing that, the throw site.
     * Entry scripts never count as in-app: every request passes through them,
     * so locating by one would merge unrelated errors.
     *
     * @param Throwable $e The caught exception.
     * @return array{file: string, line: int}
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function location(Throwable $e): array
    {
        return $this->_locate($e)['site'];
    }

    /**
     * Returns the file and line the exception was thrown at, relative to the base path.
     *
     * @param Throwable $e The caught exception.
     * @return array{file: string, line: int}
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function throwSite(Throwable $e): array
    {
        return [
            'file' => $this->_relativePath($e->getFile()),
            'line' => $e->getLine(),
        ];
    }

    /**
     * Returns whether a file, relative to the base path, is the site's own code.
     *
     * Files under `vendor/` or `storage/` (which holds compiled templates), paths
     * outside the base path or with a `..` segment, and an empty file are not in-app. Template
     * locations (`templates:<name>`) are.
     *
     * @param string $file The file, as returned by [[location()]] or [[throwSite()]].
     * @return bool
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function isInApp(string $file): bool
    {
        if ($file === '' || str_starts_with($file, 'vendor/') || str_starts_with($file, 'storage/') || str_contains('/' . $file, '/../')) {
            return false;
        }

        return !str_starts_with($file, '/') && preg_match('#^[A-Za-z]:/#', $file) !== 1;
    }

    /**
     * Returns the grouping hash for an exception.
     *
     * The hash is the class and [[location()]]. When the location falls back
     * to the throw site, because no frame is site or plugin code, the hash
     * also takes the innermost call from outside the package that threw (its
     * file and functions, not its line, which moves on every upgrade), the
     * previous exception's class, and the SQLSTATE with the driver's error
     * code, so unrelated errors that a library throws from one line (every
     * Yii database error comes from the same line of `Schema.php`) do not
     * share a group. All three are read from the exception a Twig error
     * wraps, when it wraps one.
     *
     * @param Throwable $e The caught exception.
     * @return string
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function fingerprint(Throwable $e): string
    {
        ['site' => $location, 'fallback' => $fallback] = $this->_locate($e);
        $key = $this->unwrap($e)::class . '|' . $location['file'] . '|' . $location['line'];

        if ($fallback) {
            $key .= '|' . $this->_fallbackKey($e);
        }

        return sha1($key);
    }

    /**
     * Returns the grouping hash for a log message, ignoring quoted strings and ids.
     *
     * @param string $category The log category.
     * @param string $message The log message.
     * @return string
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function fingerprintLog(string $category, string $message): string
    {
        $normalised = preg_replace('/"[^"]*"|\'[^\']*\'/', '{s}', $message) ?? $message;
        $normalised = preg_replace(
            '/\b[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\b|\b[0-9a-f]{8,}\b/i',
            '{id}',
            $normalised,
        ) ?? $normalised;
        $normalised = preg_replace('/\d+/', '{n}', $normalised) ?? $normalised;

        return sha1('log:' . $category . '|' . $normalised);
    }

    // =========================================================================
    // Private Methods
    // =========================================================================

    /**
     * Returns the innermost call into the Composer package the exception was thrown in, from outside it.
     *
     * That is the first stack frame whose file is outside the package, with
     * the function it calls and the function the call is made from. Empty
     * files, entry scripts and `storage/` files (compiled templates) are
     * passed over. The line is left out, so a vendor upgrade that moves the
     * call does not start a new group.
     *
     * @param Throwable $e The exception.
     * @return array{file: string, calls: string, from: string}|null Null when the throw site is in no package, or every frame is.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private function _callerOutside(Throwable $e): ?array
    {
        if (preg_match('#^vendor/[^/]+/[^/]+/#', $this->throwSite($e)['file'], $matches) !== 1) {
            return null;
        }

        $trace = $e->getTrace();

        foreach ($trace as $index => $frame) {
            $file = $this->_relativePath((string)($frame['file'] ?? ''));

            if ($file === '' || str_starts_with($file, $matches[0]) || str_starts_with($file, 'storage/') || in_array($file, $this->_entryScripts, true)) {
                continue;
            }

            return [
                'file' => $file,
                'calls' => $this->_functionName($frame),
                'from' => $this->_functionName($trace[$index + 1] ?? []),
            ];
        }

        return null;
    }

    /**
     * Returns whether a file may be an error's location: in-app and not an entry script.
     *
     * @param string $file The file, relative to the base path.
     * @return bool
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private function _canLocate(string $file): bool
    {
        return $this->isInApp($file) && !in_array($file, $this->_entryScripts, true);
    }

    /**
     * Returns the kind of database error an exception carries, as its SQLSTATE and the driver's own code, or null.
     *
     * Both are read from a public `errorInfo` array, as PDO and Yii keep it;
     * the SQLSTATE may also come from a `PDOException`'s code. The driver code
     * is added because one SQLSTATE such as `HY000` covers many unrelated
     * faults, so the result reads `HY000:1205`, or just the SQLSTATE when the
     * driver gave no code.
     *
     * @param Throwable $e The exception.
     * @return string|null Null when there is no SQLSTATE.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private function _dbErrorKind(Throwable $e): ?string
    {
        $info = get_object_vars($e)['errorInfo'] ?? null;
        $state = is_array($info) && is_string($info[0] ?? null) ? $info[0] : null;

        if ($state === null && $e instanceof PDOException) {
            $state = (string)$e->getCode();
        }

        if ($state === null || preg_match('/^[0-9A-Z]{5}$/', $state) !== 1) {
            return null;
        }

        $code = is_array($info) ? ($info[1] ?? null) : null;

        return is_int($code) || (is_string($code) && preg_match('/^-?\d{1,10}$/', $code) === 1) ? $state . ':' . $code : $state;
    }

    /**
     * Returns what a fallback fingerprint adds to the class and throw site.
     *
     * That is the innermost call from outside the package that threw, the
     * class of the previous exception, and the database error kind, each
     * empty when there is none. All three come from the exception a Twig
     * error wraps, when it wraps one, so they describe the same exception.
     *
     * @param Throwable $e The caught exception.
     * @return string
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private function _fallbackKey(Throwable $e): string
    {
        $inner = $this->unwrap($e);
        $caller = $this->_callerOutside($inner);
        $previous = $inner->getPrevious();

        return implode('|', [
            $caller['file'] ?? '',
            $caller['calls'] ?? '',
            $caller['from'] ?? '',
            $previous !== null ? Redactor::className($previous::class) : '',
            $this->_dbErrorKind($inner) ?? ($previous !== null ? $this->_dbErrorKind($previous) : null) ?? '',
        ]);
    }

    /**
     * Returns a trace frame's function, as `class::function` for a method.
     *
     * @param array<string, mixed> $frame The trace frame.
     * @return string Empty when the frame names no function.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private function _functionName(array $frame): string
    {
        $function = (string)($frame['function'] ?? '');

        if ($function === '' || !isset($frame['class'])) {
            return $function;
        }

        return Redactor::className((string)$frame['class']) . '::' . $function;
    }

    /**
     * Returns whether a file sits inside one of the installed plugins' folders.
     *
     * @param string $file The file, relative to the base path.
     * @return bool
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private function _isPluginFile(string $file): bool
    {
        foreach ($this->_pluginPaths as $path) {
            if (str_starts_with($file, $path . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Finds where an error came from, as [[location()]] describes, and whether that is the fallback.
     *
     * @param Throwable $e The caught exception.
     * @return array{site: array{file: string, line: int}, fallback: bool} `fallback` is true when no frame was a template, site code or a plugin's, so the site is the throw site.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private function _locate(Throwable $e): array
    {
        if (class_exists(TwigError::class)) {
            for ($current = $e; $current !== null; $current = $current->getPrevious()) {
                if ($current instanceof TwigError && $current->getSourceContext() !== null && $current->getTemplateLine() >= 1) {
                    return [
                        'site' => [
                            'file' => 'templates:' . $current->getSourceContext()->getName(),
                            'line' => $current->getTemplateLine(),
                        ],
                        'fallback' => false,
                    ];
                }
            }
        }

        $thrown = $this->throwSite($e);
        $sites = [$thrown];

        foreach ($e->getTrace() as $frame) {
            $sites[] = [
                'file' => $this->_relativePath((string)($frame['file'] ?? '')),
                'line' => (int)($frame['line'] ?? 0),
            ];
        }

        foreach ($sites as $site) {
            if ($this->_canLocate($site['file'])) {
                return ['site' => $site, 'fallback' => false];
            }
        }

        foreach ($sites as $site) {
            if ($this->_isPluginFile($site['file'])) {
                return ['site' => $site, 'fallback' => false];
            }
        }

        return ['site' => $thrown, 'fallback' => true];
    }

    /**
     * Returns a path relative to the base path, with forward slashes.
     *
     * @param string $file The absolute path.
     * @return string
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private function _relativePath(string $file): string
    {
        $file = str_replace('\\', '/', $file);

        if ($this->_basePath !== '' && str_starts_with($file, $this->_basePath . '/')) {
            return substr($file, strlen($this->_basePath) + 1);
        }

        return $file;
    }
}
