<?php

namespace App\Filament\Resources\CashEntries\Widgets;

use App\Models\CashEntry;
use App\Models\SavingGoal;
use App\Services\CashReport;
use App\Services\SalesReport;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;

class CashflowOverview extends Widget
{
    protected int | string | array $columnSpan = 'full';

    public string $month = '';

    private const DONUT_COLORS = [
        'var(--il-cf-c0)',
        'var(--il-cf-c1)',
        'var(--il-cf-c2)',
        'var(--il-cf-c3)',
        'var(--il-cf-c4)',
        'var(--il-cf-c5)',
    ];

    public static function canView(): bool
    {
        return auth()->user()?->hasRoleScope('ownerOnly') ?? false;
    }

    public function mount(): void
    {
        $this->month = CarbonImmutable::now(SalesReport::TIMEZONE)->format('Y-m');
    }

    #[On('cash-changed')]
    public function refreshOverview(): void
    {
        // Cukup memicu render ulang.
    }

    public function render(): View
    {
        return view('filament.cash.overview', $this->overview());
    }

    protected function selectedMonth(): CarbonImmutable
    {
        $now = CarbonImmutable::now(SalesReport::TIMEZONE);

        if (! preg_match('/^(\d{4})-(\d{2})$/', $this->month, $match)) {
            return $now->startOfMonth();
        }

        $year = (int) $match[1];
        $month = (int) $match[2];

        if ($month < 1 || $month > 12 || $year < 2000 || $year > $now->year) {
            return $now->startOfMonth();
        }

        $candidate = CarbonImmutable::create($year, $month, 1, 0, 0, 0, SalesReport::TIMEZONE);

        return $candidate->gt($now) ? $now->startOfMonth() : $candidate;
    }

