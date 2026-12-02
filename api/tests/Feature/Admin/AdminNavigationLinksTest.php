<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use Filament\Facades\Filament;
use Tests\TestCase;

/**
 * The "System" links in the admin panel must lead to pages that exist.
 */
class AdminNavigationLinksTest extends TestCase
{
    public function test_api_docs_link_opens_the_documentation_page(): void
    {
        $url = collect(Filament::getPanel('admin')->getNavigationItems())
            ->first(fn ($item) => $item->getLabel() === 'API Docs')
            ?->getUrl();

        $this->assertSame('/api/doc', $url);
        $this->get($url)->assertOk();
    }
}
