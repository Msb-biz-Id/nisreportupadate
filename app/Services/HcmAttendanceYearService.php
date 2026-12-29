<?php

namespace App\Services;

use App\Models\Hcm\HcmAttendance;
use App\Models\Hcm\HcmEmployee;
use App\Models\Hcm\HcmLeaveRequest;
use App\Models\Hcm\HcmOffboarding;
use App\Models\Hcm\HcmShiftRoster;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Satu-satunya tempat aturan hadir / tidak hadir dihitung: matriks, dossier, Excel, WhatsApp,
 * uang makan, dashboard, dan rekap 12 bulan di Buku Profil.
 *
 * Kebijakan presensi: hanya pengecualian yang dicatat. Hari kerja yang sudah lewat tanpa
 * catatan dianggap Hadir, sama seperti di kalender & matriks presensi.
 */
class HcmAttendanceYearService
{
    public const LABELS = ['Hadir', 'Telat', 'P. Cepat', 'Izin', 'Sakit', 'Cuti', 'Alpha', 'Libur'];

    /**
     * Status tiap hari untuk banyak karyawan sekaligus: [employee_id => ['Y-m-d' => label]].
     * Hari sebelum tanggal masuk, setelah tanggal keluar, dan hari yang belum tiba tidak dimuat,
     * kecuali memang ada catatan presensinya.
     *
     * @param  bool  $fillFuture  isi juga hari yang belum tiba dengan status awalnya (Hadir). Hanya untuk
     *                            tampilan: rekap dan uang makan tidak boleh menghitung hari yang belum terjadi.
     * @param  Collection<int, HcmEmployee>  $employees
     * @return array<int, array<string, string>>
     */
    public function dayLabels(Collection $employees, Carbon $start, Carbon $end, bool $fillFuture = false): array
    {
        $ids = $employees->pluck('id');
        $range = [$start->toDateString(), $end->toDateString()];
        $lastDay = $fillFuture ? $range[1] : today()->toDateString();

        $records = [];
        foreach (HcmAttendance::whereIn('employee_id', $ids)->whereBetween('attendance_date', $range)->toBase()->get(['employee_id', 'attendance_date', 'attendance_category']) as $r) {
            $records[$r->employee_id][substr($r->attendance_date, 0, 10)] = self::label($r->attendance_category);
        }
        $rosterOff = [];
        foreach (HcmShiftRoster::with('shift:id,is_off_day')->whereIn('employee_id', $ids)->whereBetween('roster_date', $range)->get() as $r) {
            if ($r->shift) {
                $rosterOff[$r->employee_id][Carbon::parse($r->roster_date)->toDateString()] = (bool) $r->shift->is_off_day;
            }
        }
        $leaves = [];
        foreach (HcmLeaveRequest::approved()->whereIn('employee_id', $ids)->where('start_date', '<=', $range[1])->where('end_date', '>=', $range[0])->get() as $l) {
            $leaves[$l->employee_id][] = [Carbon::parse($l->start_date)->toDateString(), Carbon::parse($l->end_date)->toDateString(), self::label($l->leave_type) ?? 'Izin'];
        }
        $exits = HcmOffboarding::whereIn('employee_id', $ids)->pluck('exit_date', 'employee_id');

        $days = [];
        for ($day = $start->copy(); $day <= $end; $day->addDay()) {
            $days[$day->toDateString()] = $day->dayOfWeek;
        }

        $result = [];
        foreach ($employees as $employee) {
            $joined = $employee->join_date ?: $employee->original_join_date;
            $from = $joined ? Carbon::parse($joined)->toDateString() : '';
            $exit = $exits->get($employee->id);
            $until = $exit ? min($lastDay, Carbon::parse($exit)->toDateString()) : $lastDay;
            $offDay = $employee->getWeeklyOffDayNumber();

            $row = [];
            foreach ($days as $date => $weekday) {
                if ($label = $records[$employee->id][$date] ?? null) {
                    $row[$date] = $label;
                    continue;
                }
                if ($date < $from || $date > $until) {
                    continue;
                }
                if ($rosterOff[$employee->id][$date] ?? $weekday === $offDay) {
                    $row[$date] = 'Libur';
                    continue;
                }
                $row[$date] = 'Hadir';
                foreach ($leaves[$employee->id] ?? [] as [$first, $last, $label]) {
                    if ($first <= $date && $last >= $date) {
                        $row[$date] = $label;
                        break;
                    }
                }
            }
            $result[$employee->id] = $row;
        }

        return $result;
    }

