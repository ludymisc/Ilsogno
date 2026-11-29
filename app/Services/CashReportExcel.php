<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Membuat file Excel untuk Laporan Keuangan dan Buku Kas Harian.
 * Gaya tabel meniru SalesExcel (warna, garis, format Rupiah), tetapi
 * mendukung banyak sheet dan baris dengan gaya berbeda.
 *
 * Setiap sheet berbentuk:
 *  - name    : nama sheet
 *  - title   : judul di baris pertama
 *  - info    : daftar baris keterangan di bawah judul
 *  - columns : [label, width, align?, format?, wrap?]
 *  - rows    : [cells: nilai per kolom, style: normal|section|subtotal|total|muted]
 *  - zebra   : true = baris "normal" selang-seling
 */
class CashReportExcel
{
    private const HEADER_BG = '92400E';

    private const ZEBRA_BG = 'FFFBEB';

    private const SECTION_BG = 'FEF3C7';

    private const TOTAL_BG = 'FDE68A';

    private const BORDER_COLOR = 'D1D5DB';

    private const RUPIAH = '"Rp" #,##0';

    private const PERCENT = '0.0%';

    private const EMPTY_NOTE = 'Tidak ada transaksi pada periode ini';

    /* ---------------------------------------------------------------
     | Unduhan (dipakai halaman "Laporan Kas")
     * ------------------------------------------------------------- */

    public static function downloadMonthly(int $year, int $month): StreamedResponse
    {
        return self::download(
            sprintf('laporan-keuangan-%04d-%02d.xlsx', $year, $month),
            self::monthlySheets($year, $month),
        );
    }

    public static function downloadYearly(int $year): StreamedResponse
    {
        return self::download(
            sprintf('laporan-keuangan-%04d.xlsx', $year),
            self::yearlySheets($year),
        );
    }

    public static function downloadCashbook(CarbonImmutable $start, CarbonImmutable $end): StreamedResponse
    {
        return self::download(
            'buku-kas-'.$start->format('Y-m-d').'_sd_'.$end->format('Y-m-d').'.xlsx',
            self::cashbookSheets($start, $end),
        );
    }

    /* ---------------------------------------------------------------
     | Isi sheet
     * ------------------------------------------------------------- */

