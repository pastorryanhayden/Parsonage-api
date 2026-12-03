<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\HouseholdResource;
use App\Http\Resources\MembershipResource;
use App\Services\HouseholdSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class HouseholdController extends ApiController
{
    /** Start a family. The signed-in person becomes its owner. */
    public function store(Request $request, HouseholdSetup $setup): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'your_name' => ['nullable', 'string', 'max:100'],
            'timezone' => ['nullable', 'timezone:all'],
            'stores' => ['nullable', 'array', 'min:1'],
            'stores.*.name' => ['required', 'string', 'max:60'],
            'stores.*.walk_from' => ['nullable', Rule::in(['front', 'back'])],
            'sections' => ['nullable', 'array', 'min:1'],
            'sections.*' => ['required', 'string', 'max:60'],
        ]);

        $membership = $setup->create(
            $request->user(),
            $data['name'],
            $data['stores'] ?? null,
            $data['sections'] ?? null,
            $data['your_name'] ?? null,
        );

        if (! empty($data['timezone'])) {
            $membership->household->update(['timezone' => $data['timezone']]);
        }

        $household = $membership->household->load(['memberships', 'stores', 'sections']);

        return response()->json([
            'household' => new HouseholdResource($household),
            'membership' => new MembershipResource($membership),
        ], 201);
    }

    public function show(): HouseholdResource
    {
        return new HouseholdResource($this->household()->load(['memberships', 'stores', 'sections']));
    }

    public function update(Request $request): HouseholdResource
    {
        $this->requireManager();

        $this->household()->update($request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'timezone' => ['sometimes', 'timezone:all'],
        ]));

        return $this->show();
    }
}
