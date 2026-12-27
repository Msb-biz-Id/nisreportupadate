<?php

namespace App\Services;

use App\Models\Hcm\HcmAttendance;
use App\Models\Hcm\HcmEmployee;
use App\Models\Hcm\HcmLeaveRequest;
use App\Models\Hcm\HcmOvertime;
use App\Support\HcmDateHelper;
use Carbon\Carbon;

class HcmAttendanceWaSummaryService
{
    /**
     * Generate daily WhatsApp attendance summary text.
     */
    public function generateDailySummary(string $date, string $category = 'all', string $department = 'all'): array
    {
        $carbonDate = Carbon::parse($date);

        $empQuery = HcmEmployee::where('is_active', true)
            ->when($category === 'REGULAR', fn ($q) => $q->regular())
            ->when($category === 'INTERN', fn ($q) => $q->interns())
            ->when($department !== 'all', fn ($q) => $q->where('department', $department))
            ->orderBy('department')
            ->orderBy('name');

        $employees = $empQuery->get();
        $employeeIds = $employees->pluck('id');
        $totalPersonel = $employees->count();

        $attendances = HcmAttendance::where('attendance_date', $date)
            ->whereIn('employee_id', $employeeIds)
            ->get()
            ->keyBy('employee_id');

        $leaves = HcmLeaveRequest::where('status', 'APPROVED')
            ->where('start_date', '<=', $date)
            ->where('end_date', '>=', $date)
            ->whereIn('employee_id', $employeeIds)
            ->get()
            ->keyBy('employee_id');

        $cntHadir = 0;
        $cntTelat = 0;
        $cntIzin = 0;
        $cntSakit = 0;
        $cntPulangCepat = 0;
        $cntCuti = 0;
        $cntAlpha = 0;
        $cntBelum = 0;
        $cntLibur = 0;
        $cntBelumMasuk = 0; // belum mulai bekerja pada tanggal ini

        $issues = [];
        $isPastOrToday = $date <= Carbon::today()->toDateString();

        foreach ($employees as $emp) {
            $att = $attendances->get($emp->id);
            $leave = $leaves->get($emp->id);
            $isOffForEmp = $emp->isWeeklyOffDay($date);

            $roleTag = $emp->employee_category === 'INTERN' ? ' [Magang]' : '';
            $deptTag = $emp->department ? " ({$emp->department}{$roleTag})" : "{$roleTag}";

            if ($att) {
                $catNorm = [
                    'Hadir' => 'PRESENT', 'Telat' => 'LATE', 'P. Cepat' => 'EARLY', 'Izin' => 'PERMIT',
                    'Sakit' => 'SICK', 'Cuti' => 'LEAVE', 'Alpha' => 'ALPHA', 'Libur' => 'OFF',
                ][HcmAttendanceYearService::label($att->attendance_category)] ?? null;

                if ($catNorm === 'PRESENT') {
                    $cntHadir++;
                } elseif ($catNorm === 'LATE') {
                    $cntTelat++;
                    $lateMin = (int) ($att->late_minutes ?? 0);
                    if ($lateMin === 0 && $att->clock_in) {
                        $cIn = Carbon::parse($att->clock_in);
                        $std = Carbon::parse('08:00:00');
                        if ($cIn->gt($std)) {
                            $lateMin = $std->diffInMinutes($cIn);
                        }
                    }
                    $issues[] = [
                        'type' => 'LATE',
                        'order' => 1,
                        'text' => "{$emp->name}{$deptTag} - Terlambat" . ($lateMin > 0 ? " ({$lateMin} mnt)" : ""),
                    ];
                } elseif ($catNorm === 'EARLY') {
                    $cntPulangCepat++;
                    $note = $att->notes ? " ({$att->notes})" : ($att->clock_out ? ' (' . substr($att->clock_out, 0, 5) . ')' : '');
                    $issues[] = [
                        'type' => 'EARLY',
                        'order' => 1,
                        'text' => "{$emp->name}{$deptTag} - Pulang Cepat{$note}",
                    ];
                } elseif ($catNorm === 'OFF') {
                    $cntLibur++;
                } elseif ($catNorm === 'PERMIT') {
                    $cntIzin++;
                    $note = $att->notes ? " ({$att->notes})" : "";
                    $issues[] = [
                        'type' => 'PERMIT',
                        'order' => 3,
                        'text' => "{$emp->name}{$deptTag} - Izin{$note}",
                    ];
                } elseif ($catNorm === 'SICK') {
                    $cntSakit++;
                    $note = $att->notes ? " ({$att->notes})" : "";
                    $issues[] = [
                        'type' => 'SICK',
                        'order' => 2,
                        'text' => "{$emp->name}{$deptTag} - Sakit{$note}",
                    ];
                } elseif ($catNorm === 'LEAVE') {
                    $cntCuti++;
                    $note = $att->notes ? " ({$att->notes})" : "";
                    $issues[] = [
                        'type' => 'LEAVE',
                        'order' => 4,
                        'text' => "{$emp->name}{$deptTag} - Cuti{$note}",
                    ];
                } elseif ($catNorm === 'ALPHA') {
                    $cntAlpha++;
                    $issues[] = [
                        'type' => 'ALPHA',
                        'order' => 5,
                        'text' => "{$emp->name}{$deptTag} - Alpha (Tanpa Keterangan)",
                    ];
                }
                continue;
            }

            if ($leave && !$isOffForEmp) {
                $reason = $leave->reason ? " ({$leave->reason})" : "";
                $leaveLabel = HcmAttendanceYearService::label($leave->attendanceCategory());
                if ($leaveLabel === 'Sakit') {
                    $cntSakit++;
                    $issues[] = [
                        'type' => 'SICK',
                        'order' => 2,
                        'text' => "{$emp->name}{$deptTag} - Sakit{$reason}",
                    ];
                } elseif ($leaveLabel === 'Izin') {
                    $cntIzin++;
                    $issues[] = [
                        'type' => 'PERMIT',
                        'order' => 3,
                        'text' => "{$emp->name}{$deptTag} - Izin{$reason}",
                    ];
                } else {
                    $cntCuti++;
                    $issues[] = [
                        'type' => 'LEAVE',
                        'order' => 4,
                        'text' => "{$emp->name}{$deptTag} - Cuti Disetujui{$reason}",
                    ];
                }
                continue;
            }

            $joined = $emp->join_date ?: $emp->original_join_date;
            if ($joined && $carbonDate->lt(Carbon::parse($joined))) {
                $cntBelumMasuk++;
            } elseif ($isPastOrToday && !$isOffForEmp) {
                // Kebijakan presensi: Hanya yang tidak masuk/izin/sakit yang dicatat; hari kerja aktif auto masuk
                $cntHadir++;
            } elseif ($isOffForEmp) {
                $cntLibur++;
            } else {
                $cntBelum++;
            }
        }

        $recordedCount = $cntHadir + $cntTelat + $cntIzin + $cntSakit + $cntCuti + $cntAlpha;
        $presentTotal = $cntHadir + $cntTelat + $cntPulangCepat;
        $totalPersonel -= $cntBelumMasuk;
        $scheduledTotal = max(0, $totalPersonel - $cntLibur);
        $attendanceRate = $scheduledTotal > 0 ? round(($presentTotal / $scheduledTotal) * 100, 1) : 0;

        $catLabel = match ($category) {
            'REGULAR' => 'Karyawan Reguler (Managerial/Kontrak/Borongan)',
            'INTERN' => 'Peserta Magang SMK',
            default => 'Karyawan Reguler & Peserta Magang',
        };

        $deptLabel = $department !== 'all' ? $department : 'Seluruh Departemen';

        // Sort issues by order
        usort($issues, fn($a, $b) => $a['order'] <=> $b['order']);

        $lines = [];
        $lines[] = "*REKAP PRESENSI HARIAN - NISGROUP*";
        $lines[] = "Hari, Tanggal : " . HcmDateHelper::formatDate($carbonDate);
        $lines[] = "Kategori      : {$catLabel}";
        if ($department !== 'all') {
            $lines[] = "Departemen    : {$deptLabel}";
        }
        $lines[] = "Waktu Laporan : " . now()->translatedFormat('H:i') . " WIB";
        $lines[] = "";
        $lines[] = "*RINGKASAN KEHADIRAN:*";
        $lines[] = "- Total Personel   : {$totalPersonel} Orang";
        $lines[] = "- Hadir Tepat Waktu: {$cntHadir} Orang";
        $lines[] = "- Terlambat        : {$cntTelat} Orang";
        if ($cntPulangCepat > 0) {
            $lines[] = "- Pulang Cepat     : {$cntPulangCepat} Orang";
        }
        $lines[] = "- Izin             : {$cntIzin} Orang";
        $lines[] = "- Sakit            : {$cntSakit} Orang";
        if ($cntCuti > 0) {
            $lines[] = "- Cuti             : {$cntCuti} Orang";
        }
        $lines[] = "- Tanpa Keterangan : {$cntAlpha} Orang";
        if ($cntLibur > 0) {
            $lines[] = "- Libur Rutin      : {$cntLibur} Orang";
        }
        if ($cntBelum > 0) {
            $lines[] = "- Belum Diabsen    : {$cntBelum} Orang";
        }
        $lines[] = "- Tingkat Presensi : " . ($scheduledTotal > 0 ? "{$attendanceRate}%" : '-');
        $lines[] = "";

        $lines[] = "*RINCIAN KETERLAMBATAN & KETIDAKHADIRAN:*";
        if (count($issues) === 0) {
            $lines[] = $scheduledTotal > 0 ? "- Seluruh personel hadir lengkap dan tepat waktu." : "- Hari libur, tidak ada jadwal kerja.";
        } else {
            $num = 1;
            foreach ($issues as $item) {
                $lines[] = "{$num}. {$item['text']}";
                $num++;
            }
        }

        $lines[] = "";
        $lines[] = "_Catatan: Data tersinkronisasi otomatis dari Portal HCM NISGroup._";

        $fullText = implode("\n", $lines);

        return [
            'text' => $fullText,
            'stats' => [
                'total_personel' => $totalPersonel,
                'hadir' => $cntHadir,
                'terlambat' => $cntTelat,
                'pulang_cepat' => $cntPulangCepat,
                'izin' => $cntIzin,
                'sakit' => $cntSakit,
                'cuti' => $cntCuti,
                'alpha' => $cntAlpha,
                'libur' => $cntLibur,
                'belum_absen' => $cntBelum,
                'rate' => $attendanceRate,
            ],
        ];
    }

