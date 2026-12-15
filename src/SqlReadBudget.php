<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

/**
 * Counts the SQL reads left for one message, so every read of it draws on one allowance and text that would take too long to read is given up on in bounded time.
 *
 * @internal Only `Redactor` uses it, one for each message it masks.
 *
 * @author John Henry Donovan
 * @since 1.0.0
 */
final class SqlReadBudget
{
    // =========================================================================
    // Private Properties
    // =========================================================================

    /**
     * @var int The reads left. Below zero once the allowance is spent.
     */
    private int $_left;

    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * Constructor.
     *
     * @param int $reads The reads allowed.
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public function __construct(int $reads)
    {
        $this->_left = $reads;
    }

    /**
     * Counts reads against the allowance.
     *
     * @param int $reads The reads.
     * @return void
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public function spend(int $reads): void
    {
        $this->_left -= $reads;
    }

    /**
     * Returns whether more reads have been counted than the allowance holds.
     *
     * @return bool
     *
     * @author John Henry Donovan
     * @since 1.0.0
     */
    public function isSpent(): bool
    {
        return $this->_left < 0;
    }
}
