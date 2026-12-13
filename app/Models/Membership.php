<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHousehold;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Membership extends Model
{
    use BelongsToHousehold;

    public const ROLES = ['owner', 'adult', 'teen', 'kid'];

    /**
     * Per-person colors: the choices in the web and iPhone color pickers, and
     * the defaults new members are handed in order. Keep in step with
     * COLOR_CHOICES in web/src/components/common.tsx and PersonColors in the
     * iOS app. Add new colors at the end so existing defaults don't shift.
     */
    public const COLORS = [
        '#2F6FDE', '#D6336C', '#2B9348', '#F08C00', '#7048E8', '#0C8599', '#C2255C', '#5C940D',
        '#E03131', '#2B9BD8', '#AE3EC9', '#0CA678', '#E8590C', '#9C6B3C', '#E8749C', '#C99400',
        '#9775FA', '#74B816', '#66809E', '#495057',
    ];

    protected $fillable = ['household_id', 'user_id', 'name', 'role', 'color'];

    protected $hidden = ['reminder_phone', 'reminder_sms_opted_in_at'];

    protected function casts(): array
    {
        return [
            'reminder_phone' => 'encrypted',
            'reminder_sms' => 'boolean',
            'reminder_sms_opted_in_at' => 'datetime',
            'reminder_email' => 'boolean',
            'reminder_minutes' => 'integer',
        ];
    }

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
