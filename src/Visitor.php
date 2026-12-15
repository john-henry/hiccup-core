<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

/**
 * The verdicts a visitor to the site can be given.
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
final class Visitor
{
    // =========================================================================
    // Const Properties
    // =========================================================================

    /**
     * @var string A signed-in user.
     */
    public const USER = 'user';

    /**
     * @var string An anonymous visitor that looks like a person.
     */
    public const LIKELY_HUMAN = 'likely-human';

    /**
     * @var string An anonymous visitor that may be a script or headless browser.
     */
    public const POSSIBLE_BOT = 'possible-bot';

    /**
     * @var string An anonymous visitor that is a crawler, monitor or has no user agent.
     */
    public const BOT = 'bot';

    /**
     * @var string Not a web request: a console command, queue job or log message.
     */
    public const SYSTEM = 'system';

    /**
     * @var string[] The verdicts that count as people.
     */
    public const PEOPLE = [self::USER, self::LIKELY_HUMAN];

    /**
     * @var string[] The verdicts that count as bots.
     */
    public const BOTS = [self::BOT, self::POSSIBLE_BOT];
}
