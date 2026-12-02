<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\MembershipResource;
use App\Models\Membership;
use App\Services\HouseholdSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class MemberController extends ApiController
{
    public function index(): AnonymousResourceCollection
    {
        return MembershipResource::collection(Membership::query()->orderBy('id')->get());
    }

    /** Add someone without a login, like Darci or Addie. */
    public function store(Request $request): JsonResponse
    {
        $this->requireManager();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'role' => ['nullable', Rule::in(['adult', 'teen', 'kid'])],
            'color' => ['nullable', 'string', 'max:20'],
        ]);

        $member = Membership::create([
            'name' => $data['name'],
            'role' => $data['role'] ?? 'kid',
            'color' => $data['color'] ?? HouseholdSetup::nextColor($this->household()),
        ]);

        return (new MembershipResource($member))->response()->setStatusCode(201);
    }

    public function update(Request $request, Membership $member): MembershipResource
    {
        // Anyone can change their own name and color; parents can change anyone's.
        $isSelf = $member->is($this->member());
        abort_unless($isSelf || $this->member()->canManage(), 403, 'Only a parent can change that.');

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'color' => ['sometimes', 'nullable', 'string', 'max:20'],
            'role' => ['sometimes', Rule::in(['adult', 'teen', 'kid'])],
        ]);

        if (isset($data['role'])) {
            abort_unless($this->member()->canManage() && $member->role !== 'owner', 403, 'That role can\'t be changed here.');
        }

        $member->update($data);

        return new MembershipResource($member);
    }

    public function destroy(Membership $member): JsonResponse
    {
        $this->requireManager();
        abort_if($member->role === 'owner', 422, 'The family\'s owner can\'t be removed.');

        $member->delete();

        return response()->json(null, 204);
    }
}
