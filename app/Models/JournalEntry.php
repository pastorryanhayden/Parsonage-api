<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHousehold;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One family journal entry: a few words, some photos, or both. */
class JournalEntry extends Model
{
    use BelongsToHousehold;

    /** Photos on one entry. */
    public const MAX_PHOTOS = 20;

    protected $fillable = ['household_id', 'user_id', 'membership_id', 'author_name', 'entry_date', 'body'];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
        ];
    }

    public function photos(): HasMany
    {
        return $this->hasMany(JournalPhoto::class)->orderBy('sort')->orderBy('id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'membership_id');
    }

    /** The person who wrote it, or a parent, can change or delete it. */
    public function canBeChangedBy(Membership $member): bool
    {
        return $member->canManage() || ($this->user_id !== null && $this->user_id === $member->user_id);
    }
}
