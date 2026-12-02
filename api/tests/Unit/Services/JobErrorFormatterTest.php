<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Enums\JobErrorType;
use App\Services\JobErrorFormatter;
use RuntimeException;
use Tests\TestCase;

class JobErrorFormatterTest extends TestCase
{
    private JobErrorFormatter $formatter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->formatter = new JobErrorFormatter;
    }

    public function test_quota_error_is_reported_as_quota_exceeded(): void
    {
        $exception = new RuntimeException('AI API returned error: API returned status 429 (insufficient_quota)');

        $error = $this->formatter->formatError($exception, 'squid-game-2021', 'TV_SERIES');

        $this->assertSame(JobErrorType::AI_QUOTA_EXCEEDED->value, $error['type']);
        $this->assertNotSame('', $error['user_message']);
    }

    public function test_quota_error_is_not_retryable(): void
    {
        $exception = new RuntimeException('AI API returned error: API returned status 429 (insufficient_quota)');

        $this->assertFalse($this->formatter->isRetryable($exception));
    }

    public function test_rate_limit_error_stays_retryable(): void
    {
        $exception = new RuntimeException('AI API returned error: API returned status 429 (rate_limit_exceeded)');

        $this->assertSame(JobErrorType::AI_API_ERROR->value, $this->formatter->formatError($exception, 'x', 'MOVIE')['type']);
        $this->assertTrue($this->formatter->isRetryable($exception));
    }

    public function test_unknown_error_stays_retryable(): void
    {
        $this->assertTrue($this->formatter->isRetryable(new RuntimeException('Connection reset')));
    }
}
