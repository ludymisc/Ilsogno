<?php

namespace App\Filament\Pages;

use App\Models\Stock;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;

class StockManagement extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-cube';

    protected static ?string $navigationLabel = 'Stock Management';

    public function getView(): string
    {
        return 'filament.pages.stock-management';
    }

    public function getTitle(): string | Htmlable
    {
        return 'Stock Management';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRoleScope('hybrid') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Stock::query())
            ->defaultSort('name')
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Barang')
                    ->searchable()
                    ->sortable()
                    ->wrap(),

                Tables\Columns\TextColumn::make('quantity')
                    ->label('Qty')
                    ->sortable()
                    ->fontFamily('mono')
                    ->formatStateUsing(fn ($state): string => number_format((float) $state, 3, '.', '')),

                Tables\Columns\TextColumn::make('unit')
                    ->label('Satuan')
                    ->searchable()
                    ->sortable()
                    ->placeholder('-'),

                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Terakhir Update')
                    ->since()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->actions([
                Action::make('addStock')
                    ->label('Tambah Stok')
                    ->icon('heroicon-o-plus-circle')
                    ->color('success')
                    ->modalHeading(fn (Stock $record): string => "Tambah Stok: {$record->name}")
                    ->modalDescription(fn (Stock $record): string => 'Stok saat ini: '
                        . number_format((float) $record->quantity, 3, '.', '')
                        . " {$record->unit}")
                    ->modalSubmitActionLabel('Tambah')
                    ->schema([
                        TextInput::make('addDelta')
                            ->label('Jumlah Tambahan')
                            ->numeric()
                            ->step('0.001')
                            ->minValue(0.001)
                            ->maxValue(999999999.999)
                            ->required()
                            ->suffix(fn (Stock $record): string => $record->unit)
                            ->placeholder('2.500'),
                    ])
                    ->action(function (Stock $record, array $data): void {
                        $current = number_format((float) $record->quantity, 3, '.', '');
                        $delta = number_format((float) $data['addDelta'], 3, '.', '');
                        $nextQuantity = bcadd($current, $delta, 3);

                        $record->update(['quantity' => $nextQuantity]);

                        Notification::make()
                            ->title("Stok bertambah +{$delta} {$record->unit}")
                            ->success()
                            ->send();
                    }),

                Action::make('edit')
                    ->label('Edit')
                    ->icon('heroicon-o-pencil-square')
                    ->color('warning')
                    ->modalHeading(fn (Stock $record): string => "Kalibrasi Stok: {$record->name}")
                    ->modalDescription('Ubah nama, kuantitas, atau satuan secara langsung.')
                    ->modalSubmitActionLabel('Simpan Kalibrasi')
                    ->fillForm(fn (Stock $record): array => [
                        'name' => $record->name,
                        'quantity' => number_format((float) $record->quantity, 3, '.', ''),
                        'unit' => $record->unit,
                    ])
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama Barang')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('quantity')
                            ->label('Kuantitas (Set Langsung)')
                            ->numeric()
                            ->step('0.001')
                            ->minValue(0)
                            ->maxValue(999999999.999)
                            ->required(),

                        TextInput::make('unit')
                            ->label('Satuan')
                            ->required()
                            ->maxLength(20)
                            ->placeholder('kg, pcs, l'),
                    ])
                    ->action(function (Stock $record, array $data): void {
                        $record->update([
                            'name' => trim((string) $data['name']),
                            'quantity' => number_format((float) $data['quantity'], 3, '.', ''),
                            'unit' => trim((string) $data['unit']),
                        ]);

                        Notification::make()
                            ->title('Data stok berhasil dikalibrasi')
                            ->success()
                            ->send();
                    }),

                Action::make('delete')
                    ->label('Delete')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Stock $record): string => "Hapus Stok: {$record->name}")
                    ->modalDescription('Item stok yang dipakai di resep produk tidak bisa dihapus.')
                    ->modalSubmitActionLabel('Hapus')
                    ->action(function (Stock $record): void {
                        $record->delete();

                        Notification::make()
                            ->title('Item stok dihapus')
                            ->success()
                            ->send();
                    }),
            ])
            ->bulkActions([])
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(10)
            ->striped();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newStock')
                ->label('New Item')
                ->icon('heroicon-o-plus')
                ->modalHeading('Tambah Item Stok Baru')
                ->modalSubmitActionLabel('Simpan')
                ->schema([
                    TextInput::make('name')
                        ->label('Nama Barang')
                        ->required()
                        ->maxLength(255),

                    TextInput::make('quantity')
                        ->label('Quantity')
                        ->numeric()
                        ->step('0.001')
                        ->minValue(0.001)
                        ->maxValue(999999999.999)
                        ->required(),

                    TextInput::make('unit')
                        ->label('Satuan')
                        ->required()
                        ->maxLength(20)
                        ->placeholder('kg, pcs, l'),
                ])
                ->action(function (array $data): void {
                    Stock::create([
                        'name' => trim((string) $data['name']),
                        'quantity' => number_format((float) $data['quantity'], 3, '.', ''),
                        'unit' => trim((string) $data['unit']),
                    ]);

                    Notification::make()
                        ->title('Item stok berhasil ditambahkan')
                        ->success()
                        ->send();
                }),
        ];
    }
}