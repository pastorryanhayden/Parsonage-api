<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\CalendarSubscriptionResource;
use App\Models\CalendarSubscription;
use App\Services\Calendar\Sync\CalendarSync;
use App\Services\Calendar\Sync\CalendarSyncFailed;
use App\Services\Calendar\Sync\SafeFetcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;

/**
 * Outside calendars shown alongside the family's: a school's sports schedule,
 * a work calendar, or Cozi while moving over. They're read-only here and
 * refresh hourly.
 */
class CalendarSubscriptionController extends ApiController
{
    public function index(): AnonymousResourceCollection
    {
        return CalendarSubscriptionResource::collection(
            CalendarSubscription::query()->with('member')->withCount('events')->orderBy('name')->get(),
        );
    }

    /** Checks the link by syncing it right away; a link that doesn't work isn't saved. */
    public function store(Request $request, CalendarSync $sync, SafeFetcher $fetcher): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'url' => ['required', 'string', 'max:2048'],
            'member_id' => ['nullable', 'integer', $this->memberRule()],
            'color' => ['nullable', 'string', 'max:20'],
        ]);

        $this->ensureCanManage($data['member_id'] ?? null);

        $url = SafeFetcher::normalize($data['url']);

        try {
            $ics = $fetcher->get($url);

            [$subscription, $result] = DB::transaction(function () use ($data, $url, $sync, $ics) {
                $subscription = CalendarSubscription::create([
                    'name' => $data['name'],
                    'url' => $url,
                    'membership_id' => $data['member_id'] ?? null,
                    'color' => $data['color'] ?? null,
                ]);

                return [$subscription, $sync->syncFrom($subscription, $ics)];
            });
        } catch (CalendarSyncFailed $e) {
            throw ValidationException::withMessages(['url' => $e->getMessage()]);
        }

        $resource = new CalendarSubscriptionResource($subscription->fresh()->load('member')->loadCount('events'));

        return response()->json($resource->resolve($request) + ['synced' => $result], 201);
    }

    public function update(Request $request, CalendarSubscription $calendarSubscription): CalendarSubscriptionResource
    {
        $this->ensureCanManage($calendarSubscription->membership_id);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'member_id' => ['sometimes', 'nullable', 'integer', $this->memberRule()],
            'color' => ['sometimes', 'nullable', 'string', 'max:20'],
        ]);

        if (array_key_exists('member_id', $data)) {
            $this->ensureCanManage($data['member_id']);
            $data['membership_id'] = $data['member_id'];
            unset($data['member_id']);
        }

        $calendarSubscription->update($data);

        return new CalendarSubscriptionResource($calendarSubscription->load('member')->loadCount('events'));
    }

    /** "Refresh now." */
    public function sync(CalendarSubscription $calendarSubscription, CalendarSync $sync): JsonResponse
    {
        try {
            $result = $sync->sync($calendarSubscription);
        } catch (CalendarSyncFailed $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['synced' => $result]);
    }

    /** Removes the calendar and every event that came from it. */
    public function destroy(CalendarSubscription $calendarSubscription): JsonResponse
    {
        $this->ensureCanManage($calendarSubscription->membership_id);

        $calendarSubscription->delete();

        return response()->json(null, 204);
    }

    private function ensureCanManage(?int $memberId): void
    {
        abort_unless(
            $this->member()->canManage() || $memberId === $this->member()->id,
            403,
            'Only a parent can change that calendar.',
        );
    }

    private function memberRule(): Exists
    {
        return Rule::exists('memberships', 'id')->where('household_id', $this->household()->id);
    }
}
