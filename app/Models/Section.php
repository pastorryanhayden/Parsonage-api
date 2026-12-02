<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHousehold;
use Illuminate\Database\Eloquent\Model;

class Section extends Model
{
    use BelongsToHousehold;

    protected $fillable = ['household_id', 'name', 'sort'];

    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }
}
