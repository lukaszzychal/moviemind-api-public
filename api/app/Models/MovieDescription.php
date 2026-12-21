<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ContextTag;
use App\Enums\DescriptionOrigin;
use App\Enums\Locale as LocaleEnum;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Log;

/**
 * @property string $id UUIDv7 primary key
 * @property string $movie_id UUIDv7 foreign key
 */
class MovieDescription extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'movie_id',
        'locale',
        'text',
        'context_tag',
        'origin',
        'ai_model',
        'version_number',
        'archived_at',
    ];

    protected $casts = [
        'locale' => LocaleEnum::class,
        // context_tag is handled by getter to allow fallback for invalid values
        'origin' => DescriptionOrigin::class,
        'archived_at' => 'datetime',
        'version_number' => 'integer',
    ];

    /**
     * Get the context_tag attribute with fallback for invalid values.
     * If database contains invalid enum value (e.g., "DEFAULT_2"), fallback to DEFAULT.
     */
    public function getContextTagAttribute($value): ?ContextTag
    {
        if ($value === null) {
            return null;
        }

        // If already a ContextTag enum, return as-is
        if ($value instanceof ContextTag) {
            return $value;
        }

        // Try to cast string to enum
        try {
            return ContextTag::from($value);
        } catch (\ValueError $e) {
            // Invalid enum value (e.g., "DEFAULT_2") - fallback to DEFAULT
            Log::warning('Invalid context_tag value in database, falling back to DEFAULT', [
                'movie_id' => $this->movie_id,
                'description_id' => $this->id,
                'invalid_value' => $value,
            ]);

            return ContextTag::DEFAULT;
        }
    }

    /**
     * Convert the model instance to an array, ensuring context_tag is serialized as string.
     */
    public function toArray(): array
    {
        $array = parent::toArray();

        // Convert context_tag enum to string value for JSON serialization
        if (isset($array['context_tag']) && $array['context_tag'] instanceof ContextTag) {
            $array['context_tag'] = $array['context_tag']->value;
        }

        return $array;
    }

    public function movie(): BelongsTo
    {
        return $this->belongsTo(Movie::class);
    }

    /**
     * Get AI generation metrics for this description's movie (helper method).
     * This is a more direct way to get metrics by accessing the movie's slug.
     */
    public function getAiMetrics(): Collection
    {
        if (! $this->relationLoaded('movie')) {
            $this->load('movie');
        }

        if (! $this->movie || ! $this->movie->slug) {
            return collect();
        }

        return AiGenerationMetric::where('entity_type', 'MOVIE')
            ->where('entity_slug', $this->movie->slug)
            ->get();
    }
}
