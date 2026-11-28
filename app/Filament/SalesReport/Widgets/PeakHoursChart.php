<?php

namespace App\Filament\SalesReport\Widgets;

use App\Services\SalesReport;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Contracts\Support\Htmlable;

class PeakHoursChart extends ChartWidget
{
    use InteractsWithPageFilters;

    protected int | string | array $columnSpan = 'full';

    public function getHeading(): string | Htmlable | null
    {
        return 'Jam Tersibuk (jumlah transaksi)';
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $counts = SalesReport::fromFilters($this->pageFilters)->hourlyOrders();

        return [
            'datasets' => [
                [
                    'label' => 'Transaksi',
                    'data' => $counts,
                    'backgroundColor' => '#3b82f6',
                ],
            ],
            'labels' => array_map(fn (int $h) => sprintf('%02d:00', $h), range(0, 23)),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => ['legend' => ['display' => false]],
            'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]],
        ];
    }
}