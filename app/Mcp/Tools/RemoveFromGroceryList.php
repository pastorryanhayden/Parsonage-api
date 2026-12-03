<?php

namespace App\Mcp\Tools;

use App\Models\ListItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive]
#[Description('Take items off the family\'s open lists by name, when they\'re no longer needed or already bought.')]
class RemoveFromGroceryList extends FamilyTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*' => ['string', 'max:100'],
        ]);

        $removed = [];
        $notFound = [];

        foreach ($data['items'] as $name) {
            $rows = ListItem::query()
                ->whereHas('list', fn ($q) => $q->whereNull('archived_at'))
                ->whereIn('status', ['needed', 'pantry_check'])
                ->whereHas('groceryItem', fn ($q) => $q->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))]))
                ->get();

            if ($rows->isEmpty()) {
                $notFound[] = $name;

                continue;
            }

            $rows->each->delete();
            $removed[] = $name;
        }

        return Response::json(['removed' => $removed, 'not_on_list' => $notFound]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'items' => $schema->array()->items($schema->string())->description('Item names as they appear on the list.')->required(),
        ];
    }
}
