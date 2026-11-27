<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class SalesDashboard extends Page
{
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $navigationLabel = 'Dashboard Penjualan';

    public function getView(): string
    {
        return 'filament.pages.sales-dashboard';
    }

    public function getTitle(): string | Htmlable
    {
        return 'Dummy Dashboard Penjualan';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRoleScope('ownerOnly') ?? false;
    }
}