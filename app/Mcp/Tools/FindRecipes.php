<?php

namespace App\Mcp\Tools;

use App\Models\Recipe;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('The family\'s recipe box: full recipes and quick meals like takeout. Search by name or tag, or leave the search empty for all of them.')]
class FindRecipes extends FamilyTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $needle = mb_strtolower(trim($data['search'] ?? ''));

        $recipes = Recipe::query()->with('ingredients.groceryItem')->orderBy('name')->get()
            ->filter(fn (Recipe $r) => $needle === ''
                || str_contains(mb_strtolower($r->name), $needle)
                || collect($r->tags ?? [])->contains(fn ($t) => mb_strtolower((string) $t) === $needle))
            ->take(50)
            ->map(fn (Recipe $r) => array_filter([
                'name' => $r->name,
                'kind' => $r->kind,
                'servings' => $r->servings,
                'tags' => $r->tags,
                'ingredients' => $r->ingredients->map(fn ($i) => trim(($i->qty ? rtrim(rtrim((string) $i->qty, '0'), '.').' ' : '').($i->unit ? $i->unit.' ' : '').$i->groceryItem?->name))->all(),
            ]))
            ->values();

        return Response::json($recipes->all());
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Part of a recipe name, or a tag like "quick".'),
        ];
    }
}
