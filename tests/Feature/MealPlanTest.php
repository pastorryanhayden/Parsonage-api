<?php

namespace Tests\Feature;

use Tests\TestCase;

class MealPlanTest extends TestCase
{
    private function recipe(array $data): int
    {
        return $this->postJson('/api/recipes', $data)->assertCreated()->json('id');
    }

    public function test_a_recipe_maps_ingredients_to_grocery_items_once(): void
    {
        $this->startFamily();

        $tacos = $this->postJson('/api/recipes', [
            'name' => 'Tacos',
            'servings' => 7,
            'tags' => ['quick'],
            'ingredients' => [
                ['name' => 'Ground beef', 'qty' => 2, 'unit' => 'lb'],
                ['name' => 'Shredded cheese', 'qty' => 1, 'unit' => 'bag'],
            ],
        ])->assertCreated()->assertJsonCount(2, 'ingredients');

        $this->postJson('/api/recipes', [
            'name' => 'Burrito Bowls',
            'ingredients' => [['name' => 'shredded cheese', 'qty' => 1, 'unit' => 'bag']],
        ])->assertCreated()
            ->assertJsonPath('ingredients.0.grocery_item.id', $tacos->json('ingredients.1.grocery_item.id'));

        $this->getJson('/api/recipes?tag=quick')->assertJsonCount(1)->assertJsonPath('0.name', 'Tacos');
    }

    public function test_the_week_view_shows_recipes_and_free_text_nights(): void
    {
        $this->startFamily();
        $chili = $this->recipe(['name' => 'Chili', 'servings' => 7]);

        $this->putJson('/api/meal-plan/2026-12-07', ['recipe_id' => $chili])->assertCreated();
        $this->putJson('/api/meal-plan/2026-12-09', ['text' => 'At church'])->assertCreated();
        // Swapping a night replaces it.
        $this->putJson('/api/meal-plan/2026-12-09', ['text' => 'Pizza night'])->assertOk();

        $week = $this->getJson('/api/meal-plan?start=2026-12-06')->assertOk();

        $week->assertJsonCount(7, 'days')
            ->assertJsonPath('days.0.weekday', 'Sunday')
            ->assertJsonPath('days.1.meals.0.recipe.name', 'Chili')
            ->assertJsonPath('days.3.meals.0.text', 'Pizza night')
            ->assertJsonCount(1, 'days.3.meals')
            ->assertJsonCount(0, 'days.2.meals');

        $this->deleteJson('/api/meal-plan/2026-12-09')->assertNoContent();
        $this->getJson('/api/meal-plan?start=2026-12-06')->assertJsonCount(0, 'days.3.meals');
    }

    public function test_a_night_needs_a_recipe_or_text(): void
    {
        $this->startFamily();

        $this->putJson('/api/meal-plan/2026-12-07', [])->assertUnprocessable();
    }

    public function test_build_my_list_scales_merges_and_sends_staples_to_the_pantry_check(): void
    {
        [, $family] = $this->startFamily();
        $walmart = $this->store($family, 'Walmart');
        $aldi = $this->store($family, 'Aldi');

        $beef = $this->postJson('/api/grocery-items', ['name' => 'Ground beef', 'default_store_id' => $aldi->id])->json('id');
        $this->postJson('/api/grocery-items', ['name' => 'Salt', 'is_staple' => true, 'default_store_id' => $walmart->id]);

        $tacos = $this->recipe(['name' => 'Tacos', 'servings' => 4, 'ingredients' => [
            ['grocery_item_id' => $beef, 'qty' => 1, 'unit' => 'lb'],
            ['name' => 'Taco shells', 'qty' => 1, 'unit' => 'box'],
            ['name' => 'Salt', 'qty' => 1, 'unit' => 'tsp'],
        ]]);
        $chili = $this->recipe(['name' => 'Chili', 'servings' => 7, 'ingredients' => [
            ['name' => 'ground beef', 'qty' => 2, 'unit' => 'LB'],
            ['name' => 'Kidney beans', 'qty' => 2, 'unit' => 'can'],
        ]]);
        $quick = $this->recipe(['name' => 'Chick-fil-a', 'kind' => 'quick']);

        $this->putJson('/api/meal-plan/2026-12-07', ['recipe_id' => $tacos, 'servings' => 8]); // doubled
        $this->putJson('/api/meal-plan/2026-12-08', ['recipe_id' => $chili]);
        $this->putJson('/api/meal-plan/2026-12-09', ['recipe_id' => $quick]);
        $this->putJson('/api/meal-plan/2026-12-10', ['text' => 'Leftovers']);
        $this->putJson('/api/meal-plan/2026-12-20', ['recipe_id' => $chili]); // outside the week

        $result = $this->postJson('/api/meal-plan/build-list', ['start' => '2026-12-06'])->assertOk();

        $result->assertJsonPath('meals', 3)
            ->assertJsonPath('added', 3)       // beef, shells, beans
            ->assertJsonPath('merged', 1)      // beef from tacos + chili
            ->assertJsonPath('pantry_check', 1) // salt
            ->assertJsonPath('summary', '3 items added, 1 merged, 1 to check in the pantry.');

        $run = $this->getJson("/api/stores/{$aldi->id}/run")->assertOk();
        $beefRow = collect($run->json('sections'))->flatMap(fn ($s) => $s['items'])->firstWhere('grocery_item.name', 'Ground beef');
        $this->assertEquals(4, $beefRow['qty']); // 2 lb (tacos doubled) + 2 lb (chili)
        $this->assertSame('plan', $beefRow['source']);

        // Everything from the plan is on the run, whatever store it was last bought at.
        $this->assertEqualsCanonicalizing(
            ['Ground beef', 'Kidney beans', 'Taco shells'],
            collect($run->json('sections'))->flatMap(fn ($s) => $s['items'])->pluck('grocery_item.name')->all(),
        );
        $run->assertJsonCount(0, 'either');

        $this->getJson('/api/pantry-check')->assertJsonCount(1)->assertJsonPath('0.grocery_item.name', 'Salt');
    }

