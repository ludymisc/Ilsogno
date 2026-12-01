<x-filament-panels::page>
    @php
        $products = $this->products;
        $cart = $this->cartSummary;
        $cartMap = collect($this->cart);
    @endphp

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        
        {{-- Kolom kiri: daftar menu (gaya tabel dengan foto) --}}
        <div class="space-y-3 lg:col-span-2">
            <x-filament::section>
                <x-slot name="heading">Menu</x-slot>
                <x-slot name="description">Cari menu, lalu atur jumlah pesanan.</x-slot>

                <div class="mb-3">
                    <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
                        <x-filament::input
                            type="text"
                            wire:model.live.debounce.300ms="search"
                            placeholder="Cari nama menu atau SKU..."
                        />
                    </x-filament::input.wrapper>
                </div>

                @if ($products->isEmpty())
                    <p class="text-sm text-gray-500">
                        {{ trim($this->search) !== '' ? 'Menu tidak ditemukan.' : 'Belum ada produk aktif.' }}
                    </p>
                @else
                    <div class="il-order-list">
                        <div class="il-order-head">
                            <span>Foto</span>
                            <span>Menu</span>
                            <span>Status</span>
                            <span class="text-right">Harga</span>
                            <span class="text-center">Jumlah</span>
                        </div>

                        @foreach ($products as $product)
                            @php
                                $qty = (int) ($cartMap[$product['id']] ?? 0);
                                $disabled = ! $product['available'] || $this->orderConfirmed;
                                $maxQty = $product['available'] ? (int) $product['max_qty'] : 0;
                                $decimals = fmod((float) $product['price'], 1) === 0.0 ? 0 : 2;
                            @endphp

                            <div
                                wire:key="product-{{ $product['id'] }}"
                                @class(['il-order-row', 'is-unavailable' => ! $product['available']])
                            >
                                <img
                                    src="{{ $product['image_url'] }}"
                                    alt="{{ $product['name'] }}"
                                    class="il-thumb"
                                    loading="lazy"
                                >

                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-gray-900 dark:text-gray-100">
                                        {{ $product['name'] }}
                                    </p>
                                    <p class="font-mono text-xs text-gray-500 dark:text-gray-400">
                                        {{ $product['sku'] ?: '-' }}
                                    </p>
                                </div>

                                <div>
                                    @if (! $product['available'])
                                        <x-filament::badge color="danger" size="xs">Stok habis</x-filament::badge>
                                    @elseif ($maxQty > 0 && $maxQty < 9999)
                                        <x-filament::badge color="warning" size="xs">Maks {{ $maxQty }}</x-filament::badge>
                                    @else
                                        <x-filament::badge color="success" size="xs">Tersedia</x-filament::badge>
                                    @endif
                                </div>

                                <div class="il-order-price">
                                    Rp {{ number_format($product['price'], $decimals, ',', '.') }}
                                </div>

                                <div class="flex shrink-0 items-center justify-center gap-1">
                                    <x-filament::button
                                        type="button"
                                        size="xs"
                                        color="gray"
                                        wire:click="decrementQty({{ $product['id'] }})"
                                        :disabled="$disabled || $qty <= 0"
                                    >
                                        −
                                    </x-filament::button>

                                    <x-filament::input.wrapper>
                                        <x-filament::input
                                            type="number"
                                            min="0"
                                            max="{{ $maxQty }}"
                                            value="{{ $qty }}"
                                            wire:change="setQty({{ $product['id'] }}, $event.target.value)"
                                            :disabled="$disabled"
                                            class="w-14 text-center font-mono"
                                        />
                                    </x-filament::input.wrapper>

                                    <x-filament::button
                                        type="button"
                                        size="xs"
                                        color="primary"
                                        wire:click="incrementQty({{ $product['id'] }})"
                                        :disabled="$disabled"
                                    >
                                        +
                                    </x-filament::button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-filament::section>
        </div>

        {{-- Kolom kanan: keranjang + aksi --}}
        <div class="space-y-3">
            <x-filament::section>
                <x-slot name="heading">
                    <div class="flex items-center gap-2">
                        <span>Keranjang</span>
                        @if ($this->orderConfirmed)
                            <x-filament::badge color="warning" size="xs">
                                Menunggu Pembayaran
                            </x-filament::badge>
                        @endif
                    </div>
                </x-slot>

                @if (empty($cart['items']))
                    <p class="text-sm text-gray-500">Belum ada item.</p>
                @else
                    <div class="space-y-2">
                        @foreach ($cart['items'] as $item)
                            <div
                                wire:key="cart-item-{{ $item['product_id'] }}"
                                class="flex items-start justify-between gap-2 border-b border-gray-100 pb-2 last:border-b-0 dark:border-gray-800"
                            >
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-medium text-gray-900 dark:text-gray-100">
                                        {{ $item['name'] }}
                                    </p>
                                    <p class="font-mono text-xs text-gray-500">
                                        {{ $item['quantity'] }} × Rp {{ number_format($item['unit_price'], 2, ',', '.') }}
                                    </p>
                                </div>
                                <div class="shrink-0 text-right">
                                    <p class="font-mono text-sm font-semibold text-gray-900 dark:text-gray-100">
                                        Rp {{ number_format($item['subtotal'], 2, ',', '.') }}
                                    </p>
                                    @unless ($this->orderConfirmed)
                                        <x-filament::link
                                            color="danger"
                                            size="xs"
                                            wire:click="removeFromCart({{ $item['product_id'] }})"
                                            tag="button"
                                        >
                                            hapus
                                        </x-filament::link>
                                    @endunless
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="mt-3 flex items-center justify-between border-t border-gray-200 pt-3 dark:border-gray-800">
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Total</span>
                        <span class="font-mono text-base font-bold text-gray-900 dark:text-gray-100">
                            Rp {{ number_format($cart['total'], 2, ',', '.') }}
                        </span>
                    </div>
                @endif
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">Aksi</x-slot>

                @if (! $this->orderConfirmed)
                    <div class="flex flex-col gap-2">
                        <x-filament::button
                            type="button"
                            color="success"
                            icon="heroicon-o-check-circle"
                            wire:click="confirmOrder"
                            :disabled="empty($cart['items'])"
                        >
                            Konfirmasi Pesanan
                        </x-filament::button>

                        <x-filament::button
                            type="button"
                            color="gray"
                            icon="heroicon-o-trash"
                            wire:click="clearCart"
                            wire:confirm="Kosongkan keranjang?"
                            :disabled="empty($cart['items'])"
                        >
                            Kosongkan
                        </x-filament::button>
                    </div>
                @else
                    <div class="flex flex-col gap-2">
                        {{-- Konfirmasi Pembayaran + dropdown metode --}}
                        <div class="rounded-lg border border-emerald-200 bg-emerald-50/60 p-3 dark:border-emerald-900/50 dark:bg-emerald-950/20">
                            <label class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-emerald-800 dark:text-emerald-300">
                                Metode Pembayaran
                            </label>

                            <div class="flex items-stretch gap-2">
                                <x-filament::input.wrapper class="flex-1">
                                    <x-filament::input.select wire:model.live="paymentMethod">
                                        <option value="">-- Pilih metode --</option>
                                        <option value="qris">QRIS</option>
                                        <option value="cash">Cash</option>
                                    </x-filament::input.select>
                                </x-filament::input.wrapper>

                                <x-filament::button
                                    type="button"
                                    color="success"
                                    icon="heroicon-o-banknotes"
                                    wire:click="confirmPayment"
                                    :disabled="empty($cart['items'])"
                                >
                                    OK
                                </x-filament::button>
                            </div>

                            @error('paymentMethod')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <x-filament::button
                            type="button"
                            color="warning"
                            icon="heroicon-o-pencil-square"
                            wire:click="editOrder"
                        >
                            Edit Pesanan
                        </x-filament::button>
                    </div>
                @endif
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>