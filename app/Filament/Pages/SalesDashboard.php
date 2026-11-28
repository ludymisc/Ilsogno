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
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

class SalesDashboard extends Dashboard
{
    use HasFiltersForm;

    protected static string $routePath = 'laporan-penjualan';

    protected static ?string $slug = 'laporan-penjualan';

    protected static ?string $navigationLabel = 'Laporan Penjualan';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?int $navigationSort = 10;

    public function getTitle(): string | Htmlable
    {
        return 'Laporan Penjualan';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRoleScope('ownerOnly') ?? false;
    }

    public function filtersForm(Schema $schema): Schema
    {
        $now = now(SalesReport::TIMEZONE);
        $years = collect(range($now->year, $now->year - 4))->mapWithKeys(fn (int $y) => [$y => $y])->all();

        return $schema->components([
            Section::make('Periode laporan')
                ->schema([
                    Select::make('period')
                        ->label('Jenis laporan')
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
                        ->default($now->toDateString())
                        ->maxDate(now())
                        ->native(false)
                        ->live()
                        ->visible(fn (Get $get): bool => ($get('period') ?? 'daily') === 'daily'),

                    Select::make('month')
                        ->label('Bulan')
                        ->options(SalesReport::MONTHS)
                        ->default((int) $now->month)
                        ->native(false)
                        ->selectablePlaceholder(false)
                        ->live()
                        ->visible(fn (Get $get): bool => $get('period') === 'monthly'),

                    Select::make('year')
                        ->label('Tahun')
                        ->options($years)
                        ->default($now->year)
                        ->native(false)
                        ->selectablePlaceholder(false)
                        ->live()
                        ->visible(fn (Get $get): bool => in_array($get('period'), ['monthly', 'yearly'], true)),
                ])
                ->columns(3),
        ]);
    }

    public function getColumns(): int | array
    {
        return 2;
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