<?php

namespace App\Services;

use App\Models\CashEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Perhitungan untuk Laporan Keuangan dan Buku Kas Harian.
 *
 * Penjualan kasir diambil lewat SalesReport (hanya status "completed",
 * batas hari dalam WIB), jadi angkanya selalu sama dengan Laporan Penjualan.
 * Pemasukan/pengeluaran non-kasir diambil dari tabel cash_entries.
 *
 * Aturan:
 *  - Total Pemasukan  = Penjualan Kasir + Pemasukan Lain-lain
 *  - Laba/Rugi Bersih = Total Pemasukan - Total Pengeluaran
 *  - "Modal / Suntikan Dana" TIDAK dihitung ke laba (hanya informasi),
 *    tetapi dihitung sebagai uang masuk di Buku Kas karena menambah saldo kas.
 */
class CashReport
{
    public const SALES_CATEGORY = 'Penjualan Kasir';

    /** Rentang maksimal Buku Kas Harian (jumlah hari, termasuk hari pertama dan terakhir). */
    public const MAX_CASHBOOK_DAYS = 366;

    /* ---------------------------------------------------------------
     | Periode
     * ------------------------------------------------------------- */

    public static function monthRange(int $year, int $month): array
    {
        $start = CarbonImmutable::create($year, $month, 1, 0, 0, 0, SalesReport::TIMEZONE);

        return [$start, $start->endOfMonth()];
    }

    public static function yearRange(int $year): array
    {
        $start = CarbonImmutable::create($year, 1, 1, 0, 0, 0, SalesReport::TIMEZONE);

        return [$start, $start->endOfYear()];
    }

    /** Pesan error jika rentang Buku Kas tidak valid, atau null jika valid. */
    public static function cashbookPeriodError(?string $start, ?string $end): ?string
    {
        if (blank($start) || blank($end)) {
            return 'Tanggal mulai dan tanggal akhir wajib diisi.';
        }

        $from = CarbonImmutable::parse($start, SalesReport::TIMEZONE)->startOfDay();
        $to = CarbonImmutable::parse($end, SalesReport::TIMEZONE)->startOfDay();

        if ($from->gt($to)) {
            return 'Tanggal mulai tidak boleh setelah tanggal akhir.';
        }

        if ($to->gt(CarbonImmutable::now(SalesReport::TIMEZONE)->startOfDay())) {
            return 'Tanggal akhir tidak boleh melebihi hari ini.';
        }

        if ($from->diffInDays($to) + 1 > self::MAX_CASHBOOK_DAYS) {
            return 'Rentang tanggal maksimal '.self::MAX_CASHBOOK_DAYS.' hari.';
        }

        return null;
    }

    /* ---------------------------------------------------------------
     | Laporan Keuangan (laba rugi sederhana)
     * ------------------------------------------------------------- */

    /**
     * Ringkasan satu periode (bulan atau tahun).
     *
     * @return array{
     *     sales: array{total: float, cash: float, qris: float, other: float, orders: int},
     *     other_income: float,
     *     total_income: float,
     *     expenses: array<string, float>,
     *     total_expense: float,
     *     profit: float,
     *     capital: float,
     *     has_data: bool,
     * }
     */
    public static function summary(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $sales = ['total' => 0.0, 'cash' => 0.0, 'qris' => 0.0, 'other' => 0.0, 'orders' => 0];

        $breakdown = (new SalesReport('monthly', $start, $end))->paymentBreakdown();

        foreach ($breakdown as $row) {
            $revenue = (float) $row->revenue;
            $key = match ($row->payment_method) {
                'cash' => 'cash',
                'qris' => 'qris',
                default => 'other',
            };

            $sales[$key] += $revenue;
            $sales['total'] += $revenue;
            $sales['orders'] += (int) $row->orders;
        }

        $totals = CashEntry::query()
            ->whereDate('entry_date', '>=', $start->toDateString())
            ->whereDate('entry_date', '<=', $end->toDateString())
            ->selectRaw('type, category, SUM(amount) as total, COUNT(*) as entries')
            ->groupBy('type', 'category')
            ->get();

        $expenses = array_fill_keys(CashEntry::CATEGORIES[CashEntry::TYPE_EXPENSE], 0.0);
        $otherIncome = 0.0;
        $capital = 0.0;
        $entryCount = 0;

        foreach ($totals as $row) {
            $amount = (float) $row->total;
            $entryCount += (int) $row->entries;

            if ($row->type === CashEntry::TYPE_EXPENSE) {
                $expenses[$row->category] = ($expenses[$row->category] ?? 0.0) + $amount;
            } elseif ($row->category === CashEntry::CATEGORY_CAPITAL) {
                $capital += $amount;
            } else {
                $otherIncome += $amount;
            }
        }

        $totalIncome = $sales['total'] + $otherIncome;
        $totalExpense = array_sum($expenses);

        return [
            'sales' => $sales,
            'other_income' => $otherIncome,
            'total_income' => $totalIncome,
            'expenses' => $expenses,
            'total_expense' => $totalExpense,
            'profit' => $totalIncome - $totalExpense,
            'capital' => $capital,
            'has_data' => $sales['orders'] > 0 || $entryCount > 0,
        ];
    }

