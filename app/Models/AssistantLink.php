<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHousehold;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AssistantLink extends Model
{
    use BelongsToHousehold;

    public const KINDS = ['claude', 'alexa'];

    protected $fillable = ['household_id', 'membership_id', 'kind', 'name', 'token_hash', 'last_used_at', 'revoked_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'membership_id');
    }

    /** @return array{0: self, 1: string} the link and its secret, which isn't stored */
    public static function issue(Membership $member, string $kind, string $name): array
    {
        $token = Str::random(48);

        $link = static::create([
            'household_id' => $member->household_id,
            'membership_id' => $member->id,
            'kind' => $kind,
            'name' => $name,
            'token_hash' => static::hash($token),
        ]);

        return [$link, $token];
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** The open link of this kind for a secret, ignoring which family is current. */
    public static function findByToken(string $token, string $kind): ?self
    {
        return static::withoutGlobalScopes()
            ->where('token_hash', static::hash($token))
            ->where('kind', $kind)
            ->whereNull('revoked_at')
            ->with('member.household')
            ->first();
    }

    public static function urlFor(string $kind, string $token): string
    {
        return $kind === 'claude' ? url("/mcp/{$token}") : url("/api/alexa/{$token}");
    }
}