    protected function overview(): array
    {
        $selected = $this->selectedMonth();

        [$start, $end] = CashReport::monthRange($selected->year, $selected->month);

        $previous = $start->subMonth();
        [$prevStart, $prevEnd] = CashReport::monthRange($previous->year, $previous->month);

        $cur = CashReport::summary($start, $end);
        $prev = CashReport::summary($prevStart, $prevEnd);

        $balance = CashReport::balanceBefore($end->addDay());
        $prevBalance = CashReport::balanceBefore($start);

        $goals = SavingGoal::query()->orderBy('id')->get();
        $savedTotal = (float) $goals->sum('saved_amount');
        $targetTotal = (float) $goals->sum('target_amount');
        $savedPct = $targetTotal > 0 ? min(100, ($savedTotal / $targetTotal) * 100) : null;

        $cards = [
            [
                'label' => 'Total Saldo',
                'icon' => 'heroicon-o-wallet',
                'value' => SalesReport::rupiah($balance),
                'pill' => $this->pill($this->change($balance, $prevBalance), true),
                'note' => 'dibanding akhir bulan lalu',
            ],
            [
                'label' => 'Pemasukan',
                'icon' => 'heroicon-o-arrow-trending-up',
                'value' => SalesReport::rupiah($cur['total_income']),
                'pill' => $this->pill($this->change((float) $cur['total_income'], (float) $prev['total_income']), true),
                'note' => 'dibanding bulan lalu',
            ],
            [
                'label' => 'Pengeluaran',
                'icon' => 'heroicon-o-arrow-trending-down',
                'value' => SalesReport::rupiah($cur['total_expense']),
                'pill' => $this->pill($this->change((float) $cur['total_expense'], (float) $prev['total_expense']), false),
                'note' => 'dibanding bulan lalu',
            ],
            [
                'label' => 'Total Tabungan',
                'icon' => 'heroicon-o-flag',
                'value' => SalesReport::rupiah($savedTotal),
                'pill' => $savedPct !== null
                    ? ['text' => number_format($savedPct, 0, ',', '.') . '%', 'good' => true]
                    : null,
                'note' => $targetTotal > 0
                    ? 'dari target ' . SalesReport::rupiah($targetTotal)
                    : 'belum ada target',
            ],
        ];

        // Arus uang: 7 bulan terakhir sampai bulan yang dipilih.
        $flow = [];
        $maxValue = 0.0;

        for ($i = 6; $i >= 0; $i--) {
            $month = $start->subMonths($i);

            if ($i === 0) {
                $sum = $cur;
            } else {
                [$s, $e] = CashReport::monthRange($month->year, $month->month);
                $sum = CashReport::summary($s, $e);
            }

            $income = (float) $sum['total_income'];
            $expense = (float) $sum['total_expense'];
            $maxValue = max($maxValue, $income, $expense);

            $flow[] = [
                'label' => mb_substr(SalesReport::MONTHS[$month->month], 0, 3),
                'income' => $income,
                'expense' => $expense,
                'current' => $i === 0,
            ];
        }

        $scaleMax = $maxValue > 0 ? $maxValue : 1.0;

        foreach ($flow as &$column) {
            $column['income_pct'] = round($column['income'] / $scaleMax * 100, 1);
            $column['expense_pct'] = round($column['expense'] / $scaleMax * 100, 1);
            $column['income_fmt'] = SalesReport::rupiah($column['income']);
            $column['expense_fmt'] = SalesReport::rupiah($column['expense']);
        }
        unset($column);

        $yTicks = [$this->short($scaleMax), $this->short($scaleMax / 2), '0'];

        // Budgeting: pembagian pengeluaran per kategori pada bulan terpilih.
        $expenseTotal = (float) $cur['total_expense'];
        $donutItems = [];
        $stops = [];
        $cursor = 0.0;
        $index = 0;

        foreach ($cur['expenses'] as $category => $amount) {
            $amount = (float) $amount;

            if ($amount <= 0 || $expenseTotal <= 0) {
                continue;
            }

            $pct = $amount / $expenseTotal * 100;
            $color = self::DONUT_COLORS[$index % count(self::DONUT_COLORS)];

            $stops[] = sprintf('%s %s%% %s%%', $color, round($cursor, 2), round($cursor + $pct, 2));
            $cursor += $pct;

            $donutItems[] = [
                'name' => $category,
                'amount' => SalesReport::rupiah($amount),
                'pct' => number_format($pct, 0, ',', '.'),
                'color' => $color,
            ];

            $index++;
        }

        $donut = $donutItems !== []
            ? 'conic-gradient(' . implode(', ', $stops) . ')'
            : 'conic-gradient(var(--il-line) 0 100%)';

        // Transaksi terbaru (dari catatan arus kas).
        $recent = CashEntry::query()
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(function (CashEntry $entry): array {
                $income = $entry->type === CashEntry::TYPE_INCOME;

                return [
                    'title' => $entry->description ?: $entry->category,
                    'category' => $entry->category,
                    'date' => $entry->entry_date->format('d/m/Y'),
                    'income' => $income,
                    'amount' => ($income ? '+ ' : '- ') . SalesReport::rupiah($entry->amount),
                ];
            })
            ->all();

        // Target tabungan.
        $goalRows = $goals->map(fn (SavingGoal $goal): array => [
            'name' => $goal->name,
            'saved' => SalesReport::rupiah($goal->saved_amount),
            'target' => SalesReport::rupiah($goal->target_amount),
            'pct' => (int) round($goal->progress()),
        ])->all();

        // Pilihan bulan: 12 bulan terakhir.
        $now = CarbonImmutable::now(SalesReport::TIMEZONE)->startOfMonth();
        $monthOptions = [];

        for ($i = 0; $i < 12; $i++) {
            $m = $now->subMonths($i);
            $monthOptions[$m->format('Y-m')] = SalesReport::MONTHS[$m->month] . ' ' . $m->year;
        }

        return [
            'monthOptions' => $monthOptions,
            'periodLabel' => SalesReport::MONTHS[$selected->month] . ' ' . $selected->year,
            'cards' => $cards,
            'flow' => $flow,
            'yTicks' => $yTicks,
            'hasFlow' => $maxValue > 0,
            'donut' => $donut,
            'donutItems' => $donutItems,
            'expenseTotal' => SalesReport::rupiah($expenseTotal),
            'recent' => $recent,
            'goals' => $goalRows,
        ];
    }

    protected function change(float $current, float $previous): ?float
    {
        if ($previous == 0.0) {
            return null;
        }

        return (($current - $previous) / abs($previous)) * 100;
    }

    protected function pill(?float $change, bool $upIsGood): ?array
    {
        if ($change === null) {
            return null;
        }

        return [
            'text' => ($change >= 0 ? '↑ ' : '↓ ') . number_format(abs($change), 1, ',', '.') . '%',
            'good' => $upIsGood ? $change >= 0 : $change <= 0,
        ];
    }

    /** 1.250.000 menjadi "1,3 jt" untuk label sumbu grafik. */
    protected function short(float $value): string
    {
        $abs = abs($value);

        return match (true) {
            $abs >= 1_000_000_000 => rtrim(rtrim(number_format($value / 1_000_000_000, 1, ',', '.'), '0'), ',') . ' M',
            $abs >= 1_000_000 => rtrim(rtrim(number_format($value / 1_000_000, 1, ',', '.'), '0'), ',') . ' jt',
            $abs >= 1_000 => rtrim(rtrim(number_format($value / 1_000, 1, ',', '.'), '0'), ',') . ' rb',
            default => (string) (int) $value,
        };
    }
}