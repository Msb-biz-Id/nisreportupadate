<?php

namespace App\Support;

use Carbon\Carbon;

class HcmDateHelper
{
    /** Bulan dari URL (YYYY-MM); nilai yang tidak valid diganti bulan ini, bukan error 500. */
    public static function monthInput(mixed $value): string
    {
        return is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) ? $value : now()->format('Y-m');
    }

    /** Tanggal dari URL (YYYY-MM-DD); nilai yang tidak valid diganti hari ini. */
    public static function dateInput(mixed $value): string
    {
        return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            ? $value : now()->toDateString();
    }

    public const DAYS_FULL = [
        0 => 'Minggu',
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
    ];

    public const DAYS_SHORT = [
        0 => 'Min',
        1 => 'Sen',
        2 => 'Sel',
        3 => 'Rab',
        4 => 'Kam',
        5 => 'Jum',
        6 => 'Sab',
    ];

    public const MONTHS_FULL = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    public const MONTHS_SHORT = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des',
    ];

    public static function dayName(Carbon|string|\DateTimeInterface $date, bool $short = false): string
    {
        $day = Carbon::parse($date)->dayOfWeek;

        return $short ? self::DAYS_SHORT[$day] : self::DAYS_FULL[$day];
    }

    public static function monthName(Carbon|string|\DateTimeInterface $date, bool $short = false): string
    {
        $month = (int) Carbon::parse($date)->month;

        return $short ? self::MONTHS_SHORT[$month] : self::MONTHS_FULL[$month];
    }

    public static function formatDate(Carbon|string|\DateTimeInterface $date, bool $withDay = true): string
    {
        $carbon = Carbon::parse($date);
        $datePart = $carbon->day . ' ' . self::monthName($carbon) . ' ' . $carbon->year;

        return $withDay ? self::dayName($carbon) . ', ' . $datePart : $datePart;
    }

    public static function formatDateShort(Carbon|string|\DateTimeInterface $date, bool $withDay = false): string
    {
        $carbon = Carbon::parse($date);
        $datePart = $carbon->day . ' ' . self::monthName($carbon, true) . ' ' . $carbon->year;

        return $withDay ? self::dayName($carbon, true) . ', ' . $datePart : $datePart;
    }

    public static function monthYear(Carbon|string|\DateTimeInterface $date, bool $short = false): string
    {
        $carbon = Carbon::parse($date);

        return self::monthName($carbon, $short) . ' ' . $carbon->year;
    }
}
