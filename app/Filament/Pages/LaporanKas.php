<?php

namespace App\Filament\Pages;

use App\Services\CashReport;
use App\Services\CashReportExcel;
use App\Services\SalesReport;
use BackedEnum;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Halaman unduh laporan Excel: Laporan Keuangan dan Buku Kas Harian.
 * Hanya untuk Business Owner.
 */
class LaporanKas extends Page
{
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-document-arrow-down';

    protected static ?string $navigationLabel = 'Laporan Kas';

    protected static ?string $slug = 'laporan-kas';

    protected static ?int $navigationSort = 11;

    /** @var array<string, mixed>|null */
    public ?array $financeData = [];

    /** @var array<string, mixed>|null */
    public ?array $cashbookData = [];

    public function getView(): string
    {
        return 'filament.pages.laporan-kas';
    }

    public function getTitle(): string | Htmlable
    {
        return 'Laporan Kas';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRoleScope('ownerOnly') ?? false;
    }

    public function mount(): void
    {
        $this->financeForm->fill();
        $this->cashbookForm->fill();
    }

    /* ---------------------------------------------------------------
     | Form filter
     * ------------------------------------------------------------- */

    public function financeForm(Schema $schema): Schema
    {
        $now = now(SalesReport::TIMEZONE);
        $years = collect(range($now->year, $now->year - 4))->mapWithKeys(fn (int $y) => [$y => $y])->all();

        return $schema
            ->components([
                Select::make('period')
                    ->label('Jenis laporan')
                    ->options([
                        'monthly' => 'Bulanan',
                        'yearly' => 'Tahunan',
                    ])
                    ->default('monthly')
                    ->native(false)
                    ->selectablePlaceholder(false)
                    ->live()
                    ->required(),

                Select::make('month')
                    ->label('Bulan')
                    ->options(SalesReport::MONTHS)
                    ->default((int) $now->month)
                    ->native(false)
                    ->selectablePlaceholder(false)
                    ->visible(fn (Get $get): bool => ($get('period') ?? 'monthly') === 'monthly')
                    ->required(),

                Select::make('year')
                    ->label('Tahun')
                    ->options($years)
                    ->default($now->year)
                    ->native(false)
                    ->selectablePlaceholder(false)
                    ->required(),
            ])
            ->columns(3)
            ->statePath('financeData');
    }

    public function cashbookForm(Schema $schema): Schema
    {
        $now = now(SalesReport::TIMEZONE);
        $today = $now->toDateString();

        return $schema
            ->components([
                DatePicker::make('start_date')
                    ->label('Tanggal mulai')
                    ->default($now->startOfMonth()->toDateString())
                    ->maxDate($today)
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->required(),

                DatePicker::make('end_date')
                    ->label('Tanggal akhir')
                    ->default($today)
                    ->maxDate($today)
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->required()
                    ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                        $error = CashReport::cashbookPeriodError($get('start_date'), $value);

                        if ($error !== null) {
                            $fail($error);
                        }
                    }),
            ])
            ->columns(2)
            ->statePath('cashbookData');
    }

    /* ---------------------------------------------------------------
     | Unduh
     * ------------------------------------------------------------- */

    public function downloadFinance(): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);

        $data = $this->financeForm->getState();
        $year = (int) $data['year'];

        if (($data['period'] ?? 'monthly') === 'yearly') {
            return CashReportExcel::downloadYearly($year);
        }

        return CashReportExcel::downloadMonthly($year, (int) $data['month']);
    }

    public function downloadCashbook(): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);

        $data = $this->cashbookForm->getState();

        return CashReportExcel::downloadCashbook(
            CarbonImmutable::parse($data['start_date'], SalesReport::TIMEZONE),
            CarbonImmutable::parse($data['end_date'], SalesReport::TIMEZONE),
        );
    }
}
