<?php

namespace App\Support;

use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Comment\Comment;
use OpenSpout\Common\Entity\Comment\TextRun;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Writer\Common\Helper\CellHelper;
use OpenSpout\Writer\XLSX\Options as XlsxOptions;
use OpenSpout\Writer\XLSX\Validation\CellReference;
use OpenSpout\Writer\XLSX\Validation\Rules\CustomValidationRule;
use OpenSpout\Writer\XLSX\Validation\Rules\DateValidationRule;
use OpenSpout\Writer\XLSX\Validation\Rules\ListValidationRule;
use OpenSpout\Writer\XLSX\Validation\ValidationDisplay;
use OpenSpout\Writer\XLSX\Validation\ValidationOperator;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/** Bentuk berkas impor siswa, guru, tenaga kependidikan, dan kelas: daftar kolom, templat Excel, dan pembacaan selnya. */
class PeopleSheet
{
    public const MAX_ROWS = 1500;

    /** Baris isian yang sudah diberi garis dan format di templat. */
    private const STYLED_ROWS = 300;

    /** Lebar kolom templat per isian. */
    private const WIDTHS = ['no' => 6, 'kode_guru' => 8, 'nama' => 34, 'nisn' => 16, 'nis' => 14, 'nip' => 22, 'jenis_kelamin' => 15,
        'tempat_lahir' => 18, 'tanggal_lahir' => 15, 'agama' => 13, 'alamat' => 60, 'jabatan' => 28, 'wali_kelas' => 26, 'nama_kelas' => 12, 'tingkat' => 10];

    /** Nama tampilan; kunci 'pegawai' tetap dipakai di route dan peran. */
    public const LABELS = ['siswa' => 'siswa', 'guru' => 'guru', 'pegawai' => 'tenaga kependidikan'];

    public const RELIGIONS = ['Islam', 'Kristen', 'Katolik', 'Hindu', 'Buddha', 'Khonghucu'];

    /** Jenis kelamin ditulis lengkap di templat; L/P dan huruf besar-kecil apa pun tetap diterima. */
    private const GENDERS = ['L' => 'Laki-laki', 'P' => 'Perempuan'];

    /** Untuk nama berkas unduhan. */
    public static function slug(string $kind): string
    {
        return str_replace(' ', '-', self::LABELS[$kind]);
    }

