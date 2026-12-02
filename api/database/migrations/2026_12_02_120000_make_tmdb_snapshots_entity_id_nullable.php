<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TmdbVerificationService saves a snapshot before the movie, person or series exists
 * (entity_id is filled in later), so the column must accept NULL.
 * Dropping NOT NULL is a metadata-only change in PostgreSQL: no table rewrite, no long lock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tmdb_snapshots', function (Blueprint $table): void {
            $table->uuid('entity_id')->nullable()->comment('FK to movies/people/etc (UUID); NULL until the entity exists')->change();
        });
    }

    /**
     * Rows still waiting for their entity have no value to restore, so they are removed first.
     */
    public function down(): void
    {
        DB::table('tmdb_snapshots')->whereNull('entity_id')->delete();

        Schema::table('tmdb_snapshots', function (Blueprint $table): void {
            $table->uuid('entity_id')->nullable(false)->comment('FK to movies/people/etc (UUID)')->change();
        });
    }
};
