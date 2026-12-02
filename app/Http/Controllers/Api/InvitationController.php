<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\HouseholdResource;
use App\Http\Resources\MembershipResource;
use App\Models\Invitation;
use App\Models\Membership;
use App\Services\HouseholdSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class InvitationController extends ApiController
{
    /** Make an invite code for the share sheet ("Join the Haydens: ABCD2345"). */
    public function store(Request $request): JsonResponse
    {
        $this->requireManager();

        $data = $request->validate([
            'role' => ['nullable', Rule::in(['adult', 'teen'])],
        ]);

        do {
            // No 0/O or 1/I, so it's easy to read aloud or retype.
            $code = Str::upper(Str::random(8));
            $code = strtr($code, ['0' => '2', 'O' => 'P', '1' => '3', 'I' => 'J']);
        } while (Invitation::withoutGlobalScopes()->where('code', $code)->exists());

        $invitation = Invitation::create([
            'code' => $code,
            'role' => $data['role'] ?? 'adult',
            'invited_by_membership_id' => $this->member()->id,
            'expires_at' => now()->addDays(14),
        ]);

        return response()->json([
            'code' => $invitation->code,
            'role' => $invitation->role,
            'expires_at' => $invitation->expires_at->toIso8601String(),
        ], 201);
    }

    /** Join a family with a code. Not household-scoped: the joiner isn't a member yet. */
    public function accept(Request $request, string $code): JsonResponse
    {
        $invitation = Invitation::withoutGlobalScopes()
            ->where('code', Str::upper(trim($code)))
            ->first();

        if (! $invitation || ! $invitation->isOpen()) {
            return response()->json(['message' => 'That invite code isn\'t valid anymore.'], 404);
        }

        $user = $request->user();

        $alreadyMember = Membership::withoutGlobalScopes()
            ->where('household_id', $invitation->household_id)
            ->where('user_id', $user->id)
            ->exists();

        if ($alreadyMember) {
            return response()->json(['message' => 'You\'re already in this family.'], 409);
        }

        $household = $invitation->household;

        $membership = Membership::create([
            'household_id' => $household->id,
            'user_id' => $user->id,
            'name' => $request->string('name')->toString() ?: $user->name,
            'role' => $invitation->role,
            'color' => HouseholdSetup::nextColor($household),
        ]);

        $invitation->update([
            'accepted_at' => now(),
            'accepted_by_membership_id' => $membership->id,
        ]);

        return response()->json([
            'household' => new HouseholdResource($household->load(['memberships', 'stores', 'sections'])),
            'membership' => new MembershipResource($membership),
        ], 201);
    }
}
