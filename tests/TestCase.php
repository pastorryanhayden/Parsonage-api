<?php

namespace Tests;

use App\Models\Household;
use App\Models\Membership;
use App\Models\Store;
use App\Models\User;
use App\Services\HouseholdSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /**
     * A signed-in owner with a fresh family (Walmart, Aldi, default sections, Groceries list).
     *
     * @return array{0: User, 1: Household, 2: Membership}
     */
    protected function startFamily(string $owner = 'Ryan', string $family = 'The Haydens'): array
    {
        $user = User::factory()->create(['name' => $owner]);
        $membership = app(HouseholdSetup::class)->create($user, $family);

        Sanctum::actingAs($user);

        return [$user, $membership->household, $membership];
    }

    protected function store(Household $household, string $name): Store
    {
        return Store::withoutGlobalScopes()->where('household_id', $household->id)->where('name', $name)->firstOrFail();
    }

    protected function groceriesListId(): int
    {
        return $this->getJson('/api/lists')->assertOk()->json('0.id');
    }
}
