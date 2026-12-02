<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Tests must never reach the development database or the real queue, even when
 * the Docker container exports DB_DATABASE=moviemind and QUEUE_CONNECTION=redis.
 */
class TestEnvironmentIsolationTest extends TestCase
{
    public function test_tests_use_the_test_database(): void
    {
        $database = (string) config('database.connections.'.config('database.default').'.database');

        // Parallel runs append a suffix, e.g. moviemind_test_test_1.
        $this->assertStringStartsWith('moviemind_test', $database);
    }

    public function test_tests_run_jobs_synchronously_and_keep_sessions_in_memory(): void
    {
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('testing', app()->environment());
    }
}
