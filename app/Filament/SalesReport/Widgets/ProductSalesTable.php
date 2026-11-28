<?php

namespace App\Filament\SalesReport\Widgets;

use App\Models\Product;
use App\Services\SalesExcel;
use App\Services\SalesReport;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use OpenSpout\Common\Entity\Style\CellAlignment;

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
                Action::make('exportExcel')
                    ->label('Ekspor Excel')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->action(fn () => $this->exportExcel()),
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

    private function exportExcel()
    {
        $report = $this->report();
        $total = $this->totalRevenue();
        $products = $report->productQuery()->orderByDesc('total_qty')->get();

        $integerQty = $products->every(
            fn (Product $p) => floor((float) $p->total_qty) == (float) $p->total_qty
        );

        $rows = [];
        $sumQty = 0.0;
        $sumRevenue = 0.0;
        $sumShare = 0.0;

        foreach ($products as $index => $p) {
            $qty = (float) $p->total_qty;
            $revenue = (float) $p->total_revenue;
            $share = $total > 0 ? $revenue / $total : 0.0;

            $sumQty += $qty;
            $sumRevenue += $revenue;
            $sumShare += $share;

            $rows[] = [
                $index + 1,
                $p->name,
                $p->sku,
                $qty,
                $qty > 0 ? $revenue / $qty : 0,
                $revenue,
                $share,
            ];
        }

        $rupiah = '"Rp" #,##0';

        return SalesExcel::download(
            filename: 'penjualan-produk-'.$report->filenameSuffix().'.xlsx',
            sheetName: 'Penjualan per Produk',
            title: 'Laporan Penjualan per Produk',
            infoLines: [
                'Periode: '.$report->label(),
                'Hanya transaksi berstatus selesai (completed)',
                'Dicetak: '.now(SalesReport::TIMEZONE)->format('d/m/Y H:i').' WIB',
            ],
            columns: [
                ['label' => 'No', 'width' => 6, 'align' => CellAlignment::CENTER, 'format' => '0'],
                ['label' => 'Produk', 'width' => 32],
                ['label' => 'SKU', 'width' => 16],
                ['label' => 'Qty Terjual', 'width' => 14, 'align' => CellAlignment::RIGHT, 'format' => $integerQty ? '#,##0' : '#,##0.###'],
                ['label' => 'Harga Rata-rata', 'width' => 18, 'align' => CellAlignment::RIGHT, 'format' => $rupiah],
                ['label' => 'Omzet', 'width' => 18, 'align' => CellAlignment::RIGHT, 'format' => $rupiah],
                ['label' => '% Kontribusi', 'width' => 14, 'align' => CellAlignment::RIGHT, 'format' => '0.0%'],
            ],
            rows: $rows,
            totals: [null, 'TOTAL', null, $sumQty, null, $sumRevenue, $sumShare],
        );
    }
}