    /**
     * Kolom templat sesuai isian database: [kunci, judul kolom di Excel, wajib, petunjuk, contoh].
     * Judul dibaca ulang tanpa membedakan huruf besar dan spasi, jadi "Tanggal Lahir" = tanggal_lahir.
     *
     * @return non-empty-list<array{key: string, label: string, required: bool, hint: string, example: string}>
     */
    public static function columns(string $kind): array
    {
        $rows = match ($kind) {
            'siswa' => [
                ['nama', 'Nama', true, 'Nama lengkap sesuai ijazah', 'Andi Saputra'],
                ['nisn', 'NISN', true, 'NISN 10 digit, tidak boleh sama. Menjadi username', '0071234567'],
                ['nis', 'NIS', false, 'Nomor induk sekolah, tidak boleh sama', '2024001'],
                ['jenis_kelamin', 'Jenis Kelamin', true, 'Pilih Laki-laki atau Perempuan', 'Laki-laki'],
                ['tempat_lahir', 'Tempat Lahir', false, 'Kota atau kabupaten tempat lahir', 'Masamba'],
                ['tanggal_lahir', 'Tanggal Lahir', false, 'Tanggal yang benar, hari/bulan/tahun', '14/05/2009'],
                ['agama', 'Agama', false, 'Pilih salah satu: '.implode(', ', self::RELIGIONS), 'Islam'],
                ['alamat', 'Alamat', false, 'Alamat lengkap dipisah koma, tulis "Kec." di depan kecamatan. Kartu pelajar hanya menampilkan sampai kecamatan', 'Jl. Poros Masamba, Desa Baloli, Kec. Masamba, Kab. Luwu Utara, Sulawesi Selatan'],
            ],
            // Sama dengan formulir Tambah kelas; masuk ke tahun ajaran aktif.
            'kelas' => [
                ['nama_kelas', 'Kelas', true, 'Nama kelas seperti di jadwal sekolah, tidak boleh sama di satu tahun ajaran', 'X-1'],
                ['tingkat', 'Tingkat', true, 'Pilih 10, 11, atau 12', '10'],
                ['wali_kelas', 'Wali Kelas', false, 'Pilih nama guru, kosongkan bila belum ditentukan. Bila ada dua guru bernama sama, tulis NIP-nya', 'Rina Sari, S.Pd.'],
            ],
            'pegawai' => [
                ['nama', 'Nama', true, 'Nama lengkap beserta gelar', 'Siti Aminah, S.E.'],
                ['nip', 'NIP', true, 'NIP atau nomor induk, tidak boleh sama. Menjadi username', '198703152010012004'],
                ['jabatan', 'Jabatan', false, 'Jabatan di sekolah, kosongkan bila tidak ada', 'Tata usaha'],
            ],
            // Urutan KODE, NAMA seperti sheet DESIGN di berkas jadwal Waka Kurikulum, jadi kolomnya bisa disalin langsung.
            default => [
                ['kode_guru', 'Kode', false, 'Kode guru seperti di berkas jadwal Waka Kurikulum, kosongkan bila belum ada', '12'],
                ['nama', 'Nama', true, 'Nama lengkap beserta gelar, sama dengan nama di berkas jadwal', 'Drs. Muhammad Arif, M.Pd.'],
                ['nip', 'NIP', true, 'NIP atau NUPTK, tidak boleh sama. Menjadi username', '197905102005011003'],
                ['jenis_kelamin', 'Jenis Kelamin', true, 'Pilih Laki-laki atau Perempuan', 'Laki-laki'],
                ['jabatan', 'Jabatan', true, 'Contoh: Guru mata pelajaran, Wakasek kurikulum, Kepala laboratorium', 'Guru mata pelajaran'],
                ['wali_kelas', 'Wali Kelas', false, 'Pilih kelas yang diwalikan, kosongkan bila bukan wali kelas', 'X-1'],
            ],
        };

        // Kolom NO di depan seperti semua daftar di berkas sekolah; diabaikan saat impor.
        $rows = [['no', 'No', false, 'Nomor urut, boleh dikosongkan', '1'], ...$rows];

        return array_values(array_map(fn (array $row) => ['key' => $row[0], 'label' => $row[1], 'required' => $row[2], 'hint' => $row[3], 'example' => $row[4]], $rows));
    }

