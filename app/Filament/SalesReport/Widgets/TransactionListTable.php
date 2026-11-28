<?php

namespace App\Filament\SalesReport\Widgets;

use App\Models\Transaction;
use App\Services\SalesReport;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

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
                Action::make('exportCsv')
                    ->label('Ekspor CSV')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->action(fn () => $this->exportCsv()),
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

    private function exportCsv()
    {
        $report = $this->report();

        $rows = $report->transactionsQuery()
            ->with('items.product')
            ->orderBy('created_at')
            ->get()
            ->map(fn (Transaction $t) => [
                $t->transaction_code,
                $t->created_at->copy()->setTimezone(SalesReport::TIMEZONE)->format('Y-m-d H:i:s'),
                $this->itemsSummary($t),
                SalesReport::paymentLabel($t->payment_method),
                round((float) $t->total_amount),
            ]);

        return SalesReport::csvResponse(
            'transaksi-'.$report->filenameSuffix().'.csv',
            ['Kode', 'Waktu (WIB)', 'Item', 'Pembayaran', 'Total'],
            $rows,
        );
    }
}