<?php

namespace Tests\Feature;

use App\Models\JournalPhoto;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class JournalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function entry(array $fields = [], array $photos = []): array
    {
        return $this->post('/api/journal', $fields + ['photos' => $photos], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json();
    }

    /** Signs Molly in as a teen in the family the current user started. */
    private function mollyJoins(): User
    {
        $code = $this->postJson('/api/invitations', ['role' => 'teen'])->json('code');
        $molly = User::factory()->create(['name' => 'Molly']);
        Sanctum::actingAs($molly);
        $this->postJson("/api/invitations/{$code}/accept")->assertCreated();

        return $molly;
    }

    public function test_an_entry_keeps_words_and_resized_photos(): void
    {
        [, , $ryan] = $this->startFamily();

        $entry = $this->entry(['body' => 'Snow day! Sledding at Peterson Park.', 'entry_date' => '2026-12-04'], [
            UploadedFile::fake()->image('sled.jpg', 4032, 3024),
            UploadedFile::fake()->image('cocoa.png', 800, 600),
        ]);

        $this->assertSame('Snow day! Sledding at Peterson Park.', $entry['body']);
        $this->assertSame('2026-12-04', $entry['entry_date']);
        $this->assertSame('Ryan', $entry['author']['name']);
        $this->assertSame($ryan->color, $entry['author']['color']);
        $this->assertTrue($entry['can_edit']);
        $this->assertCount(2, $entry['photos']);

        // Big photos shrink to 2048 on the long side; small ones stay as they are.
        $this->assertSame([2048, 1536], [$entry['photos'][0]['width'], $entry['photos'][0]['height']]);
        $this->assertSame([800, 600], [$entry['photos'][1]['width'], $entry['photos'][1]['height']]);

        $photo = JournalPhoto::withoutGlobalScopes()->findOrFail($entry['photos'][0]['id']);
        Storage::disk('local')->assertExists([$photo->path, $photo->thumb_path]);
        [$w, $h] = getimagesizefromstring(Storage::disk('local')->get($photo->thumb_path));
        $this->assertSame([480, 360], [$w, $h]);
        // Photos never show their storage paths.
        $this->assertArrayNotHasKey('path', $entry['photos'][0]);

        $this->getJson('/api/journal')->assertOk()
            ->assertJsonCount(1, 'entries')
            ->assertJsonPath('entries.0.id', $entry['id'])
            ->assertJsonPath('next_before', null);
    }

    public function test_photo_links_work_without_a_token_but_cannot_be_changed(): void
    {
        $this->startFamily();
        $entry = $this->entry(['body' => 'Tree up'], [
            UploadedFile::fake()->image('tree.jpg', 600, 800),
            UploadedFile::fake()->image('star.jpg', 300, 300),
        ]);

        $thumb = $entry['photos'][0]['thumb_url'];
        $this->app['auth']->forgetGuards();

        $this->get($thumb)->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        // Point the same signature at another photo or size: refused.
        $other = $entry['photos'][1]['id'];
        $this->get(str_replace('/journal-photos/'.$entry['photos'][0]['id'].'/', '/journal-photos/'.$other.'/', $thumb))->assertForbidden();
        $this->get(str_replace('/thumb?', '/full?', $thumb))->assertForbidden();
        $this->get('/api/journal-photos/'.$entry['photos'][0]['id'].'/full')->assertForbidden();
    }

    public function test_photo_links_expire(): void
    {
        $this->startFamily();
        $entry = $this->entry([], [UploadedFile::fake()->image('a.jpg', 100, 100)]);

        $this->travel(4)->hours();

        $this->get($entry['photos'][0]['url'])->assertForbidden();
    }

    public function test_an_entry_needs_words_or_a_photo(): void
    {
        $this->startFamily();

        $this->postJson('/api/journal', ['body' => '   '])->assertUnprocessable()->assertJsonValidationErrors('body');
        // Photos alone are fine.
        $this->assertNull($this->entry([], [UploadedFile::fake()->image('a.jpg', 50, 50)])['body']);
    }

    public function test_only_photos_are_accepted(): void
    {
        $this->startFamily();

        $this->post('/api/journal', [
            'body' => 'Notes',
            'photos' => [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')],
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('photos.0');

        $this->post('/api/journal', [
            'body' => 'Too many',
            'photos' => array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg", 10, 10), range(1, 21)),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('photos');
    }

    public function test_the_date_defaults_to_today_in_the_familys_time_zone(): void
    {
        $this->startFamily();
        // 11:30 PM in Mattoon on December 4 is already December 5 in UTC.
        Carbon::setTestNow('2026-12-05 05:30:00');

        $this->assertSame('2026-12-04', $this->entry(['body' => 'Late night'])['entry_date']);
    }

    public function test_everyone_in_the_family_writes_and_only_the_author_or_a_parent_changes_it(): void
    {
        [$ryan] = $this->startFamily();
        $ryans = $this->entry(['body' => 'Dad wrote this']);

        $molly = $this->mollyJoins();
        $mollys = $this->entry(['body' => 'First day driving to school'], [UploadedFile::fake()->image('car.jpg', 200, 100)]);
        $this->assertSame('Molly', $mollys['author']['name']);

        $this->getJson('/api/journal')->assertJsonCount(2, 'entries')
            ->assertJsonPath('entries.0.can_edit', true)
            ->assertJsonPath('entries.1.can_edit', false);

        $this->patchJson("/api/journal/{$mollys['id']}", ['body' => 'First day driving!'])->assertOk()->assertJsonPath('body', 'First day driving!');
        $this->patchJson("/api/journal/{$ryans['id']}", ['body' => 'Molly was here'])->assertForbidden();
        $this->deleteJson("/api/journal/{$ryans['id']}")->assertForbidden();

        // A parent can tidy up anyone's entry, and deleting it removes its photos.
        Sanctum::actingAs($ryan);
        $photo = JournalPhoto::withoutGlobalScopes()->findOrFail($mollys['photos'][0]['id']);
        $this->deleteJson("/api/journal/{$mollys['id']}")->assertNoContent();
        Storage::disk('local')->assertMissing([$photo->path, $photo->thumb_path]);
        $this->getJson('/api/journal')->assertJsonCount(1, 'entries');
    }

    public function test_photos_can_be_added_and_removed(): void
    {
        $this->startFamily();
        $entry = $this->entry([], [UploadedFile::fake()->image('one.jpg', 100, 100)]);

        // The only photo of an entry with no words can't go on its own.
        $this->deleteJson('/api/journal-photos/'.$entry['photos'][0]['id'])->assertUnprocessable();

        $more = $this->post("/api/journal/{$entry['id']}/photos", [
            'photos' => [UploadedFile::fake()->image('two.jpg', 100, 100)],
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonCount(2, 'photos');

        $first = JournalPhoto::withoutGlobalScopes()->findOrFail($entry['photos'][0]['id']);
        $this->deleteJson("/api/journal-photos/{$first->id}")->assertNoContent();
        Storage::disk('local')->assertMissing($first->path);

        $this->getJson("/api/journal/{$entry['id']}")->assertJsonCount(1, 'photos')
            ->assertJsonPath('photos.0.id', $more->json('photos.1.id'));
    }

    public function test_entries_page_newest_first(): void
    {
        $this->startFamily();
        $old = $this->entry(['body' => 'Thanksgiving', 'entry_date' => '2026-11-26']);
        $newer = $this->entry(['body' => 'Tree up', 'entry_date' => '2026-12-01']);
        $sameDay = $this->entry(['body' => 'Cookies', 'entry_date' => '2026-12-01']);

        $page = $this->getJson('/api/journal?limit=2')->assertOk()
            ->assertJsonPath('entries.0.id', $sameDay['id'])
            ->assertJsonPath('entries.1.id', $newer['id'])
            ->assertJsonPath('next_before', $newer['id']);

        $this->getJson('/api/journal?limit=2&before='.$page->json('next_before'))
            ->assertJsonCount(1, 'entries')
            ->assertJsonPath('entries.0.id', $old['id'])
            ->assertJsonPath('next_before', null);
    }

    public function test_one_family_never_sees_another_familys_journal(): void
    {
        $this->startFamily();
        $entry = $this->entry(['body' => 'Private'], [UploadedFile::fake()->image('a.jpg', 50, 50)]);

        $this->startFamily('Pat', 'The Neighbors');

        $this->getJson('/api/journal')->assertOk()->assertJsonCount(0, 'entries');
        $this->getJson("/api/journal/{$entry['id']}")->assertNotFound();
        $this->patchJson("/api/journal/{$entry['id']}", ['body' => 'x'])->assertNotFound();
        $this->deleteJson('/api/journal-photos/'.$entry['photos'][0]['id'])->assertNotFound();
        $this->getJson("/api/journal?before={$entry['id']}")->assertNotFound();
    }
}
