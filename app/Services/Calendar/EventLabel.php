<?php

namespace App\Services\Calendar;

/**
 * What a calendar shows for an event: the title without a leading
 * "Noah: " or "Darci/Addie - " that names family members, since each
 * person already has a color. The stored title never changes.
 */
class EventLabel
{
    /**
     * Split a title into the family members it starts with and the rest.
     *
     * A prefix counts only when every name in it is a family member's
     * (first names match too, so "Ryan" finds "Ryan Hayden") and something
     * is left after it. "BBC: Cantata" stays as it is.
     *
     * @param  array<int, string>  $people  membership id => name
     * @return array{title: string, member_ids: list<int>}
     */
    public static function split(string $title, array $people): array
    {
        $plain = ['title' => $title, 'member_ids' => []];

        if ($people === [] || ! preg_match('/^\s*([^:\-–—]{1,80}?)\s*(?::|\s[-–—])\s*(\S.*)$/u', $title, $m)) {
            return $plain;
        }

        $names = preg_split('/\s*(?:\/|,|&|\+|\band\b)\s*/iu', trim($m[1]), -1, PREG_SPLIT_NO_EMPTY);
        $ids = [];

        foreach ($names as $name) {
            $id = self::find($name, $people);
            if ($id === null) {
                return $plain;
            }
            $ids[] = $id;
        }

        return ['title' => trim($m[2]), 'member_ids' => array_values(array_unique($ids))];
    }

    /** @param  array<int, string>  $people */
    private static function find(string $name, array $people): ?int
    {
        $name = mb_strtolower(trim($name));

        foreach ($people as $id => $full) {
            $full = mb_strtolower(trim($full));
            if ($name === $full || $name === explode(' ', $full)[0]) {
                return $id;
            }
        }

        return null;
    }
}