    public function test_rebuilding_after_a_swap_fixes_the_list_without_duplicates(): void
    {
        [, $family] = $this->startFamily();
        $list = $this->groceriesListId();

        $tacos = $this->recipe(['name' => 'Tacos', 'ingredients' => [['name' => 'Taco shells'], ['name' => 'Salsa']]]);
        $soup = $this->recipe(['name' => 'Soup', 'ingredients' => [['name' => 'Broth']]]);

        $this->putJson('/api/meal-plan/2026-12-07', ['recipe_id' => $tacos]);
        $this->postJson('/api/meal-plan/build-list', ['start' => '2026-12-06'])->assertJsonPath('added', 2);

        // Salsa was already added by hand before the rebuild; shells already bought.
        $shells = collect($this->getJson("/api/lists/{$list}")->json('items'))->firstWhere('grocery_item.name', 'Taco shells')['id'];
        $this->patchJson("/api/list-items/{$shells}", ['status' => 'in_cart'])->assertOk();

        $this->putJson('/api/meal-plan/2026-12-08', ['recipe_id' => $soup]);
        $this->postJson("/api/lists/{$list}/items", ['name' => 'Salsa'])->assertOk(); // already on list from the plan

        $result = $this->postJson('/api/meal-plan/build-list', ['start' => '2026-12-06'])->assertOk();
        $result->assertJsonPath('added', 2)   // salsa (replaced) + broth
            ->assertJsonPath('skipped', 1)     // shells already in the cart
            ->assertJsonPath('replaced', 1);   // the old plan salsa row

        $names = collect($this->getJson("/api/lists/{$list}")->json('items'))->pluck('grocery_item.name')->sort()->values()->all();
        $this->assertSame(['Broth', 'Salsa', 'Taco shells'], $names);
    }

    public function test_hand_added_items_are_not_doubled_by_the_plan(): void
    {
        $this->startFamily();
        $list = $this->groceriesListId();

        $this->postJson("/api/lists/{$list}/items", ['name' => 'Milk'])->assertCreated();
        $pancakes = $this->recipe(['name' => 'Pancakes', 'ingredients' => [['name' => 'milk', 'qty' => 1, 'unit' => 'cup']]]);
        $this->putJson('/api/meal-plan/2026-12-12', ['recipe_id' => $pancakes]);

        $this->postJson('/api/meal-plan/build-list', ['start' => '2026-12-06'])
            ->assertJsonPath('added', 0)
            ->assertJsonPath('skipped', 1)
            ->assertJsonPath('summary', '0 items added, 1 already on the list.');
    }

