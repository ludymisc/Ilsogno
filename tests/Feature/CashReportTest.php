<?php

namespace Tests\Feature;

use App\Models\CashEntry;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CashReport;
use App\Services\CashReportExcel;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/**
 * Menguji perhitungan dan isi file Excel Laporan Keuangan dan Buku Kas Harian.
 *
 * Data uji (semua waktu dalam WIB, "hari ini" dibekukan di 29 Nov 2026):
 *
 * Penjualan (completed kecuali disebut lain)
 *   31 Okt 23:30 Tunai   888      (Oktober)
 *    5 Nov 10:00 Tunai 80.000
 *   10 Nov 10:00 Tunai 100.000
 *   10 Nov 12:00 QRIS   50.000
 *   30 Nov 23:30 Tunai  20.000    (masih November)
 *    1 Des 00:30 Tunai     999    (sudah Desember, padahal masih 30 Nov di UTC)
 *    6 Nov cancelled 777, 7 Nov processing 666 (tidak dihitung)
 *
 * Catatan arus kas
 *   31 Okt keluar Biaya Operasional 7.000
 *    1 Nov masuk  Modal 500.000
 *    3 Nov keluar Pembelian Bahan Baku 40.000
 *   10 Nov keluar Upah 10.000, lalu masuk Pemasukan Lain-lain 5.000
 *   12 Nov masuk  Pemasukan Lain-lain 30.000
 *   30 Nov keluar Upah 60.000
 *    5 Des keluar Pembelian Bahan Baku 5.000
 */
class CashReportTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-29 12:00:00', 'Asia/Jakarta'));
        $this->owner = User::query()->create([
            'name' => 'Owner Test',
            'email' => 'owner-test@example.com',
            'password' => 'password',
            'role' => 'owner',
        ]);

        $this->sale('2026-10-31 23:30', 888);
        $this->sale('2026-11-05 10:00', 80000);
        $this->sale('2026-11-10 10:00', 100000);
        $this->sale('2026-11-10 12:00', 50000, 'qris');
        $this->sale('2026-11-30 23:30', 20000);
        $this->sale('2026-12-01 00:30', 999);
        $this->sale('2026-11-06 09:00', 777, 'cash', 'cancelled');
        $this->sale('2026-11-07 09:00', 666, 'cash', 'processing');

        $this->expense('2026-10-31', 'Biaya Operasional', 7000);
        $this->income('2026-11-01', CashEntry::CATEGORY_CAPITAL, 500000);
        $this->expense('2026-11-03', 'Pembelian Bahan Baku', 40000);
        $this->expense('2026-11-10', 'Upah', 10000, 'Gaji harian');
        $this->income('2026-11-10', CashEntry::CATEGORY_OTHER_INCOME, 5000, 'Titip');
        $this->income('2026-11-12', CashEntry::CATEGORY_OTHER_INCOME, 30000);
        $this->expense('2026-11-30', 'Upah', 60000);
        $this->expense('2026-12-05', 'Pembelian Bahan Baku', 5000);
    }

    /* ---------------------------------------------------------------
     | Laporan Keuangan
     * ------------------------------------------------------------- */

    public function test_monthly_summary_follows_the_agreed_rules(): void
    {
        [$start, $end] = CashReport::monthRange(2026, 11);
        $summary = CashReport::summary($start, $end);

        // Hanya completed, batas bulan mengikuti WIB.
        $this->assertEqualsWithDelta(250000, $summary['sales']['total'], 0.001);
        $this->assertEqualsWithDelta(200000, $summary['sales']['cash'], 0.001);
        $this->assertEqualsWithDelta(50000, $summary['sales']['qris'], 0.001);
        $this->assertSame(4, $summary['sales']['orders']);

        $this->assertEqualsWithDelta(35000, $summary['other_income'], 0.001);
        $this->assertEqualsWithDelta(285000, $summary['total_income'], 0.001);

        $this->assertEqualsWithDelta(40000, $summary['expenses']['Pembelian Bahan Baku'], 0.001);
        $this->assertEqualsWithDelta(70000, $summary['expenses']['Upah'], 0.001);
        $this->assertEqualsWithDelta(0, $summary['expenses']['Biaya Operasional'], 0.001);
        $this->assertEqualsWithDelta(0, $summary['expenses']['Pengeluaran Tak Terduga'], 0.001);
        $this->assertEqualsWithDelta(110000, $summary['total_expense'], 0.001);

        // Laba = (penjualan + pemasukan lain-lain) - pengeluaran; modal tidak ikut.
        $this->assertEqualsWithDelta(175000, $summary['profit'], 0.001);
        $this->assertEqualsWithDelta(500000, $summary['capital'], 0.001);
        $this->assertTrue($summary['has_data']);
    }

    public function test_yearly_summary_lists_all_twelve_months(): void
    {
        $data = CashReport::yearly(2026);

        $this->assertCount(12, $data['months']);
        $this->assertEqualsWithDelta(-6112, $data['months'][10]['profit'], 0.001);
        $this->assertEqualsWithDelta(175000, $data['months'][11]['profit'], 0.001);
        $this->assertEqualsWithDelta(-4001, $data['months'][12]['profit'], 0.001);
        $this->assertEqualsWithDelta(0, $data['months'][1]['profit'], 0.001);
        $this->assertFalse($data['months'][1]['has_data']);

        // Total setahun = jumlah 12 bulan.
        $this->assertEqualsWithDelta(164887, $data['year']['profit'], 0.001);
        $this->assertEqualsWithDelta(
            $data['year']['profit'],
            array_sum(array_column($data['months'], 'profit')),
            0.001,
        );
    }

    public function test_monthly_excel_has_expected_rows(): void
    {
        $book = $this->workbook(CashReportExcel::monthlySheets(2026, 11));

        $this->assertSame(['Laporan Bulanan'], array_keys($book));
        $rows = $book['Laporan Bulanan'];

        $this->assertSame('Laporan Keuangan', $rows[0][0]);
        $this->assertSame('Periode: November 2026', $rows[1][0]);

        $this->assertEqualsWithDelta(250000, $this->find($rows, 'Penjualan Kasir')[1], 0.001);
        $this->assertEqualsWithDelta(200000, $this->find($rows, 'Tunai')[1], 0.001);
        $this->assertEqualsWithDelta(50000, $this->find($rows, 'QRIS')[1], 0.001);
        $this->assertNull($this->findOrNull($rows, 'Lainnya'));
        $this->assertEqualsWithDelta(35000, $this->find($rows, 'Pemasukan Lain-lain')[1], 0.001);

        $totalIncome = $this->find($rows, 'Total Pemasukan');
        $this->assertEqualsWithDelta(285000, $totalIncome[1], 0.001);
        $this->assertEqualsWithDelta(1.0, $totalIncome[2], 0.0001);

        $this->assertEqualsWithDelta(40000, $this->find($rows, 'Pembelian Bahan Baku')[1], 0.001);
        $this->assertEqualsWithDelta(0, $this->find($rows, 'Pengeluaran Tak Terduga')[1], 0.001);
        $this->assertEqualsWithDelta(110000, $this->find($rows, 'Total Pengeluaran')[1], 0.001);

        $profit = $this->find($rows, 'LABA/RUGI BERSIH');
        $this->assertEqualsWithDelta(175000, $profit[1], 0.001);
        $this->assertEqualsWithDelta(175000 / 285000, $profit[2], 0.0001);

        $capital = $this->find($rows, 'Modal / Suntikan Dana (tidak dihitung ke laba)');
        $this->assertEqualsWithDelta(500000, $capital[1], 0.001);
        $this->assertEmpty($capital[2]); // persentase baris modal dikosongkan
    }

    public function test_yearly_excel_has_two_sheets_with_modal_info_column(): void
    {
        $book = $this->workbook(CashReportExcel::yearlySheets(2026));

        $this->assertSame(['Ringkasan Tahunan', 'Rincian Kategori'], array_keys($book));

        $summary = $book['Ringkasan Tahunan'];
        $header = $this->find($summary, 'Bulan');
        $this->assertSame('Modal / Suntikan Dana (info, tidak dihitung ke laba)', $header[6]);

        $this->assertEqualsWithDelta(175000, $this->find($summary, 'November')[5], 0.001);
        $this->assertEqualsWithDelta(500000, $this->find($summary, 'November')[6], 0.001);
        $this->assertEqualsWithDelta(0, $this->find($summary, 'Januari')[5], 0.001); // bulan kosong tetap tampil

        $total = $this->find($summary, 'TOTAL');
        $this->assertEqualsWithDelta(251887, $total[1], 0.001); // Penjualan Kasir
        $this->assertEqualsWithDelta(35000, $total[2], 0.001);  // Pemasukan Non-Kasir
        $this->assertEqualsWithDelta(286887, $total[3], 0.001); // Total Pemasukan
        $this->assertEqualsWithDelta(122000, $total[4], 0.001); // Total Pengeluaran
        $this->assertEqualsWithDelta(164887, $total[5], 0.001); // Laba/Rugi
        $this->assertEqualsWithDelta(500000, $total[6], 0.001); // Modal (info)

        $detail = $book['Rincian Kategori'];
        $this->assertEqualsWithDelta(164887, $this->find($detail, 'LABA/RUGI BERSIH')[1], 0.001);
    }

    public function test_empty_period_still_produces_a_readable_file_with_zeros_and_note(): void
    {
        $monthly = $this->workbook(CashReportExcel::monthlySheets(2025, 1))['Laporan Bulanan'];

        $this->assertContains('Tidak ada transaksi pada periode ini', array_column($monthly, 0));
        $this->assertEqualsWithDelta(0, $this->find($monthly, 'LABA/RUGI BERSIH')[1], 0.001);
        $this->assertEqualsWithDelta(0, $this->find($monthly, 'LABA/RUGI BERSIH')[2], 0.001); // tidak error bagi nol

        $yearly = $this->workbook(CashReportExcel::yearlySheets(2025));
        $this->assertCount(12, array_filter(
            array_column($yearly['Ringkasan Tahunan'], 0),
            fn ($label) => in_array($label, ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'], true),
        ));
    }

    /* ---------------------------------------------------------------
     | Buku Kas Harian
     * ------------------------------------------------------------- */

    public function test_cashbook_has_opening_balance_and_running_balance(): void
    {
        $book = CashReport::cashbook(
            CarbonImmutable::parse('2026-11-09', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-12', 'Asia/Jakarta'),
        );

        // 80.000 + 888 (penjualan) + 500.000 (modal) - 40.000 - 7.000 (pengeluaran)
        $this->assertEqualsWithDelta(533888, $book['opening'], 0.001);

        $this->assertCount(4, $book['rows']);

        [$sales, $expense, $income, $later] = $book['rows'];

        // Penjualan kasir 1 baris per hari, selalu di urutan pertama pada tanggalnya.
        $this->assertSame('Penjualan Kasir', $sales['category']);
        $this->assertSame('Tunai Rp 100.000, QRIS Rp 50.000', $sales['description']);
        $this->assertEqualsWithDelta(150000, $sales['in'], 0.001);
        $this->assertEqualsWithDelta(683888, $sales['balance'], 0.001);

        // Entri kas 1 baris per entri, sesuai urutan input.
        $this->assertSame('Gaji harian', $expense['description']);
        $this->assertEqualsWithDelta(10000, $expense['out'], 0.001);
        $this->assertEqualsWithDelta(673888, $expense['balance'], 0.001);

        $this->assertSame('Titip', $income['description']);
        $this->assertEqualsWithDelta(678888, $income['balance'], 0.001);

        $this->assertSame('-', $later['description']);
        $this->assertEqualsWithDelta(708888, $later['balance'], 0.001);

        $this->assertEqualsWithDelta(185000, $book['total_in'], 0.001);
        $this->assertEqualsWithDelta(10000, $book['total_out'], 0.001);
        $this->assertEqualsWithDelta(708888, $book['closing'], 0.001);
    }

    public function test_cashbook_skips_days_without_activity(): void
    {
        $book = CashReport::cashbook(
            CarbonImmutable::parse('2026-11-01', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-30', 'Asia/Jakarta'),
        );

        $dates = array_unique(array_map(fn ($row) => $row['date']->format('Y-m-d'), $book['rows']));

        $this->assertSame(
            ['2026-11-01', '2026-11-03', '2026-11-05', '2026-11-10', '2026-11-12', '2026-11-30'],
            array_values($dates),
        );

        // Penjualan 30 Nov 23:30 WIB masuk, penjualan 1 Des 00:30 WIB tidak.
        $this->assertEqualsWithDelta(250000, array_sum(array_column(
            array_filter($book['rows'], fn ($row) => $row['category'] === 'Penjualan Kasir'),
            'in',
        )), 0.001);
    }

    public function test_cashbook_excel_layout_and_totals(): void
    {
        $sheet = $this->workbook(CashReportExcel::cashbookSheets(
            CarbonImmutable::parse('2026-11-09', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-12', 'Asia/Jakarta'),
        ))['Buku Kas Harian'];

        $this->assertSame('Buku Kas Harian', $sheet[0][0]);
        $this->assertSame('Periode: 09/11/2026 s.d. 12/11/2026', $sheet[1][0]);

        $header = $this->find($sheet, 'Tanggal');
        $this->assertSame(['Tanggal', 'Keterangan', 'Kategori', 'Masuk', 'Keluar', 'Saldo'], array_slice($header, 0, 6));

        $opening = $this->find($sheet, 'Saldo Awal', 1);
        $this->assertSame('09/11/2026', $opening[0]);
        $this->assertEqualsWithDelta(533888, $opening[5], 0.001);

        $salesRow = $this->find($sheet, 'Tunai Rp 100.000, QRIS Rp 50.000', 1);
        $this->assertSame('10/11/2026', $salesRow[0]);
        $this->assertSame('Penjualan Kasir', $salesRow[2]);

        $total = $this->find($sheet, 'TOTAL / Saldo Akhir', 1);
        $this->assertEqualsWithDelta(185000, $total[3], 0.001);
        $this->assertEqualsWithDelta(10000, $total[4], 0.001);
        $this->assertEqualsWithDelta(708888, $total[5], 0.001);
    }

    public function test_cashbook_with_no_activity_keeps_opening_and_closing_balance(): void
    {
        $sheet = $this->workbook(CashReportExcel::cashbookSheets(
            CarbonImmutable::parse('2026-11-20', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-25', 'Asia/Jakarta'),
        ))['Buku Kas Harian'];

        $this->assertContains('Tidak ada transaksi pada periode ini', array_column($sheet, 0));

        // 80.000 + 100.000 + 50.000 + 888 + 500.000 - 40.000 - 7.000 - 10.000 + 5.000 + 30.000
        $this->assertEqualsWithDelta(708888, $this->find($sheet, 'Saldo Awal', 1)[5], 0.001);
        $this->assertEqualsWithDelta(708888, $this->find($sheet, 'TOTAL / Saldo Akhir', 1)[5], 0.001);
    }

    public function test_user_text_starting_with_equals_is_written_as_text_not_formula(): void
    {
        $this->income('2026-11-11', CashEntry::CATEGORY_OTHER_INCOME, 1000, '=1+1');

        $sheets = CashReportExcel::cashbookSheets(
            CarbonImmutable::parse('2026-11-11', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-11-11', 'Asia/Jakarta'),
        );

        // Terbaca kembali sebagai teks "=1+1".
        $sheet = $this->workbook($sheets)['Buku Kas Harian'];
        $this->assertSame('=1+1', $this->find($sheet, '=1+1', 1)[1]);

        // Pembaca OpenSpout menampilkan formula dan teks dengan cara yang sama, jadi
        // periksa XML mentahnya: tidak boleh ada sel formula (<f>), dan teksnya
        // tersimpan sebagai string.
        $path = tempnam(sys_get_temp_dir(), 'cash_test_').'.xlsx';
        CashReportExcel::write($path, $sheets);

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path) === true);
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($path);

        $this->assertStringNotContainsString('<f>', $sheetXml);
        $this->assertMatchesRegularExpression('#t="inlineStr"><is><t>=1\+1</t></is>#', $sheetXml);
    }

    public function test_cashbook_period_validation_messages(): void
    {
        $this->assertNull(CashReport::cashbookPeriodError('2026-11-01', '2026-11-29'));
        $this->assertNull(CashReport::cashbookPeriodError('2025-11-29', '2026-11-29')); // tepat 366 hari

        $this->assertNotNull(CashReport::cashbookPeriodError('2025-11-28', '2026-11-29')); // 367 hari
        $this->assertNotNull(CashReport::cashbookPeriodError('2026-11-10', '2026-11-09')); // mulai > akhir
        $this->assertNotNull(CashReport::cashbookPeriodError('2026-11-01', '2026-11-30')); // melewati hari ini
        $this->assertNotNull(CashReport::cashbookPeriodError(null, '2026-11-29'));
    }

    /* ---------------------------------------------------------------
     | Helper
     * ------------------------------------------------------------- */

    private function sale(string $wib, int $amount, string $method = 'cash', string $status = 'completed'): void
    {
        $time = CarbonImmutable::parse($wib, 'Asia/Jakarta')->setTimezone(config('app.timezone'));

        $transaction = new Transaction([
            'transaction_code' => 'TRX-'.Str::upper(Str::random(10)),
            'user_id' => $this->owner->id,
            'total_amount' => $amount,
            'payment_method' => $method,
            'status' => $status,
        ]);
        $transaction->created_at = $time;
        $transaction->updated_at = $time;
        $transaction->save();
    }

    private function income(string $date, string $category, int $amount, ?string $description = null): void
    {
        CashEntry::factory()->income($category)->create([
            'entry_date' => $date,
            'amount' => $amount,
            'description' => $description,
            'user_id' => $this->owner->id,
        ]);
    }

    private function expense(string $date, string $category, int $amount, ?string $description = null): void
    {
        CashEntry::factory()->expense($category)->create([
            'entry_date' => $date,
            'amount' => $amount,
            'description' => $description,
            'user_id' => $this->owner->id,
        ]);
    }

    /**
     * Tulis sheet ke file .xlsx, lalu baca ulang dengan OpenSpout Reader
     * (membuktikan file valid dan bisa dibuka).
     *
     * @param  array<int, array<string, mixed>>  $sheets
     * @return array<string, array<int, array<int, mixed>>> nama sheet => baris => sel
     */
    private function workbook(array $sheets): array
    {
        $path = tempnam(sys_get_temp_dir(), 'cash_test_').'.xlsx';
        CashReportExcel::write($path, $sheets);

        $reader = new Reader();
        $reader->open($path);

        $book = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            $rows = [];

            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }

            $book[$sheet->getName()] = $rows;
        }

        $reader->close();
        @unlink($path);

        return $book;
    }

    /** Cari baris yang sel pada kolom $column sama dengan $label (spasi di tepi diabaikan). */
    private function findOrNull(array $rows, string $label, int $column = 0): ?array
    {
        foreach ($rows as $row) {
            if (isset($row[$column]) && is_string($row[$column]) && trim($row[$column]) === $label) {
                return $row;
            }
        }

        return null;
    }

    private function find(array $rows, string $label, int $column = 0): array
    {
        $row = $this->findOrNull($rows, $label, $column);

        $this->assertNotNull($row, "Baris '{$label}' tidak ditemukan di file Excel.");

        return $row;
    }
}