    /**
     * Ringkasan 12 bulan dalam satu tahun, plus ringkasan setahun penuh.
     *
     * @return array{months: array<int, array<string, mixed>>, year: array<string, mixed>}
     */
    public static function yearly(int $year): array
    {
        $months = [];

        foreach (range(1, 12) as $month) {
            [$start, $end] = self::monthRange($year, $month);
            $months[$month] = self::summary($start, $end);
        }

        [$start, $end] = self::yearRange($year);

        return ['months' => $months, 'year' => self::summary($start, $end)];
    }

    /* ---------------------------------------------------------------
     | Buku Kas Harian
     * ------------------------------------------------------------- */

    /**
     * @return array{
     *     opening: float,
     *     rows: array<int, array{date: CarbonImmutable, description: string, category: string, in: float, out: float, balance: float}>,
     *     total_in: float,
     *     total_out: float,
     *     closing: float,
     *     has_data: bool,
     * }
     */
    public static function cashbook(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $start = $start->startOfDay();
        $end = $end->endOfDay();

        $opening = self::balanceBefore($start);

        // Penjualan kasir digabung per hari (WIB).
        $salesByDate = (new SalesReport('daily', $start, $end))
            ->transactionsQuery()
            ->get(['id', 'total_amount', 'payment_method', 'created_at'])
            ->groupBy(fn ($transaction) => CarbonImmutable::instance($transaction->created_at)
                ->setTimezone(SalesReport::TIMEZONE)
                ->toDateString());

        // Catatan arus kas, 1 baris per entri (urut sesuai urutan input).
        $entriesByDate = CashEntry::query()
            ->whereDate('entry_date', '>=', $start->toDateString())
            ->whereDate('entry_date', '<=', $end->toDateString())
            ->orderBy('entry_date')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (CashEntry $entry) => $entry->entry_date->toDateString());

        $dates = $salesByDate->keys()->merge($entriesByDate->keys())->unique()->sort()->values();

        $rows = [];
        $balance = $opening;
        $totalIn = 0.0;
        $totalOut = 0.0;

        foreach ($dates as $dateString) {
            $date = CarbonImmutable::parse($dateString, SalesReport::TIMEZONE);

            if ($salesByDate->has($dateString)) {
                $transactions = $salesByDate[$dateString];
                $amount = (float) $transactions->sum('total_amount');

                $balance = round($balance + $amount, 2);
                $totalIn += $amount;

                $rows[] = [
                    'date' => $date,
                    'description' => self::salesDescription($transactions),
                    'category' => self::SALES_CATEGORY,
                    'in' => $amount,
                    'out' => 0.0,
                    'balance' => $balance,
                ];
            }

            foreach ($entriesByDate->get($dateString, []) as $entry) {
                $amount = (float) $entry->amount;
                $isIncome = $entry->type === CashEntry::TYPE_INCOME;

                if ($isIncome) {
                    $balance += $amount;
                    $totalIn += $amount;
                } else {
                    $balance -= $amount;
                    $totalOut += $amount;
                }

                $balance = round($balance, 2);

                $rows[] = [
                    'date' => $date,
                    'description' => filled($entry->description) ? $entry->description : '-',
                    'category' => $entry->category,
                    'in' => $isIncome ? $amount : 0.0,
                    'out' => $isIncome ? 0.0 : $amount,
                    'balance' => $balance,
                ];
            }
        }

        return [
            'opening' => $opening,
            'rows' => $rows,
            'total_in' => $totalIn,
            'total_out' => $totalOut,
            'closing' => $balance,
            'has_data' => $rows !== [],
        ];
    }

    /**
     * Saldo Awal = seluruh pemasukan (penjualan kasir + catatan income)
     * dikurangi seluruh pengeluaran sebelum tanggal mulai.
     */
    public static function balanceBefore(CarbonImmutable $start): float
    {
        $beginning = CarbonImmutable::create(1970, 1, 1, 0, 0, 0, SalesReport::TIMEZONE);
        $lastMoment = $start->startOfDay()->subSecond();

        $sales = (float) (new SalesReport('daily', $beginning, $lastMoment))
            ->transactionsQuery()
            ->sum('total_amount');

        $before = CashEntry::query()
            ->whereDate('entry_date', '<', $start->toDateString());

        $income = (float) (clone $before)->where('type', CashEntry::TYPE_INCOME)->sum('amount');
        $expense = (float) (clone $before)->where('type', CashEntry::TYPE_EXPENSE)->sum('amount');

        return $sales + $income - $expense;
    }

    /** Contoh: "Tunai Rp 50.000, QRIS Rp 30.000" (metode tanpa transaksi tidak ditampilkan). */
    private static function salesDescription(Collection $transactions): string
    {
        $perMethod = ['cash' => 0.0, 'qris' => 0.0, 'other' => 0.0];

        foreach ($transactions as $transaction) {
            $key = in_array($transaction->payment_method, ['cash', 'qris'], true)
                ? $transaction->payment_method
                : 'other';

            $perMethod[$key] += (float) $transaction->total_amount;
        }

        $labels = [
            'cash' => SalesReport::paymentLabel('cash'),
            'qris' => SalesReport::paymentLabel('qris'),
            'other' => SalesReport::paymentLabel(null),
        ];

        $parts = [];

        foreach ($perMethod as $key => $amount) {
            if ($amount > 0) {
                $parts[] = $labels[$key].' '.SalesReport::rupiah($amount);
            }
        }

        return implode(', ', $parts);
    }
}
