<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHousehold;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CalendarSubscription extends Model
{
    use BelongsToHousehold;

    protected $fillable = ['household_id', 'membership_id', 'name', 'url', 'color', 'last_synced_at', 'last_error'];

    protected function casts(): array
    {
        return ['last_synced_at' => 'datetime'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'membership_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }
}
