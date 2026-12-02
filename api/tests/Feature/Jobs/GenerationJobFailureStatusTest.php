<?php

declare(strict_types=1);

namespace Tests\Feature\Jobs;

use App\Enums\JobErrorType;
use App\Jobs\RealGenerateMovieJob;
use App\Jobs\RealGeneratePersonJob;
use App\Jobs\RealGenerateTvSeriesJob;
use App\Models\AiJob;
use App\Services\JobStatusService;
use App\Services\OpenAiClientInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * A failed generation must be visible in ai_jobs (not only in the 15-minute cache),
 * with the same error shape for every entity type.
 */
class GenerationJobFailureStatusTest extends TestCase
{
    use RefreshDatabase;

    private const RETRYABLE = 'AI API returned error: API returned status 500';

    public static function failingJobs(): array
    {
        return [
            'movie' => ['MOVIE', fn (string $jobId) => new RealGenerateMovieJob('some-movie-2001', $jobId)],
            'person' => ['PERSON', fn (string $jobId) => new RealGeneratePersonJob('some-person', $jobId)],
            'tv series' => ['TV_SERIES', fn (string $jobId) => new RealGenerateTvSeriesJob('some-series-2021', $jobId)],
        ];
    }

    /**
     * @dataProvider failingJobs
     */
    public function test_permanent_failure_is_stored_in_ai_jobs_with_error_details(string $entity, \Closure $makeJob): void
    {
        $jobId = 'job-'.strtolower($entity);
        $job = $makeJob($jobId);
        app(JobStatusService::class)->initializeStatus($jobId, $entity, $job->slug);

        $job->failed(new RuntimeException(self::RETRYABLE));

        $row = AiJob::where('payload_json->job_id', $jobId)->firstOrFail();
        $this->assertSame('FAILED', $row->status);
        $this->assertSame(JobErrorType::AI_API_ERROR->value, $row->payload_json['error']['type']);
        $this->assertNotEmpty($row->payload_json['error']['user_message']);
    }

    public function test_quota_exceeded_fails_the_job_at_once_instead_of_retrying(): void
    {
        $jobId = 'job-quota';
        app(JobStatusService::class)->initializeStatus($jobId, 'TV_SERIES', 'some-series-2021');
        $client = $this->createMock(OpenAiClientInterface::class);
        $client->method('generateTvSeries')->willReturn([
            'success' => false,
            'error' => 'API returned status 429 (insufficient_quota)',
        ]);
        $job = (new RealGenerateTvSeriesJob('some-series-2021', $jobId))->withFakeQueueInteractions();

        $job->handle($client);

        $job->assertFailed();
        $row = AiJob::where('payload_json->job_id', $jobId)->firstOrFail();
        $this->assertSame('FAILED', $row->status);
        $this->assertSame(JobErrorType::AI_QUOTA_EXCEEDED->value, $row->payload_json['error']['type']);
    }

    public function test_temporary_error_is_rethrown_so_the_queue_retries(): void
    {
        $jobId = 'job-retry';
        app(JobStatusService::class)->initializeStatus($jobId, 'TV_SERIES', 'some-series-2021');
        $client = $this->createMock(OpenAiClientInterface::class);
        $client->method('generateTvSeries')->willReturn(['success' => false, 'error' => 'API returned status 500']);
        $job = (new RealGenerateTvSeriesJob('some-series-2021', $jobId))->withFakeQueueInteractions();

        $this->expectException(RuntimeException::class);

        try {
            $job->handle($client);
        } finally {
            $job->assertNotFailed();
        }
    }
}
