<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Transaction;
use App\Models\TransactionItem;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Semua angka laporan penjualan diambil dari sini, supaya KPI, grafik,
 * tabel, dan ekspor CSV selalu konsisten.
 *
 * Aturan omzet: hanya transaksi berstatus "completed".
 * Batas periode dihitung dalam WIB, lalu dikonversi ke timezone aplikasi
 * saat query, jadi tidak bergantung pada nilai APP_TIMEZONE.
 */
class SalesReport
{
    public const TIMEZONE = 'Asia/Jakarta';

    public const COUNTED_STATUS = 'completed';

    public const MONTHS = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    private const MONTHS_SHORT = [
        'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
    ];

    private ?Collection $transactionCache = null;

    public function __construct(
        public readonly string $type,
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
    ) {}

    /* ---------------------------------------------------------------
     | Periode
     * ------------------------------------------------------------- */

    public static function fromFilters(?array $filters): self
    {
        $filters ??= [];

        $type = in_array($filters['period'] ?? null, ['daily', 'monthly', 'yearly'], true)
            ? $filters['period']
            : 'daily';

        $now = CarbonImmutable::now(self::TIMEZONE);
        $year = (int) ($filters['year'] ?? 0) ?: $now->year;
        $month = min(12, max(1, (int) ($filters['month'] ?? 0) ?: $now->month));

        if ($type === 'daily') {
            $day = ! empty($filters['date'])
                ? CarbonImmutable::parse($filters['date'], self::TIMEZONE)
                : $now;

            return new self($type, $day->startOfDay(), $day->endOfDay());
        }

        if ($type === 'monthly') {
            $start = CarbonImmutable::create($year, $month, 1, 0, 0, 0, self::TIMEZONE);

            return new self($type, $start, $start->endOfMonth());
        }

        $start = CarbonImmutable::create($year, 1, 1, 0, 0, 0, self::TIMEZONE);

        return new self($type, $start, $start->endOfYear());
    }

    public function previous(): self
    {
        if ($this->type === 'daily') {
            return new self($this->type, $this->start->subDay(), $this->end->subDay());
        }

        if ($this->type === 'monthly') {
            $start = $this->start->subMonthNoOverflow()->startOfMonth();

            return new self($this->type, $start, $start->endOfMonth());
        }

        $start = $this->start->subYear()->startOfYear();

        return new self($this->type, $start, $start->endOfYear());
    }

    public function label(): string
    {
        return match ($this->type) {
            'daily' => $this->start->format('j').' '.self::MONTHS[$this->start->month].' '.$this->start->year,
            'monthly' => self::MONTHS[$this->start->month].' '.$this->start->year,
            default => 'Tahun '.$this->start->year,
        };
    }

    public function previousLabel(): string
    {
        return match ($this->type) {
            'daily' => 'kemarin',
            'monthly' => 'bulan lalu',
            default => 'tahun lalu',
        };
    }

    public function filenameSuffix(): string
    {
        return match ($this->type) {
            'daily' => $this->start->format('Y-m-d'),
            'monthly' => $this->start->format('Y-m'),
            default => $this->start->format('Y'),
        };
    }

    /* ---------------------------------------------------------------
     | Query dasar
     * ------------------------------------------------------------- */

    /** Constraint untuk query ke model Transaction (status completed + rentang periode). */
    public function constrainTransactions(): Closure
    {
        $tz = config('app.timezone');
        $from = $this->start->setTimezone($tz);
        $to = $this->end->setTimezone($tz);

        return fn ($query) => $query
            ->where('status', self::COUNTED_STATUS)
            ->whereBetween('created_at', [$from, $to]);
    }

    public function transactionsQuery(): Builder
    {
        return Transaction::query()->tap($this->constrainTransactions());
    }

    /** Produk yang terjual pada periode ini, lengkap dengan total_qty dan total_revenue. */
    public function productQuery(): Builder
    {
        $constraint = $this->constrainTransactions();
        $items = fn ($query) => $query->whereHas('transaction', $constraint);

        return Product::query()
            ->whereHas('transactionItems', $items)
            ->withSum(['transactionItems as total_qty' => $items], 'quantity')
            ->withSum(['transactionItems as total_revenue' => $items], 'subtotal');
    }

