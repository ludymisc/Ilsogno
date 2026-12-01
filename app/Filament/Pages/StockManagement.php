<?php

namespace App\Filament\Pages;

use App\Models\Stock;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Width;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Filament\Forms\Components\FileUpload;
use Illuminate\Support\Facades\Storage;

class StockManagement extends Page implements HasTable
{
    use InteractsWithTable;

    /** Stok di bawah atau sama dengan angka ini dianggap "Menipis". Sesuaikan kebutuhan. */
    protected const LOW_STOCK_THRESHOLD = 5;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-cube';

    protected static ?string $navigationLabel = 'Manajemen Stok';
    protected static ?int $navigationSort = 2;
    public function getView(): string
    {
        return 'filament.pages.stock-management';
    }

    public function getTitle(): string | Htmlable
    {
        return 'Manajemen Stok';
    }

    public function getSubheading(): string | Htmlable | null
    {
        return 'Pantau ketersediaan bahan, tambah stok, dan kalibrasi jumlah secara langsung.';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRoleScope('hybrid') ?? false;
    }

        protected static function imageField(): FileUpload
    {
        return FileUpload::make('image')
            ->label('Foto Barang')
            ->helperText('JPG, PNG, atau WebP, maksimal 2 MB. Otomatis dipotong persegi.')
            ->image()
            ->disk('public')
            ->directory('stocks')
            ->visibility('public')
            ->maxSize(2048)
            ->imageResizeMode('cover')
            ->imageCropAspectRatio('1:1')
            ->imageResizeTargetWidth('600')
            ->imageResizeTargetHeight('600')
            ->columnSpanFull();
    }

