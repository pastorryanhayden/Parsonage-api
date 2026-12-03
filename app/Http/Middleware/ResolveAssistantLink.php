<?php

namespace App\Http\Middleware;

use App\Models\AssistantLink;
use App\Support\CurrentHousehold;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * For /mcp/{token} and /api/alexa/{token}: the secret in the link picks the
 * family and the member it acts as, like ResolveHousehold does for the app.
 */
class ResolveAssistantLink
{
    public function __construct(private CurrentHousehold $current) {}

    public function handle(Request $request, Closure $next, string $kind): Response
    {
        $token = (string) $request->route('token');
        $link = AssistantLink::findByToken($token, $kind);

        if (! $link || ! $link->member) {
            return response()->json(['message' => 'This link is turned off or was never made.'], 404);
        }

        $request->route()->forgetParameter('token');

        if (! $link->last_used_at || $link->last_used_at->lt(now()->subMinute())) {
            $link->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        $this->current->set($link->member);

        if ($link->member->user) {
            Auth::setUser($link->member->user);
        }

        try {
            return $next($request);
        } finally {
            $this->current->clear();
        }
    }
}
