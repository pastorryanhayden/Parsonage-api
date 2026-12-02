<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHousehold;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Membership extends Model
{
    use BelongsToHousehold;

    public const ROLES = ['owner', 'adult', 'teen', 'kid'];

    /** Default per-person colors, handed out in order. */
    public const COLORS = ['#2F6FDE', '#D6336C', '#2B9348', '#F08C00', '#7048E8', '#0C8599', '#C2255C', '#5C940D'];

    protected $fillable = ['household_id', 'user_id', 'name', 'role', 'color'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Owners and adults run the family: members, invites, stores. */
    public function canManage(): bool
    {
        return in_array($this->role, ['owner', 'adult'], true);
    }
}
