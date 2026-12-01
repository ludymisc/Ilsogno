<?php

namespace App\Filament\Pages;

use App\Models\Transaction;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;

class OrderManagement extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationLabel = 'Manajemen Pesanan';

    public function getView(): string
    {
        return 'filament.pages.order-management';
    }

    public function getTitle(): string | Htmlable
    {
        return 'Manajemen Pesanan';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRoleScope('staffOnly') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Transaction::query()
                    ->with(['items.product', 'user'])
                    ->whereIn('status', ['processing', 'ready'])
                    ->orderByRaw("CASE WHEN status = 'processing' THEN 0 ELSE 1 END")
                    ->orderBy('created_at')
            )
            ->columns([
                Tables\Columns\TextColumn::make('transaction_code')
                    ->label('Kode')
                    ->searchable()
                    ->sortable()
                    ->fontFamily('mono')
                    ->copyable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Waktu')
                    ->since()
                    ->sortable(),

                Tables\Columns\TextColumn::make('items_qty')
                    ->label('Total Item')
                    ->state(fn (Transaction $record): string => (string) $record->items->sum(fn ($i) => (float) $i->quantity))
                    ->fontFamily('mono')
                    ->alignCenter(),

                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'processing' => 'Diproses',
                        'ready' => 'Siap',
                        'completed' => 'Selesai',
                        'cancelled' => 'Dibatalkan',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'processing' => 'warning',
                        'ready' => 'info',
                        'completed' => 'success',
                        'cancelled' => 'danger',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('user.name')
                    ->label('Kasir')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at')
            ->actions([
                ViewAction::make('expand')
                    ->label('Detail')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalHeading(fn (Transaction $record): string => "Nota {$record->transaction_code}")
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->infolist([
                        TextEntry::make('transaction_code')
                            ->label('Kode')
                            ->fontFamily('mono'),

                        TextEntry::make('created_at')
                            ->label('Waktu')
                            ->dateTime('d M Y, H:i'),

                        TextEntry::make('status')
                            ->label('Status')
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => match ($state) {
                                'processing' => 'Diproses',
                                'ready' => 'Siap',
                                'completed' => 'Selesai',
                                'cancelled' => 'Dibatalkan',
                                default => $state,
                            })
                            ->color(fn (string $state): string => match ($state) {
                                'processing' => 'warning',
                                'ready' => 'info',
                                'completed' => 'success',
                                'cancelled' => 'danger',
                                default => 'gray',
                            }),

                        RepeatableEntry::make('items')
                            ->label('Barang')
                            ->schema([
                                TextEntry::make('product.name')
                                    ->label('Nama')
                                    ->placeholder('(produk dihapus)'),

                                TextEntry::make('quantity')
                                    ->label('Jumlah')
                                    ->numeric(decimalPlaces: 3),
                            ])
                            ->columns(2),
                    ]),

                Action::make('markReady')
                    ->label('Siap')
                    ->icon('heroicon-o-check')
                    ->color('info')
                    ->visible(fn (Transaction $record): bool => $record->status === 'processing')
                    ->action(function (Transaction $record): void {
                        $record->update(['status' => 'ready']);

                        Notification::make()
                            ->title("Pesanan {$record->transaction_code} ditandai siap")
                            ->success()
                            ->send();
                    }),

                Action::make('complete')
                    ->label('Selesai')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (Transaction $record): bool => in_array($record->status, ['processing', 'ready'], true))
                    ->requiresConfirmation()
                    ->modalHeading(fn (Transaction $record): string => "Selesaikan pesanan {$record->transaction_code}?")
                    ->modalDescription('Pesanan akan ditandai selesai dan keluar dari daftar.')
                    ->modalSubmitActionLabel('Ya, Selesaikan')
                    ->action(function (Transaction $record): void {
                        $record->update(['status' => 'completed']);

                        Notification::make()
                            ->title("Pesanan {$record->transaction_code} selesai")
                            ->success()
                            ->send();
                    }),

                Action::make('cancel')
                    ->label('Batalkan')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (Transaction $record): bool => in_array($record->status, ['processing', 'ready'], true))
                    ->requiresConfirmation()
                    ->modalHeading(fn (Transaction $record): string => "Batalkan pesanan {$record->transaction_code}?")
                    ->modalDescription('Pesanan akan dibatalkan dan keluar dari daftar.')
                    ->modalSubmitActionLabel('Ya, Batalkan')
                    ->action(function (Transaction $record): void {
                        $record->update(['status' => 'cancelled']);

                        Notification::make()
                            ->title("Pesanan {$record->transaction_code} dibatalkan")
                            ->success()
                            ->send();
                    }),
            ])
            ->bulkActions([])
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(10)
            ->striped()
            ->poll(null);
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}