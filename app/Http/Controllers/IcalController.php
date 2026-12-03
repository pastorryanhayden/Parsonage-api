<?php

namespace App\Http\Controllers;

use App\Models\IcalFeed;
use App\Services\Calendar\IcsWriter;
use Illuminate\Http\Response;

/** The public end of a private calendar link. The token is the only key. */
class IcalController extends Controller
{
    public function __invoke(string $token, IcsWriter $writer): Response
    {
        $feed = IcalFeed::withoutGlobalScopes()
            ->where('token', $token)
            ->whereNull('revoked_at')
            ->with(['household', 'member', 'namedCalendar'])
            ->first();

        abort_if(! $feed || ! $feed->household, 404);

        return response($writer->render($feed->household, $feed->member, $feed->include_meals, $feed->namedCalendar), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="parsonage.ics"',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }
}
