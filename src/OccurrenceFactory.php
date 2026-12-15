<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

use DateTimeImmutable;
use InvalidArgumentException;
use Throwable;

/**
 * Builds redacted, capped occurrences from exceptions and log messages.
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
final class OccurrenceFactory
{
    // =========================================================================
    // Const Properties
    // =========================================================================

    /**
     * @var int The most previous exceptions kept in an occurrence's chain.
     */
    public const MAX_CHAIN = 5;

    /**
     * @var int The longest a chained exception's message may be, in characters.
     */
    public const MAX_CHAIN_MESSAGE_LENGTH = 500;

    /**
     * @var int The longest an exception's own message may be, in characters.
     */
    public const MAX_MESSAGE_LENGTH = 2000;

    // =========================================================================
    // Private Properties
    // =========================================================================

    /**
     * @var Fingerprinter Groups and locates errors.
     */
    private Fingerprinter $_fingerprinter;

    /**
     * @var string The project root that trace paths are made relative to.
     */
    private string $_basePath;

    /**
     * @var string The environment name.
     */
    private string $_environment;

    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * @param Fingerprinter $fingerprinter Groups and locates errors.
     * @param string $basePath The project root that trace paths are made relative to.
     * @param string $environment The environment name.
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function __construct(Fingerprinter $fingerprinter, string $basePath, string $environment)
    {
        $this->_fingerprinter = $fingerprinter;
        $this->_basePath = $basePath;
        $this->_environment = mb_substr($environment, 0, Occurrence::MAX_ENVIRONMENT_LENGTH);
    }

    /**
     * Builds an occurrence from a caught exception.
     *
     * The occurrence's file and line are the fingerprint location. When that
     * is a PHP file other than the throw site, the throw site leads the
     * stored frames so the trace still shows where the exception was thrown.
     * The previous exceptions behind the one that is reported are kept as the
     * chain; they never change the fingerprint.
     *
     * For a Twig runtime error that wraps another exception, the wrapped
     * exception is the one reported: its class, message, frames and chain are
     * stored, and the fingerprint and location stay the template's. Its throw
     * site leads the frames, followed by the template location, so the
     * template still reads as a frame of the trace; the wrapped exception's
     * own frames come after them.
     *
     * Every message, the chain's included, has its credentials masked by
     * `Redactor::chainMessage()`. The values masked in the message are masked
     * again wherever the chain repeats them, as a PDO exception repeats a
     * duplicate value from the SQL the wrapping exception quotes, and so on
     * down the chain. Every class name goes through
     * `Redactor::className()`, so an anonymous class is stored without its
     * file path.
     *
     * @param Throwable $e The caught exception.
     * @param string $source One of the `Source` constants.
     * @param string|null $url The request URL.
     * @param int|null $statusCode The HTTP status code.
     * @param UserContext|null $userContext The signed-in user's context.
     * @param DateTimeImmutable $now When the error happened, in UTC.
     * @param array<string, string|list<string>> $tags Extra tags, merged after the built-in ones.
     * @return Occurrence
     *
     * @throws InvalidArgumentException If `$source` is not one of the `Source` constants.
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function fromThrowable(
        Throwable $e,
        string $source,
        ?string $url,
        ?int $statusCode,
        ?UserContext $userContext,
        DateTimeImmutable $now,
        array $tags = [],
    ): Occurrence {
        $inner = $this->_fingerprinter->unwrap($e);
        $location = $this->_fingerprinter->location($e);
        $thrown = $this->_fingerprinter->throwSite($inner);
        $thrownAt = $inner !== $e || ($location !== $thrown && !str_starts_with($location['file'], 'templates:')) ? $thrown : null;
        $url = $this->_cleanUrl($url);
        $userContext = $this->_redactUser($userContext);
        $values = new MaskedValues();
        $message = (string)Redactor::chainMessage($inner->getMessage(), self::MAX_MESSAGE_LENGTH, $values);

        return (new Occurrence(
            $this->_fingerprinter->fingerprint($e),
            mb_substr(Redactor::className(get_class($inner)), 0, Occurrence::MAX_CLASS_LENGTH),
            $message,
            mb_substr($location['file'], 0, Occurrence::MAX_FILE_LENGTH),
            $location['line'],
            $source,
            $url,
            $statusCode,
            $this->_frames($inner, $location, $thrownAt),
            $this->_environment,
            $now,
            $userContext,
            [],
            $this->_chain($inner, $values),
        ))->withTags($this->_builtInTags($source, $url, $userContext))->withTags($tags);
    }

    /**
     * Builds an occurrence from a log message.
     *
     * The message has its credentials masked by `Redactor::message()` before
     * it is fingerprinted, so lines that differ only in a token group together.
     *
     * @param string $category The log category.
     * @param string $message The log message.
     * @param string|null $url The request URL.
     * @param UserContext|null $userContext The signed-in user's context.
     * @param DateTimeImmutable $now When the message was logged, in UTC.
     * @param array<string, string|list<string>> $tags Extra tags, merged after the built-in ones.
     * @return Occurrence
     *
     * @throws InvalidArgumentException
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function fromLogMessage(
        string $category,
        string $message,
        ?string $url,
        ?UserContext $userContext,
        DateTimeImmutable $now,
        array $tags = [],
    ): Occurrence {
        $url = $this->_cleanUrl($url);
        $userContext = $this->_redactUser($userContext);
        $message = (string)Redactor::message($message);

        return (new Occurrence(
            $this->_fingerprinter->fingerprintLog($category, $message),
            mb_substr('log:' . $category, 0, Occurrence::MAX_CLASS_LENGTH),
            $message,
            '',
            0,
            Source::LOG,
            $url,
            null,
            [],
            $this->_environment,
            $now,
            $userContext,
        ))->withTags($this->_builtInTags(Source::LOG, $url, $userContext))->withTags($tags);
    }

    /**
     * Masks a stored message and the messages of its stored chain again, as [[fromThrowable()]] masks them.
     *
     * For masking what an earlier version stored by the rules in force now.
     * The values masked in the message are masked wherever the chain repeats
     * them, and each link's are masked in the links after it. A link that is
     * not an array with a string `message` is kept as it is. Masking what
     * this version stored changes nothing.
     *
     * @param string $message The stored message.
     * @param array<int, mixed> $chain The stored chain, outermost first.
     * @return array{0: string, 1: array<int, mixed>} The message and the chain.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public static function remaskMessages(string $message, array $chain): array
    {
        $values = new MaskedValues();
        $message = (string)Redactor::chainMessage($message, self::MAX_MESSAGE_LENGTH, $values);

        foreach ($chain as $i => $link) {
            if (is_array($link) && is_string($link['message'] ?? null)) {
                $chain[$i]['message'] = (string)Redactor::chainMessage($link['message'], self::MAX_CHAIN_MESSAGE_LENGTH, $values);
            }
        }

        return [$message, $chain];
    }

    // =========================================================================
    // Private Methods
    // =========================================================================

    /**
     * Returns the previous exceptions behind an exception, outermost first.
     *
     * Each message is masked with the values masked in the messages before
     * it, and adds its own for the ones after.
     *
     * @param Throwable $e The reported exception.
     * @param MaskedValues $values The values masked in the reported exception's message.
     * @return list<array{class: string, message: string, file: string, line: int}>
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private function _chain(Throwable $e, MaskedValues $values): array
    {
        $chain = [];
        $previous = $e->getPrevious();

        while ($previous !== null && count($chain) < self::MAX_CHAIN) {
            $chain[] = [
                'class' => mb_substr(Redactor::className(get_class($previous)), 0, Occurrence::MAX_CLASS_LENGTH),
                'message' => (string)Redactor::chainMessage($previous->getMessage(), self::MAX_CHAIN_MESSAGE_LENGTH, $values),
                'file' => mb_substr($this->_relativePath($previous->getFile()), 0, Occurrence::MAX_FILE_LENGTH),
                'line' => $previous->getLine(),
            ];
            $previous = $previous->getPrevious();
        }

        return $chain;
    }

    /**
     * Makes a file path relative to the base path, the way trace frame paths are.
     *
     * @param string $file The absolute file path.
     * @return string
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private function _relativePath(string $file): string
    {
        $file = str_replace('\\', '/', $file);
        $base = rtrim(str_replace('\\', '/', $this->_basePath), '/');

        if ($base !== '' && str_starts_with($file, $base . '/')) {
            return substr($file, strlen($base) + 1);
        }

        return $file;
    }

    /**
     * Redacts sensitive query values and caps the length of a URL.
     *
     * @param string|null $url The URL.
     * @return string|null
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private function _cleanUrl(?string $url): ?string
    {
        return $url === null ? null : Redactor::text(Redactor::url($url));
    }

    /**
     * Returns the stored frames: the throw site when given, then the stack trace.
     *
     * When the throw site leads and the location is a template, which happens
     * only for a Twig error that wraps another exception, the template
     * location is put second, straight after the throw site. The frame and
     * byte limits then drop frames from the end, never the first two.
     *
     * @param Throwable $inner The exception whose trace is stored.
     * @param array{file: string, line: int} $location The occurrence's location.
     * @param array{file: string, line: int}|null $thrownAt The throw site to put first, or null.
     * @return array<int, array{file: string, line: int, class: ?string, function: string, thrown?: true}>
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    private function _frames(Throwable $inner, array $location, ?array $thrownAt): array
    {
        $frames = Redactor::frames($inner, $this->_basePath, $thrownAt);

        if ($thrownAt === null || $frames === [] || !str_starts_with($location['file'], 'templates:')) {
            return $frames;
        }

        array_splice($frames, 1, 0, [[
            'file' => mb_substr($location['file'], 0, Occurrence::MAX_FILE_LENGTH),
            'line' => $location['line'],
            'class' => null,
            'function' => '',
        ]]);

        while (count($frames) > 2 && (count($frames) > Redactor::MAX_FRAMES || strlen((string)json_encode($frames, JSON_INVALID_UTF8_SUBSTITUTE)) > Redactor::MAX_FRAMES_BYTES)) {
            array_pop($frames);
        }

        return $frames;
    }

    /**
     * Returns a copy of the user context with the referrer redacted.
     *
     * @param UserContext|null $userContext The user context.
     * @return UserContext|null
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private function _redactUser(?UserContext $userContext): ?UserContext
    {
        if ($userContext === null || $userContext->referrer === null) {
            return $userContext;
        }

        return new UserContext(
            $userContext->userId,
            $userContext->groupHandles,
            $userContext->plan,
            $userContext->cartId,
            $userContext->orderId,
            $userContext->method,
            $this->_cleanUrl($userContext->referrer),
        );
    }

    /**
     * Returns the tags every occurrence carries.
     *
     * @param string $source The source.
     * @param string|null $url The redacted request URL.
     * @param UserContext|null $userContext The user context.
     * @return array<string, list<string>>
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private function _builtInTags(string $source, ?string $url, ?UserContext $userContext): array
    {
        $tags = ['source' => [$source]];

        if ($url !== null) {
            $tags['path'] = [(string)Redactor::path($url)];
        }

        if ($userContext !== null && $userContext->groupHandles !== []) {
            $tags['group'] = array_values($userContext->groupHandles);
        }

        if ($userContext !== null && $userContext->plan !== null) {
            $tags['plan'] = [$userContext->plan];
        }

        return $tags;
    }
}
