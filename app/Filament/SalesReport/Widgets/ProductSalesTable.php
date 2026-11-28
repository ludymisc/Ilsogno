<?php

namespace App\Filament\SalesReport\Widgets;

use App\Models\Product;
use App\Services\SalesReport;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class ProductSalesTable extends TableWidget
{
    use InteractsWithPageFilters;

    protected int | string | array $columnSpan = 'full';

    private ?float $revenueCache = null;

    public function table(Table $table): Table
    {
        return $table
            ->heading('Penjualan per Produk')
            ->query(fn (): Builder => $this->report()->productQuery())
            ->columns([
                TextColumn::make('name')
                    ->label('Produk')
                    ->searchable(),

                TextColumn::make('total_qty')
                    ->label('Qty Terjual')
                    ->sortable()
                    ->alignEnd()
                    ->formatStateUsing(fn ($state) => SalesReport::number($state)),

                TextColumn::make('avg_price')
                    ->label('Harga Rata-rata')
                    ->alignEnd()
                    ->state(fn (Product $record) => (float) $record->total_qty > 0
                        ? (float) $record->total_revenue / (float) $record->total_qty
                        : 0)
                    ->formatStateUsing(fn ($state) => SalesReport::rupiah($state)),

                TextColumn::make('total_revenue')
                    ->label('Omzet')
                    ->sortable()
                    ->alignEnd()
                    ->formatStateUsing(fn ($state) => SalesReport::rupiah($state)),

                TextColumn::make('contribution')
                    ->label('% Kontribusi')
                    ->alignEnd()
                    ->state(function (Product $record): float {
                        $total = $this->totalRevenue();

                        return $total > 0 ? ((float) $record->total_revenue / $total) * 100 : 0;
                    })
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 1, ',', '.').'%'),
            ])
            ->defaultSort('total_qty', 'desc')
            ->headerActions([
                Action::make('exportCsv')
                    ->label('Ekspor CSV')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->action(fn () => $this->exportCsv()),
            ])
            ->paginated([10, 25, 50])
            ->emptyStateHeading('Belum ada penjualan selesai pada periode ini');
    }

    private function report(): SalesReport
    {
        return SalesReport::fromFilters($this->pageFilters);
    }

    private function totalRevenue(): float
    {
        return $this->revenueCache ??= $this->report()->kpis()['revenue'];
    }

    private function exportCsv()
    {
        $report = $this->report();
        $total = $this->totalRevenue();

        $rows = $report->productQuery()->orderByDesc('total_qty')->get()->map(function (Product $p) use ($total) {
            $qty = (float) $p->total_qty;
            $revenue = (float) $p->total_revenue;

            return [
                $p->name,
                $p->sku,
                SalesReport::number($qty),
                round($qty > 0 ? $revenue / $qty : 0),
                round($revenue),
                $total > 0 ? round(($revenue / $total) * 100, 1) : 0,
            ];
        });

        return SalesReport::csvResponse(
            'penjualan-produk-'.$report->filenameSuffix().'.csv',
            ['Produk', 'SKU', 'Qty Terjual', 'Harga Rata-rata', 'Omzet', '% Kontribusi'],
            $rows,
        );
    }
}