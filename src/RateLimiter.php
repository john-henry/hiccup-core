<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Caps how many occurrences are recorded per minute, per error and overall.
 *
 * Counters are read and written without locking, so the limits are approximate
 * under concurrent requests.
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
final class RateLimiter
{
    // =========================================================================
    // Const Properties
    // =========================================================================

    /**
     * @var int Seconds a minute's counters live, enough to outlast the minute.
     */
    private const TTL = 120;

    // =========================================================================
    // Private Properties
    // =========================================================================

    /**
     * @var CounterStore The counter backend.
     */
    private CounterStore $_store;

    /**
     * @var int The most occurrences of one error allowed per minute.
     */
    private int $_perErrorPerMinute;

    /**
     * @var int The most occurrences of all errors allowed per minute.
     */
    private int $_perMinute;

    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * @param CounterStore $store The counter backend.
     * @param int $perErrorPerMinute The most occurrences of one error allowed per minute.
     * @param int $perMinute The most occurrences of all errors allowed per minute.
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function __construct(CounterStore $store, int $perErrorPerMinute, int $perMinute)
    {
        $this->_store = $store;
        $this->_perErrorPerMinute = $perErrorPerMinute;
        $this->_perMinute = $perMinute;
    }

    /**
     * Returns whether an occurrence may be recorded, counting it only when it is.
     *
     * A failing store allows the occurrence, so losing the cache never loses errors.
     *
     * @param string $fingerprint The error's fingerprint.
     * @param DateTimeImmutable $now The time of the occurrence.
     * @return bool
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function allow(string $fingerprint, DateTimeImmutable $now): bool
    {
        $overallKey = 'hiccup:rate:' . $now->setTimezone(new DateTimeZone('UTC'))->format('YmdHi');
        $errorKey = $overallKey . ':' . $fingerprint;

        try {
            $overall = $this->_store->get($overallKey) ?? 0;
            $perError = $this->_store->get($errorKey) ?? 0;

            if ($overall >= $this->_perMinute || $perError >= $this->_perErrorPerMinute) {
                return false;
            }

            $this->_store->set($overallKey, $overall + 1, self::TTL);
            $this->_store->set($errorKey, $perError + 1, self::TTL);

            return true;
        } catch (Throwable) {
            return true;
        }
    }
}
