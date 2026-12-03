<?php

namespace App\Mcp\Tools;

use App\Models\Household;
use App\Models\Membership;
use App\Models\Store;
use App\Support\CurrentHousehold;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Server\Tool;

/**
 * Shared bits for Claude's tools. Every tool runs inside one family (set from
 * the private link), acting as the parent who made that link.
 */
abstract class FamilyTool extends Tool
{
    protected function member(): Membership
    {
        return app(CurrentHousehold::class)->membership();
    }

    protected function household(): Household
    {
        return app(CurrentHousehold::class)->household();
    }

    protected function tz(): string
    {
        return $this->household()->timezone ?: 'America/Chicago';
    }

    protected function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(CarbonImmutable::now($this->tz())->toDateString());
    }

    /** A family member by name, or a clear message naming who is in the family. */
    protected function person(string $name): Membership
    {
        $match = Membership::query()
            ->where('household_id', $this->household()->id)
            ->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])
            ->first();

        if (! $match) {
            throw ValidationException::withMessages(['person' => "There's no one called \"{$name}\" in the family. The family is: ".$this->familyNames().'.']);
        }

        return $match;
    }

    protected function familyNames(): string
    {
        return Membership::query()->where('household_id', $this->household()->id)->orderBy('id')->pluck('name')->join(', ');
    }

    protected function store(string $name): Store
    {
        $store = Store::query()->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])->first();

        if (! $store) {
            throw ValidationException::withMessages(['store' => "There's no store called \"{$name}\". The stores are: ".Store::query()->orderBy('sort')->pluck('name')->join(', ').'.']);
        }

        return $store;
    }
}
