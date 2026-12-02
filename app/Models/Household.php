<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Household extends Model
{
    protected $fillable = ['name', 'timezone'];

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function stores(): HasMany
    {
        return $this->hasMany(Store::class)->orderBy('sort')->orderBy('id');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class)->orderBy('sort')->orderBy('id');
    }

    public function lists(): HasMany
    {
        return $this->hasMany(GroceryList::class);
    }
}
