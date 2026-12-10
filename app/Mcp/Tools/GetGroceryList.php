<?php

namespace App\Mcp\Tools;

use App\Models\ListItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('What still needs buying on the family\'s open lists, grouped by store (Walmart, Aldi, or "Either" when no store is set yet), plus staples waiting on a pantry check.')]
class GetGroceryList extends FamilyTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['store' => ['nullable', 'string', 'max:100']]);

        $store = isset($data['store']) ? $this->store($data['store']) : null;

        $items = ListItem::query()
            ->whereHas('list', fn ($q) => $q->whereNull('archived_at'))
            ->whereIn('status', ['needed', 'pantry_check'])
            ->when($store, fn ($q) => $q->where(fn ($w) => $w->where('store_id', $store->id)->orWhereNull('store_id')))
            ->with(['groceryItem', 'store', 'list', 'recipes'])
            ->orderBy('id')
            ->get();

        $line = fn (ListItem $i) => trim(($i->qty ? rtrim(rtrim((string) $i->qty, '0'), '.').' ' : '').($i->unit ? $i->unit.' ' : '').$i->groceryItem->name
            .($i->note ? " ({$i->note})" : '')
            .($i->recipes->isNotEmpty() ? ' for '.$i->recipes->pluck('name')->join(', ', ' and ') : '')
            .($i->list->kind !== 'groceries' ? " [{$i->list->name}]" : ''));

        $needed = $items->where('status', 'needed');

        return Response::json([
            'by_store' => $needed->groupBy(fn (ListItem $i) => $i->store?->name ?? 'Either')
                ->map(fn ($group) => $group->map($line)->values())
                ->all(),
            'pantry_check' => $items->where('status', 'pantry_check')->map($line)->values()->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'store' => $schema->string()->description('Only this store\'s run (plus items with no store yet), e.g. "Walmart".'),
        ];
    }
}
