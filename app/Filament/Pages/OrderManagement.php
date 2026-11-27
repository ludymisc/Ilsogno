<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class OrderManagement extends Page
{
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationLabel = 'Order Management';

    public function getView(): string
    {
        return 'filament.pages.order-management';
    }

    public function getTitle(): string | Htmlable
    {
        return 'Dummy Status Order';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRoleScope('staffOnly') ?? false;
    }
}