<?php

namespace App\Auth;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Authenticator-app codes (TOTP, 6 digits every 30 seconds) and recovery codes.
 * Recovery codes are stored only as SHA-256 hashes; each works once.
 */
class TwoFactor
{
    public const RECOVERY_CODE_COUNT = 8;

    public function __construct(private readonly Google2FA $google2fa) {}

    public function newSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    /** The otpauth:// link an authenticator app reads from the QR code. */
    public function otpauthUrl(User $user, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl(config('app.name', 'Parsonage'), $user->email ?? $user->name, $secret);
    }

    public function qrSvg(string $otpauthUrl): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd));

        return $writer->writeString($otpauthUrl);
    }

    /**
     * Check a 6-digit code against the person's secret (one step either side for
     * clock drift). A code that matches is remembered so it can't be replayed.
     */
    public function verify(User $user, string $code, ?string $secret = null): bool
    {
        $secret ??= $user->two_factor_secret;
        $code = preg_replace('/\D/', '', $code);

        if (! $secret || strlen($code) !== 6) {
            return false;
        }

        // Returns the matching 30-second step, which must be newer than the last one used.
        $step = $this->google2fa->verifyKeyNewer($secret, $code, $user->two_factor_last_step ?? 0, 1);

        if (! is_int($step)) {
            return false;
        }

        $user->forceFill(['two_factor_last_step' => $step])->save();

        return true;
    }

    /**
     * Make a fresh set of recovery codes, store their hashes on the user, and
     * return the codes themselves, which are shown once.
     *
     * @return list<string>
     */
    public function replaceRecoveryCodes(User $user): array
    {
        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            // 10 characters from a 32-letter alphabet: 50 bits each.
            $raw = '';
            for ($j = 0; $j < 10; $j++) {
                $raw .= 'abcdefghjkmnpqrstuvwxyz23456789'[random_int(0, 30)];
            }
            $codes[] = substr($raw, 0, 5).'-'.substr($raw, 5);
        }

        $user->forceFill([
            'two_factor_recovery_codes' => array_map(fn ($c) => $this->hashRecoveryCode($c), $codes),
        ])->save();

        return $codes;
    }

    /** Use up a recovery code. True if it was one of the unused ones. */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $hash = $this->hashRecoveryCode($code);
        $hashes = $user->two_factor_recovery_codes ?? [];

        $remaining = array_values(array_filter($hashes, fn ($h) => ! hash_equals($h, $hash)));

        if (count($remaining) === count($hashes)) {
            return false;
        }

        $user->forceFill(['two_factor_recovery_codes' => $remaining])->save();

        return true;
    }

    public function recoveryCodesLeft(User $user): int
    {
        return count($user->two_factor_recovery_codes ?? []);
    }

    /** A 6-digit authenticator code or a recovery code, whichever it looks like. */
    public function verifyAny(User $user, string $code): bool
    {
        return preg_match('/^\s*\d{3}\s?\d{3}\s*$/', $code)
            ? $this->verify($user, $code)
            : $this->useRecoveryCode($user, $code);
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();
    }

    private function hashRecoveryCode(string $code): string
    {
        // Ignore case, spaces and dashes, so "ABCDE FGHJK" works too.
        $normal = Str::lower(preg_replace('/[^a-z0-9]/i', '', $code));

        return hash('sha256', $normal);
    }
}
