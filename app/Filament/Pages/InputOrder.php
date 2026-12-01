<?php

namespace App\Filament\Pages;

use App\Models\Product;
use App\Models\Stock;
use App\Models\Transaction;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InputOrder extends Page
{
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?string $navigationLabel = 'Input Pesanan';

    public string $paymentMethod = '';

    public string $search = '';

    /** @var array<int, int> product_id => qty */
    public array $cart = [];

    /**
     * true = sudah klik "Konfirmasi Pesanan", nunggu bayar.
     * false = masih mode keranjang.
     */
    public bool $orderConfirmed = false;

    public function getView(): string
    {
        return 'filament.pages.input-order';
    }

    public function getTitle(): string | Htmlable
    {
        return 'Input Pesanan';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRoleScope('staffOnly') ?? false;
    }

    public function mount(): void
    {
        // Restore dari session kalau ada (misal refresh)

        $this->cart = session('input_order.cart', []);
        $this->orderConfirmed = (bool) session('input_order.confirmed', false);
        $this->paymentMethod = '';

        $this->syncCartWithAvailableStock();
    }

    /**
     * Produk aktif + status ketersediaan stok untuk 1 unit.
     *
     * @return Collection<int, array{
     *     id:int, name:string, price:float, sku:?string,
     *     available:bool, reason:?string, max_qty:int
     * }>
     */
    public function getProductsProperty(): Collection
    {
        $products = Product::query()
            ->where('is_active', true)
            ->when(trim($this->search) !== '', function ($query): void {
                $term = '%' . mb_strtolower(trim($this->search)) . '%';

                $query->where(function ($inner) use ($term): void {
                    $inner->whereRaw('LOWER(name) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(sku) LIKE ?', [$term]);
                });
            })
            ->with('recipes.stock')
            ->orderBy('name')
            ->get();

        return $products->map(function (Product $product): array {
            [$available, $reason, $maxQty] = $this->evaluateProductAvailability($product);

            return [
                'id' => $product->id,
                'name' => $product->name,
                'price' => (float) $product->price,
                'sku' => $product->sku,
                'image_url' => $product->image
                    ? asset('storage/' . ltrim($product->image, '/'))
                    : asset('images/no-image.svg'),
                'available' => $available,
                'reason' => $reason,
                'max_qty' => $maxQty,
            ];
        });
    }

    /**
     * Hitung ketersediaan 1 produk.
     *
     * @return array{0:bool, 1:?string, 2:int}  [available, reason, max_qty]
     */
    protected function evaluateProductAvailability(Product $product): array
    {
        if ($product->recipes->isEmpty()) {
            // Tidak ada resep = tidak memotong stok, anggap selalu tersedia.
            return [true, null, PHP_INT_MAX];
        }

        $maxQty = PHP_INT_MAX;

        foreach ($product->recipes as $recipe) {
            $stock = $recipe->stock;

            if (! $stock) {
                return [false, 'Bahan resep tidak ditemukan di stok', 0];
            }

            $perUnit = (float) $recipe->quantity_per_unit;

            if ($perUnit <= 0) {
                continue;
            }

            $stockQty = (float) $stock->quantity;
            $possible = (int) floor($stockQty / $perUnit);

            if ($possible < $maxQty) {
                $maxQty = $possible;
            }
        }

        if ($maxQty < 1) {
            return [false, 'Stok bahan tidak cukup', 0];
        }

        return [true, null, $maxQty];
    }

        /**
     * Set qty langsung (dari input manual atau +/-).
     * Validasi terhadap ketersediaan stok.
     */
    public function setQty(int $productId, mixed $qty): void
    {
        if ($this->orderConfirmed) {
            return;
        }

        $qty = (int) $qty;

        if ($qty <= 0) {
            unset($this->cart[$productId]);
            $this->persistCart();

            return;
        }

        $products = $this->getProductsProperty()->keyBy('id');
        $info = $products[$productId] ?? null;

        if (! $info) {
            return;
        }

        if (! $info['available']) {
            Notification::make()
                ->title("Stok bahan tidak cukup untuk {$info['name']}")
                ->warning()
                ->send();

            unset($this->cart[$productId]);
            $this->persistCart();

            return;
        }

        $max = (int) $info['max_qty'];

        if ($qty > $max) {
            Notification::make()
                ->title("Maksimal {$max} porsi untuk {$info['name']} (stok bahan terbatas)")
                ->warning()
                ->send();

            $qty = $max;
        }

        $this->cart[$productId] = $qty;
        $this->persistCart();
    }


    public function incrementQty(int $productId): void
    {
        if ($this->orderConfirmed) {
            return;
        }

        $current = (int) ($this->cart[$productId] ?? 0);
        $this->setQty($productId, $current + 1);
    }

    public function decrementQty(int $productId): void
    {
        if ($this->orderConfirmed) {
            return;
        }

        $current = (int) ($this->cart[$productId] ?? 0);
        $this->setQty($productId, $current - 1);
    }

    public function removeFromCart(int $productId): void
    {
        if ($this->orderConfirmed) {
            return;
        }

        unset($this->cart[$productId]);
        $this->persistCart();
    }

    public function clearCart(): void
    {
        if ($this->orderConfirmed) {
            return;
        }

        $this->cart = [];
        $this->persistCart();
    }

    /**
     * Ringkasan keranjang + total.
     *
     * @return array{items: array<int, array<string, mixed>>, total: float}
     */
    public function getCartSummaryProperty(): array
    {
        if (empty($this->cart)) {
            return ['items' => [], 'total' => 0.0];
        }

        $products = Product::query()
            ->whereIn('id', array_keys($this->cart))
            ->get()
            ->keyBy('id');

        $items = [];
        $total = 0.0;

        foreach ($this->cart as $productId => $qty) {
            $product = $products[$productId] ?? null;

            if (! $product || $qty <= 0) {
                continue;
            }

            $subtotal = (float) $product->price * $qty;
            $total += $subtotal;

            $items[] = [
                'product_id' => $product->id,
                'name' => $product->name,
                'quantity' => $qty,
                'unit_price' => (float) $product->price,
                'subtotal' => $subtotal,
            ];
        }

        return ['items' => $items, 'total' => $total];
    }

    /**
     * Action: Konfirmasi Pesanan — validasi semua stok cukup.
     */
    public function confirmOrder(): void
    {
        if (empty($this->cart)) {
            Notification::make()
                ->title('Keranjang masih kosong')
                ->warning()
                ->send();

            return;
        }

        $errors = $this->validateStockForCart();

        if (! empty($errors)) {
            Notification::make()
                ->title('Stok bahan tidak cukup')
                ->body(implode("\n", $errors))
                ->danger()
                ->persistent()
                ->send();

            return;
        }

        $this->orderConfirmed = true;
        $this->persistCart();

        Notification::make()
            ->title('Pesanan dikonfirmasi. Lanjut ke pembayaran.')
            ->success()
            ->send();
    }

    /**
     * Balik ke mode edit keranjang (dari state menunggu bayar).
     */
    public function editOrder(): void
    {
        $this->orderConfirmed = false;
        $this->paymentMethod = '';
        $this->persistCart();
    }

    /**
     * Action: Konfirmasi Pembayaran — insert transaksi + kurangi stok.
     */
    public function confirmPayment(): void
    {
        if (! $this->orderConfirmed) {
            Notification::make()
                ->title('Konfirmasi pesanan dulu sebelum pembayaran')
                ->warning()
                ->send();

            return;
        }

        if (! in_array($this->paymentMethod, ['qris', 'cash'], true)) {
            Notification::make()
                ->title('Pilih metode pembayaran dulu')
                ->warning()
                ->send();

            return;
        }

        $errors = $this->validateStockForCart();

        if (! empty($errors)) {
            Notification::make()
                ->title('Stok bahan berubah, tidak cukup')
                ->body(implode("\n", $errors))
                ->danger()
                ->persistent()
                ->send();

            $this->orderConfirmed = false;
            $this->persistCart();

            return;
        }

        $summary = $this->getCartSummaryProperty();

        if (empty($summary['items'])) {
            Notification::make()
                ->title('Keranjang kosong')
                ->warning()
                ->send();

            return;
        }

        $method = $this->paymentMethod;

        try {
            DB::transaction(function () use ($summary, $method): void {
                $transaction = Transaction::create([
                    'transaction_code' => $this->generateTransactionCode(),
                    'user_id' => auth()->id(),
                    'total_amount' => number_format($summary['total'], 2, '.', ''),
                    'payment_method' => $method,
                    'status' => 'processing',
                ]);

                foreach ($summary['items'] as $item) {
                    $transaction->items()->create([
                        'product_id' => $item['product_id'],
                        'quantity' => number_format($item['quantity'], 3, '.', ''),
                        'unit_price' => number_format($item['unit_price'], 2, '.', ''),
                        'subtotal' => number_format($item['subtotal'], 2, '.', ''),
                    ]);
                }

                $products = Product::query()
                    ->whereIn('id', array_column($summary['items'], 'product_id'))
                    ->with('recipes')
                    ->get()
                    ->keyBy('id');

                $deltas = [];

                foreach ($summary['items'] as $item) {
                    $product = $products[$item['product_id']] ?? null;

                    if (! $product) {
                        continue;
                    }

                    foreach ($product->recipes as $recipe) {
                        $stockId = $recipe->stock_id;
                        $used = (float) $recipe->quantity_per_unit * (float) $item['quantity'];
                        $deltas[$stockId] = ($deltas[$stockId] ?? 0) + $used;
                    }
                }

                foreach ($deltas as $stockId => $used) {
                    $stock = Stock::lockForUpdate()->find($stockId);

                    if (! $stock) {
                        continue;
                    }

                    $current = number_format((float) $stock->quantity, 3, '.', '');
                    $usedStr = number_format((float) $used, 3, '.', '');
                    $next = bcsub($current, $usedStr, 3);

                    if (bccomp($next, '0', 3) < 0) {
                        throw new \RuntimeException(
                            "Stok '{$stock->name}' tidak cukup saat commit."
                        );
                    }

                    $stock->update(['quantity' => $next]);
                }
            });
        } catch (\RuntimeException $e) {
            Notification::make()
                ->title('Gagal menyimpan transaksi')
                ->body($e->getMessage())
                ->danger()
                ->persistent()
                ->send();

            $this->orderConfirmed = false;
            $this->persistCart();

            return;
        }

        // Reset total
        $this->cart = [];
        $this->orderConfirmed = false;
        $this->paymentMethod = '';
        session()->forget('input_order');

        Notification::make()
            ->title('Pembayaran dikonfirmasi. Pesanan masuk antrian processing.')
            ->success()
            ->send();
    }

    /**
     * Validasi stok untuk semua item keranjang.
     *
     * @return array<int, string> list error, empty = ok
     */
    protected function validateStockForCart(): array
    {
        if (empty($this->cart)) {
            return ['Keranjang kosong'];
        }

        $products = Product::query()
            ->whereIn('id', array_keys($this->cart))
            ->with('recipes.stock')
            ->get()
            ->keyBy('id');

        // Kumpulkan total pemakaian per stock_id
        $usage = []; // stock_id => ['needed' => float, 'stocks' => ['menu' => qty_needed, ...]]

        foreach ($this->cart as $productId => $qty) {
            $product = $products[$productId] ?? null;

            if (! $product || $qty <= 0) {
                continue;
            }

            foreach ($product->recipes as $recipe) {
                $stockId = $recipe->stock_id;
                $perUnit = (float) $recipe->quantity_per_unit;
                $needed = $perUnit * (float) $qty;

                if (! isset($usage[$stockId])) {
                    $usage[$stockId] = [
                        'needed' => 0.0,
                        'stock' => $recipe->stock,
                        'menus' => [],
                    ];
                }

                $usage[$stockId]['needed'] += $needed;
                $usage[$stockId]['menus'][$product->name] = ($usage[$stockId]['menus'][$product->name] ?? 0) + $needed;
            }
        }

        $errors = [];

        foreach ($usage as $stockId => $info) {
            $stock = $info['stock'];

            if (! $stock) {
                $errors[] = "Bahan (id {$stockId}) tidak ditemukan";
                continue;
            }

            $available = (float) $stock->quantity;
            $needed = (float) $info['needed'];

            if ($needed > $available + 0.0001) { // toleransi float
                $menus = implode(', ', array_keys($info['menus']));
                $errors[] = sprintf(
                    '%s tidak cukup untuk %s (butuh %.3f, tersedia %.3f)',
                    $stock->name,
                    $menus,
                    $needed,
                    $available
                );
            }
        }

        return $errors;
    }

    /**
     * Setelah render / setelah transaksi, sinkronkan keranjang:
     * - hapus item yang produknya sudah tidak aktif / tidak ada
     * - clamp qty ke max_qty berdasarkan stok sekarang
     */
    protected function syncCartWithAvailableStock(): void
    {
        if (empty($this->cart)) {
            return;
        }

        $products = $this->getProductsProperty()->keyBy('id');
        $changed = false;

        foreach ($this->cart as $productId => $qty) {
            $info = $products[$productId] ?? null;

            if (! $info) {
                unset($this->cart[$productId]);
                $changed = true;
                continue;
            }

            $max = $info['available'] ? $info['max_qty'] : 0;

            if ($qty > $max) {
                if ($max <= 0) {
                    unset($this->cart[$productId]);
                } else {
                    $this->cart[$productId] = $max;
                }
                $changed = true;
            }
        }

        if ($changed) {
            $this->persistCart();
        }
    }

    protected function persistCart(): void
    {
        session([
            'input_order.cart' => $this->cart,
            'input_order.confirmed' => $this->orderConfirmed,
        ]);
    }

    protected function generateTransactionCode(): string
    {
        return 'TRX-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6));
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}