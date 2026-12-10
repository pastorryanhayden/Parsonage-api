<?php

namespace App\Mcp\Tools;

use App\Models\ListItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('What still needs buying on the family\'s open lists, plus staples waiting on a pantry check. Every item is bought at whichever store the family is in, so the list isn\'t split by store.')]
class GetGroceryList extends FamilyTool
{
    public function handle(Request $request): Response
    {
        $items = ListItem::query()
            ->whereHas('list', fn ($q) => $q->whereNull('archived_at'))
            ->whereIn('status', ['needed', 'pantry_check'])
            ->with(['groceryItem', 'list', 'recipes'])
            ->orderBy('id')
            ->get();

        $line = fn (ListItem $i) => trim(($i->qty ? rtrim(rtrim((string) $i->qty, '0'), '.').' ' : '').($i->unit ? $i->unit.' ' : '').$i->groceryItem->name
            .($i->note ? " ({$i->note})" : '')
            .($i->recipes->isNotEmpty() ? ' for '.$i->recipes->pluck('name')->join(', ', ' and ') : '')
            .($i->list->kind !== 'groceries' ? " [{$i->list->name}]" : ''));

        $needed = $items->where('status', 'needed');

        return Response::json([
            'needed' => $needed->map($line)->values()->all(),
            'pantry_check' => $items->where('status', 'pantry_check')->map($line)->values()->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
