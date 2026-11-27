<x-filament-panels::page>
    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-gray-200 bg-gray-50 text-xs uppercase text-gray-600 dark:border-gray-800 dark:bg-gray-950 dark:text-gray-400">
                <tr>
                    <th class="px-4 py-3">Barang</th>
                    <th class="px-4 py-3">Qty</th>
                    <th class="px-4 py-3">Satuan</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-gray-800">
                @forelse ($this->stocks as $stock)
                    <tr wire:key="stock-row-{{ $stock->id }}">
                        <td class="px-4 py-3 font-medium text-gray-900 dark:text-gray-100">
                            {{ $stock->name }}
                        </td>
                        <td class="px-4 py-3 font-mono text-gray-800 dark:text-gray-200">
                            {{ number_format((float) $stock->quantity, 3, '.', '') }}
                        </td>
                        <td class="px-4 py-3 text-gray-700 dark:text-gray-300">
                            {{ $stock->unit }}
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="inline-flex items-center gap-2">
                                <button
                                    type="button"
                                    wire:click="openEditModal({{ $stock->id }})"
                                    class="rounded-lg border border-gray-300 px-3 py-1 text-xs font-medium text-gray-800 hover:bg-gray-100 dark:border-gray-700 dark:text-gray-200 dark:hover:bg-gray-800"
                                >
                                    [edit]
                                </button>

                                <button
                                    type="button"
                                    wire:click="deleteStock({{ $stock->id }})"
                                    wire:confirm="Hapus item '{{ $stock->name }}'?"
                                    class="rounded-lg border border-red-300 px-3 py-1 text-xs font-medium text-red-700 hover:bg-red-50 dark:border-red-800 dark:text-red-400 dark:hover:bg-red-950/50"
                                >
                                    Delete
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-4 py-6 text-center text-gray-500">
                            Belum ada data stok.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($editingStockId)
        <div
            wire:key="edit-stock-modal-{{ $editingStockId }}"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        >
            <div class="w-full max-w-lg rounded-xl border border-gray-200 bg-white p-6 shadow-xl dark:border-gray-800 dark:bg-gray-900">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">
                        Kelola Stok: {{ $editName }}
                    </h2>
                    <button
                        type="button"
                        wire:click="closeEditModal"
                        class="text-sm text-gray-500 hover:text-gray-800 dark:hover:text-gray-200"
                    >
                        Tutup
                    </button>
                </div>

                {{-- 1. Tambah Stok Incremental --}}
                <div class="mb-6 rounded-lg border border-gray-200 p-4 dark:border-gray-800">
                    <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">
                        Tambah Stok (Incremental)
                    </p>
                    <p class="mb-3 text-xs text-gray-600 dark:text-gray-400">
                        Stok saat ini: <strong class="font-mono">{{ $editQuantity }} {{ $editUnit }}</strong>
                    </p>

                    <div class="flex items-start gap-2">
                        <div class="flex-1">
                            <input
                                type="number"
                                step="0.001"
                                min="0.001"
                                wire:model="addDelta"
                                placeholder="Jumlah tambahan (misal 2.500)"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-950"
                            >
                            @error('addDelta')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <button
                            type="button"
                            wire:click="applyIncrementalStock"
                            class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-500"
                        >
                            + Tambah
                        </button>
                    </div>
                </div>

                {{-- 2. Kalibrasi / Edit Penuh (Nama, Kuantitas, Satuan) --}}
                <form wire:submit="saveCalibration" class="space-y-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">
                        Kalibrasi / Edit Data Penuh
                    </p>

                    <div>
                        <label class="mb-1 block text-xs font-medium">Nama Barang</label>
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
                            <label class="mb-1 block text-xs font-medium">Kuantitas (Set Langsung)</label>
                            <input
                                type="number"
                                step="0.001"
                                min="0"
                                wire:model="editQuantity"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-mono dark:border-gray-700 dark:bg-gray-950"
                            >
                            @error('editQuantity')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium">Satuan</label>
                            <input
                                type="text"
                                wire:model="editUnit"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-950"
                            >
                            @error('editUnit')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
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
                            Simpan Kalibrasi
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</x-filament-panels::page>