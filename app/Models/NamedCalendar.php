<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHousehold;
use Illuminate\Database\Eloquent\Model;

class NamedCalendar extends Model
{
    use BelongsToHousehold;

    protected $fillable = ['name'];
}
