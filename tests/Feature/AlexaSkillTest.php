<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Alexa\RequestVerifier;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AlexaSkillTest extends TestCase
{
    private string $url;

    protected function setUp(): void
    {
        parent::setUp();

        // Amazon's signature check has its own test; here every request counts as Alexa's.
        $this->app->bind(RequestVerifier::class, fn () => new class implements RequestVerifier
        {
            public function verify(Request $request): void {}
        });

        $this->travelTo('2026-12-04 15:00:00'); // Friday, 9 AM in Chicago
    }

    private function connect(): void
    {
        $this->url = parse_url($this->postJson('/api/assistant-links', ['kind' => 'alexa'])
            ->assertCreated()
            ->assertJsonPath('name', 'Alexa')
            ->json('url'), PHP_URL_PATH);

        $this->assertStringStartsWith('/api/alexa/', $this->url);
        $this->app['auth']->forgetGuards();
    }

    /** @param  array<string, string>  $slots */
    private function intent(string $name, array $slots = []): TestResponse
    {
        return $this->alexa([
            'type' => 'IntentRequest',
            'intent' => ['name' => $name, 'slots' => collect($slots)->map(fn ($value, $slot) => ['name' => $slot, 'value' => $value])->all()],
        ]);
    }

    private function alexa(array $request): TestResponse
    {
        return $this->postJson($this->url, [
            'version' => '1.0',
            'request' => $request + ['requestId' => 'r1', 'timestamp' => now()->toIso8601ZuluString(), 'locale' => 'en-US'],
        ])->assertOk()->assertJsonPath('version', '1.0');
    }

    private function says(TestResponse $response): string
    {
        return (string) $response->json('response.outputSpeech.text');
    }

    public function test_adding_items_by_voice(): void
    {
        $this->startFamily();
        $this->connect();

        $this->assertSame('Added milk, eggs and bread.', $this->says($this->intent('AddItemIntent', ['item' => 'milk, eggs and bread'])));
        $this->assertSame('Added paper towels. Milk was already on the list.', $this->says($this->intent('AddItemIntent', ['item' => 'paper towels and milk'])));

        Sanctum::actingAs(User::query()->where('name', 'Ryan')->first());
        $this->getJson('/api/lists/'.$this->groceriesListId())
            ->assertJsonCount(4, 'items')
            ->assertJsonPath('items.0.source', 'alexa')
            ->assertJsonPath('items.0.added_by', 'Ryan');
    }

    public function test_reading_the_list_by_store(): void
    {
        [, $household] = $this->startFamily();
        $this->postJson('/api/lists/'.$this->groceriesListId().'/items', ['name' => 'Bananas', 'store_id' => $this->store($household, 'Aldi')->id])->assertCreated();
        $this->postJson('/api/lists/'.$this->groceriesListId().'/items', ['name' => 'Dog food', 'store_id' => $this->store($household, 'Walmart')->id])->assertCreated();
        $this->postJson('/api/lists/'.$this->groceriesListId().'/items', ['name' => 'Tape'])->assertCreated();
        $this->connect();

        $this->assertSame('3 things on the list. At Aldi: Bananas. At Walmart: Dog food. From either store: Tape.', $this->says($this->intent('ReadListIntent')));
        $this->assertSame('2 things on the list. At Walmart: Dog food. From either store: Tape.', $this->says($this->intent('ReadListIntent', ['store' => 'walmart'])));
        $this->assertSame("I don't know a store called Target. Your stores are Walmart and Aldi.", $this->says($this->intent('ReadListIntent', ['store' => 'Target'])));
    }

    public function test_an_empty_list(): void
    {
        $this->startFamily();
        $this->connect();

        $this->assertSame('The list is empty.', $this->says($this->intent('ReadListIntent')));
    }

    public function test_whats_for_dinner(): void
    {
        $this->startFamily();
        $this->putJson('/api/meal-plan/2026-12-04', ['text' => 'Pizza night'])->assertCreated();
        $this->putJson('/api/meal-plan/2026-12-07', ['text' => 'Tacos'])->assertCreated();
        $this->connect();

        $this->assertSame('Dinner today is Pizza night.', $this->says($this->intent('WhatsForDinnerIntent')));
        $this->assertSame('Nothing is planned for dinner tomorrow.', $this->says($this->intent('WhatsForDinnerIntent', ['date' => '2026-12-05'])));
        $this->assertSame('Dinner on Monday, December 7 is Tacos.', $this->says($this->intent('WhatsForDinnerIntent', ['date' => '2026-12-07'])));
        $this->assertSame('Dinners that week: Monday, Tacos.', $this->says($this->intent('WhatsForDinnerIntent', ['date' => '2026-W50'])));

        $this->putJson('/api/meal-plan/2026-12-04', ['kind' => 'out', 'text' => 'Christmas party'])->assertOk();
        $this->assertSame("You're eating out for dinner today: Christmas party.", $this->says($this->intent('WhatsForDinnerIntent')));
    }

    public function test_whats_on_the_calendar(): void
    {
        $this->startFamily();
        $this->postJson('/api/events', ['title' => 'Basketball', 'starts_at' => '2026-12-04 18:00'])->assertCreated();
        $this->postJson('/api/events', ['title' => 'Staff lunch', 'starts_at' => '2026-12-04 11:30'])->assertCreated();
        $this->postJson('/api/events', ['title' => 'Christmas party', 'start_date' => '2026-12-05'])->assertCreated();
        $this->connect();

        $this->assertSame('Today: Staff lunch at 11:30 AM and Basketball at 6 PM.', $this->says($this->intent('CalendarIntent')));
        $this->assertSame('On the calendar this weekend. Saturday: Christmas party.', $this->says($this->intent('CalendarIntent', ['date' => '2026-W49-WE'])));
        $this->assertSame('Nothing is on the calendar on Wednesday, December 9.', $this->says($this->intent('CalendarIntent', ['date' => '2026-12-09'])));
    }

    public function test_opening_help_and_stopping(): void
    {
        $this->startFamily();
        $this->connect();

        $open = $this->alexa(['type' => 'LaunchRequest']);
        $this->assertFalse($open->json('response.shouldEndSession'));
        $this->assertNotEmpty($open->json('response.reprompt.outputSpeech.text'));

        $this->assertFalse($this->intent('AMAZON.HelpIntent')->json('response.shouldEndSession'));
        $this->assertSame('Okay.', $this->says($this->intent('AMAZON.StopIntent')));
        $this->assertStringStartsWith("Sorry, I didn't catch that.", $this->says($this->intent('AMAZON.FallbackIntent')));
        $this->alexa(['type' => 'SessionEndedRequest', 'reason' => 'USER_INITIATED'])->assertJsonPath('response', []);
    }

    public function test_a_claude_link_does_not_work_for_alexa(): void
    {
        $this->startFamily();
        $token = basename(parse_url($this->postJson('/api/assistant-links', ['kind' => 'claude'])->json('url'), PHP_URL_PATH));
        $this->app['auth']->forgetGuards();

        $this->postJson("/api/alexa/{$token}", ['version' => '1.0', 'request' => ['type' => 'LaunchRequest']])->assertNotFound();
    }
}
