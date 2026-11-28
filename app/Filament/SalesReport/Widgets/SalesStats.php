<?php

namespace App\Filament\SalesReport\Widgets;

use App\Services\SalesReport;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class SalesStats extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected function getStats(): array
    {
        $report = SalesReport::fromFilters($this->pageFilters);
        $now = $report->kpis();
        $before = $report->previous()->kpis();
        $vs = $report->previousLabel();

        return [
            $this->stat('Total Omzet', SalesReport::rupiah($now['revenue']), $now['revenue'], $before['revenue'], $vs),
            $this->stat('Jumlah Transaksi', SalesReport::number($now['orders']), $now['orders'], $before['orders'], $vs),
            $this->stat('Item Terjual', SalesReport::number($now['items']), $now['items'], $before['items'], $vs),
            $this->stat('Rata-rata per Transaksi', SalesReport::rupiah($now['aov']), $now['aov'], $before['aov'], $vs),
            Stat::make('Pesanan Dibatalkan', SalesReport::number($report->cancelledCount()))
                ->description('Tidak dihitung ke omzet')
                ->color('gray'),
        ];
    }

    private function stat(string $label, string $value, float|int $now, float|int $before, string $vs): Stat
    {
        $stat = Stat::make($label, $value);
        $delta = SalesReport::delta((float) $now, (float) $before);

        if ($delta === null) {
            return $stat->description("Belum ada data {$vs}")->color('gray');
        }

        $up = $delta >= 0;

        return $stat
            ->description(($up ? '+' : '').number_format($delta, 1, ',', '.')."% dari {$vs}")
            ->descriptionIcon($up ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down')
            ->color($up ? 'success' : 'danger');
    }
}