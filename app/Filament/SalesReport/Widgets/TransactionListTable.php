<?php

namespace App\Filament\SalesReport\Widgets;

use App\Models\Transaction;
use App\Services\SalesExcel;
use App\Services\SalesReport;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use OpenSpout\Common\Entity\Style\CellAlignment;

class TransactionListTable extends TableWidget
{
    use InteractsWithPageFilters;

    protected int | string | array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Daftar Transaksi Selesai')
            ->query(fn (): Builder => $this->report()->transactionsQuery()->with('items.product'))
            ->columns([
                TextColumn::make('transaction_code')
                    ->label('Kode')
                    ->fontFamily('mono')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label('Waktu (WIB)')
                    ->dateTime('d M Y, H:i', SalesReport::TIMEZONE)
                    ->sortable(),

                TextColumn::make('items_summary')
                    ->label('Item')
                    ->state(fn (Transaction $record) => $this->itemsSummary($record))
                    ->wrap(),

                TextColumn::make('payment_method')
                    ->label('Pembayaran')
                    ->badge()
                    ->formatStateUsing(fn ($state) => SalesReport::paymentLabel($state)),

                TextColumn::make('total_amount')
                    ->label('Total')
                    ->alignEnd()
                    ->sortable()
                    ->formatStateUsing(fn ($state) => SalesReport::rupiah($state)),
            ])
            ->defaultSort('created_at', 'desc')
            ->headerActions([
                Action::make('exportExcel')
                    ->label('Ekspor Excel')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->action(fn () => $this->exportExcel()),
            ])
            ->paginated([10, 25, 50])
            ->emptyStateHeading('Belum ada transaksi selesai pada periode ini');
    }

    private function report(): SalesReport
    {
        return SalesReport::fromFilters($this->pageFilters);
    }

    private function itemsSummary(Transaction $transaction): string
    {
        return $transaction->items
            ->map(fn ($item) => ($item->product?->name ?? 'Produk dihapus').' x'.SalesReport::number($item->quantity))
            ->join(', ');
    }

    private function exportExcel()
    {
        $report = $this->report();

        $transactions = $report->transactionsQuery()
            ->with('items.product')
            ->orderBy('created_at')
            ->get();

        $rows = [];
        $sumTotal = 0.0;

        foreach ($transactions as $index => $t) {
            $amount = (float) $t->total_amount;
            $sumTotal += $amount;

            $rows[] = [
                $index + 1,
                $t->transaction_code,
                $t->created_at->copy()->setTimezone(SalesReport::TIMEZONE)->format('d/m/Y H:i'),
                $this->itemsSummary($t),
                SalesReport::paymentLabel($t->payment_method),
                $amount,
            ];
        }

        return SalesExcel::download(
            filename: 'transaksi-'.$report->filenameSuffix().'.xlsx',
            sheetName: 'Transaksi Selesai',
            title: 'Daftar Transaksi Selesai',
            infoLines: [
                'Periode: '.$report->label(),
                'Hanya transaksi berstatus selesai (completed)',
                'Dicetak: '.now(SalesReport::TIMEZONE)->format('d/m/Y H:i').' WIB',
            ],
            columns: [
                ['label' => 'No', 'width' => 6, 'align' => CellAlignment::CENTER, 'format' => '0'],
                ['label' => 'Kode', 'width' => 22],
                ['label' => 'Waktu (WIB)', 'width' => 18, 'align' => CellAlignment::CENTER],
                ['label' => 'Item', 'width' => 60, 'wrap' => true],
                ['label' => 'Pembayaran', 'width' => 14, 'align' => CellAlignment::CENTER],
                ['label' => 'Total', 'width' => 18, 'align' => CellAlignment::RIGHT, 'format' => '"Rp" #,##0'],
            ],
            rows: $rows,
            totals: [null, 'TOTAL', count($rows).' transaksi', null, null, $sumTotal],
        );
    }
}