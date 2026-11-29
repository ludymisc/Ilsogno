<?php

namespace App\Filament\Pages;

use App\Filament\SalesReport\Widgets\PaymentMethodChart;
use App\Filament\SalesReport\Widgets\PeakHoursChart;
use App\Filament\SalesReport\Widgets\ProductSalesTable;
use App\Filament\SalesReport\Widgets\SalesStats;
use App\Filament\SalesReport\Widgets\SalesTrendChart;
use App\Filament\SalesReport\Widgets\TopProductsChart;
use App\Filament\SalesReport\Widgets\TransactionListTable;
use App\Services\SalesReport;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;

class SalesDashboard extends BaseDashboard
{
    use HasFiltersForm;

    /** Jumlah tahun ke belakang yang tersedia di filter. */
    protected const YEARS_BACK = 4;

    protected static string $routePath = 'laporan-penjualan';

    protected static ?string $slug = 'laporan-penjualan';

    protected static ?string $navigationLabel = 'Laporan Penjualan';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?int $navigationSort = 10;

    public function getTitle(): string | Htmlable
    {
        return 'Laporan Penjualan';
    }

    public function getSubheading(): string | Htmlable | null
    {
        return 'Ringkasan performa penjualan · ' . $this->periodLabel();
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRoleScope('ownerOnly') ?? false;
    }

    /* ------------------------------------------------------------------
     | Helper periode
     * ------------------------------------------------------------------ */

    protected function nowLocal(): Carbon
    {
        return now(SalesReport::TIMEZONE);
    }

    protected function periodLabel(): string
    {
        $now = $this->nowLocal();
        $f = $this->filters ?? [];

        return match ($f['period'] ?? 'daily') {
            'monthly' => (SalesReport::MONTHS[(int) ($f['month'] ?? $now->month)] ?? '')
                . ' ' . ($f['year'] ?? $now->year),
            'yearly' => 'Tahun ' . ($f['year'] ?? $now->year),
            default => Carbon::parse($f['date'] ?? $now->toDateString(), SalesReport::TIMEZONE)
                ->locale('id')
                ->translatedFormat('l, d F Y'),
        };
    }

    /**
     * Filter baru setelah geser periode ke depan (+1) atau belakang (-1).
     * Mengembalikan null bila di luar rentang yang diizinkan.
     */
    protected function shiftedFilters(int $direction): ?array
    {
        $now = $this->nowLocal();
        $minYear = $now->year - self::YEARS_BACK;
        $f = $this->filters ?? [];
        $period = $f['period'] ?? 'daily';

        if ($period === 'monthly') {
            $current = Carbon::create(
                (int) ($f['year'] ?? $now->year),
                (int) ($f['month'] ?? $now->month),
                1,
                0,
                0,
                0,
                SalesReport::TIMEZONE,
            );
            $next = $current->copy()->addMonthsNoOverflow($direction);

            if ($next->gt($now) || $next->year < $minYear) {
                return null;
            }

            return ['period' => 'monthly', 'month' => (int) $next->month, 'year' => $next->year];
        }

        if ($period === 'yearly') {
            $year = (int) ($f['year'] ?? $now->year) + $direction;

            if ($year > $now->year || $year < $minYear) {
                return null;
            }

            return ['period' => 'yearly', 'year' => $year];
        }

        $next = Carbon::parse($f['date'] ?? $now->toDateString(), SalesReport::TIMEZONE)->addDays($direction);

        if ($next->gt($now->copy()->endOfDay()) || $next->year < $minYear) {
            return null;
        }

        return ['period' => 'daily', 'date' => $next->toDateString()];
    }

    protected function isActivePreset(string $preset): bool
    {
        $now = $this->nowLocal();
        $f = $this->filters ?? [];
        $period = $f['period'] ?? 'daily';

        return match ($preset) {
            'today' => $period === 'daily'
                && ($f['date'] ?? $now->toDateString()) === $now->toDateString(),
            'month' => $period === 'monthly'
                && (int) ($f['month'] ?? $now->month) === (int) $now->month
                && (int) ($f['year'] ?? $now->year) === $now->year,
            'year' => $period === 'yearly'
                && (int) ($f['year'] ?? $now->year) === $now->year,
            default => false,
        };
    }

