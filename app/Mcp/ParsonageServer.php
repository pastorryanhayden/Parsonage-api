<?php

namespace App\Mcp;

use App\Mcp\Tools\AddEvent;
use App\Mcp\Tools\AddToGroceryList;
use App\Mcp\Tools\BuildGroceryList;
use App\Mcp\Tools\DeleteEvent;
use App\Mcp\Tools\FindRecipes;
use App\Mcp\Tools\GetGroceryList;
use App\Mcp\Tools\GetWeek;
use App\Mcp\Tools\PlanDinner;
use App\Mcp\Tools\RemoveFromGroceryList;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Parsonage')]
#[Version('1.0.0')]
#[Instructions(<<<'TXT'
Parsonage is one family's shared organizer: the week's dinners, grocery lists split by store (each store is walked in its own aisle order), and the family calendar.
Dates are YYYY-MM-DD and times are in the family's own time zone, which get-week reports; work out "Thursday" or "tomorrow" from that before calling a tool.
To plan meals, look in the recipe box first (find-recipes), then plan-dinner for each day, then build-grocery-list for those days.
To take an event off the calendar, find its event_id with get-week, then delete-event; for a repeating event, ask whether it's one day, that day and later, or every one.
Everything you change shows up right away on the family's phones, so add or remove only what the person asked for.
TXT)]
class ParsonageServer extends Server
{
    protected array $tools = [
        GetWeek::class,
        GetGroceryList::class,
        AddToGroceryList::class,
        RemoveFromGroceryList::class,
        FindRecipes::class,
        PlanDinner::class,
        BuildGroceryList::class,
        AddEvent::class,
        DeleteEvent::class,
    ];
}