    public function test_list_items_say_which_recipes_they_are_for(): void
    {
        [, $family] = $this->startFamily();
        $walmart = $this->store($family, 'Walmart');
        $list = $this->groceriesListId();

        $cheese = $this->postJson('/api/grocery-items', ['name' => 'Cheese', 'default_store_id' => $walmart->id])->json('id');
        $tacos = $this->recipe(['name' => 'Tacos', 'ingredients' => [
            ['grocery_item_id' => $cheese, 'qty' => 1, 'unit' => 'bag', 'note' => 'shredded cheddar'],
        ]]);
        $lasagna = $this->recipe(['name' => 'Lasagna', 'ingredients' => [
            ['grocery_item_id' => $cheese, 'qty' => 1, 'unit' => 'bag', 'note' => 'mozzarella'],
            ['name' => 'Noodles'],
        ]]);
        $pancakes = $this->recipe(['name' => 'Pancakes', 'ingredients' => [['name' => 'Milk', 'qty' => 1, 'unit' => 'cup']]]);

        $this->postJson("/api/lists/{$list}/items", ['name' => 'Milk'])->assertCreated();
        $this->putJson('/api/meal-plan/2026-12-07', ['recipe_id' => $tacos]);
        $this->putJson('/api/meal-plan/2026-12-08', ['recipe_id' => $lasagna]);
        $this->putJson('/api/meal-plan/2026-12-09', ['recipe_id' => $pancakes]);
        $this->postJson('/api/meal-plan/build-list', ['start' => '2026-12-06'])->assertOk();

        // One cheese row for both recipes, each with its own wording.
        $run = $this->getJson("/api/stores/{$walmart->id}/run")->assertOk();
        $cheeseRow = collect($run->json('sections'))->flatMap(fn ($s) => $s['items'])->firstWhere('grocery_item.name', 'Cheese');
        $this->assertSame([
            ['id' => $lasagna, 'name' => 'Lasagna', 'note' => 'mozzarella'],
            ['id' => $tacos, 'name' => 'Tacos', 'note' => 'shredded cheddar'],
        ], $cheeseRow['recipes']);

        // Hand-added milk isn't doubled, but now says it's for pancakes too.
        $items = collect($this->getJson("/api/lists/{$list}")->json('items'));
        $this->assertSame(1, $items->where('grocery_item.name', 'Milk')->count());
        $this->assertSame(['Pancakes'], collect($items->firstWhere('grocery_item.name', 'Milk')['recipes'])->pluck('name')->all());

        // Checking it off keeps the recipes on the row.
        $this->patchJson("/api/list-items/{$cheeseRow['id']}", ['status' => 'in_cart'])
            ->assertOk()
            ->assertJsonCount(2, 'recipes');

        // A rebuild after a swap drops the old recipe from the row.
        $this->patchJson("/api/list-items/{$cheeseRow['id']}", ['status' => 'needed'])->assertOk();
        $this->deleteJson('/api/meal-plan/2026-12-08')->assertNoContent();
        $this->postJson('/api/meal-plan/build-list', ['start' => '2026-12-06'])->assertOk();
        $cheeseRow = collect($this->getJson("/api/lists/{$list}")->json('items'))->firstWhere('grocery_item.name', 'Cheese');
        $this->assertSame(['Tacos'], collect($cheeseRow['recipes'])->pluck('name')->all());
    }

    public function test_a_night_can_be_marked_out_with_an_optional_note(): void
    {
        $this->startFamily();
        $tacos = $this->recipe(['name' => 'Tacos', 'servings' => 4]);

        $this->putJson('/api/meal-plan/2026-12-03', ['recipe_id' => $tacos, 'servings' => 8])->assertCreated();

        // Marking it out drops the recipe and servings; the note is kept.
        $this->putJson('/api/meal-plan/2026-12-03', ['kind' => 'out', 'recipe_id' => $tacos, 'text' => ' Christmas party '])
            ->assertOk()
            ->assertJsonPath('kind', 'out')
            ->assertJsonPath('recipe', null)
            ->assertJsonPath('servings', null)
            ->assertJsonPath('text', 'Christmas party');

        // No note is fine for a night out.
        $this->putJson('/api/meal-plan/2026-12-04', ['kind' => 'out'])->assertCreated()->assertJsonPath('text', null);

        $week = $this->getJson('/api/meal-plan?start=2026-12-03')->assertOk();
        $week->assertJsonPath('days.0.meals.0.kind', 'out')
            ->assertJsonPath('days.1.meals.0.kind', 'out');

        // Planning a meal again puts it back to a normal night.
        $this->putJson('/api/meal-plan/2026-12-03', ['recipe_id' => $tacos])
            ->assertOk()
            ->assertJsonPath('kind', 'meal')
            ->assertJsonPath('recipe.name', 'Tacos');

        $this->putJson('/api/meal-plan/2026-12-05', ['kind' => 'dessert'])->assertUnprocessable();
    }

