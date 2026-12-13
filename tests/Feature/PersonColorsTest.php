<?php

namespace Tests\Feature;

use App\Models\Membership;
use Tests\TestCase;

class PersonColorsTest extends TestCase
{
    public function test_the_palette_has_twenty_distinct_hex_colors(): void
    {
        $this->assertCount(20, Membership::COLORS);
        $this->assertSame(Membership::COLORS, array_values(array_unique(Membership::COLORS)));

        foreach (Membership::COLORS as $color) {
            $this->assertMatchesRegularExpression('/^#[0-9A-F]{6}$/', $color);
        }
    }

    public function test_the_web_color_picker_offers_the_same_colors(): void
    {
        $source = file_get_contents(base_path('web/src/components/common.tsx'));
        $this->assertMatchesRegularExpression('/COLOR_CHOICES = \[(.*?)\]/s', $source);
        preg_match('/COLOR_CHOICES = \[(.*?)\]/s', $source, $match);
        preg_match_all("/'(#[0-9A-Fa-f]{6})'/", $match[1], $colors);

        $this->assertSame(Membership::COLORS, $colors[1]);
    }

    public function test_new_people_get_the_next_color_in_order(): void
    {
        $this->startFamily();

        foreach (range(1, 9) as $n) {
            $color = $this->postJson('/api/members', ['name' => "Kid {$n}"])->assertCreated()->json('color');
            $this->assertSame(Membership::COLORS[$n], $color);
        }
    }

    public function test_a_person_can_pick_one_of_the_new_colors(): void
    {
        [, , $ryan] = $this->startFamily();

        $this->patchJson("/api/members/{$ryan->id}", ['color' => '#9775FA'])
            ->assertOk()
            ->assertJsonPath('color', '#9775FA');
    }
}