    protected static function formatQty($state): string
    {
        return number_format((float) $state, 3, '.', '');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Stock::query())
            ->heading('Daftar Stok')
            ->description('Bahan dengan stok menipis atau habis ditandai warna.')
            ->defaultSort('name')
            ->columns([
            Tables\Columns\ImageColumn::make('image')
                    ->label('Foto')
                    ->disk('public')
                    ->square()
                    ->size(56)
                    ->checkFileExistence(false)
                    ->defaultImageUrl(asset('images/no-image.svg'))
                    ->extraImgAttributes(['class' => 'object-cover rounded-lg']),
            
            Tables\Columns\TextColumn::make('name')
                    ->label('Barang')
                    ->searchable()
                    ->sortable()
                    ->icon('heroicon-o-archive-box')
                    ->iconColor('primary')
                    ->weight(FontWeight::SemiBold)
                    ->wrap()
                    ->grow(),

                Tables\Columns\TextColumn::make('quantity')
                    ->label('Qty')
                    ->sortable()
                    ->alignEnd()
                    ->fontFamily('mono')
                    ->weight(FontWeight::Bold)
                    ->formatStateUsing(fn ($state): string => static::formatQty($state))
                    ->color(fn ($state): string => match (true) {
                        (float) $state <= 0 => 'danger',
                        (float) $state <= self::LOW_STOCK_THRESHOLD => 'warning',
                        default => 'success',
                    }),

                Tables\Columns\TextColumn::make('unit')
                    ->label('Satuan')
                    ->searchable()
                    ->sortable()
                    ->badge()
                    ->color('gray')
                    ->placeholder('-'),

                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->alignCenter()
                    ->state(fn (Stock $record): string => match (true) {
                        (float) $record->quantity <= 0 => 'Habis',
                        (float) $record->quantity <= self::LOW_STOCK_THRESHOLD => 'Menipis',
                        default => 'Aman',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Habis' => 'danger',
                        'Menipis' => 'warning',
                        default => 'success',
                    })
                    ->icon(fn (string $state): string => match ($state) {
                        'Habis' => 'heroicon-o-x-circle',
                        'Menipis' => 'heroicon-o-exclamation-triangle',
                        default => 'heroicon-o-check-circle',
                    }),

                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Terakhir Update')
                    ->since()
                    ->sortable()
                    ->icon('heroicon-o-clock')
                    ->color('gray')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status stok')
                    ->options([
                        'out' => 'Habis',
                        'low' => 'Menipis',
                        'ok' => 'Aman',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'out' => $query->where('quantity', '<=', 0),
                            'low' => $query->where('quantity', '>', 0)
                                ->where('quantity', '<=', self::LOW_STOCK_THRESHOLD),
                            'ok' => $query->where('quantity', '>', self::LOW_STOCK_THRESHOLD),
                            default => $query,
                        };
                    }),
            ])
            ->actions([
                Action::make('addStock')
                    ->label('Tambah Stok')
                    ->icon('heroicon-o-plus-circle')
                    ->button()
                    ->outlined()
                    ->size('sm')
                    ->color('success')
                    ->modalIcon('heroicon-o-plus-circle')
                    ->modalWidth(Width::Medium)
                    ->modalHeading(fn (Stock $record): string => "Tambah Stok: {$record->name}")
                    ->modalDescription(fn (Stock $record): string => 'Stok saat ini: '
                        . static::formatQty($record->quantity)
                        . " {$record->unit}")
                    ->modalSubmitActionLabel('Tambah')
                    ->schema([
                        TextInput::make('addDelta')
                            ->label('Jumlah Tambahan')
                            ->prefixIcon('heroicon-o-plus')
                            ->numeric()
                            ->step('0.001')
                            ->minValue(0.001)
                            ->maxValue(999999999.999)
                            ->required()
                            ->autofocus()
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
                    ->iconButton()
                    ->tooltip('Kalibrasi stok')
                    ->color('warning')
                    ->modalIcon('heroicon-o-adjustments-horizontal')
                    ->modalWidth(Width::Medium)
                    ->modalHeading(fn (Stock $record): string => "Kalibrasi Stok: {$record->name}")
                    ->modalDescription('Ubah nama, kuantitas, atau satuan secara langsung.')
                    ->modalSubmitActionLabel('Simpan Kalibrasi')
                    ->fillForm(fn (Stock $record): array => [
                        'name' => $record->name,
                        'quantity' => number_format((float) $record->quantity, 3, '.', ''),
                        'unit' => $record->unit,
                        'image' => $record->image,
                    ])
                    ->schema([
                        static::imageField(),

                        TextInput::make('name')
                            ->label('Nama Barang')
                            ->prefixIcon('heroicon-o-archive-box')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('quantity')
                            ->label('Kuantitas (Set Langsung)')
                            ->helperText('Angka ini akan menggantikan stok saat ini.')
                            ->numeric()
                            ->step('0.001')
                            ->minValue(0)
                            ->maxValue(999999999.999)
                            ->required(),

                        TextInput::make('unit')
                            ->label('Satuan')
                            ->prefixIcon('heroicon-o-scale')
                            ->required()
                            ->maxLength(20)
                            ->placeholder('kg, pcs, l'),
                    ])
                    ->action(function (Stock $record, array $data): void {
                        $newImage = $data['image'] ?? null;

                        if ($record->image && $record->image !== $newImage) {
                            Storage::disk('public')->delete($record->image);
                        }

                        $record->update([
                            'name' => trim((string) $data['name']),
                            'quantity' => number_format((float) $data['quantity'], 3, '.', ''),
                            'unit' => trim((string) $data['unit']),
                            'image' => $newImage,
                        ]);

                        Notification::make()
                            ->title('Data stok berhasil dikalibrasi')
                            ->success()
                            ->send();
                    }),

                Action::make('delete')
                    ->label('Delete')
                    ->icon('heroicon-o-trash')
                    ->iconButton()
                    ->tooltip('Hapus item')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalIcon('heroicon-o-exclamation-triangle')
                    ->modalHeading(fn (Stock $record): string => "Hapus Stok: {$record->name}")
                    ->modalDescription('Item stok yang dipakai di resep produk tidak bisa dihapus.')
                    ->modalSubmitActionLabel('Ya, Hapus')
                    ->action(function (Stock $record): void {
                        try {
                            $record->delete();
                        } catch (QueryException) {
                            Notification::make()
                                ->title('Item tidak bisa dihapus karena dipakai di resep produk')
                                ->danger()
                                ->send();

                            return;
                        }

                        if ($record->image) {
                            Storage::disk('public')->delete($record->image);
                        }

                        Notification::make()
                            ->title('Item stok dihapus')
                            ->success()
                            ->send();
                    }),
            ])
            ->bulkActions([])
            ->emptyStateIcon('heroicon-o-archive-box')
            ->emptyStateHeading('Belum ada item stok')
            ->emptyStateDescription('Klik "Tambah Item" untuk mencatat bahan pertama Anda.')
            ->searchPlaceholder('Cari nama barang atau satuan...')
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(10)
            ->striped()
            ->deferLoading();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newStock')
                ->label('Tambah Item')
                ->icon('heroicon-o-plus-circle')
                ->color('primary')
                ->modalIcon('heroicon-o-archive-box')
                ->modalWidth(Width::Medium)
                ->modalHeading('Tambah Item Stok Baru')
                ->modalDescription('Catat bahan baru beserta jumlah awal dan satuannya.')
                ->modalSubmitActionLabel('Simpan')
                ->schema([
                    static::imageField(),


                    TextInput::make('name')
                        ->label('Nama Barang')
                        ->prefixIcon('heroicon-o-archive-box')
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
                        ->prefixIcon('heroicon-o-scale')
                        ->required()
                        ->maxLength(20)
                        ->placeholder('kg, pcs, l'),
                ])
                ->action(function (array $data): void {
                    Stock::create([
                        'name' => trim((string) $data['name']),
                        'quantity' => number_format((float) $data['quantity'], 3, '.', ''),
                        'unit' => trim((string) $data['unit']),
                        'image' => $data['image'] ?? null,
                    ]);

                    Notification::make()
                        ->title('Item stok berhasil ditambahkan')
                        ->success()
                        ->send();
                }),
        ];
    }
}