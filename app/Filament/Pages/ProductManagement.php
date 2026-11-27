<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class ProductManagement extends Page
{
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $navigationLabel = 'Manajemen Produk';

    public function getView(): string
    {
        return 'filament.pages.product-management';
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