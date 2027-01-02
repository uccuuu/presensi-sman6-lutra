<?php

namespace App\Support;

use App\Models\CalendarEvent;
use App\Models\SchoolDay;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Hari sekolah aktif dan jamnya, sesuai pengaturan admin (FR-DATA-04, FR-DATA-05). */
class SchoolCalendar
{
    /** Pengaturan hari sekolah untuk tanggal ini (jam khusus di kalender mengganti jam biasa), atau null bila libur. */
    public static function schoolDay(CarbonInterface $date): ?SchoolDay
    {
        $day = SchoolDay::where('day', $date->isoWeekday())->where('is_active', true)->first();
        $events = CalendarEvent::where('date', $date->toDateString())->get();
        if (! $day || $events->contains(fn (CalendarEvent $event) => $event->isHoliday())) {
            return null;
        }

        if ($hours = $events->firstWhere('type', CalendarEvent::SPECIAL_HOURS)) {
            $day->special = true;
            $day->check_in_at = $hours->check_in_at;
            $day->check_out_at = $hours->check_out_at;
        }

        return $day;
    }

    /**
     * Hari sekolah dalam rentang: hari aktif di Pengaturan sekolah, dikurangi libur dan cuti bersama.
     *
     * @return list<CarbonImmutable>
     */
    public static function days(CarbonInterface $from, CarbonInterface $to): array
    {
        $start = CarbonImmutable::parse($from)->startOfDay();
        $end = CarbonImmutable::parse($to)->startOfDay();
        if ($start > $end) {
            return [];
        }
        $active = SchoolDay::where('is_active', true)->pluck('day')->all();
        $holidays = CalendarEvent::holidays()->whereBetween('date', [$start->toDateString(), $end->toDateString()])->get()->map(fn (CalendarEvent $event) => $event->date->toDateString())->all();

        $days = [];
        for ($date = $start; $date <= $end; $date = $date->addDay()) {
            if (in_array($date->isoWeekday(), $active, true) && ! in_array($date->toDateString(), $holidays, true)) {
                $days[] = $date;
            }
        }

        return $days;
    }
}
