<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\TmdbSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TmdbSnapshotWithoutEntityTest extends TestCase
{
    use RefreshDatabase;

    public function test_snapshot_can_be_saved_before_the_entity_exists(): void
    {
        $snapshot = TmdbSnapshot::create([
            'entity_type' => 'TV_SERIES',
            'entity_id' => null,
            'tmdb_id' => 93405,
            'tmdb_type' => 'tv',
            'raw_data' => ['id' => 93405, 'name' => 'Squid Game'],
            'fetched_at' => now(),
        ]);

        $this->assertNull($snapshot->fresh()->entity_id);
    }
}
