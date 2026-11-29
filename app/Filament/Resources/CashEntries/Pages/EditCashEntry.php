<?php

namespace App\Filament\Resources\CashEntries\Pages;

use App\Filament\Resources\CashEntries\CashEntryResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditCashEntry extends EditRecord
{
    protected static string $resource = CashEntryResource::class;

    public function getTitle(): string | Htmlable
    {
        return 'Ubah Catatan Arus Kas';
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->label('Hapus')
                ->modalHeading('Hapus catatan arus kas?')
                ->modalDescription('Catatan yang dihapus tidak dapat dikembalikan dan akan hilang dari laporan.')
                ->modalSubmitActionLabel('Ya, Hapus'),
        ];
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Catatan arus kas berhasil diperbarui';
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label('Simpan');
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label('Batal');
    }

    protected function getRedirectUrl(): ?string
    {
        return static::getResource()::getUrl('index');
    }
}
