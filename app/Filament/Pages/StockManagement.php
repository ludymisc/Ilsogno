<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use App\Models\Stock;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;

class StockManagement extends Page
{
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-cube';

    protected static ?string $navigationLabel = 'Stock Management';

    public ?int $editingStockId = null;
    public string $editName = '';
    public string $editQuantity = '0.000';
    public string $editUnit = '';
    public string $addDelta = '';

    public function getView(): string
    {
        return 'filament.pages.stock-management';
    }

    public function getTitle(): string | Htmlable
    {
        return 'Dummy Stock UI';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRoleScope('hybrid') ?? false;
    }

    public function getStocksProperty()
    {
        return Stock::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    public function openEditModal(int $stockId): void
    {
        $stock = Stock::findOrFail($stockId);

        $this->editingStockId = $stock->id;
        $this->editName = $stock->name;
        $this->editQuantity = number_format((float) $stock->quantity, 3, '.', '');
        $this->editUnit = $stock->unit;
        $this->addDelta = '';
    }

    public function closeEditModal(): void
    {
        $this->reset([
            'editingStockId',
            'editName',
            'editQuantity',
            'editUnit',
            'addDelta',
        ]);
    }

    public function applyIncrementalStock(): void
    {
        if (! $this->editingStockId) {
            return;
        }

        $this->validate([
            'addDelta' => ['required', 'numeric', 'gt:0', 'max:999999999.999'],
        ]);

        $stock = Stock::findOrFail($this->editingStockId);

        $current = number_format((float) $stock->quantity, 3, '.', '');
        $delta = number_format((float) $this->addDelta, 3, '.', '');
        $nextQuantity = bcadd($current, $delta, 3);

        $stock->update([
            'quantity' => $nextQuantity,
        ]);

        $this->editQuantity = $nextQuantity;
        $this->addDelta = '';

        Notification::make()
            ->title("Stok bertambah +{$delta} {$stock->unit}")
            ->success()
            ->send();
    }

    public function saveCalibration(): void
    {
        if (! $this->editingStockId) {
            return;
        }

        $validated = $this->validate([
            'editName' => ['required', 'string', 'max:255'],
            'editQuantity' => ['required', 'numeric', 'min:0', 'max:999999999.999'],
            'editUnit' => ['required', 'string', 'max:20'],
        ]);

        $stock = Stock::findOrFail($this->editingStockId);

        $stock->update([
            'name' => trim($validated['editName']),
            'quantity' => number_format((float) $validated['editQuantity'], 3, '.', ''),
            'unit' => trim($validated['editUnit']),
        ]);

        $this->closeEditModal();

        Notification::make()
            ->title('Data stok berhasil dikalibrasi')
            ->success()
            ->send();
    }

    public function deleteStock(int $stockId): void
    {
        $stock = Stock::find($stockId);

        if (! $stock) {
            return;
        }

        $stock->delete();

        if ($this->editingStockId === $stockId) {
            $this->closeEditModal();
        }

        Notification::make()
            ->title('Item stok dihapus')
            ->success()
            ->send();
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
                        'name' => trim($data['name']),
                        'quantity' => $data['quantity'],
                        'unit' => trim($data['unit']),
                    ]);

                    Notification::make()
                        ->title('Item stok berhasil ditambahkan')
                        ->success()
                        ->send();
                }),
        ];
    }
}