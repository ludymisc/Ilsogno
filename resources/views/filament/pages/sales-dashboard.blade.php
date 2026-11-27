<x-filament-panels::page>
    <div class="space-y-2">
        <p class="text-sm font-semibold">Dummy Page: Dashboard Penjualan</p>
        <p class="text-sm text-gray-500">
            Login sebagai: <strong>{{ auth()->user()->name }}</strong> (role: <code>{{ auth()->user()->role }}</code>)
        </p>
    </div>
</x-filament-panels::page>