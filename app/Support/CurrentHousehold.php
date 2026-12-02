<?php

namespace App\Support;

use App\Models\Household;
use App\Models\Membership;

/**
 * The family the signed-in member is acting in for this request.
 * Set by the ResolveHousehold middleware; models that belong to a
 * household are scoped to it while it is set.
 */
class CurrentHousehold
{
    private ?Household $household = null;

    private ?Membership $membership = null;

    public function set(Membership $membership): void
    {
        $this->membership = $membership;
        $this->household = $membership->household;
    }

    public function clear(): void
    {
        $this->membership = null;
        $this->household = null;
    }

    public function id(): ?int
    {
        return $this->household?->getKey();
    }

    public function household(): ?Household
    {
        return $this->household;
    }

    public function membership(): ?Membership
    {
        return $this->membership;
    }

    public function isSet(): bool
    {
        return $this->household !== null;
    }
}
