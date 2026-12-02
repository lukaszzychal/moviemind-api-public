<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use Filament\Facades\Filament;
use Tests\TestCase;

/**
 * The admin panel carries the MovieMind logo in the header and the browser tab.
 */
class AdminBrandingTest extends TestCase
{
    public function test_panel_uses_the_moviemind_favicon(): void
    {
        $favicon = Filament::getPanel('admin')->getFavicon();

        $this->assertStringEndsWith('/favicon.svg', (string) $favicon);
        $this->assertFileExists(public_path('favicon.svg'));
    }

    public function test_login_page_shows_the_logo_next_to_the_panel_name(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('favicon.svg', false)
            ->assertSee('MovieMind Admin');
    }

    public function test_legacy_favicon_is_not_empty(): void
    {
        // /api/doc and /horizon only ask for /favicon.ico.
        $this->assertGreaterThan(0, filesize(public_path('favicon.ico')));
    }
}
