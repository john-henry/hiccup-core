<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

use Throwable;

/**
 * Decides whether an exception is worth recording.
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
final class CapturePolicy
{
    // =========================================================================
    // Private Properties
    // =========================================================================

    /**
     * @var Fingerprinter Unwraps Twig runtime errors to their cause.
     */
    private Fingerprinter $_fingerprinter;

    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * @param Fingerprinter $fingerprinter Unwraps Twig runtime errors to their cause.
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function __construct(Fingerprinter $fingerprinter)
    {
        $this->_fingerprinter = $fingerprinter;
    }

    /**
     * Returns whether the exception should be recorded.
     *
     * @param Throwable $e The caught exception.
     * @param int|null $statusCode The HTTP status code, or null when there is none.
     * @param bool $userLoggedIn Whether a user is signed in.
     * @param PolicyConfig $config The capture settings.
     * @param bool $isCsrfFailure Whether the exception is a failed form submission (CSRF check).
     * @return bool
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function shouldRecord(Throwable $e, ?int $statusCode, bool $userLoggedIn, PolicyConfig $config, bool $isCsrfFailure = false): bool
    {
        if (!$config->enabled) {
            return false;
        }

        $unwrapped = $this->_fingerprinter->unwrap($e);

        foreach ($config->ignoredExceptions as $class) {
            if (is_a($unwrapped, ltrim($class, '\\'))) {
                return false;
            }
        }

        if ($statusCode === null) {
            return true;
        }

        return match (true) {
            $statusCode === 403 => $userLoggedIn && $config->recordUser403s,
            $statusCode === 400 => $isCsrfFailure && $config->recordCsrfFailures,
            $statusCode === 503 => false,
            $statusCode >= 500 => true,
            default => false,
        };
    }
}
