<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

/**
 * Holds the credential values masked in a message, so their repeats can be masked in it and in the messages of the exceptions behind it.
 *
 * Each value is kept once, as written. The starts a database shortens a long
 * value to when it repeats it are given only by [[repeatable()]], for the
 * last step that masks repeats: MySQL prints a duplicate entry to
 * [[MYSQL_VALUE_LENGTH]] characters, and PostgreSQL prints each value of a
 * failing row to [[POSTGRESQL_VALUE_BYTES]] bytes.
 *
 * @internal Only `OccurrenceFactory` and `Redactor` use it. It holds credentials in plain text, so it must never be stored or shown.
 *
 * @author John Henry Donovan
 * @since 1.0.0
 */
final class MaskedValues
{
    // =========================================================================
    // Const Properties
    // =========================================================================

    /**
     * @var int The most characters MySQL 8 prints of a `Duplicate entry` value.
     */
    public const MYSQL_VALUE_LENGTH = 192;

    /**
     * @var int The most bytes PostgreSQL prints of each value in `Failing row contains (…)`.
     */
    public const POSTGRESQL_VALUE_BYTES = 64;

    /**
     * @var int The most values one exception chain may collect. Masking every repeat costs time in proportion to the number of values, which the SQL read budget doesn't count, so a chain that collects more is left out.
     */
    public const MAX_VALUES = 2048;

    // =========================================================================
    // Private Properties
    // =========================================================================

    /**
     * @var bool Whether a message was left out before its values were all collected, as [[abandon()]] describes.
     */
    private bool $_abandoned = false;

    /**
     * @var array<array-key, true> Every value, as a key so each is kept once. PHP turns a key that reads as an integer into one, so keys are cast back to strings.
     */
    private array $_values = [];

    /**
     * @var array<int, list<string>> The repeatable values without and with the shortened starts, cached until a value is added.
     */
    private array $_repeatable = [];

    /**
     * @var list<string>|null Every value in byte order, cached until a value is added.
     */
    private ?array $_sorted = null;

    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * Marks the values as incomplete, as when a message is left out before its values are all collected.
     *
     * A message behind the one left out may repeat a value it held, which
     * was never collected, so every later message is left out too.
     *
     * @return void
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public function abandon(): void
    {
        $this->_abandoned = true;
    }

    /**
     * Returns whether [[abandon()]] has been called.
     *
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public function isAbandoned(): bool
    {
        return $this->_abandoned;
    }

    /**
     * Adds a value, unless it is empty, holds a mask or is there already.
     *
     * Past [[MAX_VALUES]], the value isn't added and the values are
     * abandoned, as a value that goes uncollected could be left unmasked.
     *
     * @param string $value The value.
     * @return void
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public function add(string $value): void
    {
        if ($value === '' || str_contains($value, Redactor::MASK) || isset($this->_values[$value])) {
            return;
        }

        if (count($this->_values) >= self::MAX_VALUES) {
            $this->abandon();

            return;
        }

        $this->_values[$value] = true;
        $this->_repeatable = [];
        $this->_sorted = null;
    }

    /**
     * Returns whether a value has been added, whatever its length.
     *
     * @param string $value The value.
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public function has(string $value): bool
    {
        return isset($this->_values[$value]);
    }

    /**
     * Returns whether a value has been added that starts with a piece of text, or is it.
     *
     * The values are searched in byte order, so the time taken grows with
     * the log of their number.
     *
     * @param string $start The text.
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public function hasStartingWith(string $start): bool
    {
        if ($this->_sorted === null) {
            $this->_sorted = $this->all();
            sort($this->_sorted, SORT_STRING);
        }

        $low = 0;
        $high = count($this->_sorted);

        while ($low < $high) {
            $middle = intdiv($low + $high, 2);

            if (strcmp($this->_sorted[$middle], $start) < 0) {
                $low = $middle + 1;
                continue;
            }

            $high = $middle;
        }

        return $low < count($this->_sorted) && str_starts_with($this->_sorted[$low], $start);
    }

    /**
     * Returns every value, in the order they were added.
     *
     * @return list<string>
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public function all(): array
    {
        return array_map(fn(int|string $value): string => (string)$value, array_keys($this->_values));
    }

    /**
     * Returns how many values there are.
     *
     * @return int
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public function count(): int
    {
        return count($this->_values);
    }

    /**
     * Returns the values of at least `Redactor::MIN_REPEATED_VALUE_LENGTH` characters, the longest first, so a value inside a longer one doesn't leave the rest of it.
     *
     * With `$shortened`, the starts a database shortens each value to come
     * too. Those are for the last step that masks repeats only: a start
     * masked earlier would leave the rest of another credential that shares
     * it looking masked to the steps that read credentials in context.
     *
     * @param bool $shortened Whether to give the starts a database shortens each value to as well.
     * @return list<string>
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public function repeatable(bool $shortened = false): array
    {
        $key = (int)$shortened;

        if (isset($this->_repeatable[$key])) {
            return $this->_repeatable[$key];
        }

        $values = $this->all();

        if ($shortened) {
            foreach ($this->all() as $value) {
                $values[] = mb_substr($value, 0, self::MYSQL_VALUE_LENGTH);
                $values[] = mb_strcut($value, 0, self::POSTGRESQL_VALUE_BYTES);
            }
        }

        $values = array_values(array_unique(array_filter($values, fn(string $value): bool => mb_strlen($value) >= Redactor::MIN_REPEATED_VALUE_LENGTH)));
        usort($values, fn(string $a, string $b): int => strlen($b) <=> strlen($a));

        return $this->_repeatable[$key] = $values;
    }
}
