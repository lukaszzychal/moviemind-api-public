<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Filament\Resources\ApiKeyResource;
use App\Filament\Resources\TvSeriesResource;
use App\Filament\Resources\TvShowResource;
use Tests\TestCase;

/**
 * Acronyms in the admin menu and page titles keep their capitals.
 */
class AdminResourceLabelsTest extends TestCase
{
    public function test_api_keys_resource_spells_api_in_capitals(): void
    {
        $this->assertSame('API Keys', ApiKeyResource::getNavigationLabel());
        $this->assertSame('API key', ApiKeyResource::getModelLabel());
    }

    public function test_tv_resources_spell_tv_in_capitals(): void
    {
        $this->assertSame('TV Series', TvSeriesResource::getNavigationLabel());
        $this->assertSame('TV series', TvSeriesResource::getModelLabel());
        $this->assertSame('TV Shows', TvShowResource::getNavigationLabel());
        $this->assertSame('TV show', TvShowResource::getModelLabel());
    }
}
