<?php

namespace App\Filament\Resources\CashEntries\Pages;

use App\Filament\Resources\CashEntries\CashEntryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListCashEntries extends ListRecords
{
    protected static string $resource = CashEntryResource::class;

    public function getTitle(): string | Htmlable
    {
        return 'Arus Kas';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah Catatan'),
        ];
    }
}