    /** @return array<int, array<string, mixed>> */
    public static function monthlySheets(int $year, int $month): array
    {
        [$start, $end] = CashReport::monthRange($year, $month);
        $summary = CashReport::summary($start, $end);
        $period = SalesReport::MONTHS[$month].' '.$year;

        return [
            self::categorySheet('Laporan Bulanan', 'Laporan Keuangan', $period, $summary),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public static function yearlySheets(int $year): array
    {
        $data = CashReport::yearly($year);

        $rows = [];
        $sums = ['sales' => 0.0, 'other' => 0.0, 'income' => 0.0, 'expense' => 0.0, 'profit' => 0.0, 'capital' => 0.0];

        foreach ($data['months'] as $month => $summary) {
            $rows[] = [
                'cells' => [
                    SalesReport::MONTHS[$month],
                    $summary['sales']['total'],
                    $summary['other_income'],
                    $summary['total_income'],
                    $summary['total_expense'],
                    $summary['profit'],
                    $summary['capital'],
                ],
                'style' => 'normal',
            ];

            $sums['sales'] += $summary['sales']['total'];
            $sums['other'] += $summary['other_income'];
            $sums['income'] += $summary['total_income'];
            $sums['expense'] += $summary['total_expense'];
            $sums['profit'] += $summary['profit'];
            $sums['capital'] += $summary['capital'];
        }

        $rows[] = [
            'cells' => ['TOTAL', $sums['sales'], $sums['other'], $sums['income'], $sums['expense'], $sums['profit'], $sums['capital']],
            'style' => 'total',
        ];

        $right = CellAlignment::RIGHT;

        $summarySheet = [
            'name' => 'Ringkasan Tahunan',
            'title' => 'Laporan Keuangan Tahunan',
            'info' => self::infoLines('Tahun '.$year, $data['year']['has_data']),
            'columns' => [
                ['label' => 'Bulan', 'width' => 30],
                ['label' => 'Penjualan Kasir', 'width' => 20, 'align' => $right, 'format' => self::RUPIAH],
                ['label' => 'Pemasukan Non-Kasir', 'width' => 20, 'align' => $right, 'format' => self::RUPIAH],
                ['label' => 'Total Pemasukan', 'width' => 20, 'align' => $right, 'format' => self::RUPIAH],
                ['label' => 'Total Pengeluaran', 'width' => 20, 'align' => $right, 'format' => self::RUPIAH],
                ['label' => 'Laba/Rugi', 'width' => 20, 'align' => $right, 'format' => self::RUPIAH],
                ['label' => 'Modal / Suntikan Dana (info, tidak dihitung ke laba)', 'width' => 28, 'align' => $right, 'format' => self::RUPIAH],
            ],
            'rows' => $rows,
            'zebra' => true,
        ];

        $detailSheet = self::categorySheet('Rincian Kategori', 'Rincian Kategori Keuangan', 'Tahun '.$year, $data['year']);

        return [$summarySheet, $detailSheet];
    }

    /** @return array<int, array<string, mixed>> */
    public static function cashbookSheets(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $start = $start->startOfDay();
        $end = $end->endOfDay();
        $book = CashReport::cashbook($start, $end);

        $rows = [
            [
                'cells' => [$start->format('d/m/Y'), 'Saldo Awal', null, null, null, $book['opening']],
                'style' => 'subtotal',
            ],
        ];

        foreach ($book['rows'] as $row) {
            $rows[] = [
                'cells' => [
                    $row['date']->format('d/m/Y'),
                    $row['description'],
                    $row['category'],
                    $row['in'] > 0 ? $row['in'] : null,
                    $row['out'] > 0 ? $row['out'] : null,
                    $row['balance'],
                ],
                'style' => 'normal',
            ];
        }

        $rows[] = [
            'cells' => [null, 'TOTAL / Saldo Akhir', null, $book['total_in'], $book['total_out'], $book['closing']],
            'style' => 'total',
        ];

        $right = CellAlignment::RIGHT;

        return [[
            'name' => 'Buku Kas Harian',
            'title' => 'Buku Kas Harian',
            'info' => self::infoLines(
                $start->format('d/m/Y').' s.d. '.$end->format('d/m/Y'),
                $book['has_data'],
            ),
            'columns' => [
                ['label' => 'Tanggal', 'width' => 14, 'align' => CellAlignment::CENTER],
                ['label' => 'Keterangan', 'width' => 52, 'wrap' => true],
                ['label' => 'Kategori', 'width' => 26],
                ['label' => 'Masuk', 'width' => 18, 'align' => $right, 'format' => self::RUPIAH],
                ['label' => 'Keluar', 'width' => 18, 'align' => $right, 'format' => self::RUPIAH],
                ['label' => 'Saldo', 'width' => 18, 'align' => $right, 'format' => self::RUPIAH],
            ],
            'rows' => $rows,
            'zebra' => true,
        ]];
    }

    /**
     * Sheet rincian pemasukan/pengeluaran per kategori (dipakai laporan bulanan
     * dan sheet kedua laporan tahunan).
     *
     * @param  array<string, mixed>  $summary  hasil CashReport::summary()
     * @return array<string, mixed>
     */
    private static function categorySheet(string $sheetName, string $title, string $period, array $summary): array
    {
        $totalIncome = (float) $summary['total_income'];
        $share = fn (float $amount): ?float => $totalIncome > 0 ? $amount / $totalIncome : 0.0;
        $sales = $summary['sales'];

        $rows = [
            ['cells' => ['PEMASUKAN', null, null], 'style' => 'section'],
            ['cells' => ['Penjualan Kasir', $sales['total'], $share($sales['total'])], 'style' => 'normal'],
            ['cells' => ['    '.SalesReport::paymentLabel('cash'), $sales['cash'], $share($sales['cash'])], 'style' => 'normal'],
            ['cells' => ['    '.SalesReport::paymentLabel('qris'), $sales['qris'], $share($sales['qris'])], 'style' => 'normal'],
        ];

        if ($sales['other'] > 0) {
            $rows[] = ['cells' => ['    '.SalesReport::paymentLabel(null), $sales['other'], $share($sales['other'])], 'style' => 'normal'];
        }

        $rows[] = ['cells' => ['Pemasukan Lain-lain', $summary['other_income'], $share($summary['other_income'])], 'style' => 'normal'];
        $rows[] = ['cells' => ['Total Pemasukan', $totalIncome, $share($totalIncome)], 'style' => 'subtotal'];

        $rows[] = ['cells' => ['PENGELUARAN', null, null], 'style' => 'section'];

        foreach ($summary['expenses'] as $category => $amount) {
            $rows[] = ['cells' => [$category, $amount, $share($amount)], 'style' => 'normal'];
        }

        $rows[] = ['cells' => ['Total Pengeluaran', $summary['total_expense'], $share($summary['total_expense'])], 'style' => 'subtotal'];
        $rows[] = ['cells' => ['LABA/RUGI BERSIH', $summary['profit'], $share($summary['profit'])], 'style' => 'total'];
        $rows[] = ['cells' => ['Modal / Suntikan Dana (tidak dihitung ke laba)', $summary['capital'], null], 'style' => 'muted'];

        return [
            'name' => $sheetName,
            'title' => $title,
            'info' => self::infoLines($period, $summary['has_data']),
            'columns' => [
                ['label' => 'Keterangan', 'width' => 52],
                ['label' => 'Jumlah', 'width' => 22, 'align' => CellAlignment::RIGHT, 'format' => self::RUPIAH],
                ['label' => '% dari total pemasukan', 'width' => 24, 'align' => CellAlignment::RIGHT, 'format' => self::PERCENT],
            ],
            'rows' => $rows,
            'zebra' => false,
        ];
    }

    /** @return array<int, string> */
    private static function infoLines(string $period, bool $hasData): array
    {
        $lines = [
            'Periode: '.$period,
            'Penjualan kasir: hanya transaksi berstatus selesai (completed)',
            'Dicetak: '.now(SalesReport::TIMEZONE)->format('d/m/Y H:i').' WIB',
        ];

        if (! $hasData) {
            $lines[] = self::EMPTY_NOTE;
        }

        return $lines;
    }

    /* ---------------------------------------------------------------
     | Penulisan file
     * ------------------------------------------------------------- */

    /** @param array<int, array<string, mixed>> $sheets */
    public static function download(string $filename, array $sheets): StreamedResponse
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('cash_', true).'.xlsx';

        self::write($path, $sheets);

        return response()->streamDownload(function () use ($path): void {
            readfile($path);
            @unlink($path);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** @param array<int, array<string, mixed>> $sheets */
    public static function write(string $path, array $sheets): void
    {
        $writer = new Writer(new Options());
        $writer->openToFile($path);

        $titleStyle = (new Style())->setFontBold()->setFontSize(16)->setFontColor(self::HEADER_BG);
        $infoStyle = (new Style())->setFontItalic()->setFontSize(10)->setFontColor('6B7280');

        foreach (array_values($sheets) as $index => $sheet) {
            $columns = array_values($sheet['columns']);

            $current = $index === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $current->setName($sheet['name']);

            foreach ($columns as $columnIndex => $column) {
                $current->setColumnWidth((float) ($column['width'] ?? 15), $columnIndex + 1);
            }

            // Judul dan keterangan
            $writer->addRow(new Row([self::cell($sheet['title'], $titleStyle)]));

            foreach ($sheet['info'] as $line) {
                $writer->addRow(new Row([self::cell($line, $infoStyle)]));
            }

            $writer->addRow(Row::fromValues(['']));

            // Header tabel
            $headerStyle = (new Style())
                ->setFontBold()
                ->setFontColor('FFFFFF')
                ->setBackgroundColor(self::HEADER_BG)
                ->setCellAlignment(CellAlignment::CENTER)
                ->setCellVerticalAlignment(CellVerticalAlignment::CENTER)
                ->setShouldWrapText()
                ->setBorder(self::border());

            $writer->addRow(new Row(array_map(
                fn (array $column) => self::cell($column['label'], $headerStyle),
                $columns,
            )));

            // Isi tabel
            $number = 0;

            foreach ($sheet['rows'] as $row) {
                $kind = $row['style'] ?? 'normal';
                $zebra = ! empty($sheet['zebra']) && $kind === 'normal' && ($number++ % 2 === 1);
                $cells = [];

                foreach ($columns as $columnIndex => $column) {
                    $cells[] = self::cell(
                        $row['cells'][$columnIndex] ?? null,
                        self::bodyStyle($column, $kind, $zebra),
                    );
                }

                $writer->addRow(new Row($cells));
            }
        }

        $writer->close();
    }

    /**
     * Teks selalu ditulis sebagai teks (StringCell). Cell::fromValue() akan
     * menganggap teks berawalan "=" sebagai formula Excel, padahal kolom
     * Keterangan berasal dari input pengguna.
     */
    private static function cell(mixed $value, Style $style): Cell
    {
        if (is_string($value) && $value !== '') {
            return new StringCell($value, $style);
        }

        return Cell::fromValue($value, $style);
    }

    private static function bodyStyle(array $column, string $kind, bool $zebra): Style
    {
        $style = (new Style())
            ->setCellAlignment($column['align'] ?? CellAlignment::LEFT)
            ->setCellVerticalAlignment(CellVerticalAlignment::CENTER)
            ->setBorder(self::border());

        if (isset($column['format'])) {
            $style->setFormat($column['format']);
        }

        if (! empty($column['wrap'])) {
            $style->setShouldWrapText();
        }

        switch ($kind) {
            case 'section':
                $style->setFontBold()->setBackgroundColor(self::SECTION_BG);
                break;
            case 'subtotal':
                $style->setFontBold()->setBackgroundColor(self::ZEBRA_BG);
                break;
            case 'total':
                $style->setFontBold()->setBackgroundColor(self::TOTAL_BG);
                break;
            case 'muted':
                $style->setFontItalic()->setFontColor('6B7280');
                break;
            default:
                if ($zebra) {
                    $style->setBackgroundColor(self::ZEBRA_BG);
                }
        }

        return $style;
    }

    private static function border(): Border
    {
        return new Border(
            new BorderPart(Border::TOP, self::BORDER_COLOR, Border::WIDTH_THIN, Border::STYLE_SOLID),
            new BorderPart(Border::RIGHT, self::BORDER_COLOR, Border::WIDTH_THIN, Border::STYLE_SOLID),
            new BorderPart(Border::BOTTOM, self::BORDER_COLOR, Border::WIDTH_THIN, Border::STYLE_SOLID),
            new BorderPart(Border::LEFT, self::BORDER_COLOR, Border::WIDTH_THIN, Border::STYLE_SOLID),
        );
    }
}
