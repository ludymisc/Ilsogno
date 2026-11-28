<?php

namespace App\Filament\SalesReport\Widgets;

use App\Services\SalesReport;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Contracts\Support\Htmlable;

class SalesTrendChart extends ChartWidget
{
    use InteractsWithPageFilters;

    protected int | string | array $columnSpan = 'full';

    public function getHeading(): string | Htmlable | null
    {
        $report = SalesReport::fromFilters($this->pageFilters);
        $unit = match ($report->type) {
            'daily' => 'per jam',
            'monthly' => 'per hari',
            default => 'per bulan',
        };

        return "Tren Omzet {$unit} - {$report->label()}";
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $report = SalesReport::fromFilters($this->pageFilters);
        $labels = $report->labels();
        $count = count($labels);

        $previous = array_pad(array_slice($report->previous()->revenueSeries(), 0, $count), $count, 0.0);

        return [
            'datasets' => [
                [
                    'label' => 'Periode ini',
                    'data' => $report->revenueSeries(),
                    'borderColor' => '#f59e0b',
                    'backgroundColor' => 'rgba(245, 158, 11, 0.15)',
                    'fill' => true,
                    'tension' => 0.3,
                ],
                [
                    'label' => ucfirst($report->previousLabel()),
                    'data' => $previous,
                    'borderColor' => '#9ca3af',
                    'borderDash' => [5, 5],
                    'fill' => false,
                    'tension' => 0.3,
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getOptions(): array | RawJs | null
    {
        return RawJs::make(<<<'JS'
        {
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { callback: (value) => 'Rp ' + Number(value).toLocaleString('id-ID') },
                },
            },
            plugins: {
                tooltip: {
                    callbacks: {
                        label: (ctx) => ctx.dataset.label + ': Rp ' + Number(ctx.parsed.y).toLocaleString('id-ID'),
                    },
                },
            },
        }
        JS);
    }
}