<?php

namespace App\Support;

use App\Models\AcademicYear;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Teacher;
use DateInterval;
use DateTimeInterface;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\BorderWidth;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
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

    /** Kolom kelas per tingkat seperti berkas Waka: X di G sampai U, XI di V sampai AJ, XII di AK sampai AY. */
    private const SLOTS = 15;

    private const DESIGN_FIRST = 6;

    /** Kolom SUSUN: blok kiri mulai B, blok kanan mulai AV; tiap blok 15 kolom per tingkat. */
    private const SUSUN_LEFT = 1;

    private const SUSUN_RIGHT = 47;

    // Warna dari docs/DESIGN.md.
    private const NAVY = '0A1D6C';

    private const BLUE = '1558D4';

    private const PALE = 'E8F0FC';

    private const YELLOW = 'FFF8C7';

    private const LINE = 'B8C6E0';

    /**
     * @return array{teachers: array<int, array{name: string, subjects: array<int, string>, homeroom: string}>, classes: array<string, int>, gridClasses: list<string>, cells: list<array{day: int, period: int, class: string, code: int, at: string}>, times: array<int, array{regular: array{string, string}|null, friday: array{string, string}|null}>, errors: list<string>}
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
            collect($upper)->contains(fn (string $value) => str_starts_with($value, 'JAM MASUK SENIN')) => 'times',
            default => null,
        };
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     * @param  list<string>  $errors
     * @return array{array<int, array{name: string, subjects: array<int, string>, homeroom: string}>, array<string, int>}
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
     * @param  array<int, array<int, string>>  $rows
     * @param  list<string>  $errors
     * @return array<int, array{regular: array{string, string}|null, friday: array{string, string}|null}>
     */
    private static function readTimes(array $rows, array &$errors): array
    {
        $times = [];
        foreach ($rows as $number => $row) {
            $regular = collect($row)->search(fn (string $value) => str_starts_with(Str::upper($value), 'JAM MASUK SENIN'));
            if ($regular === false) {
                continue;
            }
            $friday = collect($row)->search(fn (string $value, int $column) => $column > $regular && str_starts_with(Str::upper($value), 'JAM MASUK JUM'));
            $started = false;
            foreach (array_slice($rows, $number, null, true) as $line => $cells) {
                $period = $cells[$regular] ?? '';
                if (! ctype_digit($period)) {
                    if ($started) {
                        break; // berkas Waka memuat tabel yang sama dua kali; yang pertama dipakai
                    }

                    continue;
                }
                $started = true;
                $range = self::timeRange($cells[$regular + 1] ?? '', $cells[$regular + 2] ?? '', "Jam masuk jam ke-{$period}", $errors);
                $fridayRange = $friday === false ? null
                    : self::timeRange($cells[$friday + 1] ?? '', $cells[$friday + 2] ?? '', "Jam masuk Jumat jam ke-{$period}", $errors);
                $times[(int) $period] = ['regular' => $range, 'friday' => $fridayRange ?? $range];
            }

            break;
        }

        return $times;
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
            if ($schedule->starts_at && $schedule->ends_at) {
                $slot = $schedule->day === self::FRIDAY ? 2 : 0;
                $times[$schedule->period][$slot] ??= str_replace(':', '.', substr($schedule->starts_at, 0, 5));
                $times[$schedule->period][$slot + 1] ??= str_replace(':', '.', substr($schedule->ends_at, 0, 5));
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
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
     * @param  array{year?: string, classes: array<int, array<int, string>>, teachers: array<int, array{code: int|null, name: string, subjects?: array<int, string>, hours?: array<string, int>, homeroom?: string}>, grid?: array<int, array<int, array<string, int|string>>>, times?: array<int, array<int, string>>}  $data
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
        $writer->addRow(self::row([1 => $title], self::style('title'), $last + 4));
        $options->mergeCells(1, 1, $wali, 1);
        $head = self::style('head');
        $writer->addRow(self::row([1 => 'KODE', 2 => 'NAMA', 3 => 'Mata Pelajaran di kelas (lebih dari 1 mapel di satu tingkat dipisah ;)',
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
        $sub = self::style('sub');
        $writer->addRow(self::row($prefix + [$last => 'JAM'], $sub, $wali + 1));
        $writer->addRow(self::row($number, $sub, $wali + 1));
        $writer->addRow(self::row($totals + [$last => '=SUM(AZ6:AZ200)'], self::style('total'), $wali + 1));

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
            $writer->addRow(self::row($values, self::style($index % 2 ? 'zebra' : 'cell'), $wali + 1, left: [2, 3, 4, 5]));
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
        $writer->addRow(self::row([1 => $title], self::style('title'), $width));
        $options->mergeCells(1, 1, $width - 1, 1, 1);
        $row = 1; // baris terakhir yang sudah ditulis
        foreach ([[1, 2], [3, 4], [5, 6]] as [$left, $right]) {
            $writer->addRow(self::row(['JAM KE', self::SUSUN_LEFT => Str::upper(self::DAYS[$left]), self::SUSUN_RIGHT => Str::upper(self::DAYS[$right])], self::style('day'), $width, skip: [self::SUSUN_RIGHT - 1]));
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
            $writer->addRow(self::row($header, $head, $width, skip: [self::SUSUN_RIGHT - 1]));
            $row++;
            for ($period = 1; $period <= self::PERIODS; $period++) {
                $rest = str_contains(Str::lower($data['times'][$period][4] ?? ''), 'istirahat');
                $values = [$period];
                foreach ([self::SUSUN_LEFT => $left, self::SUSUN_RIGHT => $right] as $start => $day) {
                    foreach ($header as $column => $name) {
                        if ($column >= $start && $column < $start + 3 * self::SLOTS && isset($data['grid'][$day][$period][$name])) {
                            $values[$column] = $data['grid'][$day][$period][$name];
                        }
                    }
                }
                $writer->addRow(self::row($values, self::style($rest ? 'rest' : ($period % 2 ? 'cell' : 'zebra')), $width, skip: [self::SUSUN_RIGHT - 1]));
                $row++;
            }
            $writer->addRow(new Row([]));
            $row++;
        }

        // JAM MASUK: Senin s/d Kamis di kiri, Jumat di kanan; Sabtu memakai jam Senin s/d Kamis.
        $sheet = $writer->addNewSheetAndMakeItCurrent()->setName('JAM MASUK');
        $sheet->setColumnWidth(8, 1, 6);
        $sheet->setColumnWidth(10, 2, 3, 7, 8);
        $sheet->setColumnWidth(16, 4, 9);
        $sheet->setColumnWidth(3, 5);
        $writer->addRow(self::row(['JAM MASUK SENIN S/D KAMIS', 5 => "JAM MASUK JUM'AT"], self::style('day'), 9));
        $options->mergeCells(0, 1, 3, 1, 2);
        $options->mergeCells(5, 1, 8, 1, 2);
        $writer->addRow(self::row(['JAM KE', 'MULAI', 'SELESAI', 'KETERANGAN', 5 => 'JAM KE', 'MULAI', 'SELESAI', 'KETERANGAN'], $head, 9));
        for ($period = 1; $period <= self::PERIODS; $period++) {
            $time = $data['times'][$period] ?? [];
            $rest = str_contains(Str::lower($time[4] ?? ''), 'istirahat');
            $writer->addRow(self::row([$period, $time[0] ?? '', $time[1] ?? '', $time[4] ?? '', 5 => $period, $time[2] ?? '', $time[3] ?? '', $time[4] ?? ''],
                self::style($rest ? 'rest' : ($period % 2 ? 'cell' : 'zebra')), 9, skip: [4]));
        }

        $writer->addNewSheetAndMakeItCurrent()->setName('PETUNJUK')->setColumnWidth(120, 1);
        $writer->addRow(self::row(['Cara mengisi berkas jadwal'], self::style('title'), 1));
        foreach ([
            'Berkas ini memakai format yang sama dengan berkas penyusun jadwal Waka Kurikulum, jadi berkas Waka bisa langsung diunggah.',
            'DESIGN: isi KODE dan NAMA guru, mapel di kelas X, XI, dan XII (lebih dari satu mapel di satu tingkat dipisah ;, contoh PRAKARYA;EKONOMI), jumlah jam per kelas, dan kelas yang diwalikan di kolom WALI KELAS.',
            'Nama guru dicocokkan dengan Data guru tanpa memperhatikan gelar dan huruf besar kecil. Guru yang belum punya kode di aplikasi otomatis diberi kode dari berkas ini.',
            'Kelas yang punya jam pelajaran atau wali kelas di DESIGN dibuat otomatis di tahun ajaran aktif bila belum ada, lengkap dengan wali kelasnya. Untuk menambah kelas, isi nomornya di baris nomor kelas DESIGN dan nama kelasnya di baris judul SUSUN.',
            'SUSUN: tiap blok JAM KE berisi dua hari. Isi sel dengan kode guru (boleh diikuti singkatan mapel, contoh 28 EKO). Jam istirahat dibiarkan kosong.',
            'JAM MASUK: jam mulai dan selesai tiap jam ke, ditulis 07.15. Jumat kosong berarti sama dengan Senin sampai Kamis; Sabtu memakai jam Senin sampai Kamis. Jam yang kosong tampil sebagai Jam ke-n.',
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

    /**
     * Satu baris bergaya: sel kosong ikut bergaris supaya tabel utuh; teks di kolom $left rata kiri.
     *
     * @param  array<int, int|string>  $values
     * @param  list<int>  $left
     * @param  list<int>  $skip  kolom pemisah tanpa garis
     */
    private static function row(array $values, Style $style, int $width, array $left = [], array $skip = []): Row
    {
        $cells = [];
        for ($column = 0; $column < $width; $column++) {
            $value = $values[$column] ?? '';
            $cellStyle = in_array($column, $skip, true) ? new Style
                : (in_array($column, $left, true) ? $style->withCellAlignment(CellAlignment::LEFT) : $style);
            $cells[] = Cell::fromValue($value, $cellStyle); // teks berawalan = ditulis sebagai rumus
        }

        return new Row($cells);
    }

    private static function style(string $kind): Style
    {
        $border = new Border(...array_map(fn (BorderName $name) => new BorderPart($name, self::LINE, BorderWidth::THIN), BorderName::cases()));
        $base = (new Style)->withFontName('Calibri')->withFontSize(10)->withFontColor(self::NAVY)
            ->withCellAlignment(CellAlignment::CENTER)->withCellVerticalAlignment(CellVerticalAlignment::CENTER);

        return match ($kind) {
            'title' => $base->withFontSize(14)->withFontBold(true)->withCellAlignment(CellAlignment::LEFT),
            'head' => $base->withFontBold(true)->withFontColor('FFFFFF')->withBackgroundColor(self::BLUE)->withBorder($border)->withShouldWrapText(true),
            'sub' => $base->withFontBold(true)->withBackgroundColor(self::PALE)->withBorder($border),
            'total' => $base->withFontBold(true)->withBackgroundColor(self::YELLOW)->withBorder($border),
            'day' => $base->withFontSize(11)->withFontBold(true)->withBackgroundColor(self::YELLOW)->withBorder($border),
            'zebra' => $base->withBackgroundColor('F5F8FD')->withBorder($border),
            'rest' => $base->withFontBold(true)->withFontColor('4A5F82')->withBackgroundColor('E4E9F2')->withBorder($border),
            default => $base->withBorder($border),
        };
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
}
