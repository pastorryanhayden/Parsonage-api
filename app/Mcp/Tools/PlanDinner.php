<?php

namespace App\Mcp\Tools;

use App\Models\MealPlanEntry;
use App\Models\Recipe;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
#[Description('Put a meal on a day of the meal plan, replacing what was there. Uses the recipe of that name if the family has one, otherwise saves it as a note like "Leftovers" or "At church". Use out=true when the family is eating out or has no meal at home (a party, a game), with an optional note in meal; Build my list skips it. Use clear=true to empty the day.')]
class PlanDinner extends FamilyTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'meal' => ['nullable', 'string', 'max:150'],
            'which' => ['nullable', 'in:dinner,lunch,breakfast'],
            'servings' => ['nullable', 'integer', 'min:1', 'max:100'],
            'clear' => ['nullable', 'boolean'],
            'out' => ['nullable', 'boolean'],
        ]);

        $which = $data['which'] ?? 'dinner';

        if ($data['clear'] ?? false) {
            MealPlanEntry::query()->whereDate('date', $data['date'])->where('meal', $which)->delete();

            return Response::text("Cleared {$which} on {$data['date']}.");
        }

        $note = isset($data['meal']) ? trim($data['meal']) : '';

        if ($data['out'] ?? false) {
            MealPlanEntry::query()->updateOrCreate(
                ['household_id' => $this->household()->id, 'date' => $data['date'], 'meal' => $which],
                ['kind' => MealPlanEntry::KIND_OUT, 'recipe_id' => null, 'text' => $note ?: null, 'servings' => null],
            );

            return Response::text("Marked {$which} on {$data['date']} as eating out".($note ? " ({$note})" : '').'. Build my list will skip it.');
        }

        if ($note === '') {
            return Response::error('Say what the meal is, or use out=true or clear=true.');
        }

        $recipe = Recipe::query()->whereRaw('lower(name) = ?', [mb_strtolower(trim($data['meal']))])->first();

        MealPlanEntry::query()->updateOrCreate(
            ['household_id' => $this->household()->id, 'date' => $data['date'], 'meal' => $which],
            ['kind' => MealPlanEntry::KIND_MEAL, 'recipe_id' => $recipe?->id, 'text' => $recipe ? null : $note, 'servings' => $data['servings'] ?? null],
        );

        return Response::text($recipe
            ? "Planned {$recipe->name} (from the recipe box) for {$which} on {$data['date']}."
            : "Planned \"{$data['meal']}\" for {$which} on {$data['date']}. It isn't in the recipe box, so it won't add groceries.");
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'date' => $schema->string()->description('YYYY-MM-DD.')->required(),
            'meal' => $schema->string()->description('A recipe name from the recipe box, or a short note. Required unless out or clear.'),
            'which' => $schema->string()->enum(['dinner', 'lunch', 'breakfast'])->description('Defaults to dinner.'),
            'servings' => $schema->integer()->description('Scale the recipe to this many servings when building the list.'),
            'out' => $schema->boolean()->description('Eating out or no meal at home that day; meal becomes an optional note.'),
            'clear' => $schema->boolean()->description('Empty the day instead.'),
        ];
    }
}
