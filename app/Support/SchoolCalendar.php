<?php

namespace App\Support;

use App\Models\CalendarEvent;
use App\Models\SchoolDay;
use Carbon\CarbonInterface;

/** Hari sekolah aktif dan jamnya, sesuai pengaturan admin (FR-DATA-04, FR-DATA-05). */
class SchoolCalendar
{
    /** Pengaturan hari sekolah untuk tanggal ini, atau null bila libur. */
    public static function schoolDay(CarbonInterface $date): ?SchoolDay
    {
        $day = SchoolDay::where('day', $date->isoWeekday())->where('is_active', true)->first();

        $isHoliday = CalendarEvent::holidays()->whereDate('date', $date->toDateString())->exists();

        return $isHoliday ? null : $day;
    }
}
