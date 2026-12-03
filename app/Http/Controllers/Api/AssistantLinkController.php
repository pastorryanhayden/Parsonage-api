<?php

namespace App\Http\Controllers\Api;

use App\Models\AssistantLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Private links for Claude (a custom connector) and the family's Alexa skill.
 * Each acts as the parent who made it. The link is shown once, when made.
 */
class AssistantLinkController extends ApiController
{
    public function index(): JsonResponse
    {
        $this->requireManager();

        return response()->json(
            AssistantLink::query()->whereNull('revoked_at')->with('member')->orderBy('id')->get()
                ->map(fn (AssistantLink $link) => $this->present($link)),
        );
    }

    /** { "kind": "claude" } or { "kind": "alexa", "name": "Kitchen Echo" } */
    public function store(Request $request): JsonResponse
    {
        $this->requireManager();

        $data = $request->validate([
            'kind' => ['required', Rule::in(AssistantLink::KINDS)],
            'name' => ['nullable', 'string', 'max:100'],
        ]);

        [$link, $token] = AssistantLink::issue(
            $this->member(),
            $data['kind'],
            $data['name'] ?? ($data['kind'] === 'claude' ? 'Claude' : 'Alexa'),
        );

        return response()->json($this->present($link->load('member')) + [
            'url' => AssistantLink::urlFor($link->kind, $token),
        ], 201);
    }

    /** Turns the link off for good. */
    public function destroy(AssistantLink $assistantLink): JsonResponse
    {
        $this->requireManager();

        $assistantLink->update(['revoked_at' => now()]);

        return response()->json(null, 204);
    }

    /** @return array<string, mixed> */
    private function present(AssistantLink $link): array
    {
        return [
            'id' => $link->id,
            'kind' => $link->kind,
            'name' => $link->name,
            'acts_as' => $link->member?->name,
            'last_used_at' => $link->last_used_at?->toIso8601String(),
            'created_at' => $link->created_at?->toIso8601String(),
        ];
    }
}
