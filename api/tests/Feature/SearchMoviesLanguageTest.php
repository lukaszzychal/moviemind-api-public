<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Movie;
use App\Models\MovieDescription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Pennant\Feature;
use Tests\TestCase;

/**
 * A local search result previews the description in the language the site asks for
 * (Accept-Language), not whichever description happens to be the default.
 */
class SearchMoviesLanguageTest extends TestCase
{
    use RefreshDatabase;

    private const ENGLISH = 'An English description of a caped vigilante.';

    private const POLISH = 'Polski opis zamaskowanego mściciela.';

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array']);
        Cache::flush();
        Feature::deactivate('tmdb_verification');

        // Given a movie whose default description is Polish, with an English one next to it
        $movie = Movie::create(['title' => 'Caped Vigilante', 'slug' => 'caped-vigilante-2008', 'release_year' => 2008]);
        $this->describe($movie, 'en-US');
        $polish = $this->describe($movie, 'pl-PL');
        $movie->update(['default_description_id' => $polish->id]);
    }

    public function test_english_site_gets_the_english_preview(): void
    {
        $this->assertSame(self::ENGLISH, $this->preview('en'));
    }

    public function test_polish_site_gets_the_polish_preview(): void
    {
        $this->assertSame(self::POLISH, $this->preview('pl'));
    }

    public function test_language_without_a_description_falls_back_to_the_default(): void
    {
        $this->assertSame(self::POLISH, $this->preview('de'));
    }

    public function test_cached_results_do_not_leak_between_languages(): void
    {
        $this->preview('pl');

        $this->assertSame(self::ENGLISH, $this->preview('en'));
    }

    private function describe(Movie $movie, string $locale): MovieDescription
    {
        return MovieDescription::create([
            'movie_id' => $movie->id,
            'locale' => $locale,
            'text' => $locale === 'pl-PL' ? self::POLISH : self::ENGLISH,
            'context_tag' => 'modern',
            'origin' => 'GENERATED',
            'ai_model' => 'gpt-4o-mini',
        ]);
    }

    private function preview(string $language): string
    {
        $response = $this->getJson('/api/v1/movies/search?q=Caped', ['Accept-Language' => $language])->assertOk();

        $local = collect($response->json('results'))->firstWhere('slug', 'caped-vigilante-2008');
        $this->assertNotNull($local, 'the local movie should be in the results');

        return $local['overview'];
    }
}
