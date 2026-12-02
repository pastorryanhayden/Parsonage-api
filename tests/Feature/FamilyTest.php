<?php

namespace Tests\Feature;

use App\Models\Invitation;
use App\Models\User;
use App\Services\HouseholdSetup;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FamilyTest extends TestCase
{
    public function test_someone_with_no_family_is_asked_to_start_or_join_one(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/household')->assertStatus(409);
    }

    public function test_starting_a_family_sets_up_stores_sections_and_a_groceries_list(): void
    {
        Sanctum::actingAs(User::factory()->create(['name' => 'Ryan']));

        $response = $this->postJson('/api/households', ['name' => 'The Haydens'])->assertCreated();

        $response->assertJsonPath('membership.role', 'owner')
            ->assertJsonPath('household.stores.0.name', 'Walmart')
            ->assertJsonPath('household.stores.0.walk_from', 'back')
            ->assertJsonPath('household.stores.1.name', 'Aldi')
            ->assertJsonPath('household.stores.1.walk_from', 'front')
            ->assertJsonCount(count(HouseholdSetup::DEFAULT_SECTIONS), 'household.sections');

        $this->getJson('/api/lists')->assertOk()->assertJsonPath('0.name', 'Groceries');
        $this->getJson('/api/me')->assertJsonPath('memberships.0.household.name', 'The Haydens');
    }

    public function test_a_family_can_bring_its_own_stores_and_sections(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/households', [
            'name' => 'The Smiths',
            'stores' => [['name' => 'Kroger', 'walk_from' => 'front']],
            'sections' => ['Produce', 'Dairy'],
        ])->assertCreated()
            ->assertJsonCount(1, 'household.stores')
            ->assertJsonCount(2, 'household.sections');
    }

    public function test_amanda_joins_with_an_invite_code(): void
    {
        [$ryan] = $this->startFamily();

        $code = $this->postJson('/api/invitations', ['role' => 'adult'])->assertCreated()->json('code');

        $amanda = User::factory()->create(['name' => 'Amanda']);
        Sanctum::actingAs($amanda);

        $this->postJson("/api/invitations/{$code}/accept")
            ->assertCreated()
            ->assertJsonPath('household.name', 'The Haydens')
            ->assertJsonPath('membership.role', 'adult');

        $this->getJson('/api/members')->assertOk()->assertJsonCount(2);

        // A code works once.
        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/invitations/{$code}/accept")->assertNotFound();
    }

    public function test_expired_codes_and_repeat_joins_are_refused(): void
    {
        [$ryan] = $this->startFamily();
        $code = $this->postJson('/api/invitations')->json('code');

        $this->postJson("/api/invitations/{$code}/accept")->assertStatus(409);

        Invitation::withoutGlobalScopes()->where('code', $code)->update(['expires_at' => now()->subDay()]);
        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/invitations/{$code}/accept")->assertNotFound();
    }

    public function test_kids_without_a_login_get_a_profile_and_a_color(): void
    {
        $this->startFamily();

        $this->postJson('/api/members', ['name' => 'Darci'])
            ->assertCreated()
            ->assertJsonPath('role', 'kid')
            ->assertJsonPath('has_login', false)
            ->assertJsonPath('color', fn ($color) => is_string($color) && str_starts_with($color, '#'));
    }

    public function test_a_teen_cannot_manage_the_family(): void
    {
        $this->startFamily();
        $code = $this->postJson('/api/invitations', ['role' => 'teen'])->json('code');

        Sanctum::actingAs(User::factory()->create(['name' => 'Molly']));
        $this->postJson("/api/invitations/{$code}/accept")->assertCreated();

        $this->postJson('/api/members', ['name' => 'Someone'])->assertForbidden();
        $this->postJson('/api/invitations')->assertForbidden();
        // But she can use the lists.
        $this->postJson('/api/lists/'.$this->groceriesListId().'/items', ['name' => 'Gatorade'])->assertCreated();
    }

    public function test_one_family_never_sees_another_familys_data(): void
    {
        [, $haydens] = $this->startFamily();
        $haydenList = $this->groceriesListId();
        $haydenWalmart = $this->store($haydens, 'Walmart');
        $this->postJson("/api/lists/{$haydenList}/items", ['name' => 'Milk'])->assertCreated();

        $this->startFamily('Pat', 'The Neighbors');

        $this->getJson("/api/lists/{$haydenList}")->assertNotFound();
        $this->postJson("/api/lists/{$haydenList}/items", ['name' => 'Eggs'])->assertNotFound();
        $this->getJson("/api/stores/{$haydenWalmart->id}/run")->assertNotFound();
        $this->getJson('/api/grocery-items?search=milk')->assertOk()->assertJsonCount(0);
        $this->getJson('/api/household', ['X-Household-Id' => $haydens->id])->assertForbidden();
    }

    public function test_a_person_in_two_families_picks_one_with_a_header(): void
    {
        [$ryan, $first] = $this->startFamily();
        $second = app(HouseholdSetup::class)->create($ryan, 'Audrey at college')->household;

        $this->getJson('/api/household')->assertJsonPath('name', 'The Haydens');
        $this->getJson('/api/household', ['X-Household-Id' => $second->id])->assertJsonPath('name', 'Audrey at college');
    }
}