    /**
     * @param  bool  $includeFuture  hitung juga cuti/izin yang sudah tercatat untuk hari yang belum tiba
     * @return array<string, int> jumlah hari per status
     */
    public static function tally(array $labels, bool $includeFuture = false): array
    {
        if (! $includeFuture) {
            $today = today()->toDateString();
            $labels = array_filter($labels, fn ($date) => $date <= $today, ARRAY_FILTER_USE_KEY);
        }

        return array_replace(array_fill_keys(self::LABELS, 0), array_count_values($labels));
    }

    /**
     * @return array{start: Carbon, end: Carbon, months: array<string, ?array>, totals: array}|null
     */
    public function summarize(HcmEmployee $employee): ?array
    {
        // Sebelum presensi pertama di sistem, tidak ada dasar untuk menganggap siapa pun hadir.
        $systemStart = HcmAttendance::min('attendance_date');
        if (! $systemStart) {
            return null;
        }
        $systemStart = Carbon::parse($systemStart)->toDateString();

        $end = today();
        $exit = $employee->offboarding?->exit_date;
        if (! $employee->is_active) {
            $exit ??= $employee->attendances()->max('attendance_date');
            if (! $exit) {
                return null;
            }
        }
        if ($exit) {
            $end = Carbon::parse($exit)->startOfDay()->min($end);
        }
        $start = $end->copy()->startOfMonth()->subMonths(11);

        $months = [];
        foreach ($this->dayLabels(collect([$employee]), $start, $end)[$employee->id] as $date => $label) {
            $from ??= $date;
            $month = substr($date, 0, 7);
            $months[$month] ??= null;
            if ($date >= $systemStart) {
                $months[$month] ??= array_fill_keys(self::LABELS, 0);
                $months[$month][$label]++;
            }
        }
        if (! array_filter($months)) {
            return null;
        }

        $totals = array_fill_keys(self::LABELS, 0);
        foreach (array_filter($months) as $row) {
            foreach ($row as $label => $count) {
                $totals[$label] += $count;
            }
        }

        return ['start' => Carbon::parse($from), 'end' => $end, 'months' => $months, 'totals' => $totals];
    }

    /** Hari masuk: telat & pulang cepat tetap dihitung masuk. */
    public static function present(array $row): int
    {
        return $row['Hadir'] + $row['Telat'] + $row['P. Cepat'];
    }

    /** Hari kerja: semua hari selain libur. */
    public static function workDays(array $row): int
    {
        return array_sum($row) - $row['Libur'];
    }

    /** Persentase kehadiran untuk tabel & laporan (satu desimal). */
    public static function percent(array $row): float
    {
        $days = self::workDays($row);

        return $days > 0 ? floor(self::present($row) / $days * 1000) / 10 : 0;
    }

    public static function rate(?array $row): string
    {
        $days = $row ? self::workDays($row) : 0;

        // Dibulatkan ke bawah agar 100% hanya untuk yang benar-benar selalu masuk.
        return $days > 0 ? floor(self::present($row) / $days * 100) . '%' : '-';
    }

    /**
     * Kelompok hitungan untuk satu kategori. Nama kategori bisa diubah di Master Data, jadi dibaca dari
     * kata kuncinya; nama baru yang tidak dikenali dihitung Izin. Samakan dengan lib/attendance.js.
     */
    public static function label(?string $category): ?string
    {
        $c = mb_strtolower((string) $category);

        return match (true) {
            $c === '' => null,
            str_contains($c, 'libur') || $c === 'holiday' => 'Libur',
            str_contains($c, 'cuti') || $c === 'leave' => 'Cuti',
            str_contains($c, 'pulang') || $c === 'early_leave' => 'P. Cepat',
            str_contains($c, 'terlambat') || $c === 'late' => 'Telat',
            str_contains($c, 'alpha') || str_contains($c, 'mangkir') || str_contains($c, 'tidak hadir') => 'Alpha',
            str_contains($c, 'sakit') || $c === 'sick' => 'Sakit',
            str_contains($c, 'hadir') || $c === 'present' => 'Hadir',
            default => 'Izin',
        };
    }
}
