<?php

declare(strict_types=1);

namespace Tests\Unit\Config;

use Laravel\Horizon\ProvisioningPlan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HorizonProvisioningTest extends TestCase
{
    /**
     * Horizon merges every entry of `defaults` into each environment, so a second default
     * supervisor silently runs a duplicate, always-on worker for the same queue.
     */
    #[DataProvider('environments')]
    public function test_default_queue_is_served_by_one_supervisor(string $environment): void
    {
        $supervisors = ProvisioningPlan::get('test-master')->parsed[$environment];

        $this->assertSame(['supervisor-1'], collect($supervisors)->keys()->all());
        $this->assertSame('default', $supervisors['supervisor-1']->queue);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function environments(): array
    {
        return [
            'production' => ['production'],
            'staging' => ['staging'],
            'local' => ['local'],
        ];
    }

    public function test_production_worker_limit_defaults_to_ten(): void
    {
        $this->assertSame(10, $this->productionWorkerLimit());
    }

    public function test_production_worker_limit_can_be_lowered_for_small_hosts(): void
    {
        $_SERVER['HORIZON_MAX_PROCESSES'] = '3';

        try {
            $this->assertSame(3, $this->productionWorkerLimit());
        } finally {
            unset($_SERVER['HORIZON_MAX_PROCESSES']);
        }
    }

    private function productionWorkerLimit(): int
    {
        $config = require config_path('horizon.php');

        return $config['environments']['production']['supervisor-1']['maxProcesses'];
    }
}
