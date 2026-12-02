<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Models\AiJob;
use Filament\Widgets\ChartWidget;

/**
 * AI generation jobs per status. The queue itself runs on Redis, so the
 * database jobs table stays empty and cannot show this.
 */
class JobsChart extends ChartWidget
{
    protected static ?string $heading = 'AI jobs by status';

    protected static ?int $sort = 2;

    /** Status => [label, bar colour], in the order a job moves through them. */
    private const STATUSES = [
        'PENDING' => ['Pending', '#f59e0b'],
        'IN_PROGRESS' => ['In progress', '#3b82f6'],
        'DONE' => ['Done', '#22c55e'],
        'FAILED' => ['Failed', '#ef4444'],
    ];

    protected function getData(): array
    {
        $counts = AiJob::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'datasets' => [
                [
                    'label' => 'AI jobs',
                    'data' => array_map(
                        fn (string $status): int => (int) ($counts[$status] ?? 0),
                        array_keys(self::STATUSES),
                    ),
                    'backgroundColor' => array_column(self::STATUSES, 1),
                ],
            ],
            'labels' => array_column(self::STATUSES, 0),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
