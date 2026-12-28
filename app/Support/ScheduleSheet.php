<?php

namespace App\Support;

use App\Models\SchoolClass;
use App\Models\Teacher;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Berkas jadwal pelajaran (PA-11) dengan bentuk yang sama seperti jadwal sekolah: satu lembar per hari, baris jam ke,
 * kolom nama kelas, isi sel kode guru. Lembar "Pembagian tugas" memberi mata pelajaran tiap guru per tingkat; bila
 * satu guru mengajar lebih dari satu mapel di satu tingkat (ditulis "PRAKARYA;EKONOMI"), mapelnya digabung.
 */
class ScheduleSheet
{
    public const DAYS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu'];

    public const ASSIGNMENTS = 'Pembagian tugas';

    public const TIMES = 'Jam pelajaran';

    private const FRIDAY = 5;

    public const PERIODS = 13;

    private const GRADES = [10 => 'X', 11 => 'XI', 12 => 'XII'];

    /**
     * @param  array<int, string>  $classes  nama kelas (kolom tiap lembar hari)
     * @param  array<int, array{code: int, name: string, subjects?: array<int, string>}>  $teachers  baris pembagian tugas
     * @param  array<int, array<int, array<string, int>>>  $grid  isi sel: [hari][jam][kelas] => kode guru
     * @param  array<int, array{0: string, 1: string, 2?: string, 3?: string, 4?: string}>  $times  [jam] => [mulai, selesai, mulai Jumat, selesai Jumat, keterangan]
     */
    public static function write(string $path, array $classes, array $teachers, array $grid = [], ?string $title = null, array $times = []): void
    {
        $bold = (new Style)->withFontBold(true);
        $writer = new Writer(new Options);
        $writer->openToFile($path);

        $sheet = $writer->getCurrentSheet()->setName(self::ASSIGNMENTS);
        $sheet->setColumnWidth(7, 1);
        $sheet->setColumnWidth(34, 2);
        $sheet->setColumnWidth(30, 3, 4, 5);
        $writer->addRow(new Row(array_map(fn (string $label) => Cell::fromValue($label, $bold), ['Kode', 'Nama', 'Mapel X', 'Mapel XI', 'Mapel XII'])));
        foreach ($teachers as $teacher) {
            $writer->addRow(Row::fromValues([$teacher['code'], $teacher['name'],
                ...array_map(fn (int $grade) => $teacher['subjects'][$grade] ?? '', array_keys(self::GRADES))], detectFormulas: false));
        }

        // Jam pelajaran Senin sampai Kamis (juga Sabtu) dan Jumat, seperti tabel jam masuk sekolah.
        $sheet = $writer->addNewSheetAndMakeItCurrent()->setName(self::TIMES);
        $sheet->setColumnWidth(8, 1);
        $sheet->setColumnWidthForRange(13, 2, 5);
        $sheet->setColumnWidth(16, 6);
        $writer->addRow(new Row(array_map(fn (string $label) => Cell::fromValue($label, $bold), ['Jam ke', 'Mulai', 'Selesai', 'Mulai Jumat', 'Selesai Jumat', 'Keterangan'])));
        for ($period = 1; $period <= self::PERIODS; $period++) {
            $time = $times[$period] ?? [];
            $writer->addRow(Row::fromValues([$period, $time[0] ?? '', $time[1] ?? '', $time[2] ?? '', $time[3] ?? '', $time[4] ?? ''], detectFormulas: false));
        }

        foreach (self::DAYS as $day => $label) {
            $sheet = $writer->addNewSheetAndMakeItCurrent()->setName($label);
            $sheet->setColumnWidth(8, 1);
            $sheet->setColumnWidthForRange(7, 2, count($classes) + 1);
            if ($title) {
                $writer->addRow(new Row([Cell::fromValue($title.' - '.Str::upper($label), $bold)]));
            }
            $writer->addRow(new Row(array_map(fn (string $value) => Cell::fromValue($value, $bold), ['Jam ke', ...$classes])));
            for ($period = 1; $period <= self::PERIODS; $period++) {
                $writer->addRow(Row::fromValues([$period, ...array_map(fn (string $class) => $grid[$day][$period][$class] ?? '', $classes)]));
            }
        }

        $writer->addNewSheetAndMakeItCurrent()->setName('Petunjuk')->setColumnWidth(110, 1);
        foreach ([
            'Lembar Pembagian tugas: kode dan nama guru, lalu mata pelajaran di kelas X, XI, dan XII.',
            'Bila dalam satu tingkat mengajar lebih dari satu mapel, pisahkan dengan tanda ; (contoh: PRAKARYA;EKONOMI).',
            'Lembar Senin sampai Sabtu: isi sel dengan kode guru pada jam ke dan kelas yang diajar. Jam istirahat dibiarkan kosong.',
            'Nama kolom kelas harus sama dengan nama kelas di aplikasi (contoh: X-1, XI-2).',
            'Jadwal kelas yang ada di berkas diganti seluruhnya oleh isi berkas. Kelas yang tidak ada di berkas tidak berubah.',
            'Lembar Jam pelajaran: jam mulai dan selesai tiap jam ke, ditulis 07.15 atau 07:15. Kolom Jumat dikosongkan bila sama dengan Senin sampai Kamis; Sabtu memakai jam Senin sampai Kamis.',
            'Jam yang waktunya dikosongkan tetap tersimpan dan tampil sebagai "Jam ke-n".',
        ] as $line) {
            $writer->addRow(Row::fromValues([$line], detectFormulas: false));
        }
        $writer->close();
    }

