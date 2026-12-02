<?php

namespace Tests\Feature\Admin;

use App\Filament\Widgets\FailedJobsWidget;
use App\Filament\Widgets\JobsChart;
use App\Filament\Widgets\RecentJobsWidget;
use App\Filament\Widgets\StatsOverview;
use App\Models\AiJob;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardWidgetsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['email' => 'admin@moviemind.local']);
        $this->actingAs($this->admin);
    }

    public function test_stats_overview_widget_renders(): void
    {
        Livewire::test(StatsOverview::class)
            ->assertSuccessful();
    }

    public function test_jobs_chart_widget_renders(): void
    {
        Livewire::test(JobsChart::class)
            ->assertSuccessful();
    }

    public function test_jobs_chart_counts_ai_jobs_by_status_in_a_fixed_order(): void
    {
        // Given AI jobs in several states (the queue itself lives in Redis, not in the jobs table)
        foreach (['DONE', 'DONE', 'FAILED', 'PENDING', 'DONE'] as $status) {
            AiJob::create(['entity_type' => 'MOVIE', 'entity_id' => null, 'locale' => 'pl-PL', 'status' => $status]);
        }

        // When the chart builds its data
        $widget = Livewire::test(JobsChart::class)->instance();
        $data = (fn () => $this->getData())->call($widget);

        // Then every status has a bar, including empty ones
        $this->assertSame(['Pending', 'In progress', 'Done', 'Failed'], $data['labels']);
        $this->assertSame([1, 0, 3, 1], $data['datasets'][0]['data']);
    }

    public function test_jobs_chart_shows_zero_bars_without_jobs(): void
    {
        $widget = Livewire::test(JobsChart::class)->instance();
        $data = (fn () => $this->getData())->call($widget);

        $this->assertSame([0, 0, 0, 0], $data['datasets'][0]['data']);
    }

    public function test_recent_jobs_widget_renders(): void
    {
        Livewire::test(RecentJobsWidget::class)
            ->assertSuccessful();
    }

    public function test_failed_jobs_widget_renders(): void
    {
        Livewire::test(FailedJobsWidget::class)
            ->assertSuccessful();
    }
}
