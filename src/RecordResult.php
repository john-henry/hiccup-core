<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

/**
 * What the store did with an occurrence.
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
final class RecordResult
{
    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * @param int $errorId The ID of the error the occurrence was grouped under.
     * @param bool $isNew Whether the error was seen for the first time.
     * @param bool $reopened Whether a resolved error came back.
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function __construct(
        public readonly int $errorId,
        public readonly bool $isNew,
        public readonly bool $reopened,
    ) {
    }
}