    /* ---------------------------------------------------------------
     | Angka ringkasan
     * ------------------------------------------------------------- */

    public function kpis(): array
    {
        $revenue = (float) $this->transactionsQuery()->sum('total_amount');
        $orders = $this->transactionsQuery()->count();
        $items = (float) TransactionItem::query()
            ->whereHas('transaction', $this->constrainTransactions())
            ->sum('quantity');

        return [
            'revenue' => $revenue,
            'orders' => $orders,
            'items' => $items,
            'aov' => $orders > 0 ? $revenue / $orders : 0.0,
        ];
    }

    public function cancelledCount(): int
    {
        $tz = config('app.timezone');

        return Transaction::query()
            ->where('status', 'cancelled')
            ->whereBetween('created_at', [$this->start->setTimezone($tz), $this->end->setTimezone($tz)])
            ->count();
    }

    public function paymentBreakdown(): Collection
    {
        return $this->transactionsQuery()
            ->selectRaw('payment_method, COUNT(*) as orders, SUM(total_amount) as revenue')
            ->groupBy('payment_method')
            ->get();
    }

    public static function paymentLabel(?string $method): string
    {
        return match ($method) {
            'qris' => 'QRIS',
            'cash' => 'Tunai',
            default => 'Lainnya',
        };
    }

    /* ---------------------------------------------------------------
     | Tren & jam sibuk (pengelompokan dilakukan di PHP supaya
     | tidak bergantung pada fungsi tanggal SQLite/PostgreSQL)
     * ------------------------------------------------------------- */

    public function labels(): array
    {
        return match ($this->type) {
            'daily' => array_map(fn (int $h) => sprintf('%02d:00', $h), range(0, 23)),
            'monthly' => array_map('strval', range(1, $this->start->daysInMonth)),
            default => self::MONTHS_SHORT,
        };
    }

    /** Omzet per bucket (jam / hari / bulan), sesuai urutan labels(). */
    public function revenueSeries(): array
    {
        $series = array_fill(0, count($this->labels()), 0.0);

        foreach ($this->loadTransactions() as $transaction) {
            $index = $this->bucketIndex($transaction->created_at);

            if (isset($series[$index])) {
                $series[$index] += (float) $transaction->total_amount;
            }
        }

        return $series;
    }

    /** Jumlah transaksi per jam (0-23), dipakai untuk grafik jam tersibuk. */
    public function hourlyOrders(): array
    {
        $counts = array_fill(0, 24, 0);

        foreach ($this->loadTransactions() as $transaction) {
            $counts[(int) $this->local($transaction->created_at)->format('G')]++;
        }

        return $counts;
    }

    private function bucketIndex(DateTimeInterface $time): int
    {
        $local = $this->local($time);

        return match ($this->type) {
            'daily' => (int) $local->format('G'),
            'monthly' => (int) $local->format('j') - 1,
            default => (int) $local->format('n') - 1,
        };
    }

    private function local(DateTimeInterface $time): CarbonImmutable
    {
        return CarbonImmutable::instance($time)->setTimezone(self::TIMEZONE);
    }

    private function loadTransactions(): Collection
    {
        return $this->transactionCache ??= $this->transactionsQuery()
            ->get(['id', 'total_amount', 'created_at']);
    }

    /* ---------------------------------------------------------------
     | Helper format
     * ------------------------------------------------------------- */

    public static function rupiah(float|int|string|null $value): string
    {
        return 'Rp '.number_format((float) $value, 0, ',', '.');
    }

    /** 3.000 -> "3", 2.500 -> "2,5" */
    public static function number(float|int|string|null $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 3, ',', '.'), '0'), ',');
    }

    /** Persentase perubahan, atau null kalau periode pembanding kosong. */
    public static function delta(float $now, float $before): ?float
    {
        return $before == 0.0 ? null : (($now - $before) / $before) * 100;
    }

    public static function csvResponse(string $filename, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8 dengan benar
            fputcsv($out, $header, ',', '"', '\\');

            foreach ($rows as $row) {
                fputcsv($out, $row, ',', '"', '\\');
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}