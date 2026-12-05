<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\JournalEntryResource;
use App\Models\JournalEntry;
use App\Models\JournalPhoto;
use App\Services\Journal\PhotoStore;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The family journal. Everyone in the family reads and writes it; the person
 * who wrote an entry, or a parent, can change or delete it.
 */
class JournalController extends ApiController
{
    public function __construct(private PhotoStore $photos) {}

    /**
     * Newest first, 20 at a time: ?before=<entry id> for the next page.
     * Entries are ordered by their date, then by when they were written.
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'before' => ['nullable', 'integer'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $limit = $data['limit'] ?? 20;

        $query = JournalEntry::query()->with(['photos', 'author'])
            ->orderByDesc('entry_date')->orderByDesc('id');

        if (isset($data['before'])) {
            $after = JournalEntry::query()->findOrFail($data['before']);
            $date = $after->entry_date->toDateString();
            $query->where(fn ($q) => $q->where('entry_date', '<', $date)
                ->orWhere(fn ($q) => $q->where('entry_date', $date)->where('id', '<', $after->id)));
        }

        $entries = $query->limit($limit + 1)->get();
        $more = $entries->count() > $limit;
        $entries = $entries->take($limit);

        return response()->json([
            'entries' => JournalEntryResource::collection($entries),
            'next_before' => $more ? $entries->last()->id : null,
        ]);
    }

    public function show(JournalEntry $journalEntry): JournalEntryResource
    {
        return new JournalEntryResource($journalEntry->load(['photos', 'author']));
    }

    /**
     * Multipart: body (optional), entry_date (defaults to today in the
     * family's time zone) and photos[] (up to 20). Words, photos or both.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:20000'],
            'entry_date' => ['nullable', 'date_format:Y-m-d'],
            'photos' => ['nullable', 'array', 'max:'.JournalEntry::MAX_PHOTOS],
            'photos.*' => $this->photoRule(),
        ]);

        $body = trim((string) ($data['body'] ?? ''));
        $files = $request->file('photos', []);

        if ($body === '' && $files === []) {
            throw ValidationException::withMessages(['body' => 'Write something or add a photo.']);
        }

        $member = $this->member();
        $tz = $this->household()->timezone ?: 'America/Chicago';

        $entry = DB::transaction(function () use ($member, $body, $data, $tz, $files) {
            $entry = JournalEntry::create([
                'user_id' => $member->user_id,
                'membership_id' => $member->id,
                'author_name' => $member->name,
                'entry_date' => $data['entry_date'] ?? CarbonImmutable::now($tz)->toDateString(),
                'body' => $body === '' ? null : $body,
            ]);

            $this->addAll($entry, $files, 0);

            return $entry;
        });

        return (new JournalEntryResource($entry->load(['photos', 'author'])))->response()->setStatusCode(201);
    }

    /** Change the words or the date. Photos are added and removed on their own. */
    public function update(Request $request, JournalEntry $journalEntry): JournalEntryResource
    {
        $this->requireAuthorOrParent($journalEntry);

        $data = $request->validate([
            'body' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'entry_date' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        if (array_key_exists('body', $data)) {
            $data['body'] = trim((string) $data['body']) ?: null;
            if ($data['body'] === null && ! $journalEntry->photos()->exists()) {
                throw ValidationException::withMessages(['body' => 'An entry with no photos needs some words.']);
            }
        }

        $journalEntry->update($data);

        return new JournalEntryResource($journalEntry->load(['photos', 'author']));
    }

    public function destroy(JournalEntry $journalEntry): JsonResponse
    {
        $this->requireAuthorOrParent($journalEntry);

        DB::transaction(function () use ($journalEntry) {
            $journalEntry->photos->each(fn (JournalPhoto $photo) => $this->photos->delete($photo));
            $journalEntry->delete();
        });

        return response()->json(null, 204);
    }

    /** Multipart photos[]: add more photos to an entry. */
    public function addPhotos(Request $request, JournalEntry $journalEntry): JournalEntryResource
    {
        $this->requireAuthorOrParent($journalEntry);

        $room = JournalEntry::MAX_PHOTOS - $journalEntry->photos()->count();

        $request->validate([
            'photos' => ['required', 'array', 'min:1', 'max:'.max(0, $room)],
            'photos.*' => $this->photoRule(),
        ], ['photos.max' => 'An entry can have up to '.JournalEntry::MAX_PHOTOS.' photos.']);

        $sort = (int) $journalEntry->photos()->max('sort');

        DB::transaction(fn () => $this->addAll($journalEntry, $request->file('photos'), $sort));

        return new JournalEntryResource($journalEntry->load(['photos', 'author']));
    }

    public function destroyPhoto(JournalPhoto $journalPhoto): JsonResponse
    {
        $entry = $journalPhoto->entry;
        $this->requireAuthorOrParent($entry);

        if ($entry->body === null && $entry->photos()->count() === 1) {
            throw ValidationException::withMessages(['photo' => 'This is the entry’s only photo. Delete the entry instead, or add some words first.']);
        }

        $this->photos->delete($journalPhoto);

        return response()->json(null, 204);
    }

    /**
     * The photo itself, by the signed link in an entry (no token needed, so
     * it works in an image tag). The link names the photo and size, so it
     * can't be changed to reach another family's photo.
     */
    public function photo(JournalPhoto $photo, string $size): StreamedResponse
    {
        $path = $size === 'thumb' ? $photo->thumb_path : $photo->path;
        abort_unless($this->photos->disk()->exists($path), 404);

        return $this->photos->disk()->response($path, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Saves each photo; if one can't be read, removes the files already
     * written so the rolled-back entry leaves nothing behind.
     *
     * @param  array<int, \Illuminate\Http\UploadedFile>  $files
     */
    private function addAll(JournalEntry $entry, array $files, int $sort): void
    {
        $added = [];

        try {
            foreach (array_values($files) as $i => $file) {
                $added[] = $this->photos->add($entry, $file, $sort + $i + 1);
            }
        } catch (\Throwable $failure) {
            foreach ($added as $photo) {
                $this->photos->disk()->delete([$photo->path, $photo->thumb_path]);
            }

            throw $failure;
        }
    }

    private function photoRule(): array
    {
        return [File::types(['jpg', 'jpeg', 'png', 'webp'])->max(25 * 1024)];
    }

    private function requireAuthorOrParent(JournalEntry $entry): void
    {
        abort_unless($entry->canBeChangedBy($this->member()), 403, 'Only the person who wrote this, or a parent, can change it.');
    }
}
