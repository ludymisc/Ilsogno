<x-filament-panels::page>
    <div class="grid gap-6 lg:grid-cols-2">
        <x-filament::section
            heading="Laporan Keuangan"
            description="Laba rugi sederhana: pemasukan dikurangi pengeluaran, per bulan atau per tahun."
        >
            <form wire:submit="downloadFinance" class="space-y-4">
                {{ $this->financeForm }}

                <x-filament::button type="submit" icon="heroicon-o-arrow-down-tray" wire:loading.attr="disabled">
                    Unduh Excel
                </x-filament::button>
            </form>
        </x-filament::section>

        <x-filament::section
            heading="Buku Kas Harian"
            description="Catatan pemasukan dan pengeluaran per tanggal beserta saldo. Maksimal 1 tahun."
        >
            <form wire:submit="downloadCashbook" class="space-y-4">
                {{ $this->cashbookForm }}

                <x-filament::button type="submit" icon="heroicon-o-arrow-down-tray" wire:loading.attr="disabled">
                    Unduh Excel
                </x-filament::button>
            </form>
        </x-filament::section>
    </div>
</x-filament-panels::page>
