<?php

namespace App\Support;

use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Comment\Comment;
use OpenSpout\Common\Entity\Comment\TextRun;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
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
                ['nisn', 'NISN', true, 'NISN 10 digit, tidak boleh sama. Menjadi username. Ketik dengan tanda petik di depan agar nol tidak hilang', '0071234567'],
                ['nis', 'NIS', false, 'Nomor induk sekolah, tidak boleh sama. Ketik dengan tanda petik di depan', '2024001'],
                ['jenis_kelamin', 'Jenis Kelamin', true, 'Pilih Laki-laki atau Perempuan', 'Laki-laki'],
                ['tempat_lahir', 'Tempat Lahir', false, 'Kota atau kabupaten tempat lahir', 'Masamba'],
                ['tanggal_lahir', 'Tanggal Lahir', false, 'Tanggal yang benar, hari/bulan/tahun', '14/05/2009'],
                ['agama', 'Agama', false, 'Pilih salah satu: '.implode(', ', self::RELIGIONS), 'Islam'],
                ['alamat', 'Alamat', false, 'Alamat lengkap dipisah koma, tulis "Kec." di depan kecamatan. Kartu pelajar hanya menampilkan sampai kecamatan', 'Jl. Poros Masamba, Desa Baloli, Kec. Masamba, Kab. Luwu Utara, Sulawesi Selatan'],
            ],
            // Sama dengan formulir Tambah kelas; masuk ke tahun ajaran aktif.
            'kelas' => [
                ['nama_kelas', 'Nama Kelas', true, 'Nama kelas, tidak boleh sama di satu tahun ajaran', 'X-1'],
                ['tingkat', 'Tingkat', true, 'Pilih 10, 11, atau 12', '10'],
                ['wali_kelas', 'Wali Kelas', false, 'Pilih nama guru, kosongkan bila belum ditentukan. Bila ada dua guru bernama sama, tulis NIP-nya', 'Rina Sari, S.Pd.'],
            ],
            'pegawai' => [
                ['nama', 'Nama', true, 'Nama lengkap beserta gelar', 'Siti Aminah, S.E.'],
                ['nip', 'NIP', true, 'NIP atau nomor induk, tidak boleh sama. Menjadi username. Ketik dengan tanda petik di depan', '198703152010012004'],
                ['jabatan', 'Jabatan', false, 'Jabatan di sekolah, kosongkan bila tidak ada', 'Tata usaha'],
            ],
            default => [
                ['nama', 'Nama', true, 'Nama lengkap beserta gelar', 'Drs. Muhammad Arif, M.Pd.'],
                ['nip', 'NIP', true, 'NIP atau NUPTK, tidak boleh sama. Menjadi username. Ketik dengan tanda petik di depan', '197905102005011003'],
                ['jenis_kelamin', 'Jenis Kelamin', true, 'Pilih Laki-laki atau Perempuan', 'Laki-laki'],
                ['jabatan', 'Jabatan', true, 'Contoh: Guru mata pelajaran, Wakasek kurikulum, Kepala laboratorium', 'Guru mata pelajaran'],
                ['kode_guru', 'Kode Guru', false, 'Nomor kode guru di jadwal pelajaran, kosongkan bila belum ada', '12'],
                ['wali_kelas', 'Wali Kelas', false, 'Pilih kelas yang diwalikan, kosongkan bila bukan wali kelas', 'X-1'],
            ],
        };

        return array_values(array_map(fn (array $row) => ['key' => $row[0], 'label' => $row[1], 'required' => $row[2], 'hint' => $row[3], 'example' => $row[4]], $rows));
    }

    /**
     * Tulis templat Excel ke berkas sementara: lembar Data yang diisi, Petunjuk, dan Pilihan (sumber dropdown).
     *
     * @param  array<int, string>  $openHomerooms  pilihan kolom Wali Kelas: kelas yang belum punya wali (guru) atau nama guru (kelas)
     */
    public static function writeTemplate(string $kind, array $openHomerooms): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        $columns = self::columns($kind);
        $choices = array_filter([
            'jenis_kelamin' => array_values(self::GENDERS),
            'agama' => self::RELIGIONS,
            'wali_kelas' => $openHomerooms,
            'tingkat' => ['10', '11', '12'],
        ]);
        $last = self::MAX_ROWS + 1;
        $options = new XlsxOptions;
        $options->setColumnWidth(24, ...range(1, count($columns)));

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
                    promptTitle: $column['label'], prompt: "Ketik tanda petik di depan, contoh: '{$column['example']}",
                    errorTitle: $column['label'], error: "Nomor harus diketik sebagai teks. Ketik tanda petik di depan, contoh: '{$column['example']}",
                ));
            } elseif ($column['key'] === 'tanggal_lahir') {
                $options->addValidation($index, 2, $index, $last, new DateValidationRule(ValidationOperator::Between, new \DateTimeImmutable('1940-01-01'), new \DateTimeImmutable('today')), $display);
            }
        }

        $writer = new XlsxWriter($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Data');
        $writer->addRow(new Row(array_map(fn (array $column) => Cell::fromValue($column['label'])
            ->withStyle((new Style)->withFontBold(true))
            ->withComment(new Comment(width: '180pt', height: '60pt', textRuns: [new TextRun($column['hint'].'. Contoh: '.$column['example'])])), $columns)));
        // Lembar Petunjuk dan Pilihan hanya bantuan; impor hanya membaca lembar pertama.
        $writer->addNewSheetAndMakeItCurrent()->setName('Petunjuk');
        $writer->addRow(Row::fromValuesWithStyle(['Kolom', 'Wajib', 'Isi', 'Contoh'], (new Style)->withFontBold(true)));
        foreach ($columns as $column) {
            $writer->addRow(Row::fromValues([$column['label'], $column['required'] ? 'Ya' : 'Tidak', $column['hint'], $column['example']], detectFormulas: false));
        }
        $writer->addNewSheetAndMakeItCurrent()->setName('Pilihan');
        $lists = array_values(array_filter(array_map(fn (array $column) => $choices[$column['key']] ?? null, $columns)));
        $labels = array_values(array_filter(array_map(fn (array $column) => isset($choices[$column['key']]) ? $column['label'] : null, $columns)));
        $writer->addRow(Row::fromValuesWithStyle($labels, (new Style)->withFontBold(true)));
        for ($i = 0; $i < max(array_map('count', $lists ?: [[]])); $i++) {
            $writer->addRow(Row::fromValues(array_map(fn (array $list) => $list[$i] ?? '', $lists), detectFormulas: false));
        }
        $writer->close();

        return $path;
    }

    /** Judul kolom dibaca tanpa membedakan huruf besar dan spasi: "Tanggal Lahir" menjadi tanggal_lahir. */
    public static function key(string $header): string
    {
        return Str::of($header)->trim()->lower()->replace(' ', '_')->toString();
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