    /**
     * Tulis templat Excel ke berkas sementara: lembar Data yang diisi, Petunjuk, dan Pilihan (sumber dropdown).
     *
     * @param  array<int, string>  $openHomerooms  pilihan kolom Wali Kelas: kelas yang belum punya wali (guru) atau nama guru (kelas)
     */
    public static function writeTemplate(string $kind, array $openHomerooms): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'xlsx');
        $columns = self::columns($kind);
        $choices = array_filter([
            'jenis_kelamin' => array_values(self::GENDERS),
            'agama' => self::RELIGIONS,
            'wali_kelas' => $openHomerooms,
            'tingkat' => ['10', '11', '12'],
        ]);
        $last = self::MAX_ROWS + 1;
        $options = new XlsxOptions;

        // Dropdown dan batas isian per kolom, untuk baris data 2 sampai MAX_ROWS + 1. Pilihan ditaruh di lembar
        // "Pilihan" supaya tidak terkena batas 255 karakter daftar langsung di Excel.
        $listColumn = 0;
        foreach ($columns as $index => $column) {
            $display = new ValidationDisplay(promptTitle: $column['label'], prompt: 'Contoh: '.$column['example'], errorTitle: $column['label'], error: $column['hint']);
            if (isset($choices[$column['key']])) {
                $source = new CellReference($listColumn, 2, $listColumn, count($choices[$column['key']]) + 1, sheetName: 'Pilihan');
                $options->addValidation($index, 2, $index, $last, new ListValidationRule($source), $display);
                $listColumn++;
            } elseif (in_array($column['key'], ['nisn', 'nis', 'nip'], true)) {
                // Excel mengubah 0071234567 menjadi angka 71234567 (dan membulatkan NIP 18 digit); wajibkan teks.
                $cell = CellHelper::getColumnLettersFromColumnIndex($index).'2';
                $options->addValidation($index, 2, $index, $last, new CustomValidationRule("ISTEXT({$cell})"), new ValidationDisplay(
                    promptTitle: $column['label'], prompt: "Diketik sebagai teks, contoh: {$column['example']}",
                    errorTitle: $column['label'], error: "Nomor harus diketik sebagai teks. Ketik tanda petik di depan, contoh: '{$column['example']}",
                ));
            } elseif ($column['key'] === 'tanggal_lahir') {
                $options->addValidation($index, 2, $index, $last, new DateValidationRule(ValidationOperator::Between, new \DateTimeImmutable('1940-01-01'), new \DateTimeImmutable('today')), $display);
            }
        }

        $writer = new XlsxWriter($options);
        $writer->openToFile($path);
        $sheet = $writer->getCurrentSheet()->setName('Data');
        $width = count($columns);
        foreach ($columns as $index => $column) {
            $sheet->setColumnWidth(self::WIDTHS[$column['key']] ?? 20, $index + 1);
        }
        // Kepala tabel di baris 1 (dibaca saat impor). Baris isian sudah bergaris; kolom nomor berformat teks agar nol
        // di depan NISN dan NIP tidak hilang, kolom tanggal berformat hari/bulan/tahun.
        $head = SheetStyle::style('head');
        $writer->addRow(new Row(array_map(fn (array $column) => Cell::fromValue(Str::upper($column['label']).($column['required'] ? ' *' : ''), $head)
            ->withComment(new Comment(width: '180pt', height: '60pt', textRuns: [new TextRun($column['hint'].'. Contoh: '.$column['example'])])), $columns), 30));
        $styles = [SheetStyle::style('cell'), SheetStyle::style('zebra')];
        $formats = array_map(fn (array $column) => match ($column['key']) {
            'nisn', 'nis', 'nip' => '@',
            'tanggal_lahir' => 'dd/mm/yyyy',
            default => null,
        }, $columns);
        for ($line = 0; $line < self::STYLED_ROWS; $line++) {
            $writer->addRow(new Row(array_map(function (int $index) use ($columns, $styles, $formats, $line) {
                $style = $styles[$line % 2];
                $style = $formats[$index] ? $style->withFormat($formats[$index]) : $style;

                return Cell::fromValue($index === 0 ? $line + 1 : '', in_array($columns[$index]['key'], ['no', 'jenis_kelamin', 'tingkat', 'kode_guru'], true) ? $style : $style->withCellAlignment(CellAlignment::LEFT));
            }, range(0, $width - 1))));
        }
        SheetStyle::freeze($sheet, 1, self::STYLED_ROWS + 1, $width, CellHelper::getColumnLettersFromColumnIndex(min(2, $width - 1)));

        // Lembar Petunjuk dan Pilihan hanya bantuan; impor hanya membaca lembar pertama.
        $writer->addNewSheetAndMakeItCurrent()->setName('Petunjuk');
        SheetStyle::table($writer, $options, 1, 'PETUNJUK PENGISIAN DATA '.Str::upper(self::LABELS[$kind] ?? $kind).' - '.SheetStyle::SCHOOL,
            'Isi lembar Data mulai baris 2. Kolom bertanda * wajib diisi. Lembar ini dan lembar Pilihan tidak ikut dibaca.',
            ['NO', 'KOLOM', 'WAJIB', 'CARA MENGISI', 'CONTOH'],
            array_map(fn (array $column, int $index) => [$index + 1, Str::upper($column['label']), $column['required'] ? 'Ya' : 'Tidak', $column['hint'], $column['example']], $columns, array_keys($columns)),
            left: [1, 3, 4], widths: [6, 18, 9, 80, 34]);

        $writer->addNewSheetAndMakeItCurrent()->setName('Pilihan');
        $lists = array_values(array_filter(array_map(fn (array $column) => $choices[$column['key']] ?? null, $columns)));
        $labels = array_values(array_filter(array_map(fn (array $column) => isset($choices[$column['key']]) ? Str::upper($column['label']) : null, $columns)));
        $writer->addRow(SheetStyle::row($labels, $head, count($labels)));
        for ($i = 0; $i < max(array_map('count', $lists ?: [[]])); $i++) {
            $writer->addRow(SheetStyle::row(array_map(fn (array $list) => $list[$i] ?? '', $lists), SheetStyle::style($i % 2 ? 'zebra' : 'cell'), count($lists), left: range(0, count($lists) - 1)));
        }
        foreach ($labels as $index => $label) {
            $writer->getCurrentSheet()->setColumnWidth(28, $index + 1);
        }
        $writer->close();

        return $path;
    }

    /**
     * Baris tanpa isian selain nomor urut (templat sudah bernomor seperti daftar di berkas sekolah).
     *
     * @param  array<string, mixed>  $row
     */
    public static function blank(array $row): bool
    {
        return collect($row)->except('no')->every(fn ($value) => $value === null || trim((string) (is_scalar($value) ? $value : '')) === '');
    }

    /** Judul kolom dibaca tanpa membedakan huruf besar dan spasi: "Tanggal Lahir" menjadi tanggal_lahir. */
    public static function key(string $header): string
    {
        $key = Str::of($header)->replace('*', '')->squish()->lower()->replace(' ', '_')->toString();

        // Judul ala berkas sekolah ("KODE", "KELAS") sama dengan judul templat lama ("Kode Guru", "Nama Kelas").
        return ['kode' => 'kode_guru', 'kelas' => 'nama_kelas'][$key] ?? $key;
    }

    /**
     * Rapikan satu baris berkas sebelum divalidasi. Nilai yang tidak dikenali dibiarkan agar ditolak validasi.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function normalize(array $row, string $kind): array
    {
        $row = array_map(fn ($value) => is_string($value) ? trim($value) : $value, $row);
        $identifier = $kind === 'siswa' ? 'nisn' : 'nip';
        $row[$identifier] = self::identifier($row[$identifier] ?? null, $kind);

        if (array_key_exists('jenis_kelamin', $row)) {
            $row['jenis_kelamin'] = self::gender($row['jenis_kelamin']);
        }
        if ($kind === 'siswa') {
            $row['nis'] = self::identifier($row['nis'] ?? null, 'nis');
            $row['tanggal_lahir'] = self::date($row['tanggal_lahir'] ?? null);
            $row['agama'] = ($row['agama'] ?? '') === '' ? null : Str::ucfirst(Str::lower((string) $row['agama']));
        }

        return $row;
    }

    /**
     * Sel angka di Excel menghapus nol di depan dan membulatkan angka panjang (NIP 18 digit).
     * NISN selalu 10 digit sehingga bisa dipulihkan; NIP berbentuk float ditolak.
     */
    private static function identifier(mixed $value, string $kind): mixed
    {
        return match (true) {
            // Lebih dari 15 digit sudah dibulatkan oleh Excel sehingga tidak bisa dipercaya.
            (is_int($value) && strlen((string) $value) > 15) || is_float($value) => 'format-sel-harus-teks',
            is_int($value) && $kind === 'siswa' => str_pad((string) $value, 10, '0', STR_PAD_LEFT),
            is_int($value) => (string) $value,
            default => $value,
        };
    }

    /** "Laki-laki", "laki laki", "L", "pria" menjadi L; "Perempuan", "P", "wanita" menjadi P; selain itu dibiarkan agar gagal. */
    private static function gender(mixed $value): mixed
    {
        $key = Str::of((string) $value)->lower()->replaceMatches('/[^a-z]/', '')->toString();

        return match ($key) {
            'l', 'lakilaki', 'pria' => 'L',
            'p', 'perempuan', 'wanita' => 'P',
            default => $value,
        };
    }

    /** Tanggal dari sel tanggal Excel, 14/05/2009, 14-05-2009, atau 2009-05-14 menjadi Y-m-d; selain itu dibiarkan agar gagal validasi. */
    private static function date(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        // Sel tanggal tanpa format tanggal terbaca sebagai nomor seri Excel (hari sejak 30-12-1899).
        if ((is_int($value) || is_float($value)) && $value >= 1 && $value < 100000) {
            return (new \DateTimeImmutable('1899-12-30'))->modify('+'.(int) $value.' days')->format('Y-m-d');
        }
        if (! is_string($value) || $value === '') {
            return $value === '' ? null : $value;
        }
        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date !== false && $date->format($format) === $value) {
                return $date->format('Y-m-d');
            }
        }

        return $value;
    }
}
