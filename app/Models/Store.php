<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHousehold;
use Illuminate\Database\Eloquent\Model;

class Store extends Model
{
    use BelongsToHousehold;

    protected $fillable = ['household_id', 'name', 'sort', 'walk_from'];

    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }
}
