<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\GetRelatedMoviesAction;
use App\Actions\QueueMovieGenerationAction;
use App\Enums\Locale as LocaleEnum;
use App\Helpers\GenerationRequestNormalizer;
use App\Helpers\SlugValidator;
use App\Helpers\UuidValidator;
use App\Http\Concerns\BuildsPaginationResponse;
use App\Http\Concerns\ParsesBulkParameters;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkMoviesRequest;
use App\Http\Requests\CompareMoviesRequest;
use App\Http\Requests\ReportMovieRequest;
use App\Http\Requests\SearchMovieRequest;
use App\Http\Resources\MovieResource;
use App\Http\Responses\MovieResponseFormatter;
use App\Models\Movie;
use App\Models\TmdbSnapshot;
use App\Repositories\MovieRepository;
use App\Services\BulkRetrievalService;
use App\Services\EntityVerificationServiceInterface;
use App\Services\HateoasService;
use App\Services\MovieCollectionService;
use App\Services\MovieComparisonService;
use App\Services\MovieReportService;
use App\Services\MovieRetrievalService;
use App\Services\MovieSearchService;
use App\Services\TmdbVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MovieController extends Controller
{
    use BuildsPaginationResponse;
    use ParsesBulkParameters;

    public function __construct(
        private readonly MovieRepository $movieRepository,
        private readonly HateoasService $hateoas,
        private readonly QueueMovieGenerationAction $queueMovieGenerationAction,
        private readonly EntityVerificationServiceInterface $tmdbVerificationService,
        private readonly MovieSearchService $movieSearchService,
        private readonly MovieRetrievalService $movieRetrievalService,
        private readonly MovieResponseFormatter $responseFormatter,
        private readonly MovieReportService $movieReportService,
        private readonly MovieCollectionService $movieCollectionService,
        private readonly MovieComparisonService $movieComparisonService,
        private readonly BulkRetrievalService $bulkRetrievalService,
        private readonly GetRelatedMoviesAction $getRelatedMoviesAction
    ) {}

    public function index(Request $request): JsonResponse
    {
        // Check if slugs parameter is provided (bulk retrieve)
        $slugsParam = $request->query('slugs');
        if ($slugsParam !== null) {
            return $this->handleBulkRetrieve($request);
        }

        // Normal search
        $q = $request->query('q');
        $limit = (int) $request->query('per_page', 50);
        $movies = $this->movieRepository->searchMovies($q, $limit);

        $data = $movies->getCollection()->map(function (Movie $movie) {
            $resource = MovieResource::make($movie)->additional([
                '_links' => $this->hateoas->movieLinks($movie),
            ]);

            return $resource->resolve();
        });

        return response()->json([
            'data' => $data,
            'pagination' => $this->buildPaginationMeta($movies),
        ]);
    }

    /**
     * Handle bulk retrieve via GET /movies?slugs=...
     */
    private function handleBulkRetrieve(Request $request): JsonResponse
    {
        $slugsResult = $this->parseSlugsParam($request);
        if ($slugsResult instanceof JsonResponse) {
            return $slugsResult;
        }

        $includeResult = $this->parseIncludeParam($request, ['descriptions', 'people', 'genres']);
        if ($includeResult instanceof JsonResponse) {
            return $includeResult;
        }

        $result = $this->bulkRetrievalService->retrieve(
            $this->movieRepository,
            $slugsResult,
            $includeResult,
            function (Movie $movie) {
                return MovieResource::make($movie)->additional([
                    '_links' => $this->hateoas->movieLinks($movie),
                ])->resolve();
            }
        );

        return response()->json($result, 200);
    }

    /**
     * Search for movies with advanced criteria (local + external).
     */
    public function search(SearchMovieRequest $request): JsonResponse
    {
        $criteria = $request->getSearchCriteria();
        $searchResult = $this->movieSearchService->search($criteria);

        // If searchResult has results (found, partial, or ambiguous), return it immediately
        // For search endpoint, ambiguous results should return 200 (not 300) with normal structure
        // Don't try fallback logic if we already have results
        if (! $searchResult->isEmpty()) {
            // For search endpoint, always return 200 with normal structure (even if ambiguous)
            // Use toArray() directly to get consistent structure
            return response()->json($searchResult->toArray(), 200);
        }

        // Fallback: If no results found and query looks like a slug, try to verify it in TMDB and queue generation
        if (! empty($criteria['q'])) {
            $query = $criteria['q'];

            // Check if query is already in slug format (contains hyphens, no spaces, lowercase)
            // or try converting it to slug format
            $potentialSlug = preg_match('/^[a-z0-9-]+$/', $query) ? $query : Str::slug($query);

            $validation = SlugValidator::validateMovieSlug($potentialSlug);

            if ($validation['valid']) {
                // First try: use retrieveMovie (which uses verifyMovie - exact match)
                $result = $this->movieRetrievalService->retrieveMovie($potentialSlug, null);

                // Only queue generation if it's a valid single match, not disambiguation
                if ($result->isGenerationQueued() && ! $result->isDisambiguation()) {
                    return $this->responseFormatter->formatGenerationQueued($result->getAdditionalData() ?? []);
                }

                // Second try: if verifyMovie didn't find it (e.g., wrong year in slug),
                // try searching TMDB and matching by generated slug
                $parsed = Movie::parseSlug($potentialSlug);
                $title = $parsed['title'];

                // Search TMDB with title (without year, as year in slug might be wrong)
                $tmdbResults = $this->tmdbVerificationService->searchMovies($title, 10);

                foreach ($tmdbResults as $tmdbMovie) {
                    $year = ! empty($tmdbMovie['release_date']) ? (int) substr($tmdbMovie['release_date'], 0, 4) : null;
                    $director = $tmdbMovie['director'] ?? null;
                    $generatedSlug = Movie::generateSlug($tmdbMovie['title'], $year, $director);

                    // If generated slug matches potential slug, queue generation
                    if ($generatedSlug === $potentialSlug) {
                        $generationResult = $this->queueMovieGenerationAction->handle(
                            $potentialSlug,
                            confidence: $validation['confidence'],
                            locale: LocaleEnum::EN_US->value,
                            tmdbData: $tmdbMovie
                        );

                        return $this->responseFormatter->formatGenerationQueued($generationResult);
                    }
                }
            }
        }

        return $this->responseFormatter->formatSearchResult($searchResult);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $descriptionId = UuidValidator::normalize($request->query('description_id'));
        if ($descriptionId === false) {
            return $this->responseFormatter->formatError(trans('api.general.invalid_param', ['param' => 'description_id']), 422);
        }

        // Extract and validate locale parameter (null if not provided, 'en-US' if invalid)
        $localeParam = $request->query('locale');
        $locale = $localeParam !== null ? (GenerationRequestNormalizer::normalizeLocale($localeParam) ?? 'en-US') : null;

        // Handle disambiguation selection (special case - user selects specific slug from disambiguation)
        // Note: Disambiguation now uses slugs instead of tmdb_id
        $selectedSlug = $request->query('slug');
        if ($selectedSlug !== null) {
            return $this->handleDisambiguationSelection($slug, (string) $selectedSlug);
        }

        $result = $this->movieRetrievalService->retrieveMovie($slug, $descriptionId, $locale);

        $response = $this->responseFormatter->formatFromResult($result, $slug, $locale);

        // Cache successful responses (but not disambiguation - they should be fresh)
        if ($result->isFound() && ! $result->isCached() && ! $result->isDisambiguation()) {
            $responseData = json_decode($response->getContent(), true);
            $this->movieRetrievalService->putCache($slug, $descriptionId, $locale, $responseData);
        }

        return $response;
    }

    /**
     * Handle disambiguation selection when user chooses specific movie by slug.
     * This method is called when user selects a slug from disambiguation options.
     */
    private function handleDisambiguationSelection(string $originalSlug, string $selectedSlug): JsonResponse
    {
        // Find movie by selected slug
        $movie = $this->movieRepository->findBySlugWithRelations($selectedSlug);

        if (! $movie) {
            // Movie doesn't exist yet - need to find it in TMDb and create it
            // Search for movies matching the original slug
            $searchResults = $this->tmdbVerificationService->searchMovies($originalSlug, 10);

            // Find the one that matches the selected slug
            $selectedMovie = null;
            foreach ($searchResults as $result) {
                $year = ! empty($result['release_date']) ? substr($result['release_date'], 0, 4) : null;
                $director = $result['director'] ?? null;
                $generatedSlug = Movie::generateSlug($result['title'], $year ? (int) $year : null, $director);

                if ($generatedSlug === $selectedSlug) {
                    $selectedMovie = $result;
                    break;
                }
            }

            if (! $selectedMovie) {
                return $this->responseFormatter->formatDisambiguationSelectionNotFound();
            }

            // Re-validate slug for confidence score
            $validation = SlugValidator::validateMovieSlug($selectedSlug);
            $generationResult = $this->queueMovieGenerationAction->handle(
                $selectedSlug,
                confidence: $validation['confidence'],
                locale: LocaleEnum::EN_US->value,
                tmdbData: $selectedMovie
            );

            return $this->responseFormatter->formatGenerationQueued($generationResult);
        }

        // Movie exists - return it directly
        $result = $this->movieRetrievalService->retrieveMovie($selectedSlug, null);

        return $this->responseFormatter->formatFromResult($result, $selectedSlug);
    }

    /**
     * Generate cache key for movie response.
     *
     * @param  string  $slug  Movie slug
     * @param  string|null  $descriptionId  Description ID (UUID) or null
     * @return string Cache key
     */

    /**
     * Refresh movie data from TMDb.
     */
    public function refresh(string $slug): JsonResponse
    {
        $movie = $this->movieRepository->findBySlugWithRelations($slug);
        if (! $movie) {
            return $this->responseFormatter->formatNotFound();
        }

        // Find existing snapshot
        $snapshot = TmdbSnapshot::where('entity_type', 'MOVIE')
            ->where('entity_id', $movie->id)
            ->first();

        if (! $snapshot) {
            return $this->responseFormatter->formatRefreshNoSnapshot();
        }

        // Refresh movie details from TMDb
        /** @var TmdbVerificationService $tmdbService */
        $tmdbService = $this->tmdbVerificationService;
        $freshData = $tmdbService->refreshMovieDetails($snapshot->tmdb_id);
        if (! $freshData) {
            return $this->responseFormatter->formatRefreshFailed();
        }

        // Update snapshot with fresh data
        $snapshot->update([
            'raw_data' => $freshData,
            'fetched_at' => now(),
        ]);

        // Invalidate cache
        $this->movieRetrievalService->forgetCache($slug);

        return $this->responseFormatter->formatRefreshSuccess($slug, $movie->id);
    }

    /**
     * Get related movies for a given movie.
     *
     * Supports filtering by relationship type:
     * - ?type=collection - Only collection relationships (sequels, prequels, etc.)
     * - ?type=similar - Only similar movies (from TMDB API, cached)
     * - ?type=all or no filter - Both collection and similar movies
     *
     * @author MovieMind API Team
     */
    public function related(Request $request, string $slug): JsonResponse
    {
        $movie = $this->movieRepository->findBySlugWithRelations($slug);
        if (! $movie) {
            return $this->responseFormatter->formatNotFound();
        }

        try {
            $result = $this->getRelatedMoviesAction->handle($movie, $request);
        } catch (\InvalidArgumentException $e) {
            return $this->responseFormatter->formatError($e->getMessage(), 422);
        }

        return response()->json($result);
    }

    /**
     * Get collection for a movie (all movies in the same TMDb collection).
     *
     * @return JsonResponse Collection data with movies or 404 if not found
     */
    public function collection(string $slug): JsonResponse
    {
        $collectionData = $this->movieCollectionService->getCollectionByMovieSlug($slug);

        if (! $collectionData) {
            return $this->responseFormatter->formatNotFound();
        }

        // Format response with HATEOAS links
        $response = response()->json([
            'collection' => $collectionData['collection'],
            'movies' => $collectionData['movies'],
            '_links' => [
                'self' => url('/api/v1/movies/'.$slug.'/collection'),
            ],
        ], 200);

        return $response;
    }

    public function report(ReportMovieRequest $request, string $slug): JsonResponse
    {
        $movie = $this->movieRepository->findBySlugWithRelations($slug);

        if ($movie === null) {
            return $this->responseFormatter->formatNotFound();
        }

        $validated = $request->validated();
        $report = $this->movieReportService->createReport($movie, $validated);

        return response()->json([
            'data' => [
                'id' => $report->id,
                'movie_id' => $report->movie_id,
                'description_id' => $report->description_id,
                'type' => $report->type->value,
                'message' => $report->message,
                'suggested_fix' => $report->suggested_fix,
                'status' => $report->status->value,
                'priority_score' => (float) $report->priority_score,
                'created_at' => $report->created_at->toIso8601String(),
            ],
        ], 201);
    }

    /**
     * Bulk retrieve multiple movies by slugs.
     */
    public function bulk(BulkMoviesRequest $request): JsonResponse
    {
        $slugs = $request->getSlugs();
        $include = $request->getInclude();

        $result = $this->bulkRetrievalService->retrieve(
            $this->movieRepository,
            $slugs,
            $include,
            function (Movie $movie) {
                return MovieResource::make($movie)->additional([
                    '_links' => $this->hateoas->movieLinks($movie),
                ])->resolve();
            }
        );

        return response()->json($result, 200);
    }

    /**
     * Compare two movies.
     */
    public function compare(CompareMoviesRequest $request): JsonResponse
    {
        $slug1 = $request->validated()['slug1'];
        $slug2 = $request->validated()['slug2'];

        try {
            $comparison = $this->movieComparisonService->compare($slug1, $slug2);

            return response()->json($comparison);
        } catch (\InvalidArgumentException $e) {
            return $this->responseFormatter->formatNotFound();
        }
    }
}
