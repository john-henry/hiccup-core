<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * One captured error, before it is stored.
 *
 * Tags are bounded so one noisy error cannot grow without limit: each value is
 * cut to 100 characters and a key holds at most 50 distinct values, with any
 * further values collapsed into a single `(other)` value.
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
final class Occurrence
{
    // =========================================================================
    // Const Properties
    // =========================================================================

    /**
     * @var int The longest a tag value may be, in characters.
     */
    public const MAX_TAG_VALUE_LENGTH = 100;

    /**
     * @var int The most distinct values kept per tag key.
     */
    public const MAX_TAG_VALUES = 50;

    /**
     * @var string The value standing in for distinct values beyond the cap.
     */
    public const OTHER_TAG_VALUE = '(other)';

    /**
     * @var int The longest a class name, or a log message's `log:` category, may be, in characters.
     */
    public const MAX_CLASS_LENGTH = 255;

    /**
     * @var int The longest a file path or template name may be, in characters.
     */
    public const MAX_FILE_LENGTH = 500;

    /**
     * @var int The longest an environment name may be, in characters.
     */
    public const MAX_ENVIRONMENT_LENGTH = 50;

    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * @param string $fingerprint The grouping hash.
     * @param string $class The exception class.
     * @param string $message The exception message.
     * @param string $file The file the error was raised in.
     * @param int $line The line the error was raised on.
     * @param string $source One of the `Source` constants.
     * @param string|null $url The request URL, for web errors.
     * @param int|null $statusCode The HTTP status code, where there is one.
     * @param array<int, array{file: string, line: int, class: ?string, function: string, thrown?: true}> $frames The stack frames, led by the throw site (marked `thrown`) when the location is elsewhere.
     * @param string $environment The environment name.
     * @param DateTimeImmutable $occurredAt When the error happened, in UTC.
     * @param UserContext|null $userContext The signed-in user's context.
     * @param array<string, list<string>> $tags The tags, by key.
     * @param list<array{class: string, message: string, file: string, line: int}> $chain The previous exceptions, outermost first.
     *
     * @throws InvalidArgumentException If `$source` is not one of the `Source` constants.
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function __construct(
        public readonly string $fingerprint,
        public readonly string $class,
        public readonly string $message,
        public readonly string $file,
        public readonly int $line,
        public readonly string $source,
        public readonly ?string $url,
        public readonly ?int $statusCode,
        public readonly array $frames,
        public readonly string $environment,
        public readonly DateTimeImmutable $occurredAt,
        public readonly ?UserContext $userContext,
        public readonly array $tags = [],
        public readonly array $chain = [],
    ) {
        if (!in_array($source, [Source::WEB, Source::CONSOLE, Source::QUEUE, Source::LOG], true)) {
            throw new InvalidArgumentException("Unknown source `$source`.");
        }
    }

    /**
     * Returns a copy with more tags merged in and the tag caps applied.
     *
     * @param array<string, string|list<string>> $tags Values to add, by key.
     * @return self
     *
     * @throws InvalidArgumentException
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function withTags(array $tags): self
    {
        $merged = $this->tags;

        foreach ($tags as $key => $values) {
            $merged[(string)$key] = array_merge($merged[(string)$key] ?? [], (array)$values);
        }

        return new self(
            $this->fingerprint,
            $this->class,
            $this->message,
            $this->file,
            $this->line,
            $this->source,
            $this->url,
            $this->statusCode,
            $this->frames,
            $this->environment,
            $this->occurredAt,
            $this->userContext,
            array_map(self::_capValues(...), $merged),
            $this->chain,
        );
    }

    // =========================================================================
    // Private Methods
    // =========================================================================

    /**
     * Cuts values to the length cap, drops duplicates and collapses values beyond the distinct cap.
     *
     * @param array<int, string> $values The values for one key.
     * @return list<string>
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    private static function _capValues(array $values): array
    {
        $kept = [];
        $overflowed = false;

        foreach ($values as $value) {
            $value = mb_substr((string)$value, 0, self::MAX_TAG_VALUE_LENGTH);

            if (in_array($value, $kept, true)) {
                continue;
            }

            if (count($kept) >= self::MAX_TAG_VALUES) {
                $overflowed = true;
                continue;
            }

            $kept[] = $value;
        }

        if ($overflowed && !in_array(self::OTHER_TAG_VALUE, $kept, true)) {
            $kept[] = self::OTHER_TAG_VALUE;
        }

        return $kept;
    }
}
