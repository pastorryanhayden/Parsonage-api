<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\IcalFeedResource;
use App\Models\IcalFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Private .ics links to put the family calendar (or one person's) in Apple,
 * Google or Outlook Calendar. Anyone with the link can read it, so each can
 * be revoked and a new one made.
 */
class CalendarFeedController extends ApiController
{
    public function index(): AnonymousResourceCollection
    {
        $feeds = IcalFeed::query()
            ->whereNull('revoked_at')
            ->when(! $this->member()->canManage(), fn ($q) => $q->where('membership_id', $this->member()->id))
            ->with(['member', 'namedCalendar'])
            ->orderBy('id')
            ->get();

        return IcalFeedResource::collection($feeds);
    }

    /** { "member_id": 3 } for one person's calendar, or nothing for the whole family. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'member_id' => ['nullable', 'integer', Rule::exists('memberships', 'id')->where('household_id', $this->household()->id)],
            'include_meals' => ['nullable', 'boolean'],
            'named_calendar_id' => ['nullable', 'integer', 'prohibits:member_id', Rule::exists('named_calendars', 'id')->where('household_id', $this->household()->id)],
        ]);

        $memberId = $data['member_id'] ?? null;
        $this->ensureCanManage($memberId);

        $feed = IcalFeed::create([
            'membership_id' => $memberId,
            'named_calendar_id' => $data['named_calendar_id'] ?? null,
            'token' => Str::random(48),
            'include_meals' => empty($data['named_calendar_id']) && ($data['include_meals'] ?? true),
        ]);

        return (new IcalFeedResource($feed->load(['member', 'namedCalendar'])))->response()->setStatusCode(201);
    }

    /** Turns the link off for good. Calendars subscribed to it stop updating. */
    public function destroy(IcalFeed $calendarFeed): JsonResponse
    {
        $this->ensureCanManage($calendarFeed->membership_id);

        $calendarFeed->update(['revoked_at' => now()]);

        return response()->json(null, 204);
    }

    /** Your own link is yours; the family's link and other people's are a parent's. */
    private function ensureCanManage(?int $memberId): void
    {
        abort_unless(
            $this->member()->canManage() || $memberId === $this->member()->id,
            403,
            'Only a parent can manage that calendar link.',
        );
    }
}
