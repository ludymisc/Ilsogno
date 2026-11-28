<x-filament-panels::page>
    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-gray-200 bg-gray-50 text-xs uppercase text-gray-600 dark:border-gray-800 dark:bg-gray-950 dark:text-gray-400">
                <tr>
                    <th class="px-4 py-3">Produk</th>
                    <th class="px-4 py-3">SKU</th>
                    <th class="px-4 py-3">Harga</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-gray-800">
                @forelse ($this->products as $product)
                    <tr wire:key="product-row-{{ $product->id }}">
                        <td class="px-4 py-3 font-medium text-gray-900 dark:text-gray-100">
                            <div>{{ $product->name }}</div>
                            @if ($product->description)
                                <div class="text-xs font-normal text-gray-500 dark:text-gray-400">
                                    {{ $product->description }}
                                </div>
                            @endif
                        </td>
                        <td class="px-4 py-3 font-mono text-xs text-gray-700 dark:text-gray-300">
                            {{ $product->sku ?: '-' }}
                        </td>
                        <td class="px-4 py-3 font-mono text-gray-800 dark:text-gray-200">
                            Rp {{ number_format((float) $product->price, 2, ',', '.') }}
                        </td>
                        <td class="px-4 py-3 text-xs">
                            @if ($product->is_active)
                                <span class="rounded-md bg-emerald-50 px-2 py-1 font-medium text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                                    Aktif
                                </span>
                            @else
                                <span class="rounded-md bg-gray-100 px-2 py-1 font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-400">
                                    Nonaktif
                                </span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="inline-flex items-center gap-2">
                                <button
                                    type="button"
                                    wire:click="openEditModal({{ $product->id }})"
                                    class="rounded-lg border border-gray-300 px-3 py-1 text-xs font-medium text-gray-800 hover:bg-gray-100 dark:border-gray-700 dark:text-gray-200 dark:hover:bg-gray-800"
                                >
                                    [edit]
                                </button>

                                <button
                                    type="button"
                                    wire:click="deleteProduct({{ $product->id }})"
                                    wire:confirm="Hapus produk '{{ $product->name }}'?"
                                    class="rounded-lg border border-red-300 px-3 py-1 text-xs font-medium text-red-700 hover:bg-red-50 dark:border-red-800 dark:text-red-400 dark:hover:bg-red-950/50"
                                >
                                    Delete
                                </button>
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
                        <button
                            type="button"
                            wire:click="closeEditModal"
                            class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-700 dark:border-gray-700 dark:text-gray-300"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800 dark:bg-white dark:text-gray-900"
                        >
                            Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</x-filament-panels::page>