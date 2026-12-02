<?php

namespace App\Filament\Resources\CashEntries\Pages;

use App\Filament\Resources\CashEntries\CashEntryResource;
use App\Filament\Resources\CashEntries\Widgets\CashflowOverview;
use App\Models\SavingGoal;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;

class ListCashEntries extends ListRecords
{
    protected static string $resource = CashEntryResource::class;

    public function getTitle(): string | Htmlable
    {
        return 'Arus Kas';
    }

    protected function getHeaderWidgets(): array
    {
        return [
            CashflowOverview::class,
        ];
    }

        public function getHeaderWidgetsColumns(): int | array
    {
        return 1;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('savingGoals')
                ->label('Target Tabungan')
                ->icon('heroicon-o-flag')
                ->color('gray')
                ->modalHeading('Kelola Target Tabungan')
                ->modalDescription('Isi jumlah terkumpul secara manual setiap kali ada tambahan tabungan.')
                ->modalWidth('4xl')
                ->modalSubmitActionLabel('Simpan')
                ->fillForm(fn (): array => [
                    'goals' => SavingGoal::query()
                        ->orderBy('id')
                        ->get()
                        ->map(fn (SavingGoal $goal): array => [
                            'id' => $goal->id,
                            'name' => $goal->name,
                            'target_amount' => $goal->target_amount,
                            'saved_amount' => $goal->saved_amount,
                        ])
                        ->all(),
                ])
                ->schema([
                    Repeater::make('goals')
                        ->label('Daftar target')
                        ->schema([
                            Hidden::make('id'),

                            TextInput::make('name')
                                ->label('Nama target')
                                ->required()
                                ->maxLength(100),

                            TextInput::make('target_amount')
                                ->label('Target')
                                ->prefix('Rp')
                                ->numeric()
                                ->minValue(1)
                                ->maxValue(999999999999.99)
                                ->required(),

                            TextInput::make('saved_amount')
                                ->label('Terkumpul')
                                ->prefix('Rp')
                                ->numeric()
                                ->minValue(0)
                                ->maxValue(999999999999.99)
                                ->default(0)
                                ->required(),
                        ])
                        ->columns(3)
                        ->defaultItems(0)
                        ->reorderable(false)
                        ->addActionLabel('Tambah target')
                        ->itemLabel(fn (array $state): ?string => $state['name'] ?? null),
                ])
                ->action(function (array $data, $livewire): void {
                    $rows = collect($data['goals'] ?? []);
                    $keepIds = $rows->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();

                    DB::transaction(function () use ($rows, $keepIds): void {
                        SavingGoal::query()->whereNotIn('id', $keepIds)->delete();

                        foreach ($rows as $row) {
                            $payload = [
                                'name' => trim((string) $row['name']),
                                'target_amount' => $row['target_amount'],
                                'saved_amount' => $row['saved_amount'] ?? 0,
                            ];

                            if (! empty($row['id'])) {
                                SavingGoal::query()->whereKey($row['id'])->update($payload);
                            } else {
                                SavingGoal::query()->create($payload);
                            }
                        }
                    });

                    Notification::make()
                        ->title('Target tabungan disimpan')
                        ->success()
                        ->send();

                    $livewire->dispatch('cash-changed');
                }),

            CreateAction::make()
                ->label('Tambah Catatan'),
        ];
    }
}