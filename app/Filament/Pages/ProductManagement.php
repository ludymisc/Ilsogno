<?php

namespace App\Filament\Pages;

use App\Models\Product;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\QueryException;
use Illuminate\Validation\Rule;

class ProductManagement extends Page
{
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $navigationLabel = 'Manajemen Produk';

    public ?int $editingProductId = null;
    public string $editName = '';
    public string $editSku = '';
    public string $editPrice = '0.00';
    public string $editDescription = '';
    public bool $editIsActive = true;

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

    public function getProductsProperty()
    {
        return Product::query()
            ->orderByDesc('id')
            ->get();
    }

    public function openEditModal(int $productId): void
    {
        $product = Product::findOrFail($productId);

        $this->resetValidation();
        $this->editingProductId = $product->id;
        $this->editName = $product->name;
        $this->editSku = (string) ($product->sku ?? '');
        $this->editPrice = number_format((float) $product->price, 2, '.', '');
        $this->editDescription = (string) ($product->description ?? '');
        $this->editIsActive = (bool) $product->is_active;
    }

    public function closeEditModal(): void
    {
        $this->resetValidation();
        $this->reset([
            'editingProductId',
            'editName',
            'editSku',
            'editPrice',
            'editDescription',
            'editIsActive',
        ]);
    }

    public function saveProduct(): void
    {
        if (! $this->editingProductId) {
            return;
        }

        $validated = $this->validate([
            'editName' => ['required', 'string', 'max:255'],
            'editSku' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('products', 'sku')->ignore($this->editingProductId),
            ],
            'editPrice' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'editDescription' => ['nullable', 'string'],
            'editIsActive' => ['boolean'],
        ]);

        $product = Product::findOrFail($this->editingProductId);

        $sku = trim($validated['editSku'] ?? '');
        $description = trim($validated['editDescription'] ?? '');

        $product->update([
            'name' => trim($validated['editName']),
            'sku' => $sku !== '' ? $sku : null,
            'price' => number_format((float) $validated['editPrice'], 2, '.', ''),
            'description' => $description !== '' ? $description : null,
            'is_active' => (bool) $validated['editIsActive'],
        ]);

        $this->closeEditModal();

        Notification::make()
            ->title('Data produk berhasil diperbarui')
            ->success()
            ->send();
    }

    public function deleteProduct(int $productId): void
    {
        $product = Product::find($productId);

        if (! $product) {
            return;
        }

        try {
            $product->delete();
        } catch (QueryException) {
            Notification::make()
                ->title('Produk tidak bisa dihapus karena sudah dipakai transaksi')
                ->danger()
                ->send();

            return;
        }

        if ($this->editingProductId === $productId) {
            $this->closeEditModal();
        }

        Notification::make()
            ->title('Produk dihapus')
            ->success()
            ->send();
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
                    $sku = isset($data['sku']) ? trim((string) $data['sku']) : '';
                    $description = isset($data['description']) ? trim((string) $data['description']) : '';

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