<?php

namespace App\Mcp\Tools;

use App\Models\GroceryList;
use App\Services\QuickAdd;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Add items to the Groceries list (or another open list by name). Items show at every store. Items already on the list aren\'t added twice.')]
class AddToGroceryList extends FamilyTool
{
    public function handle(Request $request, QuickAdd $quickAdd): Response
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*' => ['string', 'max:100'],
            'list' => ['nullable', 'string', 'max:100'],
        ]);

        $list = isset($data['list'])
            ? GroceryList::query()->open()->whereRaw('lower(name) = ?', [mb_strtolower($data['list'])])->first()
            : $quickAdd->groceries();

        if (! $list) {
            throw ValidationException::withMessages(['list' => "There's no open list called \"{$data['list']}\"."]);
        }

        $added = [];
        $already = [];

        foreach ($data['items'] as $name) {
            if (trim($name) === '') {
                continue;
            }

            [$row, $wasThere] = $quickAdd->add($list, $name, $this->member(), 'claude');
            $label = $row->loadMissing('groceryItem')->groceryItem->name;

            $wasThere ? $already[] = $label : $added[] = $label;
        }

        return Response::json(['list' => $list->name, 'added' => $added, 'already_on_list' => $already]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'items' => $schema->array()->items($schema->string())->description('One item per entry, e.g. ["milk", "paper towels"].')->required(),
            'list' => $schema->string()->description('Another open list by name. Defaults to Groceries.'),
        ];
    }
}
