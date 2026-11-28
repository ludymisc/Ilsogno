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
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Validation\Rule;

class ProductManagement extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $navigationLabel = 'Manajemen Produk';

    public function getView(): string
    {
        return 'filament.pages.product-management';
    }

    public function getTitle(): string | Htmlable
    {
        return 'Manajemen Produk';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRoleScope('ownerOnly') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Product::query()->withCount('recipes')
            )
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Produk')
                    ->searchable()
                    ->sortable()
                    ->description(fn (Product $record): ?string => $record->description)
                    ->wrap(),

                Tables\Columns\TextColumn::make('sku')
                    ->label('SKU')
                    ->searchable()
                    ->sortable()
                    ->placeholder('-')
                    ->fontFamily('mono'),

                Tables\Columns\TextColumn::make('price')
                    ->label('Harga')
                    ->sortable()
                    ->fontFamily('mono')
                    ->formatStateUsing(fn ($state): string => 'Rp ' . number_format((float) $state, 2, ',', '.')),

                Tables\Columns\IconColumn::make('has_recipe')
                    ->label('Resep')
                    ->state(fn (Product $record): bool => ($record->recipes_count ?? 0) > 0)
                    ->boolean()
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-exclamation-triangle')
                    ->trueColor('success')
                    ->falseColor('warning')
                    ->tooltip(fn (Product $record): string => ($record->recipes_count ?? 0) > 0
                        ? 'Resep sudah diatur'
                        : 'Belum ada resep'),

                Tables\Columns\ToggleColumn::make('is_active')
                    ->label('Aktif')
                    ->sortable()
                    ->afterStateUpdated(function (Product $record, bool $state): void {
                        $record->update(['is_active' => $state]);

                        Notification::make()
                            ->title($state ? "Produk '{$record->name}' diaktifkan" : "Produk '{$record->name}' dinonaktifkan")
                            ->success()
                            ->send();
                    }),
            ])
            ->actions([
                Action::make('recipe')
                    ->label('Resep')
                    ->icon('heroicon-o-beaker')
                    ->color(fn (Product $record): string => ($record->recipes_count ?? 0) > 0 ? 'info' : 'warning')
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
                            ->addActionLabel('+ Tambah Bahan')
                            ->minItems(1)
                            ->defaultItems(1)
                            ->columns(12)
                            ->schema([
                                Select::make('stock_id')
                                    ->label('Bahan Stok')
                                    ->options(fn (): array => Stock::query()
                                        ->orderBy('name')
                                        ->get()
                                        ->mapWithKeys(fn (Stock $stock): array => [
                                            $stock->id => "{$stock->name} ({$stock->unit})",
                                        ])
                                        ->all())
                                    ->searchable()
                                    ->required()
                                    ->distinct()
                                    ->columnSpan(6),

                                TextInput::make('quantity_per_unit')
                                    ->label('Takaran / Unit')
                                    ->numeric()
                                    ->step('0.001')
                                    ->minValue(0.001)
                                    ->maxValue(999999999.999)
                                    ->required()
                                    ->placeholder('0.025')
                                    ->columnSpan(6),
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
                    ->color('warning')
                    ->modalHeading(fn (Product $record): string => "Edit Produk: {$record->name}")
                    ->modalSubmitActionLabel('Simpan Perubahan')
                    ->fillForm(fn (Product $record): array => [
                        'name' => $record->name,
                        'sku' => (string) ($record->sku ?? ''),
                        'price' => number_format((float) $record->price, 2, '.', ''),
                        'description' => (string) ($record->description ?? ''),
                        'is_active' => (bool) $record->is_active,
                    ])
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama Produk')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('sku')
                            ->label('SKU (Opsional)')
                            ->maxLength(100)
                            ->unique(
                                table: 'products',
                                column: 'sku',
                                ignorable: fn (Product $record): Product => $record,
                            ),

                        TextInput::make('price')
                            ->label('Harga')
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
                            ->default(true),
                    ])
                    ->action(function (Product $record, array $data): void {
                        $sku = trim((string) ($data['sku'] ?? ''));
                        $description = trim((string) ($data['description'] ?? ''));

                        $record->update([
                            'name' => trim((string) $data['name']),
                            'sku' => $sku !== '' ? $sku : null,
                            'price' => number_format((float) $data['price'], 2, '.', ''),
                            'description' => $description !== '' ? $description : null,
                            'is_active' => (bool) ($data['is_active'] ?? true),
                        ]);

                        Notification::make()
                            ->title('Data produk berhasil diperbarui')
                            ->success()
                            ->send();
                    }),

                Action::make('delete')
                    ->label('Delete')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Product $record): string => "Hapus Produk: {$record->name}")
                    ->modalDescription('Produk yang sudah dipakai transaksi tidak bisa dihapus.')
                    ->modalSubmitActionLabel('Hapus')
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

                        Notification::make()
                            ->title('Produk dihapus')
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
            Action::make('newProduct')
                ->label('Add Product')
                ->icon('heroicon-o-plus')
                ->modalHeading('Tambah Produk Baru')
                ->modalSubmitActionLabel('Simpan')
                ->schema([
                    TextInput::make('name')
                        ->label('Nama Produk')
                        ->required()
                        ->maxLength(255),

                    TextInput::make('sku')
                        ->label('SKU')
                        ->maxLength(100)
                        ->unique(table: 'products', column: 'sku'),

                    TextInput::make('price')
                        ->label('Harga')
                        ->numeric()
                        ->step('0.01')
                        ->minValue(0)
                        ->maxValue(9999999999.99)
                        ->required(),

                    Textarea::make('description')
                        ->label('Deskripsi')
                        ->rows(3),

                    Toggle::make('is_active')
                        ->label('Aktif')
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
                    ]);

                    Notification::make()
                        ->title('Produk berhasil ditambahkan')
                        ->success()
                        ->send();
                }),
        ];
    }
}