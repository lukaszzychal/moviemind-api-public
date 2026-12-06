<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Movie;
use App\Models\MovieDescription;
use App\Models\TvSeries;
use App\Models\TvSeriesDescription;
use App\Models\TvShow;
use App\Models\TvShowDescription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * context_tag is nullable in the database, so a default description without a style
 * must still serialise instead of failing with a 500.
 */
class DefaultDescriptionWithoutContextTagTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array']);
        Cache::flush();
    }

    public function test_movie_with_untagged_default_description_is_served(): void
    {
        // Given a movie whose default description has no context tag
        $movie = Movie::factory()->create(['slug' => 'untagged-movie-2001']);
        $description = MovieDescription::create([
            'movie_id' => $movie->id,
            'locale' => 'en-US',
            'text' => 'A description without a style.',
            'context_tag' => null,
            'origin' => 'GENERATED',
            'ai_model' => 'gpt-4o-mini',
        ]);
        $movie->update(['default_description_id' => $description->id]);

        // When it is listed and shown, Then both answer with a null context tag
        $this->getJson('/api/v1/movies')->assertOk();
        $this->getJson('/api/v1/movies/untagged-movie-2001')
            ->assertOk()
            ->assertJsonPath('default_description.context_tag', null);
    }

    public function test_tv_series_with_untagged_default_description_is_served(): void
    {
        $series = TvSeries::factory()->create(['slug' => 'untagged-series-2001']);
        $description = TvSeriesDescription::factory()->create(['tv_series_id' => $series->id, 'context_tag' => null]);
        $series->update(['default_description_id' => $description->id]);

        $this->getJson('/api/v1/tv-series')->assertOk();
        $this->getJson('/api/v1/tv-series/untagged-series-2001')
            ->assertOk()
            ->assertJsonPath('default_description.context_tag', null);
    }

    public function test_tv_show_with_untagged_default_description_is_served(): void
    {
        $show = TvShow::factory()->create(['slug' => 'untagged-show-2001']);
        $description = TvShowDescription::factory()->create(['tv_show_id' => $show->id, 'context_tag' => null]);
        $show->update(['default_description_id' => $description->id]);

        $this->getJson('/api/v1/tv-shows')->assertOk();
        $this->getJson('/api/v1/tv-shows/untagged-show-2001')
            ->assertOk()
            ->assertJsonPath('default_description.context_tag', null);
    }
}
