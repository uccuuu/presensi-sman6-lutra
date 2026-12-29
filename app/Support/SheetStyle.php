<?php

namespace App\Support;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\BorderWidth;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\Common\Entity\Sheet;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Satu gaya untuk semua berkas Excel aplikasi (templat, unduhan jadwal, rekap, daftar akun): judul, kepala tabel
 * biru sekolah, garis tipis, baris berselang warna. Warna dari docs/DESIGN.md.
 */
class SheetStyle
{
    public const SCHOOL = 'SMA NEGERI 6 LUWU UTARA';

    private const NAVY = '0A1D6C';

    private const BLUE = '1558D4';

    private const PALE = 'E8F0FC';

    private const YELLOW = 'FFF8C7';

    private const LINE = 'B8C6E0';

    public static function style(string $kind): Style
    {
        $border = new Border(...array_map(fn (BorderName $name) => new BorderPart($name, self::LINE, BorderWidth::THIN), BorderName::cases()));
        $base = (new Style)->withFontName('Calibri')->withFontSize(10)->withFontColor(self::NAVY)
            ->withCellAlignment(CellAlignment::CENTER)->withCellVerticalAlignment(CellVerticalAlignment::CENTER);

        return match ($kind) {
            'title' => $base->withFontSize(14)->withFontBold(true)->withCellAlignment(CellAlignment::LEFT),
            'subtitle' => $base->withFontColor('4A5F82')->withCellAlignment(CellAlignment::LEFT),
            'head' => $base->withFontBold(true)->withFontColor('FFFFFF')->withBackgroundColor(self::BLUE)->withBorder($border)->withShouldWrapText(true),
            'sub' => $base->withFontBold(true)->withBackgroundColor(self::PALE)->withBorder($border),
            'total' => $base->withFontBold(true)->withBackgroundColor(self::YELLOW)->withBorder($border),
            'day' => $base->withFontSize(11)->withFontBold(true)->withBackgroundColor(self::YELLOW)->withBorder($border),
            'zebra' => $base->withBackgroundColor('F5F8FD')->withBorder($border),
            'rest' => $base->withFontBold(true)->withFontColor('4A5F82')->withBackgroundColor('E4E9F2')->withBorder($border),
            default => $base->withBorder($border),
        };
    }

    /**
     * Satu baris bergaya; sel kosong ikut bergaris supaya tabel utuh. Teks berawalan "=" menjadi rumus hanya di
     * kolom $formulas, agar nama dari data atau berkas impor tidak pernah menjadi rumus.
     *
     * @param  array<int, int|float|string|null>  $values
     * @param  list<int>  $left  kolom rata kiri
     * @param  list<int>  $skip  kolom pemisah tanpa garis
     * @param  list<int>  $formulas  kolom berisi rumus buatan aplikasi
     */
    public static function row(array $values, Style $style, int $width, array $left = [], array $skip = [], array $formulas = []): Row
    {
        $cells = [];
        for ($column = 0; $column < $width; $column++) {
            $value = $values[$column] ?? '';
            $cellStyle = in_array($column, $skip, true) ? new Style
                : (in_array($column, $left, true) ? $style->withCellAlignment(CellAlignment::LEFT) : $style);
            $cells[] = Cell::fromValue($value, $cellStyle, detectFormulas: in_array($column, $formulas, true));
        }

        return new Row($cells);
    }

    /**
     * Tabel siap cetak di lembar aktif: judul dan keterangan di atas, kepala tabel, isi berselang warna, baris jumlah,
     * kepala tabel dibekukan dan bisa disaring.
     *
     * @param  non-negative-int  $sheetIndex
     * @param  list<string>  $headings
     * @param  iterable<array<array-key, int|float|string|null>>  $rows
     * @param  array<array-key, int|float|string|null>|null  $total
     * @param  list<int>  $left
     * @param  list<int|float>  $widths  lebar per kolom; kosong berarti 16
     */
    public static function table(Writer $writer, Options $options, int $sheetIndex, string $title, ?string $subtitle, array $headings,
        iterable $rows, ?array $total = null, array $left = [], array $widths = []): void
    {
        $width = count($headings);
        $sheet = $writer->getCurrentSheet();
        foreach ($headings as $index => $heading) {
            $sheet->setColumnWidth($widths[$index] ?? 16, $index + 1);
        }
        $titles = $subtitle === null ? [[$title, 'title']] : [[$title, 'title'], [$subtitle, 'subtitle']];
        foreach ($titles as $index => [$text, $kind]) {
            $writer->addRow(self::row([$text], self::style($kind), 1));
            $options->mergeCells(0, $index + 1, max(0, $width - 1), $index + 1, $sheetIndex);
        }
        $writer->addRow(self::row($headings, self::style('head'), $width));
        $header = count($titles) + 1;
        $line = $header;
        foreach ($rows as $index => $row) {
            $writer->addRow(self::row(array_values($row), self::style($index % 2 ? 'zebra' : 'cell'), $width, $left));
            $line++;
        }
        if ($total !== null) {
            $writer->addRow(self::row(array_values($total), self::style('total'), $width, $left));
            $line++;
        }
        self::freeze($sheet, $header, max($header, $line), $width);
    }

    /**
     * Bekukan baris kepala tabel dan pasang saringan di kepala tabel.
     *
     * @param  positive-int  $headerRow
     * @param  positive-int  $lastRow
     */
    public static function freeze(Sheet $sheet, int $headerRow, int $lastRow, int $width, string $column = 'A'): void
    {
        $sheet->setSheetView((new SheetView)->withFreezeRow($headerRow + 1)->withFreezeColumn($column));
        $sheet->setAutoFilter(new AutoFilter(0, $headerRow, max(0, $width - 1), $lastRow));
    }
}
