<?php

namespace App\Services\Calendar;

use DateTimeImmutable;
use Sabre\VObject\Recur\RRuleIterator;
use Throwable;

/** Small helpers for the RFC 5545 repeat rules the app accepts. */
class RRule
{
    public const FREQUENCIES = ['DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY'];

    /** Uppercased rule without a leading "RRULE:", or null if it isn't one we accept. */
    public static function normalize(?string $rule): ?string
    {
        if ($rule === null || trim($rule) === '') {
            return null;
        }

        $rule = strtoupper(trim($rule));
        $rule = str_starts_with($rule, 'RRULE:') ? substr($rule, 6) : $rule;

        if (! preg_match('/^[A-Z0-9=;,+\-]+$/', $rule)) {
            return null;
        }

        $parts = self::parts($rule);
        if (! in_array($parts['FREQ'] ?? null, self::FREQUENCIES, true)) {
            return null;
        }

        try {
            new RRuleIterator($rule, new DateTimeImmutable('2026-01-01 00:00:00'));
        } catch (Throwable) {
            return null;
        }

        return $rule;
    }

    /** @return array<string, string> */
    public static function parts(string $rule): array
    {
        $parts = [];
        foreach (explode(';', $rule) as $piece) {
            [$key, $value] = array_pad(explode('=', $piece, 2), 2, '');
            if ($key !== '') {
                $parts[$key] = $value;
            }
        }

        return $parts;
    }

    /** The same rule, ending with $until (and without any COUNT). */
    public static function withUntil(string $rule, string $until): string
    {
        $parts = self::parts($rule);
        unset($parts['COUNT']);
        $parts['UNTIL'] = $until;

        return implode(';', array_map(fn ($k, $v) => "{$k}={$v}", array_keys($parts), $parts));
    }
}