    /* ------------------------------------------------------------------
     | Header actions
     * ------------------------------------------------------------------ */
    protected function getHeaderActions(): array
    {
        $now = $this->nowLocal();

        return [
            Action::make('previousPeriod')
                ->label('Sebelumnya')
                ->icon('heroicon-o-chevron-left')
                ->iconButton()
                ->tooltip('Periode sebelumnya')
                ->color('gray')
                ->disabled(fn (): bool => $this->shiftedFilters(-1) === null)
                ->action(function (): void {
                    if ($filters = $this->shiftedFilters(-1)) {
                        $this->filters = $filters;
                    }
                }),

            Action::make('nextPeriod')
                ->label('Berikutnya')
                ->icon('heroicon-o-chevron-right')
                ->iconButton()
                ->tooltip('Periode berikutnya')
                ->color('gray')
                ->disabled(fn (): bool => $this->shiftedFilters(1) === null)
                ->action(function (): void {
                    if ($filters = $this->shiftedFilters(1)) {
                        $this->filters = $filters;
                    }
                }),

            Action::make('today')
                ->label('Hari Ini')
                ->icon('heroicon-o-sun')
                ->size('sm')
                ->color(fn (): string => $this->isActivePreset('today') ? 'primary' : 'gray')
                ->outlined(fn (): bool => ! $this->isActivePreset('today'))
                ->action(function () use ($now): void {
                    $this->filters = [
                        'period' => 'daily',
                        'date' => $now->toDateString(),
                    ];
                }),

            Action::make('thisMonth')
                ->label('Bulan Ini')
                ->icon('heroicon-o-calendar-days')
                ->size('sm')
                ->color(fn (): string => $this->isActivePreset('month') ? 'primary' : 'gray')
                ->outlined(fn (): bool => ! $this->isActivePreset('month'))
                ->action(function () use ($now): void {
                    $this->filters = [
                        'period' => 'monthly',
                        'month' => (int) $now->month,
                        'year' => $now->year,
                    ];
                }),

            Action::make('thisYear')
                ->label('Tahun Ini')
                ->icon('heroicon-o-calendar')
                ->size('sm')
                ->color(fn (): string => $this->isActivePreset('year') ? 'primary' : 'gray')
                ->outlined(fn (): bool => ! $this->isActivePreset('year'))
                ->action(function () use ($now): void {
                    $this->filters = [
                        'period' => 'yearly',
                        'year' => $now->year,
                    ];
                }),
        ];
    }

    /* ------------------------------------------------------------------
     | Form filter
     * ------------------------------------------------------------------ */
    public function filtersForm(Schema $schema): Schema
    {
        $now = $this->nowLocal();
        $years = collect(range($now->year, $now->year - self::YEARS_BACK))
            ->mapWithKeys(fn (int $y) => [$y => $y])
            ->all();

        return $schema->columns(1)->components([
            Section::make('Periode laporan')
                ->columnSpanFull()
                ->description('Pilih jenis laporan dan rentang waktu, atau gunakan tombol cepat di atas.')
                ->icon('heroicon-o-funnel')
                ->iconColor('primary')
                ->compact()
                ->collapsible()
                ->schema([
                    Select::make('period')
                        ->label('Jenis laporan')
                        ->prefixIcon('heroicon-o-presentation-chart-line')
                        ->options([
                            'daily' => 'Harian',
                            'monthly' => 'Bulanan',
                            'yearly' => 'Tahunan',
                        ])
                        ->default('daily')
                        ->native(false)
                        ->selectablePlaceholder(false)
                        ->live(),

                    DatePicker::make('date')
                        ->label('Tanggal')
                        ->prefixIcon('heroicon-o-calendar-days')
                        ->default($now->toDateString())
                        ->maxDate(now())
                        ->native(false)
                        ->displayFormat('d F Y')
                        ->live()
                        ->visible(fn (Get $get): bool => ($get('period') ?? 'daily') === 'daily'),

                    Select::make('month')
                        ->label('Bulan')
                        ->prefixIcon('heroicon-o-calendar-days')
                        ->options(SalesReport::MONTHS)
                        ->default((int) $now->month)
                        ->native(false)
                        ->selectablePlaceholder(false)
                        ->live()
                        ->visible(fn (Get $get): bool => $get('period') === 'monthly'),

                    Select::make('year')
                        ->label('Tahun')
                        ->prefixIcon('heroicon-o-calendar')
                        ->options($years)
                        ->default($now->year)
                        ->native(false)
                        ->selectablePlaceholder(false)
                        ->live()
                        ->visible(fn (Get $get): bool => in_array($get('period'), ['monthly', 'yearly'], true)),
                ])
                ->columns([
                    'default' => 1,
                    'md' => 3,
                ]),
        ]);
    }

    public function getColumns(): int | array
    {
        return [
            'default' => 1,
            'xl' => 2,
        ];
    }

    public function getWidgets(): array
    {
        return [
            SalesStats::class,
            SalesTrendChart::class,
            TopProductsChart::class,
            PaymentMethodChart::class,
            PeakHoursChart::class,
            ProductSalesTable::class,
            TransactionListTable::class,
        ];
    }
}