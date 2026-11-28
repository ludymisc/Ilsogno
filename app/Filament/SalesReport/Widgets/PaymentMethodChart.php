<?php

namespace App\Filament\SalesReport\Widgets;

use App\Services\SalesReport;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Contracts\Support\Htmlable;

class PaymentMethodChart extends ChartWidget
{
    use InteractsWithPageFilters;

    public function getHeading(): string | Htmlable | null
    {
        return 'Omzet per Metode Pembayaran';
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        $rows = SalesReport::fromFilters($this->pageFilters)->paymentBreakdown();

        return [
            'datasets' => [
                [
                    'label' => 'Omzet',
                    'data' => $rows->map(fn ($r) => (float) $r->revenue)->all(),
                    'backgroundColor' => ['#f59e0b', '#3b82f6', '#9ca3af', '#10b981'],
                ],
            ],
            'labels' => $rows->map(fn ($r) => SalesReport::paymentLabel($r->payment_method))->all(),
        ];
    }
}