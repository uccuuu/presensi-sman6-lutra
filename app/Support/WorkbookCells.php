<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use RuntimeException;
use ZipArchive;

/**
 * Mengisi sel tertentu di berkas Excel milik sekolah tanpa membangun ulang berkasnya: rumus, grafik, gaya, dan sheet
 * lain tetap seperti aslinya. Excel diminta menghitung ulang semua rumus saat berkas dibuka.
 */
class WorkbookCells
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * @param  array<string, array<string, int|float|string|null>>  $cells  [nama sheet][alamat sel] => isi; null atau '' mengosongkan
     */
    public static function fill(string $source, string $target, array $cells): void
    {
        if (! copy($source, $target)) {
            throw new RuntimeException('Berkas cetakan tidak bisa disalin.');
        }
        $zip = new ZipArchive;
        if ($zip->open($target) !== true) {
            throw new RuntimeException('Berkas cetakan bukan berkas Excel.');
        }

        $paths = self::sheetPaths($zip);
        foreach ($cells as $sheet => $values) {
            $path = $paths[$sheet] ?? throw new RuntimeException("Sheet {$sheet} tidak ada di berkas cetakan.");
            $dom = self::load($zip, $path);
            foreach ($values as $address => $value) {
                self::set($dom, $address, $value);
            }
            // Hasil rumus yang tersimpan sudah usang. Tanpa nilai tersimpan, aplikasi yang tidak menghitung ulang saat
            // membuka berkas (LibreOffice, WPS) tetap menghitung rumus di sheet ini.
            foreach (iterator_to_array($dom->getElementsByTagNameNS(self::NS, 'c')) as $cell) {
                if ($cell->getElementsByTagNameNS(self::NS, 'f')->length > 0) {
                    foreach (iterator_to_array($cell->getElementsByTagNameNS(self::NS, 'v')) as $cached) {
                        $cell->removeChild($cached);
                    }
                    if ($cell->getAttribute('t') !== 'str') {
                        $cell->removeAttribute('t');
                    }
                }
            }
            $zip->addFromString($path, (string) $dom->saveXML());
        }

        // Nilai rumus yang tersimpan sudah usang; minta Excel menghitung ulang semuanya saat dibuka.
        $workbook = self::load($zip, 'xl/workbook.xml');
        $root = $workbook->documentElement ?? throw new RuntimeException('workbook.xml kosong.');
        $calc = $workbook->getElementsByTagNameNS(self::NS, 'calcPr')->item(0);
        if (! $calc instanceof DOMElement) {
            $calc = $workbook->createElementNS(self::NS, 'calcPr');
            $after = $workbook->getElementsByTagNameNS(self::NS, 'definedNames')->item(0) ?? $workbook->getElementsByTagNameNS(self::NS, 'sheets')->item(0);
            $after?->parentNode?->insertBefore($calc, $after->nextSibling) ?? $root->appendChild($calc);
        }
        $calc->setAttribute('fullCalcOnLoad', '1');
        $zip->addFromString('xl/workbook.xml', (string) $workbook->saveXML());
        $zip->close();
    }

    public static function hasSheet(string $path, string $sheet): bool
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return false;
        }
        try {
            return isset(self::sheetPaths($zip)[$sheet]);
        } catch (RuntimeException) {
            return false;
        } finally {
            $zip->close();
        }
    }

    /** @return array<string, string> nama sheet => lokasi XML-nya di dalam berkas */
    public static function sheetPaths(ZipArchive $zip): array
    {
        $workbook = self::load($zip, 'xl/workbook.xml');
        $rels = self::load($zip, 'xl/_rels/workbook.xml.rels');
        $targets = [];
        foreach ($rels->getElementsByTagName('Relationship') as $rel) {
            $target = ltrim($rel->getAttribute('Target'), '/');
            $targets[$rel->getAttribute('Id')] = str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
        }
        $paths = [];
        foreach ($workbook->getElementsByTagNameNS(self::NS, 'sheet') as $sheet) {
            $paths[$sheet->getAttribute('name')] = $targets[$sheet->getAttributeNS(self::REL, 'id')] ?? '';
        }

        return array_filter($paths);
    }

    private static function load(ZipArchive $zip, string $path): DOMDocument
    {
        $xml = $zip->getFromName($path);
        $dom = new DOMDocument;
        // Berkas dari luar: tanpa entitas luar dan tanpa jaringan.
        if ($xml === false || ! $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE)) {
            throw new RuntimeException("Bagian {$path} di berkas Excel tidak terbaca.");
        }

        return $dom;
    }

    private static function set(DOMDocument $dom, string $address, int|float|string|null $value): void
    {
        if (! preg_match('/^([A-Z]{1,3})(\d+)$/', $address, $match)) {
            throw new RuntimeException("Alamat sel {$address} tidak sah.");
        }
        [$column, $line] = [self::column($match[1]), (int) $match[2]];
        $data = $dom->getElementsByTagNameNS(self::NS, 'sheetData')->item(0);
        if (! $data instanceof DOMElement) {
            throw new RuntimeException('Sheet tanpa sheetData.');
        }

        $row = self::child($dom, $data, 'row', $line, fn (DOMElement $node) => (int) $node->getAttribute('r'));
        $row->removeAttribute('spans'); // petunjuk lebar baris; bisa salah setelah sel baru ditambahkan
        $cell = self::child($dom, $row, 'c', $column, fn (DOMElement $node) => self::column(preg_replace('/\d+/', '', $node->getAttribute('r')) ?? ''));
        $cell->setAttribute('r', $address);
        $formula = $cell->getElementsByTagNameNS(self::NS, 'f')->item(0);
        if ($formula instanceof DOMElement && $formula->getAttribute('t') === 'shared' && $formula->hasAttribute('ref')) {
            throw new RuntimeException("Sel {$address} adalah induk rumus bersama dan tidak boleh ditimpa.");
        }
        while ($cell->firstChild) {
            $cell->removeChild($cell->firstChild);
        }
        $cell->removeAttribute('t');
        if ($value === null || $value === '') {
            return;
        }
        if (is_string($value)) {
            $cell->setAttribute('t', 'inlineStr');
            $text = $dom->createElementNS(self::NS, 't');
            $text->appendChild($dom->createTextNode($value));
            $text->setAttribute('xml:space', 'preserve');
            $cell->appendChild($dom->createElementNS(self::NS, 'is'))->appendChild($text);

            return;
        }
        $cell->appendChild($dom->createElementNS(self::NS, 'v', (string) $value));
    }

    /** Anak dengan nomor urut tertentu (baris atau kolom); dibuat di posisi yang benar bila belum ada. */
    private static function child(DOMDocument $dom, DOMElement $parent, string $name, int $index, callable $position): DOMElement
    {
        foreach ($parent->childNodes as $node) {
            if (! $node instanceof DOMElement || $node->localName !== $name) {
                continue;
            }
            $at = $position($node);
            if ($at === $index) {
                return $node;
            }
            if ($at > $index) {
                $created = $dom->createElementNS(self::NS, $name);
                $parent->insertBefore($created, $node);

                return self::number($created, $name, $index);
            }
        }

        return self::number($parent->appendChild($dom->createElementNS(self::NS, $name)), $name, $index);
    }

    private static function number(DOMElement $node, string $name, int $index): DOMElement
    {
        if ($name === 'row') {
            $node->setAttribute('r', (string) $index);
        }

        return $node;
    }

    private static function column(string $letters): int
    {
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + ord($letter) - 64;
        }

        return $index;
    }
}