    /** Templat untuk tahun ajaran aktif: kelas aktif dan guru yang sudah punya kode. */
    public static function template(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        $teachers = Teacher::whereNotNull('code')->with('user:id,name')->orderBy('code')->get()
            ->map(fn (Teacher $teacher) => ['code' => (int) $teacher->code, 'name' => $teacher->user->name ?? ''])->values()->all();
        self::write($path, self::classNames(), $teachers);

        return $path;
    }

    /** @return array<int, string> */
    public static function classNames(): array
    {
        return SchoolClass::inActiveYear()->orderBy('grade')->orderBy('name')->pluck('name')->all();
    }

    /**
     * Baca berkas: pembagian tugas per kode dan isi sel per hari. Galat format dikumpulkan, bukan dilempar.
     *
     * @return array{assignments: array<int, array{name: string, subjects: array<int, string>}>, cells: list<array{day: int, period: int, class: string, code: int, at: string}>, classes: list<string>, times: array<int, array{regular: array{string, string}|null, friday: array{string, string}|null}>, errors: list<string>}
     */
    public static function read(string $path): array
    {
        $assignments = [];
        $times = [];
        $cells = [];
        $classes = [];
        $errors = [];
        $days = array_flip(array_map(Str::lower(...), self::DAYS));

        $reader = new Reader;
        $reader->open($path);
        foreach ($reader->getSheetIterator() as $sheet) {
            $name = Str::of($sheet->getName())->squish()->lower()->toString();
            $rows = [];
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_map(self::text(...), $row->toArray());
            }

            if ($name === Str::lower(self::TIMES)) {
                foreach (array_slice($rows, 1) as $row) {
                    $period = $row[0] ?? '';
                    if (! is_numeric($period)) {
                        continue;
                    }
                    $regular = self::timeRange($row[1] ?? '', $row[2] ?? '', "Jam pelajaran jam ke-{$period}", $errors);
                    $friday = self::timeRange($row[3] ?? '', $row[4] ?? '', "Jam pelajaran jam ke-{$period} hari Jumat", $errors);
                    $times[(int) $period] = ['regular' => $regular, 'friday' => $friday ?? $regular];
                }

                continue;
            }

            if ($name === Str::lower(self::ASSIGNMENTS)) {
                $header = array_map(fn (string $value) => Str::of($value)->lower()->replaceMatches('/[^a-z]+/', ' ')->trim()->toString(), $rows[0] ?? []);
                $column = array_flip($header);
                foreach (array_slice($rows, 1) as $index => $row) {
                    $code = $row[$column['kode'] ?? 0] ?? '';
                    if ($code === '') {
                        continue;
                    }
                    if (! is_numeric($code) || (int) $code < 1) {
                        $errors[] = 'Pembagian tugas baris '.($index + 2).': kode harus angka.';

                        continue;
                    }
                    $subjects = [];
                    foreach (self::GRADES as $grade => $roman) {
                        $subjects[$grade] = $row[$column['mapel '.Str::lower($roman)] ?? -1] ?? '';
                    }
                    $assignments[(int) $code] = ['name' => $row[$column['nama'] ?? 1] ?? '', 'subjects' => $subjects];
                }

                continue;
            }

            $day = $days[$name] ?? null;
            if ($day === null) {
                continue;
            }
            // Baris judul di atas tabel boleh ada; tabel dimulai dari baris yang sel pertamanya "Jam ke".
            $start = collect($rows)->search(fn (array $row) => Str::lower($row[0] ?? '') === 'jam ke');
            if ($start === false) {
                $errors[] = "Lembar {$sheet->getName()}: baris judul \"Jam ke\" tidak ditemukan.";

                continue;
            }
            $header = array_map(Str::upper(...), array_slice($rows[$start], 1));
            $classes = array_values(array_unique([...$classes, ...array_filter($header)]));
            foreach (array_slice($rows, $start + 1) as $row) {
                $period = $row[0] ?? '';
                if ($period === '') {
                    continue;
                }
                if (! is_numeric($period) || (int) $period < 1 || (int) $period > 15) {
                    $errors[] = self::DAYS[$day].": jam ke \"{$period}\" harus angka 1 sampai 15.";

                    continue;
                }
                foreach ($header as $index => $class) {
                    $value = $row[$index + 1] ?? '';
                    if ($class === '' || $value === '') {
                        continue;
                    }
                    $at = self::DAYS[$day].' jam ke-'.(int) $period." kelas {$class}";
                    // Sel boleh berisi kode saja ("28") atau kode dengan singkatan mapel ("28 EKO").
                    if (! preg_match('/^(\d{1,3})(?:\D.*)?$/', $value, $match)) {
                        $errors[] = "{$at}: \"{$value}\" bukan kode guru.";

                        continue;
                    }
                    $cells[] = ['day' => $day, 'period' => (int) $period, 'class' => $class, 'code' => (int) $match[1], 'at' => $at];
                }
            }
        }
        $reader->close();

