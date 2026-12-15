<?php

/**
 * @copyright Copyright (c) John Henry Donovan
 */

namespace johnhenry\hiccupcore;

/**
 * What the library knows about the signed-in user and their request when an
 * error happened.
 *
 * @author John Henry Donovan <info@johnhenry.ie>
 * @since 1.0.0
 */
final class UserContext
{
    // =========================================================================
    // Public Methods
    // =========================================================================

    /**
     * @param int $userId The user's ID.
     * @param string[] $groupHandles The handles of the user's groups.
     * @param string|null $plan The user's plan, where the host app has one.
     * @param int|null $cartId The user's active cart ID.
     * @param int|null $orderId The order ID the request was working on.
     * @param string $method The request's HTTP method.
     * @param string|null $referrer The request's referrer.
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function __construct(
        public readonly int $userId,
        public readonly array $groupHandles = [],
        public readonly ?string $plan = null,
        public readonly ?int $cartId = null,
        public readonly ?int $orderId = null,
        public readonly string $method = 'GET',
        public readonly ?string $referrer = null,
    ) {
    }

    /**
     * Returns a copy with the plan replaced.
     *
     * @param string|null $plan The new plan.
     * @return self
     *
     * @author John Henry Donovan <info@johnhenry.ie>
     * @since 1.0.0
     */
    public function withPlan(?string $plan): self
    {
        return new self(
            $this->userId,
            $this->groupHandles,
            $plan,
            $this->cartId,
            $this->orderId,
            $this->method,
            $this->referrer,
        );
    }
}
