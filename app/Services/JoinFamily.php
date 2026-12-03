<?php

namespace App\Services;

use App\Models\Invitation;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Str;

/** Joining a family with an invite code, from the Join screen or when making an account. */
class JoinFamily
{
    /** The open invitation for a code, or null. Not household-scoped: the joiner isn't a member yet. */
    public function findOpen(string $code): ?Invitation
    {
        $invitation = Invitation::withoutGlobalScopes()
            ->where('code', Str::upper(trim($code)))
            ->first();

        return $invitation && $invitation->isOpen() ? $invitation : null;
    }

    public function alreadyMember(Invitation $invitation, User $user): bool
    {
        return Membership::withoutGlobalScopes()
            ->where('household_id', $invitation->household_id)
            ->where('user_id', $user->id)
            ->exists();
    }

    public function join(Invitation $invitation, User $user, ?string $name = null): Membership
    {
        $household = $invitation->household;

        $membership = Membership::create([
            'household_id' => $household->id,
            'user_id' => $user->id,
            'name' => $name ?: $user->name,
            'role' => $invitation->role,
            'color' => HouseholdSetup::nextColor($household),
        ]);

        $invitation->update([
            'accepted_at' => now(),
            'accepted_by_membership_id' => $membership->id,
        ]);

        return $membership;
    }
}
