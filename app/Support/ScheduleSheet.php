<?php

namespace App\Support;

use App\Models\AcademicYear;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Teacher;
use Carbon\CarbonInterface;
use DateInterval;
use DateTimeInterface;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Options as ReaderOptions;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Berkas jadwal pelajaran (PA-11) dalam format baku sekolah, yaitu berkas Excel penyusun jadwal Waka Kurikulum:
 * - DESIGN: kode, nama, mapel di kelas X/XI/XII ("PRAKARYA;EKONOMI" bila lebih dari satu), jam per kelas, wali kelas;
 * - SUSUN: tiap hari satu blok "JAM KE", kolom nama kelas, isi sel kode guru;
 * - JAM MASUK: jam ke, mulai, selesai untuk Senin s/d Kamis dan Jumat.
 * Sheet dikenali dari isinya (judul kolom), bukan nama atau posisi sel, jadi sheet lain di berkas Waka diabaikan.
 */
class ScheduleSheet
{
    public const DAYS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu'];

    public const PERIODS = 13;

    public const GRADES = [10 => 'X', 11 => 'XI', 12 => 'XII'];

    private const FRIDAY = 5;

    /** Berkas Waka terakhir yang diimpor (disk local), dipakai lagi untuk jam masuk dan cetakan rekap R-HD. */
    public const STORED = 'school/jadwal-waka.xlsx';

    /** Berkas Waka terakhir yang memuat sheet R-HD: cetakan unduhan rekap kehadiran guru dalam KBM. */
    public const RECAP = 'school/rekap-kbm-waka.xlsx';

    public const RECAP_SHEET = 'R-HD';

    /** Cetakan R-HD jadwal sebelumnya, dengan hari terakhir berlakunya di nama berkas. */
    private const OLD_RECAP = 'school/rekap-kbm-waka-sampai-';

    /** Kolom kelas per tingkat seperti berkas Waka: X di G sampai U, XI di V sampai AJ, XII di AK sampai AY. */
    private const SLOTS = 15;

    private const DESIGN_FIRST = 6;

    /** Kolom SUSUN: blok kiri mulai B, blok kanan mulai AV; tiap blok 15 kolom per tingkat. */
    private const SUSUN_LEFT = 1;

    private const SUSUN_RIGHT = 47;

    /**
     * @return array{teachers: array<int, array{name: string, subjects: array<int, string>, homeroom: string, row: int}>, classes: array<string, int>, gridClasses: list<string>, cells: list<array{day: int, period: int, class: string, code: int, at: string}>, times: array<int, array<int, array{0: string, 1: string, 2?: string}|null>>, errors: list<string>}
     */
    public static function read(string $path): array
    {
        $teachers = [];
        $classes = [];
        $gridClasses = [];
        $cells = [];
        $times = [];
        $errors = [];
        $found = ['design' => false, 'susun' => false];

        $reader = new Reader(new ReaderOptions(SHOULD_PRESERVE_EMPTY_ROWS: true));
        $reader->open($path);
        foreach ($reader->getSheetIterator() as $sheet) {
            $rows = [];
            $kind = null;
            foreach ($sheet->getRowIterator() as $number => $row) {
                $rows[$number] = array_map(self::text(...), array_map(
                    fn (Cell $cell) => $cell instanceof FormulaCell ? $cell->getComputedValue() : $cell->getValue(), $row->cells));
                if ($number <= 6 && $kind === null) {
                    $kind = self::kind($rows[$number]);
                }
                if ($number === 6 && $kind === null) {
                    break; // bukan sheet yang dibutuhkan (rekap, blanko, kalender, ...)
                }
            }

            if ($kind === 'design' && ! $found['design']) {
                $found['design'] = true;
                [$teachers, $classes] = self::readDesign($rows, $errors);
            } elseif ($kind === 'susun' && ! $found['susun']) {
                $found['susun'] = true;
                [$gridClasses, $cells] = self::readSusun($rows, $errors);
            } elseif ($kind === 'times' && $times === []) {
                $times = self::readTimes($rows, $errors);
            }
        }
        $reader->close();

        if (! $found['design']) {
            $errors[] = 'Sheet DESIGN (pembagian tugas dengan kolom KODE dan NAMA) tidak ditemukan.';
        }
        if (! $found['susun']) {
            $errors[] = 'Sheet SUSUN (jadwal dengan kolom JAM KE) tidak ditemukan.';
        }

        return compact('teachers', 'classes', 'gridClasses', 'cells', 'times', 'errors');
    }

