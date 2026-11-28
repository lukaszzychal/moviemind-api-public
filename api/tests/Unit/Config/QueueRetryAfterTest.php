<?php

declare(strict_types=1);

namespace Tests\Unit\Config;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\TestCase;

class QueueRetryAfterTest extends TestCase
{
    /**
     * A job still running after `retry_after` is handed to a second worker. For AI jobs that
     * means generating, and paying for, the same content twice.
     */
    #[DataProvider('connections')]
    public function test_retry_after_exceeds_the_longest_job_timeout(string $connection): void
    {
        $longestTimeout = $this->longestJobTimeout();

        $this->assertGreaterThanOrEqual(120, $longestTimeout);
        $this->assertGreaterThan($longestTimeout, config("queue.connections.{$connection}.retry_after"));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function connections(): array
    {
        return [
            'redis' => ['redis'],
            'database' => ['database'],
        ];
    }

    private function longestJobTimeout(): int
    {
        return (int) collect(File::allFiles(app_path('Jobs')))
            ->map(fn ($file): string => 'App\\Jobs\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname()))
            ->filter(fn (string $class): bool => is_subclass_of($class, ShouldQueue::class))
            ->map(fn (string $class): int => (int) ((new ReflectionClass($class))->getDefaultProperties()['timeout'] ?? 0))
            ->max();
    }
}
