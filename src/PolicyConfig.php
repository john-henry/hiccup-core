<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

/**
 * The settings that decide whether an error is recorded.
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
final class PolicyConfig
{
    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * @param bool $enabled Whether capture is on at all.
     * @param bool $recordUser403s Whether 403 errors for signed-in users are recorded.
     * @param string[] $ignoredExceptions Exception class names to skip, including their subclasses.
     * @param bool $recordCsrfFailures Whether a 400 from a failed form submission (CSRF check) is recorded.
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function __construct(
        public readonly bool $enabled = true,
        public readonly bool $recordUser403s = true,
        public readonly array $ignoredExceptions = [],
        public readonly bool $recordCsrfFailures = false,
    ) {
    }
}
