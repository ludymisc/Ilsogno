<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class InputOrder extends Page
{
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?string $navigationLabel = 'Input Order';

    public function getView(): string
    {
        return 'filament.pages.input-order';
    }

    public function getTitle(): string | Htmlable
    {
        return 'Dummy Input Order';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRoleScope('staffOnly') ?? false;
    }
}