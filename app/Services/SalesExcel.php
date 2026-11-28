<?php

namespace App\Services;

use OpenSpout\Common\Entity\Cell;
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
 * Membuat file .xlsx yang sudah dirapikan: judul, info periode, header berwarna,
 * garis tabel, baris selang-seling, format angka/Rupiah, dan baris total.
 */
class SalesExcel
{
    private const HEADER_BG = '92400E';

    private const ZEBRA_BG = 'FFFBEB';

    private const TOTAL_BG = 'FDE68A';

    private const BORDER_COLOR = 'D1D5DB';

    /**
     * @param  array<int, array{label: string, width?: int|float, align?: string, format?: string, wrap?: bool}>  $columns
     * @param  array<int, string>  $infoLines  baris keterangan di bawah judul
     * @param  iterable<array<int, mixed>>  $rows  nilai tiap baris, urutannya sesuai $columns
     * @param  array<int, mixed>|null  $totals  nilai baris total, urutannya sesuai $columns
     */
    public static function download(
        string $filename,
        string $sheetName,
        string $title,
        array $infoLines,
        array $columns,
        iterable $rows,
        ?array $totals = null,
    ): StreamedResponse {
        $columns = array_values($columns);
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('sales_', true).'.xlsx';

        $options = new Options();
        foreach ($columns as $index => $column) {
            $options->setColumnWidth((float) ($column['width'] ?? 15), $index + 1);
        }

        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName($sheetName);

        // Judul dan keterangan
        $titleStyle = (new Style())->setFontBold()->setFontSize(16)->setFontColor(self::HEADER_BG);
        $infoStyle = (new Style())->setFontItalic()->setFontSize(10)->setFontColor('6B7280');

        $writer->addRow(new Row([Cell::fromValue($title, $titleStyle)]));

        foreach ($infoLines as $line) {
            $writer->addRow(new Row([Cell::fromValue($line, $infoStyle)]));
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
            fn (array $column) => Cell::fromValue($column['label'], $headerStyle),
            $columns,
        )));

        // Isi tabel (baris selang-seling)
        $number = 0;

        foreach ($rows as $row) {
            $background = ($number++ % 2 === 1) ? self::ZEBRA_BG : null;
            $cells = [];

            foreach ($columns as $index => $column) {
                $cells[] = Cell::fromValue(
                    $row[$index] ?? null,
                    self::bodyStyle($column, $background, false),
                );
            }

            $writer->addRow(new Row($cells));
        }

        // Baris total
        if ($totals !== null) {
            $cells = [];

            foreach ($columns as $index => $column) {
                $cells[] = Cell::fromValue(
                    $totals[$index] ?? null,
                    self::bodyStyle($column, self::TOTAL_BG, true),
                );
            }

            $writer->addRow(new Row($cells));
        }

        $writer->close();

        return response()->streamDownload(function () use ($path): void {
            readfile($path);
            @unlink($path);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private static function bodyStyle(array $column, ?string $background, bool $bold): Style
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

        if ($background !== null) {
            $style->setBackgroundColor($background);
        }

        if ($bold) {
            $style->setFontBold();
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