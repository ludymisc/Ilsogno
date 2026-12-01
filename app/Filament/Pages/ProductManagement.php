<?php

namespace App\Filament\Pages;

use App\Models\Product;
use App\Models\ProductRecipe;
use App\Models\Stock;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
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

class ProductManagement extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $navigationLabel = 'Manajemen Produk';
    protected static ?int $navigationSort = 1;
    public function getView(): string
    {
        return 'filament.pages.product-management';
    }

    public function getTitle(): string | Htmlable
    {
        return 'Manajemen Produk';
    }

    public function getSubheading(): string | Htmlable | null
    {
        return 'Kelola produk, harga, dan resep bahan baku dalam satu tempat.';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRoleScope('ownerOnly') ?? false;
    }

        protected static function imageField(): FileUpload
    {
        return FileUpload::make('image')
            ->label('Foto Produk')
            ->helperText('JPG, PNG, atau WebP, maksimal 2 MB. Otomatis dipotong persegi.')
            ->image()
            ->disk('public')
            ->directory('products')
            ->visibility('public')
            ->maxSize(2048)
            ->imageResizeMode('cover')
            ->imageCropAspectRatio('1:1')
            ->imageResizeTargetWidth('600')
            ->imageResizeTargetHeight('600')
            ->columnSpanFull();
    }
    
    protected static function formatRupiah($state): string
    {
        $value = (float) $state;
        $decimals = fmod($value, 1) === 0.0 ? 0 : 2;

        return 'Rp ' . number_format($value, $decimals, ',', '.');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Product::query()->withCount('recipes')
            )
            ->heading('Daftar Produk')
            ->description('Atur harga, status aktif, dan resep setiap produk.')
            ->defaultSort('id', 'desc')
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
                    ->label('Produk')
                    ->searchable()
                    ->sortable()
                    ->icon('heroicon-o-cube')
                    ->iconColor('primary')
                    ->weight(FontWeight::SemiBold)
                    ->description(fn (Product $record): ?string => $record->description)
                    ->wrap()
                    ->grow(),

                Tables\Columns\TextColumn::make('sku')
                    ->label('SKU')
                    ->searchable()
                    ->sortable()
                    ->badge()
                    ->color('gray')
                    ->icon('heroicon-o-hashtag')
                    ->placeholder('-')
                    ->fontFamily('mono')
                    ->copyable()
                    ->copyMessage('SKU disalin')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('price')
                    ->label('Harga')
                    ->sortable()
                    ->alignEnd()
                    ->weight(FontWeight::Bold)
                    ->color('success')
                    ->formatStateUsing(fn ($state): string => static::formatRupiah($state)),

                Tables\Columns\TextColumn::make('recipes_count')
                    ->label('Resep')
                    ->badge()
                    ->alignCenter()
                    ->sortable()
                    ->formatStateUsing(fn ($state): string => ((int) $state) > 0 ? "{$state} bahan" : 'Belum ada')
                    ->icon(fn ($state): string => ((int) $state) > 0
                        ? 'heroicon-o-check-circle'
                        : 'heroicon-o-exclamation-triangle')
                    ->color(fn ($state): string => ((int) $state) > 0 ? 'success' : 'warning')
                    ->tooltip(fn (Product $record): string => ($record->recipes_count ?? 0) > 0
                        ? 'Resep sudah diatur'
                        : 'Resep belum diatur'),

                Tables\Columns\ToggleColumn::make('is_active')
                    ->label('Aktif')
                    ->sortable()
                    ->alignCenter()
                    ->onColor('success')
                    ->offColor('gray')
                    ->onIcon('heroicon-m-check')
                    ->offIcon('heroicon-m-x-mark')
                    ->afterStateUpdated(function (Product $record, bool $state): void {
                        Notification::make()
                            ->title($state ? "Produk '{$record->name}' diaktifkan" : "Produk '{$record->name}' dinonaktifkan")
                            ->success()
                            ->send();
                    }),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label('Status')
                    ->placeholder('Semua')
                    ->trueLabel('Aktif')
                    ->falseLabel('Nonaktif'),

                Tables\Filters\TernaryFilter::make('has_recipe')
                    ->label('Resep')
                    ->placeholder('Semua')
                    ->trueLabel('Sudah ada resep')
                    ->falseLabel('Belum ada resep')
                    ->queries(
                        true: fn (Builder $query) => $query->has('recipes'),
                        false: fn (Builder $query) => $query->doesntHave('recipes'),
                        blank: fn (Builder $query) => $query,
                    ),
            ])
            ->actions([
                Action::make('recipe')
                    ->label('Resep')
                    ->icon('heroicon-o-beaker')
                    ->button()
                    ->outlined()
                    ->size('sm')
                    ->color(fn (Product $record): string => ($record->recipes_count ?? 0) > 0 ? 'info' : 'warning')
                    ->slideOver()
                    ->modalWidth(Width::TwoExtraLarge)
                    ->modalIcon('heroicon-o-beaker')
                    ->modalHeading(fn (Product $record): string => "Resep Produk: {$record->name}")
                    ->modalDescription('Tambahkan bahan beserta takaran per 1 unit produk.')
                    ->modalSubmitActionLabel('Simpan Resep')
                    ->fillForm(function (Product $record): array {
                        $record->loadMissing('recipes');

                        return [
                            'recipeItems' => $record->recipes
                                ->map(fn (ProductRecipe $recipe): array => [
                                    'stock_id' => $recipe->stock_id,
                                    'quantity_per_unit' => number_format((float) $recipe->quantity_per_unit, 3, '.', ''),
                                ])
                                ->values()
                                ->all(),
                        ];
                    })
                    ->schema([
                        Repeater::make('recipeItems')
                            ->label('Bahan')
                            ->addActionLabel('Tambah Bahan')
                            ->addAction(fn (Action $action) => $action->icon('heroicon-o-plus')->color('primary'))
                            ->minItems(1)
                            ->defaultItems(1)
                            ->columns(12)
                            ->reorderable(false)
                            ->itemLabel(function (array $state): ?string {
                                if (empty($state['stock_id'])) {
                                    return 'Bahan baru';
                                }

                                $stock = Stock::query()->find($state['stock_id']);

                                return $stock ? $stock->name : 'Bahan baru';
                            })
                            ->schema([
                                Select::make('stock_id')
                                    ->label('Bahan Stok')
                                    ->prefixIcon('heroicon-o-archive-box')
                                    ->options(fn (): array => Stock::query()
                                        ->orderBy('name')
                                        ->get()
                                        ->mapWithKeys(fn (Stock $stock): array => [
                                            $stock->id => "{$stock->name} ({$stock->unit})",
                                        ])
                                        ->all())
                                    ->searchable()
                                    ->live()
                                    ->required()
                                    ->distinct()
                                    ->columnSpan(7),

                                TextInput::make('quantity_per_unit')
                                    ->label('Takaran / Unit')
                                    ->numeric()
                                    ->step('0.001')
                                    ->minValue(0.001)
                                    ->maxValue(999999999.999)
                                    ->required()
                                    ->placeholder('0.025')
                                    ->suffix(fn (Get $get): ?string => $get('stock_id')
                                        ? Stock::query()->find($get('stock_id'))?->unit
                                        : null)
                                    ->columnSpan(5),
                            ])
                            ->grid(1),
                    ])
                    ->action(function (Product $record, array $data): void {
                        $record->recipes()->delete();

                        foreach ($data['recipeItems'] as $item) {
                            $record->recipes()->create([
                                'stock_id' => (int) $item['stock_id'],
                                'quantity_per_unit' => number_format((float) $item['quantity_per_unit'], 3, '.', ''),
                            ]);
                        }

                        Notification::make()
                            ->title("Resep '{$record->name}' berhasil disimpan")
                            ->success()
                            ->send();
                    }),

                Action::make('edit')
                    ->label('Edit')
                    ->icon('heroicon-o-pencil-square')
                    ->iconButton()
                    ->tooltip('Edit produk')
                    ->color('warning')
                    ->modalIcon('heroicon-o-pencil-square')
                    ->modalWidth(Width::Large)
                    ->modalHeading(fn (Product $record): string => "Edit Produk: {$record->name}")
                    ->modalSubmitActionLabel('Simpan Perubahan')
                    ->fillForm(fn (Product $record): array => [
                        'name' => $record->name,
                        'sku' => (string) ($record->sku ?? ''),
                        'price' => number_format((float) $record->price, 2, '.', ''),
                        'description' => (string) ($record->description ?? ''),
                        'is_active' => (bool) $record->is_active,
                        'image' => $record->image,

                    ])
                    ->schema([
                        static::imageField(),

                        TextInput::make('name')
                            ->label('Nama Produk')
                            ->prefixIcon('heroicon-o-cube')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('sku')
                            ->label('SKU (Opsional)')
                            ->prefixIcon('heroicon-o-hashtag')
                            ->maxLength(100)
                            ->unique(
                                table: 'products',
                                column: 'sku',
                                ignorable: fn (Product $record): Product => $record,
                            ),

                        TextInput::make('price')
                            ->label('Harga')
                            ->prefix('Rp')
                            ->numeric()
                            ->step('0.01')
                            ->minValue(0)
                            ->maxValue(9999999999.99)
                            ->required(),

                        Textarea::make('description')
                            ->label('Deskripsi')
                            ->rows(3),

                        Toggle::make('is_active')
                            ->label('Produk Aktif')
                            ->helperText('Produk nonaktif tidak akan muncul di kasir.')
                            ->onColor('success')
                            ->default(true),
                    ])
                    ->action(function (Product $record, array $data): void {
                        $sku = trim((string) ($data['sku'] ?? ''));
                        $description = trim((string) ($data['description'] ?? ''));

                        $newImage = $data['image'] ?? null;

                        if ($record->image && $record->image !== $newImage) {
                            Storage::disk('public')->delete($record->image);
                        }

                        $record->update([
                            'name' => trim((string) $data['name']),
                            'sku' => $sku !== '' ? $sku : null,
                            'price' => number_format((float) $data['price'], 2, '.', ''),
                            'description' => $description !== '' ? $description : null,
                            'is_active' => (bool) ($data['is_active'] ?? true),
                             'image' => $newImage,
                        ]);

                        Notification::make()
                            ->title('Data produk berhasil diperbarui')
                            ->success()
                            ->send();
                    }),

                Action::make('delete')
                    ->label('Delete')
                    ->icon('heroicon-o-trash')
                    ->iconButton()
                    ->tooltip('Hapus produk')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalIcon('heroicon-o-exclamation-triangle')
                    ->modalHeading(fn (Product $record): string => "Hapus Produk: {$record->name}")
                    ->modalDescription('Produk yang sudah dipakai transaksi tidak bisa dihapus.')
                    ->modalSubmitActionLabel('Ya, Hapus')
                    ->action(function (Product $record): void {
                        try {
                            $record->delete();
                        } catch (QueryException) {
                            Notification::make()
                                ->title('Produk tidak bisa dihapus karena sudah dipakai transaksi')
                                ->danger()
                                ->send();

                            return;
                        }

                        if ($record->image) {
                            Storage::disk('public')->delete($record->image);
                        }

                        Notification::make()
                            ->title('Produk dihapus')
                            ->success()
                            ->send();
                    }),
            ])
            ->bulkActions([])
            ->emptyStateIcon('heroicon-o-cube')
            ->emptyStateHeading('Belum ada produk')
            ->emptyStateDescription('Klik "Tambah Produk" untuk membuat produk pertama Anda.')
            ->searchPlaceholder('Cari nama produk atau SKU...')
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(10)
            ->striped()
            ->deferLoading();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newProduct')
                ->label('Tambah Produk')
                ->icon('heroicon-o-plus-circle')
                ->color('primary')
                ->modalIcon('heroicon-o-cube')
                ->modalWidth(Width::Large)
                ->modalHeading('Tambah Produk Baru')
                ->modalDescription('Isi detail produk. Resep bisa diatur setelah produk disimpan.')
                ->modalSubmitActionLabel('Simpan')
                ->schema([

                    static::imageField(),

                    TextInput::make('name')
                        ->label('Nama Produk')
                        ->prefixIcon('heroicon-o-cube')
                        ->required()
                        ->maxLength(255),

                    TextInput::make('sku')
                        ->label('SKU (Opsional)')
                        ->prefixIcon('heroicon-o-hashtag')
                        ->maxLength(100)
                        ->unique(table: 'products', column: 'sku'),

                    TextInput::make('price')
                        ->label('Harga')
                        ->prefix('Rp')
                        ->numeric()
                        ->step('0.01')
                        ->minValue(0)
                        ->maxValue(9999999999.99)
                        ->required(),

                    Textarea::make('description')
                        ->label('Deskripsi')
                        ->rows(3),

                    Toggle::make('is_active')
                        ->label('Produk Aktif')
                        ->onColor('success')
                        ->default(true),
                ])
                ->action(function (array $data): void {
                    $sku = trim((string) ($data['sku'] ?? ''));
                    $description = trim((string) ($data['description'] ?? ''));

                    Product::create([
                        'name' => trim((string) $data['name']),
                        'sku' => $sku !== '' ? $sku : null,
                        'price' => number_format((float) $data['price'], 2, '.', ''),
                        'description' => $description !== '' ? $description : null,
                        'is_active' => (bool) ($data['is_active'] ?? true),
                        'image' => $data['image'] ?? null,
                    ]);

                    Notification::make()
                        ->title('Produk berhasil ditambahkan')
                        ->success()
                        ->send();
                }),
        ];
    }
}