<?php

namespace App\Mcp\Tools;

use App\Services\ListBuilder;
use App\Services\QuickAdd;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('"Build my list": adds the ingredients for the planned meals in a date range to the Groceries list, scaled to servings and merged. Staples go to the pantry check instead. Safe to run again after the plan changes.')]
class BuildGroceryList extends FamilyTool
{
    public function handle(Request $request, ListBuilder $builder, QuickAdd $quickAdd): Response
    {
        $data = $request->validate([
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start'],
        ]);

        $start = CarbonImmutable::parse($data['start']);
        $end = isset($data['end']) ? CarbonImmutable::parse($data['end']) : $start->addDays(6);

        $result = $builder->build($quickAdd->groceries(), $start, $end, $this->member());

        return Response::json($result);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'start' => $schema->string()->description('First day, YYYY-MM-DD.')->required(),
            'end' => $schema->string()->description('Last day, YYYY-MM-DD. Defaults to a week.'),
        ];
    }
}
