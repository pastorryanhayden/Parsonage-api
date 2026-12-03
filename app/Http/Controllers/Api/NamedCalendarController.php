<?php

namespace App\Http\Controllers\Api;

use App\Models\Event;
use App\Models\NamedCalendar;
use App\Services\Calendar\Sync\CalendarSync;
use App\Services\Calendar\Sync\CalendarSyncFailed;
use App\Services\Calendar\Sync\SafeFetcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class NamedCalendarController extends ApiController
{
    public function index(): JsonResponse
    {
        return response()->json(NamedCalendar::query()->orderBy('name')->get(['id', 'name']));
    }

    public function store(Request $request): JsonResponse
    {
        $this->requireManager();
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);

        $calendar = NamedCalendar::firstOrCreate($data);

        return response()->json($calendar->only('id', 'name'), $calendar->wasRecentlyCreated ? 201 : 200);
    }

    public function import(Request $request, CalendarSync $parser, SafeFetcher $fetcher): JsonResponse
    {
        $this->requireManager();
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'ics' => ['required_without:url', 'prohibits:url', 'nullable', 'string', 'max:'.SafeFetcher::MAX_BYTES],
            'url' => ['required_without:ics', 'prohibits:ics', 'nullable', 'string', 'max:4096'],
        ]);

        try {
            $sources = isset($data['url']) ? $this->sourceUrls($data['url']) : [];
            $imports = [];
            foreach ($sources ?: [null] as $source) {
                $imports[] = $parser->parse(
                    $source === null ? $data['ics'] : $fetcher->get($source),
                    $this->household()->timezone ?: 'America/Chicago',
                );
            }
        } catch (CalendarSyncFailed $error) {
            throw ValidationException::withMessages(['calendar' => $error->getMessage()]);
        }

        if (count($imports) > 1 && isset($data['name'])) {
            throw ValidationException::withMessages(['name' => 'Leave the name blank to import multiple Google calendars under their original names.']);
        }

        $results = DB::transaction(function () use ($data, $imports) {
            $results = [];
            $names = [];
            foreach ($imports as $index => $import) {
                $name = $data['name'] ?? (Str::limit($import['name'], 120, '') ?: 'Imported calendar');
                if (isset($names[$name])) {
                    $name = Str::limit($name, 110, '').' ('.($index + 1).')';
                }
                $names[$name] = true;
                $calendar = NamedCalendar::firstOrCreate(['name' => $name]);
                $calendar = NamedCalendar::query()->lockForUpdate()->findOrFail($calendar->id);
                $added = 0;
                foreach ($import['rows'] as $key => $row) {
                    $event = Event::firstOrCreate(
                        ['named_calendar_id' => $calendar->id, 'external_uid' => $key],
                        [
                            'title' => $row['title'],
                            'starts_at' => $row['starts_at'],
                            'ends_at' => $row['ends_at'],
                            'all_day' => $row['all_day'],
                            'rrule' => $row['rrule'],
                            'exdates' => $row['exdates'] ?: null,
                            'location' => $row['location'],
                            'notes' => $row['notes'],
                            'source' => 'import',
                        ],
                    );
                    $added += (int) $event->wasRecentlyCreated;
                }
                $results[] = [...$calendar->only('id', 'name'), 'added' => $added, 'existing' => count($import['rows']) - $added];
            }

            return $results;
        });

        return response()->json($results);
    }

    private function sourceUrls(string $url): array
    {
        $url = SafeFetcher::normalize(str_replace('\\&', '&', $url));
        if (parse_url($url, PHP_URL_HOST) !== 'calendar.google.com' || ! str_starts_with(parse_url($url, PHP_URL_PATH) ?? '', '/calendar/u/')) {
            return [$url];
        }

        preg_match_all('/(?:^|&)cid=([^&]+)/', parse_url($url, PHP_URL_QUERY) ?? '', $matches);
        $ids = array_unique(array_map('urldecode', $matches[1]));
        if ($ids === [] || count($ids) > 5) {
            throw new CalendarSyncFailed('Use an iCal link or a Google Calendar link with up to five calendar IDs.');
        }

        return array_map(
            fn ($id) => 'https://calendar.google.com/calendar/ical/'.rawurlencode($id).'/public/basic.ics',
            array_values($ids),
        );
    }
}
