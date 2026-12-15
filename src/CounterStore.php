<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

/**
 * A small expiring counter store, backed by the host application's cache.
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
interface CounterStore
{
    /**
     * Returns the stored count, or null when there is none.
     *
     * @param string $key The counter key.
     * @return int|null
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function get(string $key): ?int;

    /**
     * Stores a count that expires after the given time.
     *
     * @param string $key The counter key.
     * @param int $value The count.
     * @param int $ttlSeconds The time to live in seconds.
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function set(string $key, int $value, int $ttlSeconds): void;
}
