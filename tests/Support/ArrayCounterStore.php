<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore\tests\Support;

use johnhenry\hiccupcore\CounterStore;

/**
 * An in-memory counter store for tests. TTLs are recorded but not enforced.
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
final class ArrayCounterStore implements CounterStore
{
    // Public Properties
    // =========================================================================

    /**
     * @var array<string, int> The stored counters by key.
     */
    public array $values = [];

    /**
     * @var array<string, int> The last TTL written for each key.
     */
    public array $ttls = [];

    // Public Methods
    // =========================================================================

    /**
     * @param string $key The counter key.
     * @return int|null
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function get(string $key): ?int
    {
        return $this->values[$key] ?? null;
    }

    /**
     * @param string $key The counter key.
     * @param int $value The new value.
     * @param int $ttlSeconds The time to live in seconds.
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function set(string $key, int $value, int $ttlSeconds): void
    {
        $this->values[$key] = $value;
        $this->ttls[$key] = $ttlSeconds;
    }
}
