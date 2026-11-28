<x-filament-panels::page>
    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900">
        <table class="w-full table-fixed text-left text-sm">
            <thead class="border-b border-gray-200 bg-gray-50 text-xs uppercase tracking-wider text-gray-600 dark:border-gray-800 dark:bg-gray-950 dark:text-gray-400">
                <tr>
                    <th class="w-2/5 px-4 py-3.5">Produk</th>
                    <th class="w-1/6 px-4 py-3.5">SKU</th>
                    <th class="w-1/6 px-4 py-3.5">Harga</th>
                    <th class="w-1/12 px-4 py-3.5">Status</th>
                    <th class="w-1/6 px-4 py-3.5 text-right">Aksi</th>
                </tr>
            </thead>
        </table>

        <table class="w-full table-fixed text-left text-sm" style="margin-top: 12px;">
            <tbody class="divide-y divide-gray-200 dark:divide-gray-800">
                @forelse ($this->products as $product)
                    @php
                        $hasRecipe = ($product->recipes_count ?? 0) > 0;
                    @endphp
                    <tr wire:key="product-row-{{ $product->id }}" class="transition-colors hover:bg-gray-50/80 dark:hover:bg-gray-900/50">
                        <td class="w-2/5 px-4 py-3.5 align-top font-medium text-gray-900 dark:text-gray-100">
                            <div class="flex items-center gap-2">
                                <span>{{ $product->name }}</span>

                                @unless ($hasRecipe)
                                    <span
                                        title="Belum ada resep (product_recipe kosong)"
                                        class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full border border-amber-300 bg-amber-100 text-xs font-bold text-amber-800 dark:border-amber-700/60 dark:bg-amber-950/80 dark:text-amber-300"
                                    >
                                        !
                                    </span>
                                @endunless
                            </div>

                            @unless ($hasRecipe)
                                <div class="mt-0.5 text-[11px] font-normal text-amber-600 dark:text-amber-400">
                                    Resep belum diatur
                                </div>
                            @endunless

                            @if ($product->description)
                                <div class="mt-0.5 text-xs font-normal text-gray-500 dark:text-gray-400">
                                    {{ $product->description }}
                                </div>
                            @endif
                        </td>
                        <td class="w-1/6 px-4 py-3.5 align-top font-mono text-xs text-gray-700 dark:text-gray-300">
                            {{ $product->sku ?: '-' }}
                        </td>
                        <td class="w-1/6 px-4 py-3.5 align-top font-mono text-gray-800 dark:text-gray-200">
                            Rp {{ number_format((float) $product->price, 2, ',', '.') }}
                        </td>
                        <td class="w-1/12 px-4 py-3.5 align-top text-xs">
                            @if ($product->is_active)
                                <span class="inline-block rounded-md bg-emerald-50 px-2 py-1 font-medium text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                                    Aktif
                                </span>
                            @else
                                <span class="inline-block rounded-md bg-gray-100 px-2 py-1 font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-400">
                                    Nonaktif
                                </span>
                            @endif
                        </td>
                        <td class="w-1/6 px-4 py-3.5 align-top text-right">
                            <div class="inline-flex items-center justify-end gap-1.5">
                                <x-filament::button
                                    type="button"
                                    color="{{ $hasRecipe ? 'info' : 'warning' }}"
                                    size="xs"
                                    wire:click="openRecipeModal({{ $product->id }})"
                                >
                                    Resep
                                </x-filament::button>

                                <x-filament::button
                                    type="button"
                                    color="warning"
                                    size="xs"
                                    wire:click="openEditModal({{ $product->id }})"
                                >
                                    Edit
                                </x-filament::button>

                                <x-filament::button
                                    type="button"
                                    color="danger"
                                    size="xs"
                                    wire:click="deleteProduct({{ $product->id }})"
                                    wire:confirm="Hapus produk '{{ $product->name }}'?"
                                >
                                    Delete
                                </x-filament::button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-6 text-center text-gray-500">
                            Belum ada data produk.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Modal Edit Produk --}}
    @if ($editingProductId)
        <div
            wire:key="edit-product-modal-{{ $editingProductId }}"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        >
            <div class="w-full max-w-lg rounded-xl border border-gray-200 bg-white p-6 shadow-xl dark:border-gray-800 dark:bg-gray-900">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">
                        Edit Produk: {{ $editName }}
                    </h2>
                    <button
                        type="button"
                        wire:click="closeEditModal"
                        class="text-sm text-gray-500 hover:text-gray-800 dark:hover:text-gray-200"
                    >
                        Tutup
                    </button>
                </div>

                <form wire:submit="saveProduct" class="space-y-4">
                    <div>
                        <label class="mb-1 block text-xs font-medium">Nama Produk</label>
                        <input
                            type="text"
                            wire:model="editName"
                            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-950"
                        >
                        @error('editName')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="mb-1 block text-xs font-medium">SKU (Opsional)</label>
                            <input
                                type="text"
                                wire:model="editSku"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-mono dark:border-gray-700 dark:bg-gray-950"
                            >
                            @error('editSku')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium">Harga</label>
                            <input
                                type="number"
                                step="0.01"
                                min="0"
                                wire:model="editPrice"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-mono dark:border-gray-700 dark:bg-gray-950"
                            >
                            @error('editPrice')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium">Deskripsi</label>
                        <textarea
                            rows="3"
                            wire:model="editDescription"
                            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-950"
                        ></textarea>
                        @error('editDescription')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex items-center gap-2">
                        <input
                            id="editIsActive"
                            type="checkbox"
                            wire:model="editIsActive"
                            class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-gray-700 dark:bg-gray-950"
                        >
                        <label for="editIsActive" class="text-xs font-medium">
                            Produk Aktif
                        </label>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <x-filament::button
                            type="button"
                            color="gray"
                            wire:click="closeEditModal"
                        >
                            Batal
                        </x-filament::button>
                        <x-filament::button
                            type="submit"
                        >
                            Simpan Perubahan
                        </x-filament::button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Modal Multi-Record Recipe --}}
    @if ($recipeProductId)
        <div
            wire:key="recipe-product-modal-{{ $recipeProductId }}"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        >
            <div class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-xl border border-gray-200 bg-white p-6 shadow-xl dark:border-gray-800 dark:bg-gray-900">
                <div class="mb-4 flex items-center justify-between border-b border-gray-200 pb-3 dark:border-gray-800">
                    <div>
                        <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">
                            Resep Produk: {{ $recipeProductName }}
                        </h2>
                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                            Tambahkan satu atau lebih bahan beserta takaran per 1 unit produk.
                        </p>
                    </div>
                    <button
                        type="button"
                        wire:click="closeRecipeModal"
                        class="text-sm text-gray-500 hover:text-gray-800 dark:hover:text-gray-200"
                    >
                        Tutup
                    </button>
                </div>

                <form wire:submit="saveRecipe" class="space-y-4">
                    @error('recipeItems')
                        <p class="text-xs text-red-600">{{ $message }}</p>
                    @enderror

                    <div class="space-y-3">
                        @foreach ($recipeItems as $index => $row)
                            <div
                                wire:key="recipe-row-{{ $recipeProductId }}-{{ $index }}"
                                class="rounded-lg border border-gray-200 bg-gray-50/60 p-3 dark:border-gray-800 dark:bg-gray-950/60"
                            >
                                <div class="grid grid-cols-12 items-start gap-2.5">
                                    <div class="col-span-6">
                                        <label class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">
                                            Bahan Stok
                                        </label>
                                        <select
                                            wire:model="recipeItems.{{ $index }}.stock_id"
                                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900"
                                        >
                                            <option value="">-- Pilih bahan --</option>
                                            @foreach ($this->stocks as $stock)
                                                <option value="{{ $stock->id }}">
                                                    {{ $stock->name }} ({{ $stock->unit }})
                                                </option>
                                            @endforeach
                                        </select>
                                        @error("recipeItems.{$index}.stock_id")
                                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                        @enderror
                                    </div>

                                    <div class="col-span-4">
                                        <label class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">
                                            Takaran / Unit
                                        </label>
                                        <input
                                            type="number"
                                            step="0.001"
                                            min="0.001"
                                            placeholder="0.025"
                                            wire:model="recipeItems.{{ $index }}.quantity_per_unit"
                                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-mono dark:border-gray-700 dark:bg-gray-900"
                                        >
                                        @error("recipeItems.{$index}.quantity_per_unit")
                                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                        @enderror
                                    </div>

                                    <div class="col-span-2 pt-6 text-right">
                                        <button
                                            type="button"
                                            wire:click="removeRecipeRow({{ $index }})"
                                            class="rounded-lg border border-red-300 px-2.5 py-2 text-xs font-medium text-red-700 hover:bg-red-50 dark:border-red-800 dark:text-red-400 dark:hover:bg-red-950/50"
                                        >
                                            Hapus
                                        </button>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div>
                        <x-filament::button
                            type="button"
                            color="gray"
                            size="sm"
                            wire:click="addRecipeRow"
                        >
                            + Tambah Bahan
                        </x-filament::button>
                    </div>

                    <div class="flex justify-end gap-2 border-t border-gray-200 pt-4 dark:border-gray-800">
                        <x-filament::button
                            type="button"
                            color="gray"
                            wire:click="closeRecipeModal"
                        >
                            Batal
                        </x-filament::button>
                        <x-filament::button
                            type="submit"
                        >
                            Simpan Resep
                        </x-filament::button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</x-filament-panels::page>