<?php

namespace App\Http\Middleware;

use App\Models\Membership;
use App\Support\CurrentHousehold;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the family the signed-in person is acting in: the one named in
 * the X-Household-Id header, or their first family. Everything after
 * this is scoped to that household.
 */
class ResolveHousehold
{
    public function __construct(private CurrentHousehold $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $query = Membership::query()->where('user_id', $user->getKey())->orderBy('id');

        if ($request->hasHeader('X-Household-Id')) {
            $query->where('household_id', (int) $request->header('X-Household-Id'));
        }

        $membership = $query->first();

        if (! $membership) {
            return response()->json([
                'message' => $request->hasHeader('X-Household-Id')
                    ? 'You are not a member of that family.'
                    : 'Start a family or accept an invitation first.',
            ], $request->hasHeader('X-Household-Id') ? 403 : 409);
        }

        $this->current->set($membership);

        try {
            return $next($request);
        } finally {
            $this->current->clear();
        }
    }
}
