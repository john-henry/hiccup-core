<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

/**
 * Where an error sits in the triage workflow.
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
final class Status
{
    // =========================================================================
    // Const Properties
    // =========================================================================

    /**
     * @var string Needs attention.
     */
    public const UNRESOLVED = 'unresolved';

    /**
     * @var string Muted until a later time.
     */
    public const SNOOZED = 'snoozed';

    /**
     * @var string Dealt with.
     */
    public const RESOLVED = 'resolved';
}
