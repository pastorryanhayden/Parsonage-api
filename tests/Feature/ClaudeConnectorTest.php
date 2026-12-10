<?php

namespace Tests\Feature;

use App\Models\AssistantLink;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ClaudeConnectorTest extends TestCase
{
    private string $url;

    private int $rpc = 0;

    private function connect(): void
    {
        $this->url = parse_url($this->postJson('/api/assistant-links', ['kind' => 'claude'])
            ->assertCreated()
            ->assertJsonPath('name', 'Claude')
            ->assertJsonPath('acts_as', 'Ryan')
            ->json('url'), PHP_URL_PATH);

        $this->app['auth']->forgetGuards();
    }

    private function mcp(string $method, array $params = []): TestResponse
    {
        return $this->postJson($this->url, ['jsonrpc' => '2.0', 'id' => ++$this->rpc, 'method' => $method, 'params' => $params], [
            'Accept' => 'application/json, text/event-stream',
        ]);
    }

    /** @return array<string, mixed> */
    private function useTool(string $tool, array $arguments = []): array
    {
        $response = $this->mcp('tools/call', ['name' => $tool, 'arguments' => $arguments])->assertOk();

        $this->assertFalse((bool) $response->json('result.isError'), (string) $response->json('result.content.0.text'));

        return json_decode($response->json('result.content.0.text'), true) ?? ['text' => $response->json('result.content.0.text')];
    }

    public function test_claude_sees_the_tools_through_a_private_link(): void
    {
        $this->startFamily();
        $this->connect();

        $this->mcp('initialize', [
            'protocolVersion' => '2025-06-18',
            'capabilities' => (object) [],
            'clientInfo' => ['name' => 'claude-ai', 'version' => '1.0'],
        ])->assertOk()->assertJsonPath('result.serverInfo.name', 'Parsonage');

        $tools = collect($this->mcp('tools/list')->assertOk()->json('result.tools'))->pluck('name');

        $this->assertEqualsCanonicalizing([
            'get-week', 'get-grocery-list', 'add-to-grocery-list', 'remove-from-grocery-list',
            'find-recipes', 'plan-dinner', 'build-grocery-list', 'add-event', 'delete-event',
        ], $tools->all());
    }

    public function test_claude_can_add_to_and_read_the_list(): void
    {
        [, $household] = $this->startFamily();
        $this->connect();

        $added = $this->useTool('add-to-grocery-list', ['items' => ['milk', 'paper towels']]);
        $this->assertSame(['milk', 'paper towels'], $added['added']);

        $again = $this->useTool('add-to-grocery-list', ['items' => ['Milk']]);
        $this->assertSame(['milk'], $again['already_on_list']);

        $list = $this->useTool('get-grocery-list');
        $this->assertSame(['milk', 'paper towels'], $list['needed']);

        $removed = $this->useTool('remove-from-grocery-list', ['items' => ['paper towels', 'kale']]);
        $this->assertSame(['paper towels'], $removed['removed']);
        $this->assertSame(['kale'], $removed['not_on_list']);

        // Claude's additions are marked as Claude's, by the parent who made the link.
        Sanctum::actingAs(User::query()->where('name', 'Ryan')->first());
        $this->getJson('/api/lists/'.$this->groceriesListId())
            ->assertJsonPath('items.0.source', 'claude')
            ->assertJsonPath('items.0.added_by', 'Ryan');
    }

    public function test_claude_can_plan_dinners_and_build_the_list(): void
    {
        $this->startFamily();
        $this->postJson('/api/recipes', [
            'name' => 'Tacos', 'servings' => 4,
            'ingredients' => [['name' => 'Ground beef', 'qty' => 1, 'unit' => 'lb']],
        ])->assertCreated();
        $this->connect();

        $this->assertSame(['Tacos'], array_column($this->useTool('find-recipes', ['search' => 'taco']), 'name'));

        $this->assertStringContainsString('from the recipe box', $this->useTool('plan-dinner', ['date' => '2026-12-07', 'meal' => 'tacos'])['text']);
        $this->assertStringContainsString("isn't in the recipe box", $this->useTool('plan-dinner', ['date' => '2026-12-08', 'meal' => 'At church'])['text']);

        $built = $this->useTool('build-grocery-list', ['start' => '2026-12-06']);
        $this->assertSame(1, $built['added']);

        $week = $this->useTool('get-week', ['start' => '2026-12-06']);
        $this->assertSame('Tacos', $week['days'][1]['dinner']);
        $this->assertSame('At church', $week['days'][2]['dinner']);

        // Eating out: Build my list skips it, and the week says so.
        $this->assertStringContainsString('eating out (Christmas party)', $this->useTool('plan-dinner', ['date' => '2026-12-07', 'out' => true, 'meal' => 'Christmas party'])['text']);
        $this->assertSame(0, $this->useTool('build-grocery-list', ['start' => '2026-12-06'])['added']);
        $this->assertSame('eating out: Christmas party', $this->useTool('get-week', ['start' => '2026-12-06'])['days'][1]['dinner']);

        // Planning a meal again puts the night back to normal.
        $this->useTool('plan-dinner', ['date' => '2026-12-07', 'meal' => 'tacos']);
        $this->assertSame('Tacos', $this->useTool('get-week', ['start' => '2026-12-06'])['days'][1]['dinner']);
    }

    public function test_claude_can_add_events_for_family_members(): void
    {
        $this->startFamily();
        $this->postJson('/api/members', ['name' => 'Molly', 'role' => 'kid'])->assertCreated();
        $this->connect();

        $event = $this->useTool('add-event', ['title' => 'Basketball', 'starts_at' => '2026-12-04 18:00', 'people' => ['molly'], 'repeat' => 'FREQ=WEEKLY']);
        $this->assertSame('Friday, December 4, 2026 at 6:00 PM', $event['when']);
        $this->assertSame('FREQ=WEEKLY', $event['repeats']);

        $week = $this->useTool('get-week', ['start' => '2026-12-04', 'days' => 8, 'person' => 'Molly']);
        $this->assertSame('6:00 PM', $week['days'][0]['events'][0]['time']);
        $this->assertSame('Molly', $week['days'][0]['events'][0]['for']);
        $this->assertSame('Basketball', $week['days'][7]['events'][0]['title']);

        $wrong = $this->mcp('tools/call', ['name' => 'add-event', 'arguments' => ['title' => 'X', 'starts_at' => '2026-12-04 18:00', 'people' => ['Bob']]]);
        $this->assertTrue($wrong->json('result.isError'));
        $this->assertStringContainsString('The family is: Ryan, Molly', $wrong->json('result.content.0.text'));
    }

    public function test_claude_can_delete_an_event_and_must_say_which_repeats(): void
    {
        $this->startFamily();
        $this->connect();

        $once = $this->useTool('add-event', ['title' => 'Dentist', 'starts_at' => '2026-12-08 09:00'])['event_id'];
        $piano = $this->useTool('add-event', ['title' => 'Piano', 'starts_at' => '2026-12-01 16:00', 'repeat' => 'FREQ=WEEKLY;BYDAY=TU'])['event_id'];

        $week = $this->useTool('get-week', ['start' => '2026-12-08', 'days' => 1]);
        $piano8 = collect($week['days'][0]['events'])->firstWhere('title', 'Piano');
        $this->assertSame($piano, $piano8['event_id']);
        $this->assertTrue($piano8['repeats']);

        $this->assertSame(['deleted' => 'Dentist'], $this->useTool('delete-event', ['event_id' => $once]));

        // A repeating event needs to know how much to take off.
        $unclear = $this->mcp('tools/call', ['name' => 'delete-event', 'arguments' => ['event_id' => $piano]]);
        $this->assertTrue($unclear->json('result.isError'));
        $this->assertStringContainsString('repeats', $unclear->json('result.content.0.text'));

        $this->useTool('delete-event', ['event_id' => $piano, 'scope' => 'one', 'date' => '2026-12-08']);
        $this->useTool('delete-event', ['event_id' => $piano, 'scope' => 'following', 'date' => '2026-12-22']);

        $december = collect($this->useTool('get-week', ['start' => '2026-12-01', 'days' => 31])['days'])
            ->filter(fn ($day) => collect($day['events'])->contains('title', 'Piano'))
            ->pluck('date')->values()->all();
        $this->assertSame(['2026-12-01', '2026-12-15'], $december);

        $this->assertSame(['deleted' => 'Piano'], $this->useTool('delete-event', ['event_id' => $piano, 'scope' => 'all']));

        $missing = $this->mcp('tools/call', ['name' => 'delete-event', 'arguments' => ['event_id' => $piano, 'scope' => 'all']]);
        $this->assertTrue($missing->json('result.isError'));
    }

    public function test_a_revoked_or_unknown_link_is_refused(): void
    {
        $this->startFamily();
        $id = $this->postJson('/api/assistant-links', ['kind' => 'claude'])->json('id');
        $this->connect();
        $this->mcp('tools/list')->assertOk();

        Sanctum::actingAs(User::query()->where('name', 'Ryan')->first());
        $this->getJson('/api/assistant-links')->assertJsonCount(2);
        $this->deleteJson("/api/assistant-links/{$id}")->assertNoContent();
        $this->getJson('/api/assistant-links')->assertJsonCount(1);

        $this->post('/mcp/'.str_repeat('x', 48), [])->assertNotFound();

        // The other family's data never leaks through one family's link.
        $this->startFamily('Someone', 'The Others');
        $this->postJson('/api/lists/'.$this->groceriesListId().'/items', ['name' => 'Their secret item'])->assertCreated();
        $this->app['auth']->forgetGuards();
        $this->assertSame([], $this->useTool('get-grocery-list')['needed']);
    }

    public function test_only_a_parent_can_make_a_link(): void
    {
        [, $household] = $this->startFamily();
        $teen = User::factory()->create();
        Membership::create(['household_id' => $household->id, 'user_id' => $teen->id, 'name' => 'Ava', 'role' => 'teen']);
        Sanctum::actingAs($teen);

        $this->postJson('/api/assistant-links', ['kind' => 'claude'])->assertForbidden();
        $this->assertSame(0, AssistantLink::withoutGlobalScopes()->count());
    }
}
