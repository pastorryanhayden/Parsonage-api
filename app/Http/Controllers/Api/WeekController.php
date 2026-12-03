<?php

namespace App\Http\Controllers\Api;

use App\Services\Calendar\WeekView;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WeekController extends ApiController
{
    /** The home screen: each day's events and dinner together. ?start=2026-12-06&days=7&member_id=3 */
    public function __invoke(Request $request, WeekView $week): JsonResponse
    {
        $data = $request->validate([
            'start' => ['nullable', 'date_format:Y-m-d'],
            'days' => ['nullable', 'integer', 'min:1', 'max:42'],
            'member_id' => ['nullable', 'integer', Rule::exists('memberships', 'id')->where('household_id', $this->household()->id)],
        ]);

        $start = isset($data['start']) ? CarbonImmutable::parse($data['start']) : $week->today();

        return response()->json($week->days($start, $data['days'] ?? 7, $data['member_id'] ?? null));
    }
}
