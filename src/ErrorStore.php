<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

/**
 * Where occurrences are persisted. The host adapter implements this.
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
interface ErrorStore
{
    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * Stores an occurrence, grouping it under its fingerprint.
     *
     * @param Occurrence $o The occurrence to store.
     * @return RecordResult
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function record(Occurrence $o): RecordResult;
}
