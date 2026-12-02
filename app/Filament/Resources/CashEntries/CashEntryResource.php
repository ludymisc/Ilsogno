<?php

namespace App\Filament\Resources\CashEntries;

use App\Filament\Resources\CashEntries\Pages\CreateCashEntry;
use App\Filament\Resources\CashEntries\Pages\EditCashEntry;
use App\Filament\Resources\CashEntries\Pages\ListCashEntries;
use App\Models\CashEntry;
use App\Services\SalesReport;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Filters\SelectFilter;

/**
 * Menu "Arus Kas": mencatat pengeluaran dan pemasukan non-kasir.
 * Hanya untuk Business Owner.
 */
class CashEntryResource extends Resource
{
    protected static ?string $model = CashEntry::class;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Arus Kas';

    protected static ?string $modelLabel = 'Catatan Arus Kas';

    protected static ?string $pluralModelLabel = 'Arus Kas';

    protected static ?int $navigationSort = 12;

    public static function getDefaultSlug(): string
    {
        return 'arus-kas';
    }

    /* ---------------------------------------------------------------
     | Hak akses: hanya Business Owner
     * ------------------------------------------------------------- */

    private static function isOwner(): bool
    {
        return auth()->user()?->hasRoleScope('ownerOnly') ?? false;
    }

    public static function canViewAny(): bool
    {
        return self::isOwner();
    }

    public static function canCreate(): bool
    {
        return self::isOwner();
    }

    public static function canEdit(Model $record): bool
    {
        return self::isOwner();
    }

    public static function canDelete(Model $record): bool
    {
        return self::isOwner();
    }

    public static function canDeleteAny(): bool
    {
        return self::isOwner();
    }

    /* ---------------------------------------------------------------
     | Form
     * ------------------------------------------------------------- */

    public static function form(Schema $schema): Schema
    {
        $today = now(SalesReport::TIMEZONE)->toDateString();

        return $schema->components([
            Section::make('Catatan arus kas')
                ->schema([
                    DatePicker::make('entry_date')
                        ->label('Tanggal')
                        ->default($today)
                        ->maxDate($today)
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->required(),

                    Select::make('type')
                        ->label('Jenis')
                        ->options(CashEntry::typeOptions())
                        ->native(false)
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('category', null))
                        ->rule(Rule::in(array_keys(CashEntry::typeOptions())))
                        ->required(),

                    Select::make('category')
                        ->label('Kategori')
                        ->options(fn (Get $get): array => CashEntry::categoryOptions($get('type')))
                        ->native(false)
                        ->rule(fn (Get $get) => Rule::in(array_keys(CashEntry::categoryOptions($get('type')))))
                        ->required(),

                    TextInput::make('amount')
                        ->label('Jumlah')
                        ->prefix('Rp')
                        ->numeric()
                        ->minValue(0.01)
                        ->maxValue(999999999999.99)
                        ->required(),

                    TextInput::make('description')
                        ->label('Keterangan (opsional)')
                        ->maxLength(255)
                        ->columnSpanFull(),

                    Textarea::make('notes')
                        ->label('Catatan (opsional)')
                        ->rows(3)
                        ->maxLength(1000)
                        ->columnSpanFull(),
                ])
                ->columns(2),
        ]);
    }

    /* ---------------------------------------------------------------
     | Tabel
     * ------------------------------------------------------------- */

    public static function table(Table $table): Table
    {
        return $table
            ->heading('Catatan Arus Kas')
            ->description('Pemasukan dan pengeluaran di luar penjualan kasir.')
            ->columns([
                TextColumn::make('entry_date')
                    ->label('Tanggal')
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('type')
                    ->label('Jenis')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => CashEntry::typeOptions()[$state] ?? (string) $state)
                    ->color(fn (?string $state): string => $state === CashEntry::TYPE_INCOME ? 'success' : 'danger'),

                TextColumn::make('category')
                    ->label('Kategori')
                    ->searchable(),

                TextColumn::make('description')
                    ->label('Keterangan')
                    ->placeholder('-')
                    ->wrap(),

                TextColumn::make('notes')
                    ->label('Catatan')
                    ->placeholder('-')
                    ->limit(60)
                    ->wrap()
                    ->tooltip(fn (?string $state): ?string => $state),

                TextColumn::make('amount')
                    ->label('Jumlah')
                    ->alignEnd()
                    ->sortable()
                    ->color(fn (CashEntry $record): string => $record->type === CashEntry::TYPE_INCOME ? 'success' : 'danger')
                    ->formatStateUsing(fn ($state, CashEntry $record): string => ($record->type === CashEntry::TYPE_INCOME ? '+ ' : '- ') . SalesReport::rupiah($state)),

                TextColumn::make('user.name')
                    ->label('Dicatat oleh')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Jenis')
                    ->options(CashEntry::typeOptions()),

                SelectFilter::make('category')
                    ->label('Kategori')
                    ->options(fn (): array => collect(CashEntry::CATEGORIES)
                        ->flatten()
                        ->mapWithKeys(fn ($category) => [$category => $category])
                        ->all()),
            ])
            ->defaultSort('entry_date', 'desc')
            ->recordActions([
                EditAction::make()
                    ->label('Ubah'),

                DeleteAction::make()
                    ->label('Hapus')
                    ->modalHeading('Hapus catatan arus kas?')
                    ->modalDescription('Catatan yang dihapus tidak dapat dikembalikan dan akan hilang dari laporan.')
                    ->modalSubmitActionLabel('Ya, Hapus')
                    ->after(fn ($livewire) => $livewire->dispatch('cash-changed')),
            ])
            ->paginated([10, 25, 50])
            ->emptyStateHeading('Belum ada catatan arus kas');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCashEntries::route('/'),
            'create' => CreateCashEntry::route('/create'),
            'edit' => EditCashEntry::route('/{record}/edit'),
        ];
    }
}