    /** @param  array<int, string>  $row */
    private static function kind(array $row): ?string
    {
        $upper = array_map(Str::upper(...), $row);

        return match (true) {
            ($upper[1] ?? '') === 'KODE' && str_starts_with($upper[2] ?? '', 'NAMA') => 'design',
            ($upper[0] ?? '') === 'JAM KE' && array_intersect($upper, self::dayNames()) !== [] => 'susun',
            collect($row)->contains(fn (string $value) => self::timeTableDays($value) !== []) => 'times',
            default => null,
        };
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     * @param  list<string>  $errors
     * @return array{array<int, array{name: string, subjects: array<int, string>, homeroom: string, row: int}>, array<string, int>}
     */
    private static function readDesign(array $rows, array &$errors): array
    {
        $header = (int) collect($rows)->search(fn (array $row) => Str::upper($row[1] ?? '') === 'KODE');
        [$prefixes, $numbers, $grades] = [$rows[$header + 1] ?? [], $rows[$header + 2] ?? [], $rows[$header + 3] ?? []];
        $gradeOf = array_flip(array_map(fn (string $roman) => $roman.'-', self::GRADES));

        $subjectColumn = [];
        $classColumn = [];
        foreach ($grades as $column => $value) {
            if ($column < self::DESIGN_FIRST && isset($gradeOf[Str::upper($value)])) {
                $subjectColumn[$gradeOf[Str::upper($value)]] = $column;
            }
        }
        foreach ($prefixes as $column => $value) {
            $grade = $gradeOf[Str::upper($value)] ?? null;
            $label = $numbers[$column] ?? '';
            if ($column >= self::DESIGN_FIRST && $grade && $label !== '') {
                $classColumn[$column] = [is_numeric($label) ? Str::upper($value).$label : Str::upper($label), $grade];
            }
        }
        $homeroomColumn = array_search('WALI KELAS', array_map(Str::upper(...), $prefixes), true);
        if ($subjectColumn === [] || $classColumn === []) {
            $errors[] = 'Sheet DESIGN: baris judul kelas (X-, XI-, XII-) tidak ditemukan di bawah baris KODE.';

            return [[], []];
        }

        $teachers = [];
        $classes = [];
        foreach ($rows as $number => $row) {
            $code = $row[1] ?? '';
            $name = $row[2] ?? '';
            if ($number <= $header + 3 || $code === '' || $name === '') {
                continue;
            }
            if (! ctype_digit($code)) {
                $errors[] = "Sheet DESIGN baris {$number}: kode guru {$code} harus angka.";

                continue;
            }
            $homeroom = $homeroomColumn === false ? '' : Str::upper($row[$homeroomColumn] ?? '');
            $teachers[(int) $code] = [
                'name' => $name,
                'subjects' => array_map(fn (int $column) => $row[$column] ?? '', $subjectColumn),
                'homeroom' => $homeroom,
                'row' => $number, // baris di DESIGN; rekap R-HD memakai baris yang sama + 1
            ];
            foreach ($classColumn as $column => [$class, $grade]) {
                if ((float) ($row[$column] ?? 0) > 0 || $homeroom === $class) {
                    $classes[$class] = $grade;
                }
            }
        }

        return [$teachers, $classes];
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     * @param  list<string>  $errors
     * @return array{list<string>, list<array{day: int, period: int, class: string, code: int, at: string}>}
     */
    private static function readSusun(array $rows, array &$errors): array
    {
        $days = [...array_flip(array_map(Str::upper(...), self::DAYS)), "JUM'AT" => self::FRIDAY];
        $classes = [];
        $cells = [];
        foreach ($rows as $number => $row) {
            if (Str::upper($row[0] ?? '') !== 'JAM KE') {
                continue;
            }
            $starts = array_keys(array_filter($row, fn (string $value) => isset($days[Str::upper($value)])));
            foreach ($starts as $index => $start) {
                $day = $days[Str::upper($row[$start])];
                $end = $starts[$index + 1] ?? PHP_INT_MAX;
                // Hanya judul berbentuk nama kelas (X-1, XI IPA 1); kolom bantu dan catatan di kanan diabaikan.
                $header = array_filter($rows[$number + 1] ?? [], fn (string $value, int $column) => $column >= $start && $column < $end
                    && preg_match('/^(XII|XI|X)[\s-]/i', $value), ARRAY_FILTER_USE_BOTH);
                $header = array_map(Str::upper(...), $header);
                $classes = [...$classes, ...array_values($header)];

                for ($line = $number + 2; ctype_digit($rows[$line][0] ?? ''); $line++) {
                    $period = (int) $rows[$line][0];
                    foreach ($header as $column => $class) {
                        $value = $rows[$line][$column] ?? '';
                        if ($value === '' || $value === '0') {
                            continue;
                        }
                        $at = self::DAYS[$day]." jam ke-{$period} kelas {$class}";
                        // Sel berisi kode saja ("28") atau kode dengan singkatan mapel ("28 EKO").
                        if (! preg_match('/^(\d{1,3})(?:\D.*)?$/', $value, $match)) {
                            $errors[] = "{$at}: \"{$value}\" bukan kode guru.";

                            continue;
                        }
                        $cells[] = ['day' => $day, 'period' => $period, 'class' => $class, 'code' => (int) $match[1], 'at' => $at];
                    }
                }
            }
        }

        return [array_values(array_unique($classes)), $cells];
    }

    /**
     * Tabel jam masuk. Berkas Waka memakai dua tabel (SENIN S/D KAMIS dan JUM'AT); jadwal bel sekolah memisahkan Senin
     * karena upacara, jadi tabel SENIN, SELASA S/D KAMIS, JUM'AT, dan SABTU juga dikenali.
     *
     * @param  array<int, array<int, string>>  $rows
     * @param  list<string>  $errors
     * @return array<int, array<int, array{0: string, 1: string, 2?: string}|null>> [hari][jam ke] => [mulai, selesai, keterangan]
     */
    private static function readTimes(array $rows, array &$errors): array
    {
        $times = [];
        foreach ($rows as $number => $row) {
            $tables = array_filter(array_map(fn (string $value) => self::timeTableDays($value), $row));
            if ($tables === []) {
                continue;
            }
            foreach ($tables as $column => $days) {
                $label = Str::title(Str::lower(Str::after(Str::upper($row[$column]), 'JAM MASUK ')));
                $started = false;
                foreach (array_slice($rows, $number, null, true) as $cells) {
                    $period = $cells[$column] ?? '';
                    if (! ctype_digit($period)) {
                        if ($started) {
                            break; // berkas Waka memuat tabel yang sama dua kali; yang pertama dipakai
                        }

                        continue;
                    }
                    $started = true;
                    $range = self::timeRange($cells[$column + 1] ?? '', $cells[$column + 2] ?? '', "Jam masuk {$label} jam ke-{$period}", $errors);
                    if ($range && ($cells[$column + 3] ?? '') !== '') {
                        $range[] = $cells[$column + 3]; // keterangan (Istirahat 1, Sholat Dhuha, …)
                    }
                    foreach ($days as $day) {
                        $times[$day][(int) $period] = $range;
                    }
                }
            }

            break;
        }

        return $times;
    }

    /** @return list<int> hari yang dicakup judul tabel jam masuk, kosong bila bukan judul tabel jam masuk */
    private static function timeTableDays(string $value): array
    {
        $label = Str::upper(Str::squish($value));

        return match (true) {
            ! str_starts_with($label, 'JAM MASUK ') => [],
            str_contains($label, 'SENIN S/D KAMIS'), str_contains($label, 'SENIN - KAMIS') => [1, 2, 3, 4],
            str_contains($label, 'SELASA') => [2, 3, 4],
            str_contains($label, 'SENIN') => [1],
            str_contains($label, 'JUM') => [self::FRIDAY],
            str_contains($label, 'SABTU') => [6],
            default => [],
        };
    }

    /**
     * Waktu mulai dan selesai satu jam pelajaran untuk hari itu, atau null bila dikosongkan. Hari tanpa tabel sendiri
     * (Sabtu, atau Jumat di berkas lama yang kosong) memakai jam hari Kamis.
     *
     * @param  array<int, array<int, array{0: string, 1: string, 2?: string}|null>>  $times
     * @return array{string, string}|null
     */
    public static function timesFor(array $times, int $day, int $period): ?array
    {
        $time = $times[$day][$period] ?? $times[4][$period] ?? null;

        return $time ? [$time[0], $time[1]] : null;
    }

    /**
     * Mapel guru untuk satu tingkat, dirapikan: "PEND. AGAMA ISLAM" menjadi "Pendidikan Agama Islam", dan
     * "PRAKARYA;EKONOMI" (lebih dari satu mapel di satu tingkat) menjadi satu label "Prakarya / Ekonomi".
     */
    public static function subjectName(string $value): string
    {
        $words = ['BHS' => 'BAHASA', 'MAT' => 'MATEMATIKA', 'PEND' => 'PENDIDIKAN', 'ING' => 'INGGRIS', 'INDO' => 'INDONESIA'];

        return collect(preg_split('/\s*[;,]\s*/', Str::squish(str_replace('"', '', $value))) ?: [])->filter()
            ->map(fn (string $part) => collect(preg_split('/[\s.]+/', Str::upper($part), -1, PREG_SPLIT_NO_EMPTY) ?: [])
                ->map(fn (string $word) => $words[$word] ?? $word)->implode(' '))
            ->map(fn (string $part) => $part === 'SENI' ? 'SENI BUDAYA' : $part)
            ->map(fn (string $part) => collect(explode(' ', $part))
                ->map(fn (string $word) => strlen($word) <= 3 && ! in_array($word, ['DAN'], true) ? $word : Str::ucfirst(Str::lower($word)))->implode(' '))
            ->unique()->implode(' / ');
    }

    /** Nama guru tanpa gelar dan tanda baca, untuk mencocokkan berkas Waka dengan data guru. */
    public static function personKey(string $name): string
    {
        return Str::of(Str::before($name, ','))->lower()->ascii()->replaceMatches('/[^a-z ]+/', ' ')
            ->replaceMatches('/^(dra?s?|ir|hj?)\s+/', '')->squish()->toString();
    }

    /**
     * Unduhan jadwal tahun ajaran aktif dalam format Waka: berkas yang sama dipakai sebagai templat dan sebagai
     * salinan jadwal yang sedang berlaku, jadi admin cukup mengubah lalu mengunggah ulang.
     */
    public static function export(): string
    {
        $classes = SchoolClass::inActiveYear()->orderBy('grade')->orderBy('name')->get(['id', 'name', 'grade', 'homeroom_teacher_id']);
        $schedules = Schedule::inActiveYear()->with('subject:id,name')->get();
        $teachers = Teacher::with('user:id,name')->get()->sortBy(fn (Teacher $teacher) => [$teacher->code === null, $teacher->code, $teacher->user->name ?? '']);
        $classById = $classes->keyBy('id');

        $rows = $teachers->map(function (Teacher $teacher) use ($schedules, $classById, $classes) {
            $own = $schedules->where('teacher_id', $teacher->id);

            return [
                'code' => $teacher->code,
                'name' => $teacher->user->name ?? '',
                'subjects' => collect(self::GRADES)->map(fn (string $roman, int $grade) => $own
                    ->filter(fn (Schedule $schedule) => $classById->get($schedule->school_class_id)?->grade === $grade)
                    ->flatMap(fn (Schedule $schedule) => explode(' / ', $schedule->subject->name ?? ''))->unique()->implode(';'))->all(),
                'hours' => $own->countBy(fn (Schedule $schedule) => $classById->get($schedule->school_class_id)->name ?? '')->all(),
                'homeroom' => $classes->firstWhere('homeroom_teacher_id', $teacher->id)->name ?? '',
            ];
        })->values()->all();

        $codes = $teachers->pluck('code', 'id');
        $grid = [];
        $times = [];
        foreach ($schedules as $schedule) {
            $class = $classById->get($schedule->school_class_id);
            if ($class && $codes[$schedule->teacher_id]) {
                $grid[$schedule->day][$schedule->period][$class->name] = $codes[$schedule->teacher_id];
            }
            $table = [1 => 1, 2 => 2, 3 => 2, 4 => 2, 5 => self::FRIDAY][$schedule->day] ?? null;
            if ($table && $schedule->starts_at && $schedule->ends_at) {
                $times[$table][$schedule->period] ??= [str_replace(':', '.', substr($schedule->starts_at, 0, 5)), str_replace(':', '.', substr($schedule->ends_at, 0, 5))];
            }
        }

        // Jam yang tidak terpakai pelajaran (upacara, istirahat) dan keterangannya hanya ada di berkas Waka terakhir.
        if (Storage::disk('local')->exists(self::STORED)) {
            $dots = fn (string $time) => str_replace(':', '.', substr($time, 0, 5));
            foreach ([1, 2, self::FRIDAY] as $table) {
                foreach (self::read(Storage::disk('local')->path(self::STORED))['times'][$table] ?? [] as $period => $time) {
                    if ($time) {
                        $own = $times[$table][$period] ?? null; // jam yang diubah lewat panel tetap menang
                        $times[$table][$period] = [$own[0] ?? $dots($time[0]), $own[1] ?? $dots($time[1]), $time[2] ?? ''];
                    }
                }
            }
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'xlsx');
        self::write($path, [
            'year' => AcademicYear::active()->name ?? '',
            'classes' => $classes->groupBy('grade')->map(fn ($group) => $group->pluck('name')->all())->all(),
            'teachers' => $rows,
            'grid' => $grid,
            'times' => $times,
        ]);

        return $path;
    }

    /**
     * Tulis berkas dalam format Waka, dirapikan: judul, warna kepala tabel, garis, dan baris beku.
     *
     * @param  array{year?: string, classes: array<int, array<int, string>>, teachers: array<int, array{code: int|null, name: string, subjects?: array<int, string>, hours?: array<string, int>, homeroom?: string}>, grid?: array<int, array<int, array<string, int|string>>>, times?: array<int, array<int, array<int, string>>>}  $data  times: [1 Senin, 2 Selasa s/d Kamis, 5 Jumat][jam ke] => [mulai, selesai, keterangan]
     */
    public static function write(string $path, array $data): void
    {
        $title = 'JADWAL PELAJARAN SMA NEGERI 6 LUWU UTARA'.(($data['year'] ?? '') !== '' ? ' TAHUN PELAJARAN '.$data['year'] : '');
        $options = new Options;
        $writer = new Writer($options);
        $writer->openToFile($path);
        $slots = self::slots($data['classes']);

        // DESIGN: A no, B kode, C nama, D-F mapel X/XI/XII, G-AY jam per kelas, AZ jumlah, BC wali kelas.
        $sheet = $writer->getCurrentSheet()->setName('DESIGN');
        $sheet->setSheetView((new SheetView)->withFreezeRow(6)->withFreezeColumn('D'));
        $sheet->setColumnWidth(5, 1);
        $sheet->setColumnWidth(7, 2);
        $sheet->setColumnWidth(34, 3);
        $sheet->setColumnWidthForRange(22, 4, 6);
        $sheet->setColumnWidth(8, 52);
        $sheet->setColumnWidth(12, 55);
        // Kolom kelas yang belum dipakai dibuat sempit, seperti kolom tersembunyi di berkas Waka.
        foreach (self::GRADES as $grade => $roman) {
            for ($slot = 1; $slot <= self::SLOTS; $slot++) {
                $sheet->setColumnWidth(isset($slots[$grade][$slot]) ? 6 : 1.5, self::designColumn($grade, $slot) + 1);
            }
        }
        $last = self::DESIGN_FIRST + 3 * self::SLOTS; // AZ
        $wali = $last + 3; // BC
        $writer->addRow(SheetStyle::row([1 => $title], SheetStyle::style('title'), $last + 4));
        $options->mergeCells(1, 1, $wali, 1);
        $head = SheetStyle::style('head');
        $writer->addRow(SheetStyle::row([1 => 'KODE', 2 => 'NAMA', 3 => 'Mata Pelajaran di kelas (lebih dari 1 mapel di satu tingkat dipisah ;)',
            self::DESIGN_FIRST => 'KELAS / JUMLAH JAM PELAJARAN PER KELAS', $last => 'JUMLAH'], $head, $wali + 1));
        $options->mergeCells(3, 2, 5, 2);
        $options->mergeCells(self::DESIGN_FIRST, 2, $last - 1, 2);
        $prefix = [$wali => 'WALI KELAS'];
        $number = [];
        $totals = [3 => 'X-', 4 => 'XI-', 5 => 'XII-'];
        foreach (self::GRADES as $grade => $roman) {
            for ($slot = 1; $slot <= self::SLOTS; $slot++) {
                $column = self::designColumn($grade, $slot);
                $prefix[$column] = $roman.'-';
                $name = $slots[$grade][$slot] ?? null;
                // Slot tanpa kelas dibiarkan tanpa nomor seperti berkas Waka; isi nomornya untuk menambah kelas.
                $number[$column] = $name === null ? '' : (preg_match("/^{$roman}-(\\d+)$/", $name, $match) ? (int) $match[1] : $name);
                $range = self::letter($column).'6:'.self::letter($column).'200';
                $totals[$column] = "=IF(SUM({$range})=0,\"\",SUM({$range}))";
            }
        }
        $sub = SheetStyle::style('sub');
        $writer->addRow(SheetStyle::row($prefix + [$last => 'JAM'], $sub, $wali + 1));
        $writer->addRow(SheetStyle::row($number, $sub, $wali + 1));
        $writer->addRow(SheetStyle::row($totals + [$last => '=SUM(AZ6:AZ200)'], SheetStyle::style('total'), $wali + 1, formulas: range(self::DESIGN_FIRST, $last)));

        foreach (array_values($data['teachers']) as $index => $teacher) {
            $values = [$index + 1, $teacher['code'] ?? '', $teacher['name']];
            foreach (array_keys(self::GRADES) as $offset => $grade) {
                $values[3 + $offset] = $teacher['subjects'][$grade] ?? '';
            }
            foreach ($teacher['hours'] ?? [] as $class => $hours) {
                if ($column = self::slotColumn($slots, $class)) {
                    $values[$column] = $hours;
                }
            }
            $line = $index + 6;
            $values[$last] = '=SUM(G'.$line.':AY'.$line.')';
            $values[$wali] = $teacher['homeroom'] ?? '';
            $writer->addRow(SheetStyle::row($values, SheetStyle::style($index % 2 ? 'zebra' : 'cell'), $wali + 1, left: [2, 3, 4, 5], formulas: [$last]));
        }

        // SUSUN: tiap baris blok dua hari (kiri dan kanan), seperti berkas Waka.
        $sheet = $writer->addNewSheetAndMakeItCurrent()->setName('SUSUN');
        $sheet->setSheetView((new SheetView)->withFreezeColumn('B'));
        $sheet->setColumnWidth(8, 1);
        $sheet->setColumnWidth(3, self::SUSUN_RIGHT);
        $width = self::SUSUN_RIGHT + 3 * self::SLOTS;
        foreach ([self::SUSUN_LEFT, self::SUSUN_RIGHT] as $start) {
            foreach (self::GRADES as $grade => $roman) {
                for ($slot = 1; $slot <= self::SLOTS; $slot++) {
                    $sheet->setColumnWidth(isset($slots[$grade][$slot]) ? 6 : 1, self::susunColumn($start, $grade, $slot) + 1);
                }
            }
        }
        $writer->addRow(SheetStyle::row([1 => $title], SheetStyle::style('title'), $width));
        $options->mergeCells(1, 1, $width - 1, 1, 1);
        $row = 1; // baris terakhir yang sudah ditulis
        foreach ([[1, 2], [3, 4], [5, 6]] as [$left, $right]) {
            $writer->addRow(SheetStyle::row(['JAM KE', self::SUSUN_LEFT => Str::upper(self::DAYS[$left]), self::SUSUN_RIGHT => Str::upper(self::DAYS[$right])], SheetStyle::style('day'), $width, skip: [self::SUSUN_RIGHT - 1]));
            $row++;
            $options->mergeCells(self::SUSUN_LEFT, $row, self::SUSUN_LEFT + 3 * self::SLOTS - 1, $row, 1);
            $options->mergeCells(self::SUSUN_RIGHT, $row, $width - 1, $row, 1);
            $options->mergeCells(0, $row, 0, $row + 1, 1);
            $header = [];
            foreach ([self::SUSUN_LEFT, self::SUSUN_RIGHT] as $start) {
                foreach ($slots as $grade => $names) {
                    foreach ($names as $slot => $name) {
                        $header[self::susunColumn($start, $grade, $slot)] = $name;
                    }
                }
            }
            $writer->addRow(SheetStyle::row($header, $head, $width, skip: [self::SUSUN_RIGHT - 1]));
            $row++;
            for ($period = 1; $period <= self::PERIODS; $period++) {
                $rest = self::isBreak($data['times'] ?? [], $period);
                $values = [$period];
                foreach ([self::SUSUN_LEFT => $left, self::SUSUN_RIGHT => $right] as $start => $day) {
                    foreach ($header as $column => $name) {
                        if ($column >= $start && $column < $start + 3 * self::SLOTS && isset($data['grid'][$day][$period][$name])) {
                            $values[$column] = $data['grid'][$day][$period][$name];
                        }
                    }
                }
                $writer->addRow(SheetStyle::row($values, SheetStyle::style($rest ? 'rest' : ($period % 2 ? 'cell' : 'zebra')), $width, skip: [self::SUSUN_RIGHT - 1]));
                $row++;
            }
            $writer->addRow(new Row([]));
            $row++;
        }

        // JAM MASUK: tiga tabel berdampingan seperti jadwal bel sekolah (Senin, Selasa s/d Kamis, Jumat).
        $sheet = $writer->addNewSheetAndMakeItCurrent()->setName('JAM MASUK');
        $tables = [1 => 'JAM MASUK SENIN', 2 => 'JAM MASUK SELASA S/D KAMIS', self::FRIDAY => "JAM MASUK JUM'AT"];
        $title = [];
        $heads = [];
        foreach (array_keys($tables) as $index => $table) {
            $start = $index * 5;
            $sheet->setColumnWidth(8, $start + 1);
            $sheet->setColumnWidth(9, $start + 2, $start + 3);
            $sheet->setColumnWidth(20, $start + 4);
            $sheet->setColumnWidth(2, $start + 5);
            $title[$start] = $tables[$table];
            $heads += [$start => 'JAM KE', $start + 1 => 'MULAI', $start + 2 => 'SELESAI', $start + 3 => 'KETERANGAN'];
            $options->mergeCells($start, 1, $start + 3, 1, 2);
        }
        $writer->addRow(SheetStyle::row($title, SheetStyle::style('day'), 14, skip: [4, 9]));
        $writer->addRow(SheetStyle::row($heads, $head, 14, skip: [4, 9]));
        for ($period = 1; $period <= self::PERIODS; $period++) {
            $values = [];
            foreach (array_keys($tables) as $index => $table) {
                $time = $data['times'][$table][$period] ?? [];
                $values += [$index * 5 => $period, $index * 5 + 1 => $time[0] ?? '', $index * 5 + 2 => $time[1] ?? '', $index * 5 + 3 => $time[2] ?? ''];
            }
            $writer->addRow(SheetStyle::row($values, SheetStyle::style(self::isBreak($data['times'] ?? [], $period) ? 'rest' : ($period % 2 ? 'cell' : 'zebra')),
                14, left: [3, 8, 13], skip: [4, 9]));
        }

        $writer->addNewSheetAndMakeItCurrent()->setName('PETUNJUK')->setColumnWidth(120, 1);
        $writer->addRow(SheetStyle::row(['Cara mengisi berkas jadwal'], SheetStyle::style('title'), 1));
        foreach ([
            'Berkas ini memakai format yang sama dengan berkas penyusun jadwal Waka Kurikulum, jadi berkas Waka bisa langsung diunggah.',
            'DESIGN: isi KODE dan NAMA guru, mapel di kelas X, XI, dan XII (lebih dari satu mapel di satu tingkat dipisah ;, contoh PRAKARYA;EKONOMI), jumlah jam per kelas, dan kelas yang diwalikan di kolom WALI KELAS.',
            'Nama guru dicocokkan dengan Data guru tanpa memperhatikan gelar dan huruf besar kecil. Guru yang belum punya kode di aplikasi otomatis diberi kode dari berkas ini.',
            'Kelas yang punya jam pelajaran atau wali kelas di DESIGN dibuat otomatis di tahun ajaran aktif bila belum ada, lengkap dengan wali kelasnya. Untuk menambah kelas, isi nomornya di baris nomor kelas DESIGN dan nama kelasnya di baris judul SUSUN.',
            'SUSUN: tiap blok JAM KE berisi dua hari. Isi sel dengan kode guru (boleh diikuti singkatan mapel, contoh 28 EKO). Jam istirahat dibiarkan kosong.',
            'JAM MASUK: samakan dengan jadwal bel yang berlaku. Tiga tabel (SENIN, SELASA S/D KAMIS, JUM\'AT), jam ditulis 07.15. Berkas Waka dengan dua tabel (SENIN S/D KAMIS dan JUM\'AT) juga diterima. Sabtu memakai jam Kamis. Jam yang kosong tampil sebagai Jam ke-n.',
            'Jadwal kelas yang ada di SUSUN diganti seluruhnya. Bila ada satu kesalahan, tidak ada yang disimpan dan daftar kesalahannya ditampilkan.',
        ] as $line) {
            $writer->addRow(Row::fromValues([$line], detectFormulas: false));
        }
        $writer->close();
    }

    /**
     * Nama kelas per tingkat dan nomor slotnya: "X-3" di slot 3, nama lain di slot kosong berikutnya.
     *
     * @param  array<int, array<int, string>>  $classes
     * @return array<int<10, 12>, array<int<1, 15>, string>>
     */
    private static function slots(array $classes): array
    {
        $slots = [];
        foreach (self::GRADES as $grade => $roman) {
            $taken = [];
            $rest = [];
            foreach ($classes[$grade] ?? [] as $name) {
                $number = preg_match("/^{$roman}-(\\d+)$/", $name, $match) ? (int) $match[1] : 0;
                if ($number >= 1 && $number <= self::SLOTS && ! isset($taken[$number])) {
                    $taken[$number] = $name;
                } else {
                    $rest[] = $name;
                }
            }
            for ($slot = 1; $slot <= self::SLOTS; $slot++) {
                if (! isset($taken[$slot]) && $rest !== []) {
                    $taken[$slot] = array_shift($rest);
                }
            }
            ksort($taken);
            $slots[$grade] = $taken;
        }

        return $slots;
    }

    /** @param  array<int<10, 12>, array<int<1, 15>, string>>  $slots */
    private static function slotColumn(array $slots, string $class): ?int
    {
        foreach ($slots as $grade => $names) {
            if (($slot = array_search($class, $names, true)) !== false) {
                return self::designColumn($grade, $slot);
            }
        }

        return null;
    }

    /**
     * @param  int<10, 12>  $grade
     * @param  int<1, 15>  $slot
     * @return non-negative-int
     */
    private static function designColumn(int $grade, int $slot): int
    {
        return self::DESIGN_FIRST + ($grade - 10) * self::SLOTS + $slot - 1;
    }

    /**
     * @param  non-negative-int  $start
     * @param  int<10, 12>  $grade
     * @param  int<1, 15>  $slot
     * @return non-negative-int
     */
    private static function susunColumn(int $start, int $grade, int $slot): int
    {
        return $start + ($grade - 10) * self::SLOTS + $slot - 1;
    }

    private static function letter(int $column): string
    {
        $letter = '';
        for ($column++; $column > 0; $column = intdiv($column - 1, 26)) {
            $letter = chr(65 + ($column - 1) % 26).$letter;
        }

        return $letter;
    }

    /** @param  array<int, array<int, array<int, string>>>  $times */
    private static function isBreak(array $times, int $period): bool
    {
        return collect($times)->contains(fn (array $table) => str_contains(Str::lower($table[$period][2] ?? ''), 'istirahat'));
    }

    /** @return list<string> */
    private static function dayNames(): array
    {
        return [...array_map(Str::upper(...), self::DAYS), "JUM'AT"];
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

    /** Isi sel sebagai teks: angka 28 atau 28.0 menjadi "28", jam Excel menjadi "07:30"; isi lain dianggap kosong. */
    private static function text(mixed $value): string
    {
        return match (true) {
            is_string($value) => Str::squish($value),
            is_int($value) => (string) $value,
            is_float($value) && $value == floor($value) => (string) (int) $value,
            // Sel berformat jam di Excel: pecahan hari (0,3125 = 07.30).
            is_float($value) && $value > 0 && $value < 1 => sprintf('%02d:%02d', intdiv((int) round($value * 1440), 60), (int) round($value * 1440) % 60),
            // Jam yang diketik sebagai angka (10.30) terbaca 10.3, jadi dua angka desimal dipertahankan.
            is_float($value) => sprintf('%.2f', $value),
            $value instanceof DateTimeInterface => $value->format('H:i'),
            $value instanceof DateInterval => sprintf('%02d:%02d', $value->h, $value->i),
            default => '',
        };
    }

    /** Jadwal baru berlaku mulai $from: cetakan yang sekarang disimpan untuk rekap sebelum tanggal itu. */
    public static function retireRecap(CarbonInterface $from): void
    {
        $disk = Storage::disk('local');
        if (! $disk->exists(self::RECAP)) {
            return;
        }
        // Tanggal berlaku dimajukan: cetakan yang dipakai pada hari sebelum $from menjadi yang terakhir.
        $until = $from->toImmutable()->subDay();
        $content = (string) $disk->get(self::recapFor($until));
        $disk->delete(array_filter(self::oldRecaps(), fn (string $path) => $path >= self::OLD_RECAP.$until->toDateString()));
        $disk->put(self::OLD_RECAP.$until->toDateString().'.xlsx', $content);
    }

    /** Cetakan R-HD yang berlaku pada tanggal ini; guru dan kodenya ikut jadwal waktu itu. */
    public static function recapFor(CarbonInterface $date): string
    {
        return collect(self::oldRecaps())->sort()->first(fn (string $path) => $path >= self::OLD_RECAP.$date->toDateString()) ?? self::RECAP;
    }

    /** @return list<string> */
    private static function oldRecaps(): array
    {
        return array_values(array_filter(Storage::disk('local')->files(dirname(self::RECAP)), fn (string $path) => str_starts_with($path, self::OLD_RECAP)));
    }
}