    public function test_build_my_list_and_the_store_run_skip_nights_out(): void
    {
        [, $family] = $this->startFamily();
        $aldi = $this->store($family, 'Aldi');
        $beef = $this->postJson('/api/grocery-items', ['name' => 'Ground beef', 'default_store_id' => $aldi->id])->json('id');

        $tacos = $this->recipe(['name' => 'Tacos', 'ingredients' => [['grocery_item_id' => $beef, 'qty' => 1, 'unit' => 'lb']]]);
        $soup = $this->recipe(['name' => 'Soup', 'ingredients' => [['name' => 'Broth', 'qty' => 2, 'unit' => 'can']]]);

        $this->putJson('/api/meal-plan/2026-12-07', ['recipe_id' => $tacos]);
        $this->putJson('/api/meal-plan/2026-12-08', ['recipe_id' => $soup]);

        $this->postJson('/api/meal-plan/build-list', ['start' => '2026-12-06'])
            ->assertJsonPath('meals', 2)
            ->assertJsonPath('nights_out', 0)
            ->assertJsonPath('added', 2);

        // Taco night turns into a party; rebuilding takes the beef back off.
        $this->putJson('/api/meal-plan/2026-12-07', ['kind' => 'out', 'text' => 'Christmas party'])->assertOk();

        $this->postJson('/api/meal-plan/build-list', ['start' => '2026-12-06'])
            ->assertJsonPath('meals', 1)
            ->assertJsonPath('nights_out', 1)
            ->assertJsonPath('added', 1)
            ->assertJsonPath('replaced', 2)
            ->assertJsonPath('summary', '1 item added. Skipped 1 night out.');

        $run = $this->getJson("/api/stores/{$aldi->id}/run")->assertOk();
        $names = collect($run->json('sections'))->flatMap(fn ($s) => $s['items'])
            ->pluck('grocery_item.name')
            ->all();
        $this->assertSame(['Broth'], $names);
    }

    public function test_events_at_dinnertime_are_offered_until_the_night_is_marked_out(): void
    {
        $this->startFamily();

        $this->postJson('/api/events', ['title' => 'Christmas party', 'starts_at' => '2026-12-03 18:00', 'ends_at' => '2026-12-03 21:00'])->assertCreated();
        $this->postJson('/api/events', ['title' => 'Molly game', 'starts_at' => '2026-12-04 17:00'])->assertCreated(); // no end: an hour
        $this->postJson('/api/events', ['title' => 'Wednesday church', 'starts_at' => '2026-12-05 19:00', 'ends_at' => '2026-12-05 20:00'])->assertCreated();
        $this->postJson('/api/events', ['title' => 'Lunch', 'starts_at' => '2026-12-06 12:00', 'ends_at' => '2026-12-06 13:00'])->assertCreated();
        $this->postJson('/api/events', ['title' => 'Holmes County', 'all_day' => true, 'start_date' => '2026-12-06', 'end_date' => '2026-12-06'])->assertCreated();

        $plan = $this->getJson('/api/meal-plan?start=2026-12-03&days=4')->assertOk();
        $plan->assertJsonPath('days.0.dinner_events.0.title', 'Christmas party')
            ->assertJsonPath('days.0.dinner_events.0.starts_at', '2026-12-03T18:00:00-06:00')
            ->assertJsonPath('days.1.dinner_events.0.title', 'Molly game')
            ->assertJsonCount(0, 'days.2.dinner_events') // starts as dinner ends
            ->assertJsonCount(0, 'days.3.dinner_events'); // lunch and all-day events

        $this->getJson('/api/week?start=2026-12-03&days=1')->assertJsonPath('days.0.dinner_events.0.title', 'Christmas party');

        // Nothing is marked on its own.
        $this->assertDatabaseCount('meal_plan_entries', 0);

        $this->putJson('/api/meal-plan/2026-12-03', ['kind' => 'out', 'text' => 'Christmas party'])->assertCreated();

        $this->getJson('/api/meal-plan?start=2026-12-03&days=1')->assertJsonCount(0, 'days.0.dinner_events');
        $this->getJson('/api/week?start=2026-12-03&days=1')
            ->assertJsonCount(0, 'days.0.dinner_events')
            ->assertJsonPath('days.0.meals.0.text', 'Christmas party');
    }
}