        return compact('assignments', 'cells', 'classes', 'times', 'errors');
    }

    /**
     * Waktu mulai dan selesai satu jam pelajaran untuk hari itu, atau null bila dikosongkan.
     *
     * @param  array<int, array{regular: array{string, string}|null, friday: array{string, string}|null}>  $times
     * @return array{string, string}|null
     */
    public static function timesFor(array $times, int $day, int $period): ?array
    {
        return $times[$period][$day === self::FRIDAY ? 'friday' : 'regular'] ?? null;
    }

    /**
     * "07.15" dan "08.00" menjadi ["07:15:00", "08:00:00"]; kosong keduanya berarti belum diisi.
     *
     * @param  list<string>  $errors
     * @return array{string, string}|null
     */
    private static function timeRange(string $start, string $end, string $at, array &$errors): ?array
    {
        if ($start === '' && $end === '') {
            return null;
        }
        $parse = fn (string $value) => preg_match('/^([01]?\d|2[0-3])[.:]([0-5]\d)$/', $value, $match) ? sprintf('%02d:%s:00', $match[1], $match[2]) : null;
        [$from, $to] = [$parse($start), $parse($end)];
        if ($from === null || $to === null || $from >= $to) {
            $errors[] = "{$at}: isi jam mulai dan selesai seperti 07.15 dan 08.00, jam selesai setelah jam mulai.";

            return null;
        }

        return [$from, $to];
    }

    /** Isi sel sebagai teks: angka 28 atau 28.0 menjadi "28"; tanggal dan isi lain dianggap kosong. */
    private static function text(mixed $value): string
    {
        return match (true) {
            is_string($value) => Str::squish($value),
            is_int($value) => (string) $value,
            is_float($value) && $value == floor($value) => (string) (int) $value,
            // Sel berformat jam di Excel: pecahan hari (0,3125 = 07.30) atau objek waktu.
            is_float($value) && $value > 0 && $value < 1 => sprintf('%02d:%02d', intdiv((int) round($value * 1440), 60), (int) round($value * 1440) % 60),
            // Jam yang diketik sebagai angka (10.30) terbaca 10.3, jadi dua angka desimal dipertahankan.
            is_float($value) => sprintf('%.2f', $value),
            $value instanceof \DateTimeInterface => $value->format('H:i'),
            $value instanceof \DateInterval => sprintf('%02d:%02d', $value->h, $value->i),
            default => '',
        };
    }

    /** "Prakarya;Ekonomi" menjadi "Prakarya / Ekonomi": satu label untuk guru yang mengajar dua mapel di satu tingkat. */
    public static function subjectName(string $value): string
    {
        return collect(preg_split('/\s*[;,]\s*/', Str::squish($value)) ?: [])->filter()->implode(' / ');
    }

    /** Nama guru tanpa gelar dan tanda baca, untuk mencocokkan pembagian tugas dengan data guru. */
    public static function personKey(string $name): string
    {
        return Str::of(Str::before($name, ','))->lower()->ascii()->replaceMatches('/[^a-z ]+/', ' ')
            ->replaceMatches('/^(dra?s?|ir|hj?)\s+/', '')->squish()->toString();
    }
}
