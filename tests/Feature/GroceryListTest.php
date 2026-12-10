<?php

namespace Tests\Feature;

use App\Models\Section;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GroceryListTest extends TestCase
{
    private function section(string $name): int
    {
        return Section::withoutGlobalScopes()->where('name', $name)->value('id');
    }

    public function test_every_needed_item_shows_at_every_store(): void
    {
        [, $family] = $this->startFamily();
        $list = $this->groceriesListId();
        $aldi = $this->store($family, 'Aldi');
        $walmart = $this->store($family, 'Walmart');

        // An older app build may still send a store: it's ignored.
        $added = $this->postJson("/api/lists/{$list}/items", ['name' => 'Shredded cheese', 'store_id' => $aldi->id])
            ->assertCreated()
            ->assertJsonPath('store_id', null)
            ->assertJsonPath('added_by', 'Ryan');

        $this->patchJson('/api/grocery-items/'.$added->json('grocery_item.id'), ['section_id' => $this->section('Dairy')])->assertOk();

        foreach ([$aldi, $walmart] as $store) {
            $this->getJson("/api/stores/{$store->id}/run")
                ->assertOk()
                ->assertJsonCount(0, 'either')
                ->assertJsonPath('remaining', 1)
                ->assertJsonPath('sections.0.section.name', 'Dairy')
                ->assertJsonPath('sections.0.items.0.grocery_item.name', 'Shredded cheese');
        }

        // Matched without case, so it isn't added twice.
        $this->postJson("/api/lists/{$list}/items", ['name' => 'shredded CHEESE'])->assertOk()->assertJsonPath('already_on_list', true);
    }

    public function test_checking_off_remembers_which_store_it_was_bought_at(): void
    {
        [, $family] = $this->startFamily();
        $list = $this->groceriesListId();
        $aldi = $this->store($family, 'Aldi');
        $walmart = $this->store($family, 'Walmart');

        $milk = $this->postJson("/api/lists/{$list}/items", ['name' => 'Milk'])->json('id');
        $this->postJson("/api/lists/{$list}/items", ['name' => 'Bread']);

        $this->patchJson("/api/list-items/{$milk}", ['status' => 'in_cart', 'store_id' => $aldi->id])
            ->assertOk()
            ->assertJsonPath('store_id', $aldi->id);

        // In Aldi's cart, gone from both runs.
        $this->getJson("/api/stores/{$aldi->id}/run")->assertJsonPath('remaining', 1)->assertJsonPath('in_cart.0.grocery_item.name', 'Milk');
        $this->getJson("/api/stores/{$walmart->id}/run")->assertJsonPath('remaining', 1)->assertJsonCount(0, 'in_cart');

        // Finishing at Walmart leaves Aldi's cart alone.
        $this->postJson("/api/stores/{$walmart->id}/run/finish")->assertOk()->assertJsonPath('cleared', 0);

        // Put back: it's needed at every store again.
        $this->patchJson("/api/list-items/{$milk}", ['status' => 'needed'])->assertOk()->assertJsonPath('store_id', null);
        $this->getJson("/api/stores/{$walmart->id}/run")->assertJsonPath('remaining', 2);
    }

    public function test_aliases_match_typed_names_and_typeahead(): void
    {
        $this->startFamily();
        $this->postJson('/api/grocery-items', ['name' => 'Pull-ups', 'aliases' => ['pullups', 'diapers']])->assertCreated();

        $this->postJson('/api/lists/'.$this->groceriesListId().'/items', ['name' => 'Diapers'])
            ->assertCreated()
            ->assertJsonPath('grocery_item.name', 'Pull-ups');

        $this->getJson('/api/grocery-items?search=diap')->assertJsonCount(1)->assertJsonPath('0.name', 'Pull-ups');
    }

    public function test_store_run_walks_walmart_back_to_front_and_aldi_front_to_back(): void
    {
        [, $family] = $this->startFamily();
        $list = $this->groceriesListId();
        $walmart = $this->store($family, 'Walmart');
        $aldi = $this->store($family, 'Aldi');

        foreach (['Bananas' => 'Produce', 'Milk' => 'Dairy', 'Frozen pizza' => 'Frozen'] as $name => $section) {
            foreach ([$walmart, $aldi] as $store) {
                $item = $this->postJson('/api/grocery-items', ['name' => "{$name} ({$store->name})", 'default_store_id' => $store->id, 'section_id' => $this->section($section)])->json('id');
                $this->postJson("/api/lists/{$list}/items", ['grocery_item_id' => $item])->assertCreated();
            }
        }

        $walmartOrder = collect($this->getJson("/api/stores/{$walmart->id}/run")->json('sections'))->pluck('section.name')->all();
        $aldiOrder = collect($this->getJson("/api/stores/{$aldi->id}/run")->json('sections'))->pluck('section.name')->all();

        $this->assertSame(['Frozen', 'Dairy', 'Produce'], $walmartOrder);
        $this->assertSame(['Produce', 'Dairy', 'Frozen'], $aldiOrder);

        // Reordering sections changes the walk.
        $ids = collect($this->getJson('/api/sections')->json())->pluck('id');
        $dairy = $this->section('Dairy');
        $this->postJson('/api/sections/reorder', ['ids' => $ids->reject(fn ($id) => $id === $dairy)->prepend($dairy)->values()->all()])->assertOk();
        $this->assertSame(['Dairy', 'Produce', 'Frozen'], collect($this->getJson("/api/stores/{$aldi->id}/run")->json('sections'))->pluck('section.name')->all());
    }

    public function test_the_run_pulls_from_every_open_list_and_shows_whose_it_is(): void
    {
        [, $family] = $this->startFamily();
        $aldi = $this->store($family, 'Aldi');

        $molly = $this->postJson('/api/lists', ['name' => 'Molly needs from the store', 'kind' => 'person'])->assertCreated()->json('id');
        $party = $this->postJson('/api/lists', ['name' => 'Birthday party', 'kind' => 'event'])->json('id');

        $this->postJson("/api/lists/{$molly}/items", ['name' => 'Granola bars', 'store_id' => $aldi->id])->assertCreated();
        $this->postJson("/api/lists/{$party}/items", ['name' => 'Plates', 'store_id' => $aldi->id])->assertCreated();
        $this->postJson('/api/lists/'.$this->groceriesListId().'/items', ['name' => 'Eggs', 'store_id' => $aldi->id])->assertCreated();

        $run = $this->getJson("/api/stores/{$aldi->id}/run")->assertOk()->assertJsonPath('remaining', 3);
        $this->assertEqualsCanonicalizing(
            ['Molly needs from the store', 'Birthday party', 'Groceries'],
            collect($run->json('sections'))->flatMap(fn ($s) => $s['items'])->pluck('list_name')->all(),
        );

        // An archived list drops out of the run.
        $this->patchJson("/api/lists/{$party}", ['archived' => true])->assertOk();
        $this->getJson("/api/stores/{$aldi->id}/run")->assertJsonPath('remaining', 2);
    }

    public function test_checking_off_moves_items_to_the_cart_and_finishing_clears_them(): void
    {
        [, $family] = $this->startFamily();
        $aldi = $this->store($family, 'Aldi');
        $list = $this->groceriesListId();

        $milk = $this->postJson("/api/lists/{$list}/items", ['name' => 'Milk', 'store_id' => $aldi->id])->json('id');
        $this->postJson("/api/lists/{$list}/items", ['name' => 'Bread', 'store_id' => $aldi->id]);

        // Amanda checks it off on her phone.
        $code = $this->postJson('/api/invitations')->json('code');
        Sanctum::actingAs($amanda = User::factory()->create(['name' => 'Amanda']));
        $this->postJson("/api/invitations/{$code}/accept")->assertCreated();

        $this->patchJson("/api/list-items/{$milk}", ['status' => 'in_cart'])
            ->assertOk()
            ->assertJsonPath('checked_by', 'Amanda');

        $this->getJson("/api/stores/{$aldi->id}/run")
            ->assertJsonPath('remaining', 1)
            ->assertJsonPath('in_cart.0.grocery_item.name', 'Milk');

        $this->postJson("/api/stores/{$aldi->id}/run/finish")->assertOk()->assertJsonPath('cleared', 1);
        $this->getJson("/api/stores/{$aldi->id}/run")->assertJsonCount(0, 'in_cart')->assertJsonPath('remaining', 1);
    }
}
