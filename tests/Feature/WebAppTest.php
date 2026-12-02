<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class WebAppTest extends TestCase
{
    private string $index;

    private ?string $original = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->index = public_path('app/index.html');
        $this->original = is_file($this->index) ? File::get($this->index) : null;
    }

    protected function tearDown(): void
    {
        if ($this->original === null) {
            File::delete($this->index);
        } else {
            File::put($this->index, $this->original);
        }

        parent::tearDown();
    }

    public function test_the_home_page_goes_to_the_web_app(): void
    {
        $this->get('/')->assertRedirect('/app');
    }

    public function test_any_app_path_serves_the_web_app(): void
    {
        File::ensureDirectoryExists(dirname($this->index));
        File::put($this->index, '<!doctype html><div id="root"></div>');

        foreach (['/app', '/app/', '/app/groceries', '/app/recipes/12'] as $path) {
            $this->get($path)
                ->assertOk()
                ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
                ->assertSee('<div id="root"></div>', false);
        }
    }

    public function test_api_routes_are_not_swallowed_by_the_web_app(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }
}
