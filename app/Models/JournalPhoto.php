<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHousehold;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

class JournalPhoto extends Model
{
    use BelongsToHousehold;

    protected $fillable = ['household_id', 'journal_entry_id', 'path', 'thumb_path', 'width', 'height', 'sort'];

    protected $hidden = ['path', 'thumb_path'];

    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'sort' => 'integer',
        ];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /**
     * A signed link that works in an <img> tag or AsyncImage without a token.
     * Links stay the same for the hour they're made in (so phones can cache
     * them) and keep working for at least two hours after.
     */
    public function url(string $size = 'full', ?CarbonInterface $now = null): string
    {
        $expires = ($now ?? now())->copy()->startOfHour()->addHours(3);

        return URL::temporarySignedRoute('journal-photos.show', $expires, ['photo' => $this->id, 'size' => $size]);
    }
}