    /**
     * Generate monthly WhatsApp attendance summary text.
     */
    public function generateMonthlySummary(string $month, string $category = 'all', string $department = 'all'): array
    {
        $carbonMonth = Carbon::parse($month . '-01');
        $startOfMonth = $carbonMonth->copy()->startOfMonth();
        $endOfMonth = $carbonMonth->copy()->endOfMonth();
        $daysInMonth = $startOfMonth->daysInMonth;

        $empQuery = HcmEmployee::where('is_active', true)
            ->when($category === 'REGULAR', fn ($q) => $q->regular())
            ->when($category === 'INTERN', fn ($q) => $q->interns())
            ->when($department !== 'all', fn ($q) => $q->where('department', $department))
            ->orderBy('department')
            ->orderBy('name');

        $employees = $empQuery->get();
        $employeeIds = $employees->pluck('id');
        $totalEmployees = $employees->count();

        // Hari kerja efektif bulanan: rata-rata seluruh karyawan (libur rutin 1 hari/minggu per karyawan)
        $effectiveWorkDays = 0;
        if ($totalEmployees > 0) {
            $totalWorkDays = 0;
            foreach ($employees as $emp) {
                for ($d = 1; $d <= $daysInMonth; $d++) {
                    if (! $emp->isWeeklyOffDay($startOfMonth->copy()->day($d))) {
                        $totalWorkDays++;
                    }
                }
            }
            $effectiveWorkDays = (int) round($totalWorkDays / $totalEmployees);
        }
        $effectiveWorkDays = max(1, $effectiveWorkDays);

        $labels = app(HcmAttendanceYearService::class)->dayLabels($employees, $startOfMonth, $endOfMonth);

        $totalLateCount = 0;
        $totalOvertimeHours = (float) HcmOvertime::whereIn('employee_id', $employeeIds)
            ->whereBetween('overtime_date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()])->sum('duration_hours');
        $totalIzinDays = 0;
        $totalSakitDays = 0;
        $totalAlphaDays = 0;
        $employeeRates = [];
        $perfectAttendees = [];

        foreach ($employees as $emp) {
            $days = HcmAttendanceYearService::tally($labels[$emp->id] ?? []);
            $cntPresent = $days['Hadir'];
            $cntLate = $days['Telat'];
            $empWorkDays = HcmAttendanceYearService::workDays($days);
            if ($empWorkDays === 0) {
                continue; // belum mulai bekerja di bulan ini
            }

            $totalLateCount += $cntLate;
            $totalIzinDays += $days['Izin'];
            $totalSakitDays += $days['Sakit'];
            $totalAlphaDays += $days['Alpha'];
            $rate = HcmAttendanceYearService::percent($days);
            $employeeRates[] = $rate;

            if ($empWorkDays > 0 && $cntPresent >= $empWorkDays && $cntLate === 0) {
                $deptTag = $emp->department ? " ({$emp->department})" : "";
                $roleTag = $emp->employee_category === 'INTERN' ? " [Magang]" : "";
                $perfectAttendees[] = "{$emp->name}{$deptTag}{$roleTag}";
            }
        }

        $avgRate = count($employeeRates) > 0 ? round(array_sum($employeeRates) / count($employeeRates), 1) : 0;

        $catLabel = match ($category) {
            'REGULAR' => 'Karyawan Reguler',
            'INTERN' => 'Peserta Magang SMK',
            default => 'Karyawan Reguler & Peserta Magang',
        };

        $lines = [];
        $lines[] = "*REKAPITULASI PRESENSI BULANAN - NISGROUP*";
        $lines[] = "Periode       : " . HcmDateHelper::monthYear($carbonMonth);
        $lines[] = "Kategori      : {$catLabel}";
        if ($department !== 'all') {
            $lines[] = "Departemen    : {$department}";
        }
        $lines[] = "Hari Efektif  : {$effectiveWorkDays} Hari Kerja";
        $lines[] = "";
        $lines[] = "*STATISTIK KINERJA KEHADIRAN:*";
        $lines[] = "- Total Personel Aktif : {$totalEmployees} Orang";
        $lines[] = "- Rata-rata Kehadiran : {$avgRate}%";
        $lines[] = "- Akumulasi Lembur    : " . round($totalOvertimeHours, 1) . " Jam";
        $lines[] = "- Total Keterlambatan : {$totalLateCount} Kali";
        $lines[] = "- Total Izin / Sakit  : " . ($totalIzinDays + $totalSakitDays) . " Hari";
        $lines[] = "- Total Alpha         : {$totalAlphaDays} Hari";
        $lines[] = "";

        $lines[] = "*DISIPLIN TERBAIK (KEHADIRAN 100% TANPA TELAT):*";
        if (count($perfectAttendees) === 0) {
            $lines[] = "- Tidak ada personel dengan kehadiran 100% murni bulan ini.";
        } else {
            $slice = array_slice($perfectAttendees, 0, 10);
            foreach ($slice as $attendee) {
                $lines[] = "- {$attendee}";
            }
            if (count($perfectAttendees) > 10) {
                $remaining = count($perfectAttendees) - 10;
                $lines[] = "- ... dan {$remaining} personel lainnya.";
            }
        }

        $lines[] = "";
        $lines[] = "_Rekap lengkap matriks Excel dapat diunduh langsung di Portal HCM NISGroup._";

        $fullText = implode("\n", $lines);

        return [
            'text' => $fullText,
            'stats' => [
                'total_personel' => $totalEmployees,
                'avg_rate' => $avgRate,
                'total_lembur' => round($totalOvertimeHours, 1),
                'total_telat' => $totalLateCount,
                'total_izin_sakit' => $totalIzinDays + $totalSakitDays,
                'total_alpha' => $totalAlphaDays,
                'perfect_count' => count($perfectAttendees),
            ],
        ];
    }
}
