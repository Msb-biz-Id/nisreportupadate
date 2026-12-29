<?php

namespace App\Http\Controllers\Hcm;

use App\Support\HcmAccess;
use App\Exports\HcmAttendanceDailyExport;
use App\Exports\HcmAttendanceMonthlyMatrixExport;
use App\Http\Controllers\Controller;
use App\Models\Hcm\HcmAttendance;
use App\Models\Hcm\HcmEmployee;
use App\Models\Hcm\HcmLeaveRequest;
use App\Models\Hcm\HcmMasterOption;
use App\Models\Hcm\HcmOfficeExitPermit;
use App\Models\Hcm\HcmShiftRoster;
use App\Models\Hcm\HcmWorkShift;
use App\Services\HcmAttendanceWaSummaryService;
use App\Services\HcmAttendanceYearService;
use App\Support\HcmDateHelper;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class HcmAttendanceController extends Controller
{
    /**
     * Tampilkan Dashboard & Matriks Presensi HCM Terpadu (Kalender Bulanan, Rekap Dossier Multi-Bulan, & Entri Harian).
     */
    public function index(Request $request): Response
    {
        HcmAccess::authorizeView('attendance');

        $selectedMonth = HcmDateHelper::monthInput($request->query('month'));
        $selectedYear = (int) $request->query('year', Carbon::parse($selectedMonth . '-01')->format('Y'));
        $selectedDate = HcmDateHelper::dateInput($request->query('date'));
        $categoryFilter = $request->query('category', 'all'); // 'all', 'REGULAR', 'INTERN'
        $departmentFilter = $request->query('department', 'all');
        $search = $request->query('search', '');
        $activeTab = $request->query('tab', 'matrix'); // 'matrix', 'dossier', 'daily'

        $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $search);

        // 1. Ambil karyawan aktif sesuai kriteria
        $employees = $this->getActiveEmployees($escapedSearch, $categoryFilter, $departmentFilter);

        // 2. Data Matriks Kalender Bulanan (1 - 31 Hari)
        [$daysList, $defaultWorkDays, $startOfMonth, $endOfMonth] = $this->generateDaysList($selectedMonth);
        $effectiveWorkDays = $this->calculateAverageWorkDays($employees, $startOfMonth, $defaultWorkDays);
        $matrixEmployees = $this->getMonthlyMatrixEmployees($employees, $daysList, $startOfMonth, $endOfMonth);

        // 3. Data Rekap Multi-Bulan (Dossier Tracker Seluruh Bulan Sepanjang Tahun)
        [$allMonthsInYear, $dossierEmployees] = $this->getDossierData($employees, $selectedYear);

        // 4. Data Entri Harian (Tanggal terpilih)
        [$dailyAttendances, $dailyMatrixData] = $this->getDailyMatrixData($employees, $selectedDate);

        // 5. Data Izin Keluar Kantor (Gate Pass)
        [$exitPermits, $gatepassMetrics] = $this->getGatePassData($selectedDate, $escapedSearch, $departmentFilter);

        // 6. Metrik Global
        $metrics = $this->buildIndexMetrics($employees->count(), $matrixEmployees, $effectiveWorkDays, $dailyMatrixData, $gatepassMetrics, $selectedDate);

        // 7. Master data dropdowns
        $departments = HcmMasterOption::getOptions('departemen') ?: HcmMasterOption::getOptions('departments');
        if (empty($departments)) {
            $departments = HcmEmployee::where('is_active', true)->whereNotNull('department')->distinct()->pluck('department')->values()->toArray();
        }
        $divisions = HcmMasterOption::getOptions('divisi');
        if (empty($divisions)) {
            $divisions = HcmEmployee::where('is_active', true)->whereNotNull('division')->distinct()->pluck('division')->values()->toArray();
        }
        $attachmentStatuses = HcmMasterOption::getOptions('status_lampiran') ?: ['Terlampir', 'Tidak Terlampir'];

        $activeEmployeesForGatePass = $this->formatGatePassEmployees($employees);
        $activeEmployeesForBulk = HcmEmployee::where('is_active', true)
            ->select('id', 'employee_code', 'name', 'nickname', 'department', 'division')
            ->orderBy('name')
            ->get()
            ->map(fn ($e) => [
                'id' => $e->id,
                'employee_code' => $e->employee_code,
                'name' => $e->name,
                'nickname' => $e->nickname,
                'department' => $e->department,
                'division' => $e->division,
            ])->values();
        $shifts = HcmWorkShift::where('is_active', true)->orderBy('shift_code')->get();

        return Inertia::render('Hcm/Attendance/Index', [
            'activeTab' => $activeTab,
            'selectedMonth' => $selectedMonth,
            'selectedYear' => $selectedYear,
            'selectedDate' => $selectedDate,
            'daysList' => $daysList,
            'matrixEmployees' => $matrixEmployees,
            'dossierEmployees' => $dossierEmployees,
            'allMonthsInYear' => $allMonthsInYear,
            'dailyMatrixData' => $dailyMatrixData,
            'exitPermits' => $exitPermits,
            'departments' => $departments,
            'divisions' => $divisions,
            'shifts' => $shifts,
            'attachmentStatuses' => $attachmentStatuses,
            'attendanceCategories' => HcmAttendance::categories(),
            'activeEmployeesForGatePass' => $activeEmployeesForGatePass,
            'activeEmployeesForBulk' => $activeEmployeesForBulk,
            'metrics' => $metrics,
            'filters' => [
                'tab' => $activeTab,
                'month' => $selectedMonth,
                'year' => $selectedYear,
                'date' => $selectedDate,
                'category' => $categoryFilter,
                'department' => $departmentFilter,
                'search' => $search,
            ],
        ]);
    }

    /**
     * Hitung agregasi metrik untuk tampilan index dashboard presensi.
     */
    private function buildIndexMetrics(
        int $totalActive,
        Collection $matrixEmployees,
        int $effectiveWorkDays,
        Collection $dailyMatrixData,
        array $gatepassMetrics,
        string $selectedDate
    ): array {
        $totalHadirBulan = (int) $matrixEmployees->sum(fn ($e) => $e['summary']['hadir'] + $e['summary']['pulang_cepat']);
        $totalTerlambatBulan = (int) $matrixEmployees->sum(fn ($e) => $e['summary']['terlambat']);
        $totalIzinSakitCutiBulan = (int) $matrixEmployees->sum(fn ($e) => $e['summary']['izin'] + $e['summary']['sakit'] + $e['summary']['cuti']);
        $totalAlphaBulan = (int) $matrixEmployees->sum(fn ($e) => $e['summary']['alpha']);

        // Harian: gunakan hasil matriks harian agar hari libur rutin tiap karyawan
        // tidak dihitung otomatis hadir atau belum diabsen.
        $dailyRows = $dailyMatrixData;
        $dailyCount = $dailyRows->countBy(fn ($r) => HcmAttendanceYearService::label($r['attendance_category']) ?? '');
        $dailyTerlambat = $dailyCount->get('Telat', 0);
        $dailyHadir = $dailyCount->get('Hadir', 0) + $dailyTerlambat + $dailyCount->get('P. Cepat', 0);
        $dailyCutiIzinSakit = $dailyCount->only(['Cuti', 'Izin', 'Sakit', 'Libur'])->sum();
        $dailyAlpha = $dailyCount->get('Alpha', 0);
        $dailyLibur = $dailyRows->filter(fn ($r) => empty($r['attendance_category']) && !empty($r['is_off_day']))->count();
        $dailyBelum = $dailyRows->filter(fn ($r) => empty($r['attendance_category']) && empty($r['is_off_day']))->count();
        $isPastOrToday = $selectedDate <= Carbon::now()->toDateString();

        return [
            'total_active' => $totalActive,
            'monthly' => [
                'total_hadir' => $totalHadirBulan,
                'total_terlambat' => $totalTerlambatBulan,
                'total_izin_sakit_cuti' => $totalIzinSakitCutiBulan,
                'total_alpha' => $totalAlphaBulan,
                'effective_work_days' => $effectiveWorkDays,
            ],
            'daily' => [
                'hadir' => $dailyHadir,
                'terlambat' => $dailyTerlambat,
                'cuti_izin_sakit' => $dailyCutiIzinSakit,
                'alpha' => $dailyAlpha,
                'libur' => $dailyLibur,
                'belum_terabsen' => $isPastOrToday ? 0 : $dailyBelum,
            ],
            'gatepass' => $gatepassMetrics,
        ];
    }

    /**
     * Rata-rata hari kerja efektif bulanan seluruh karyawan (memperhitungkan libur rutin masing-masing).
     */
    private function calculateAverageWorkDays(Collection $employees, Carbon $monthStart, int $fallback = 1): int
    {
        if ($employees->isEmpty()) {
            return max(1, $fallback);
        }

        $daysInMonth = $monthStart->daysInMonth;
        $total = 0;

        foreach ($employees as $emp) {
            for ($d = 1; $d <= $daysInMonth; $d++) {
                if (! $emp->isWeeklyOffDay($monthStart->copy()->day($d))) {
                    $total++;
                }
            }
        }

        return max(1, (int) round($total / max(1, $employees->count())));
    }

    /**
     * Format list karyawan aktif untuk dropdown form Gate Pass.
     */
    private function formatGatePassEmployees(Collection $employees): array
    {
        return $employees->map(fn ($e) => [
            'value' => $e->id,
            'label' => "{$e->employee_code} - {$e->name} (" . ($e->division ? "{$e->division} - " : '') . "{$e->department})",
            'name' => $e->name,
            'department' => $e->department,
            'division' => $e->division,
        ])->values()->toArray();
    }

    /**
     * Dapatkan daftar karyawan aktif berdasarkan filter.
     */
    private function getActiveEmployees(string $escapedSearch, string $categoryFilter, string $departmentFilter): Collection
    {
        return HcmEmployee::with('defaultShift')
            ->where('is_active', true)
            ->when($escapedSearch, function ($query, $term) {
                $query->where(function ($q) use ($term) {
                    $q->where('name', 'like', "%{$term}%")
                      ->orWhere('nickname', 'like', "%{$term}%")
                      ->orWhere('employee_code', 'like', "%{$term}%");
                });
            })
            ->when($categoryFilter === 'REGULAR', fn ($q) => $q->regular())
            ->when($categoryFilter === 'INTERN', fn ($q) => $q->interns())
            ->when($departmentFilter !== 'all', fn ($q) => $q->where('department', $departmentFilter))
            ->orderBy('department')
            ->orderBy('name')
            ->get();
    }

    /**
     * Susun daftar hari dan hari kerja efektif default dalam bulan terpilih.
     * Kebijakan: setiap karyawan libur 1 hari/minggu sesuai `weekly_off_day`
     * (default Minggu), sehingga hari libur dapat berbeda tiap karyawan.
     */
    private function generateDaysList(string $selectedMonth): array
    {
        $startOfMonth = Carbon::parse($selectedMonth . '-01')->startOfMonth();
        $endOfMonth = $startOfMonth->copy()->endOfMonth();
        $daysInMonth = $startOfMonth->daysInMonth;

        $daysList = [];
        $effectiveWorkDays = 0;
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $currentDate = $startOfMonth->copy()->day($d);
            $dayOfWeek = $currentDate->dayOfWeek;
            $isDefaultOff = $dayOfWeek === Carbon::SUNDAY;
            if (!$isDefaultOff) {
                $effectiveWorkDays++;
            }
            $daysList[] = [
                'day' => $d,
                'date' => $currentDate->toDateString(),
                'day_name' => HcmDateHelper::dayName($currentDate, true),
                'day_name_full' => HcmDateHelper::dayName($currentDate),
                'day_of_week' => $dayOfWeek,
                'is_weekend' => $isDefaultOff,
                'is_default_off' => $isDefaultOff,
            ];
        }

        return [$daysList, max(1, $effectiveWorkDays), $startOfMonth, $endOfMonth];
    }

    /**
     * Susun data matriks kalender bulanan (1-31 hari) per karyawan.
     */
    private function getMonthlyMatrixEmployees(Collection $employees, array $daysList, Carbon $startOfMonth, Carbon $endOfMonth): Collection
    {
        $employeeIds = $employees->pluck('id');

        $monthlyAttendances = HcmAttendance::with('shift')
            ->whereBetween('attendance_date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()])
            ->whereIn('employee_id', $employeeIds)
            ->get();

        $monthlyLeaves = HcmLeaveRequest::approved()
            ->where(function ($q) use ($startOfMonth, $endOfMonth) {
                $q->whereBetween('start_date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()])
                    ->orWhereBetween('end_date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()])
                    ->orWhere(function ($sub) use ($startOfMonth, $endOfMonth) {
                        $sub->where('start_date', '<=', $startOfMonth->toDateString())
                            ->where('end_date', '>=', $endOfMonth->toDateString());
                    });
            })
            ->whereIn('employee_id', $employeeIds)
            ->get();

        $monthlyRosters = HcmShiftRoster::with('shift')
            ->whereBetween('roster_date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()])
            ->whereIn('employee_id', $employeeIds)
            ->get()
            ->groupBy(fn ($item) => $item->employee_id . '_' . (int) $item->roster_date->format('j'));

        $defaultGlobalShift = HcmWorkShift::where('shift_code', 'REG')->first()
            ?: HcmWorkShift::where('is_off_day', false)->first();

        $attKeyed = [];
        foreach ($monthlyAttendances as $att) {
            $dayNum = (int) Carbon::parse($att->attendance_date)->format('j');
            $attKeyed[$att->employee_id][$dayNum] = [
                'id' => $att->id,
                'category' => $att->attendance_category,
                'clock_in' => $att->clock_in ? substr($att->clock_in, 0, 5) : null,
                'clock_out' => $att->clock_out ? substr($att->clock_out, 0, 5) : null,
                'notes' => $att->notes,
                'attachment_url' => $att->attachment_url,
                'shift_id' => $att->shift_id,
                'shift_code' => $att->shift?->shift_code,
                'shift_color' => $att->shift?->color_code,
                'shift_name' => $att->shift?->name,
                'late_minutes' => $att->late_minutes,
            ];
        }

        $labels = app(HcmAttendanceYearService::class)->dayLabels($employees, $startOfMonth, $endOfMonth, true);

        return $employees->map(function ($emp) use ($daysList, $attKeyed, $monthlyLeaves, $monthlyRosters, $defaultGlobalShift, $labels) {
            $daysData = [];

            $empDefaultShift = $emp->defaultShift ?: $defaultGlobalShift;
            $empLeaves = $monthlyLeaves->where('employee_id', $emp->id);
            $empOffDayNumber = $emp->getWeeklyOffDayNumber();
            $empLabels = $labels[$emp->id] ?? [];

            foreach ($daysList as $dayInfo) {
                $dayNum = $dayInfo['day'];
                $dateStr = $dayInfo['date'];
                $rosterItem = $monthlyRosters->get($emp->id . '_' . $dayNum)?->first();
                $rosterShift = $rosterItem?->shift;
                $isOffForEmp = ($dayInfo['day_of_week'] ?? Carbon::parse($dateStr)->dayOfWeek) === $empOffDayNumber;
                $dayShift = $rosterShift ?: ($isOffForEmp ? null : $empDefaultShift);
                $isWorkingDay = !($dayShift?->is_off_day) && ($rosterShift !== null || !$isOffForEmp);
                // Karyawannya bekerja pada tanggal itu (sudah masuk dan belum keluar)
                $isCounted = isset($empLabels[$dateStr]);

                if (isset($attKeyed[$emp->id][$dayNum])) {
                    $record = $attKeyed[$emp->id][$dayNum];
                    $record['shift_code'] = $record['shift_code'] ?? ($dayShift?->shift_code ?? 'REG');
                    $record['shift_color'] = $record['shift_color'] ?? ($dayShift?->color_code ?? '#2563eb');
                    $record['shift_name'] = $record['shift_name'] ?? ($dayShift?->name ?? 'Shift Reguler');
                    $record['is_off_day'] = !$isWorkingDay;
                } else {
                    $matchingLeave = $isWorkingDay ? $empLeaves->first(function ($l) use ($dateStr) {
                        return Carbon::parse($l->start_date)->toDateString() <= $dateStr && Carbon::parse($l->end_date)->toDateString() >= $dateStr;
                    }) : null;

                    if ($matchingLeave) {
                        $record = [
                            'id' => null,
                            'category' => $matchingLeave->attendanceCategory(),
                            'clock_in' => null,
                            'clock_out' => null,
                            'notes' => "Cuti/Izin: {$matchingLeave->reason}",
                            'attachment_url' => $matchingLeave->attachment_url,
                            'shift_code' => $dayShift?->shift_code ?? 'REG',
                            'shift_color' => $dayShift?->color_code ?? '#2563eb',
                            'shift_name' => $dayShift?->name ?? 'Shift Reguler',
                            'is_off_day' => false,
                            'late_minutes' => 0,
                        ];
                    } else {
                        // Kebijakan presensi: HANYA pengecualian (tidak masuk, terlambat, izin, sakit, cuti, alpha)
                        // yang dicatat. Semua hari kerja sebulan penuh berstatus awal HADIR; yang belum tiba
                        // ditandai is_planned dan tidak masuk hitungan rekap.
                        if ($isCounted && $isWorkingDay) {
                            $record = [
                                'id' => null,
                                'category' => 'Hadir',
                                'is_planned' => $dateStr > today()->toDateString(),
                                'clock_in' => $dayShift?->start_time ? substr($dayShift->start_time, 0, 5) : null,
                                'clock_out' => $dayShift?->end_time ? substr($dayShift->end_time, 0, 5) : null,
                                'notes' => null,
                                'attachment_url' => null,
                                'shift_code' => $dayShift?->shift_code ?? 'REG',
                                'shift_color' => $dayShift?->color_code ?? '#2563eb',
                                'shift_name' => $dayShift?->name ?? 'Shift Reguler',
                                'is_off_day' => false,
                                'late_minutes' => 0,
                            ];
                        } else {
                            $record = [
                                'id' => null,
                                'category' => null,
                                'clock_in' => null,
                                'clock_out' => null,
                                'notes' => null,
                                'attachment_url' => null,
                                'shift_code' => $dayShift ? $dayShift->shift_code : 'OFF',
                                'shift_color' => $dayShift ? $dayShift->color_code : '#64748b',
                                'shift_name' => $dayShift ? $dayShift->name : 'Libur Rutin',
                                'is_off_day' => !$isWorkingDay,
                                'late_minutes' => 0,
                            ];
                        }
                    }
                }

                $daysData[$dayNum] = $record;
            }

            $tally = HcmAttendanceYearService::tally($empLabels);

            return [
                'employee_id' => $emp->id,
                'employee_code' => $emp->employee_code,
                'name' => $emp->name,
                'nickname' => $emp->nickname,
                'employee_category' => $emp->employee_category,
                'department' => $emp->department,
                'division' => $emp->division,
                'position' => $emp->division,
                'job_level' => $emp->job_level,
                'weekly_off_day' => $emp->getWeeklyOffDayName(),
                'weekly_off_day_label' => $emp->getWeeklyOffDayLabel(),
                'days' => $daysData,
                'summary' => [
                    'hadir' => $tally['Hadir'],
                    'terlambat' => $tally['Telat'],
                    'pulang_cepat' => $tally['P. Cepat'],
                    'izin' => $tally['Izin'],
                    'sakit' => $tally['Sakit'],
                    'cuti' => $tally['Cuti'],
                    'alpha' => $tally['Alpha'],
                    'total_absen' => HcmAttendanceYearService::present($tally),
                    'work_days' => HcmAttendanceYearService::workDays($tally),
                    'rate' => HcmAttendanceYearService::percent($tally),
                ],
            ];
        });
    }

    /**
     * Susun histori presensi multi-bulan dossier sepanjang tahun.
     */
    private function getDossierData(Collection $employees, int $selectedYear): array
    {
        $yearStart = Carbon::create($selectedYear, 1, 1)->startOfYear();
        $yearEnd = Carbon::create($selectedYear, 12, 31)->startOfDay();

        $monthNamesIndo = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];

        $currentYearMonth = date('Y-m');
        $allMonthsInYear = [];
        for ($m = 1; $m <= 12; $m++) {
            $ym = sprintf('%04d-%02d', $selectedYear, $m);
            $mStart = Carbon::parse($ym . '-01');
            $wDays = 0;
            for ($day = 1; $day <= $mStart->daysInMonth; $day++) {
                $d = $mStart->copy()->day($day);
                // Default libur rutin: Minggu (1 hari/minggu)
                if ($d->dayOfWeek !== Carbon::SUNDAY) {
                    $wDays++;
                }
            }
            $allMonthsInYear[] = [
                'year_month' => $ym,
                'month_num' => $m,
                'month_name' => $monthNamesIndo[$m],
                'full_label' => "{$monthNamesIndo[$m]} {$selectedYear}",
                'work_days' => max(1, $wDays),
                'is_current' => $ym === $currentYearMonth,
            ];
        }

        $labels = app(HcmAttendanceYearService::class)->dayLabels($employees, $yearStart, $yearEnd);

        $dossierEmployees = $employees->map(function ($emp) use ($labels, $allMonthsInYear) {
            $byMonth = [];
            foreach ($labels[$emp->id] ?? [] as $date => $label) {
                $byMonth[substr($date, 0, 7)][$date] = $label;
            }
            $row = fn (array $tally) => [
                'hadir' => $tally['Hadir'],
                'terlambat' => $tally['Telat'],
                'pulang_cepat' => $tally['P. Cepat'],
                'izin' => $tally['Izin'],
                'sakit' => $tally['Sakit'],
                'cuti' => $tally['Cuti'],
                'alpha' => $tally['Alpha'],
                'total' => HcmAttendanceYearService::workDays($tally),
                'elapsed_work_days' => HcmAttendanceYearService::workDays($tally),
                'rate' => HcmAttendanceYearService::percent($tally),
            ];

            $monthsSummary = [];
            foreach ($allMonthsInYear as $mInfo) {
                $ym = $mInfo['year_month'];
                $summary = $row(HcmAttendanceYearService::tally($byMonth[$ym] ?? []));

                $mStart = Carbon::parse($ym . '-01');
                $empWorkDays = 0;
                for ($day = 1; $day <= $mStart->daysInMonth; $day++) {
                    $empWorkDays += $emp->isWeeklyOffDay($mStart->copy()->day($day)) ? 0 : 1;
                }

                $monthsSummary[$ym] = [
                    'year_month' => $ym,
                    'month_name' => $mInfo['month_name'],
                    'full_label' => $mInfo['full_label'],
                    ...$summary,
                    'work_days' => max(1, $empWorkDays),
                    'has_data' => $summary['total'] > 0,
                ];
            }
            $annual = $row(HcmAttendanceYearService::tally($labels[$emp->id] ?? []));

            return [
                'employee_id' => $emp->id,
                'employee_code' => $emp->employee_code,
                'name' => $emp->name,
                'nickname' => $emp->nickname,
                'department' => $emp->department,
                'division' => $emp->division,
                'position' => $emp->division,
                'weekly_off_day' => $emp->getWeeklyOffDayName(),
                'weekly_off_day_label' => $emp->getWeeklyOffDayLabel(),
                'months' => $monthsSummary,
                'annual_totals' => [...$annual, 'work_days' => $annual['elapsed_work_days']],
            ];
        });

        return [$allMonthsInYear, $dossierEmployees];
    }

    /**
     * Susun baris entri harian untuk tanggal yang dipilih.
     */
    private function getDailyMatrixData(Collection $employees, string $selectedDate): array
    {
        $employeeIds = $employees->pluck('id');

        $dailyAttendances = HcmAttendance::with('shift')
            ->whereDate('attendance_date', $selectedDate)
            ->whereIn('employee_id', $employeeIds)
            ->get()
            ->keyBy('employee_id');

        $dailyLeaves = HcmLeaveRequest::approved()
            ->whereDate('start_date', '<=', $selectedDate)
            ->whereDate('end_date', '>=', $selectedDate)
            ->whereIn('employee_id', $employeeIds)
            ->get()
            ->keyBy('employee_id');

        $dailyRosters = HcmShiftRoster::with('shift')
            ->whereDate('roster_date', $selectedDate)
            ->whereIn('employee_id', $employeeIds)
            ->get()
            ->keyBy('employee_id');

        $defaultGlobalShift = HcmWorkShift::where('shift_code', 'REG')->first()
            ?: HcmWorkShift::where('is_off_day', false)->first();

        $selectedDateCarbon = Carbon::parse($selectedDate);

        $dailyMatrixData = $employees->map(function ($emp) use ($dailyAttendances, $dailyLeaves, $dailyRosters, $defaultGlobalShift, $selectedDateCarbon) {
            $att = $dailyAttendances->get($emp->id);
            $leave = $dailyLeaves->get($emp->id);
            $roster = $dailyRosters->get($emp->id);
            $rosterShift = $roster?->shift;

            $assignedShift = $att?->shift ?: ($rosterShift ?: ($emp->defaultShift ?: $defaultGlobalShift));
            $isEmpWeeklyOff = $emp->isWeeklyOffDay($selectedDateCarbon);
            $isOffDay = $rosterShift
                ? (bool) $rosterShift->is_off_day
                : ($isEmpWeeklyOff || (bool) ($assignedShift?->is_off_day ?? false));
            $leaveName = $isOffDay ? null : $leave?->attendanceCategory();
            $shiftStartTime = $assignedShift && $assignedShift->start_time ? substr($assignedShift->start_time, 0, 5) : '08:00';
            $shiftEndTime = $assignedShift && $assignedShift->end_time ? substr($assignedShift->end_time, 0, 5) : '17:00';

            // Kebijakan: hanya yang tidak masuk, izin, sakit yang dicatat; hari kerja tanpa entri otomatis Hadir,
            // termasuk tanggal yang belum tiba
            $joinedAt = $emp->join_date ?: $emp->original_join_date;
            $hasJoined = ! $joinedAt || Carbon::parse($joinedAt)->lte($selectedDateCarbon);
            $isAutoPresent = !$att && !$leave && !$isOffDay && $hasJoined;
            $category = $att?->attendance_category ?? ($leaveName ?? ($isAutoPresent ? 'Hadir' : null));

            return [
                'employee_id' => $emp->id,
                'employee_code' => $emp->employee_code,
                'name' => $emp->name,
                'nickname' => $emp->nickname,
                'employee_category' => $emp->employee_category,
                'department' => $emp->department,
                'division' => $emp->division,
                'position' => $emp->division,
                'job_level' => $emp->job_level,
                'weekly_off_day' => $emp->getWeeklyOffDayName(),
                'weekly_off_day_label' => $emp->getWeeklyOffDayLabel(),
                'attendance_id' => $att?->id,
                'attendance_category' => $category,
                'is_auto_present' => $isAutoPresent,
                'shift_id' => $assignedShift?->id,
                'shift_code' => $assignedShift?->shift_code ?? ($isOffDay ? 'OFF' : 'REG'),
                'shift_name' => $assignedShift?->name ?? ($isOffDay ? 'Libur Rutin' : 'Shift Reguler'),
                'shift_color' => $assignedShift?->color_code ?? ($isOffDay ? '#64748b' : '#2563eb'),
                'is_off_day' => $isOffDay,
                'clock_in' => $att?->clock_in ? substr($att->clock_in, 0, 5) : ($leaveName ? null : ($isAutoPresent ? $shiftStartTime : null)),
                'clock_out' => $att?->clock_out ? substr($att->clock_out, 0, 5) : ($leaveName ? null : ($isAutoPresent ? $shiftEndTime : null)),
                'late_minutes' => $att?->late_minutes ?? 0,
                'notes' => $att?->notes ?? ($leaveName ? "Cuti/Izin Disetujui: {$leave->reason}" : ''),
                'attachment_status' => $att?->attachment_status ?? ($leaveName && $leave?->attachment_url ? 'Terlampir' : 'Tidak Terlampir'),
                'attachment_url' => $att?->attachment_url ?? ($leaveName ? $leave?->attachment_url : null),
                'has_active_leave' => (bool) $leaveName,
            ];
        });

        return [$dailyAttendances, $dailyMatrixData];
    }

    /**
     * Dapatkan data perizinan keluar kantor (gate pass) untuk tanggal terpilih.
     */
    private function getGatePassData(string $selectedDate, string $escapedSearch, string $departmentFilter): array
    {
        $exitPermitsQuery = HcmOfficeExitPermit::with(['employee:id,employee_code,name,nickname,department,division,photo_url', 'creator:id,name'])
            ->whereDate('permit_date', $selectedDate)
            ->when($escapedSearch, function ($query, $term) {
                $query->where(function ($q) use ($term) {
                    $q->where('purpose', 'like', "%{$term}%")
                      ->orWhere('notes', 'like', "%{$term}%")
                      ->orWhereHas('employee', function ($eq) use ($term) {
                          $eq->where('name', 'like', "%{$term}%")
                             ->orWhere('nickname', 'like', "%{$term}%")
                             ->orWhere('employee_code', 'like', "%{$term}%");
                      });
                });
            })
            ->when($departmentFilter !== 'all', function ($query) use ($departmentFilter) {
                $query->whereHas('employee', fn ($q) => $q->where('department', $departmentFilter));
            })
            ->orderBy('exit_time', 'desc');

        $exitPermits = $exitPermitsQuery->get()->map(function ($p) {
            return [
                'id' => $p->id,
                'uuid' => $p->uuid,
                'employee_id' => $p->employee_id,
                'employee' => $p->employee ? [
                    'id' => $p->employee->id,
                    'employee_code' => $p->employee->employee_code,
                    'name' => $p->employee->name,
                    'nickname' => $p->employee->nickname,
                    'department' => $p->employee->department,
                    'division' => $p->employee->division,
                    'photo_url' => $p->employee->photo_url,
                ] : null,
                'permit_date' => $p->permit_date->format('Y-m-d'),
                'exit_time' => $p->exit_time,
                'return_time' => $p->return_time,
                'purpose' => $p->purpose,
                'notes' => $p->notes,
                'attachment_status' => $p->attachment_status,
                'attachment_url' => $p->attachment_url,
                'status' => $p->status,
                'duration_text' => $p->duration_text,
                'created_by_name' => $p->creator?->name,
                'created_at' => $p->created_at->format('Y-m-d H:i'),
            ];
        });

        $gatepassMetrics = [
            'total' => $exitPermits->count(),
            'outside' => $exitPermits->where('status', 'Masih di Luar')->count(),
            'returned' => $exitPermits->where('status', 'Kembali')->count(),
            'with_attachment' => $exitPermits->where('attachment_status', 'Terlampir')->count(),
        ];

        return [$exitPermits, $gatepassMetrics];
    }

    /**
     * Simpan pembaruan presensi massal (Bulk Save Matrix).
     */
    public function batchStore(Request $request): RedirectResponse
    {
        Gate::authorize('hcm.manage-attendance');

        $validated = $request->validate([
            'date' => ['required', 'date'],
            'items' => ['required', 'array'],
            'items.*.employee_id' => ['required', 'exists:hcm_employees,id'],
            'items.*.position' => ['nullable', 'string', 'max:100'],
            'items.*.shift_id' => ['nullable', 'exists:hcm_work_shifts,id'],
            // Kosong = libur atau belum diisi; baris itu dilewati, bukan menggagalkan yang lain.
            'items.*.attendance_category' => [
                'nullable',
                'string',
                HcmAttendance::categoryRule((string) $request->input('date')),
            ],
            'items.*.clock_in' => ['nullable', 'string', 'max:8'],
            'items.*.clock_out' => ['nullable', 'string', 'max:8'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
            'items.*.attachment_status' => ['nullable', 'string', 'in:Terlampir,Tidak Terlampir'],
            'items.*.attachment_url' => ['nullable', 'string', 'max:255'],
        ]);

        $date = $validated['date'];
        $userId = Auth::id();
        $items = array_filter($validated['items'], fn ($item) => ! empty($item['attendance_category']));
        if (! $items) {
            return redirect()->back()->with('error', 'Belum ada yang disimpan. Pilih status kehadiran minimal satu karyawan dulu.');
        }

        $recorded = HcmAttendance::whereDate('attendance_date', $date)->pluck('employee_id')->flip();
        $items = array_filter($items, fn ($item) => ! HcmAttendance::isAlreadyDefault($date, $item['attendance_category'], $recorded->has($item['employee_id'])));
        if (! $items) {
            return redirect()->back()->with('success', 'Tidak ada yang perlu disimpan: semua karyawan sudah Hadir otomatis pada tanggal ini.');
        }

        DB::transaction(function () use ($date, $items, $userId) {
            foreach ($items as $item) {
                // Formatting time values to H:i:s or null
                $clockIn = !empty($item['clock_in']) ? Carbon::parse($item['clock_in'])->format('H:i:s') : null;
                $clockOut = !empty($item['clock_out']) ? Carbon::parse($item['clock_out'])->format('H:i:s') : null;

                // Lampiran hanya diubah bila memang dikirim, supaya surat dokter dari pengajuan izin tidak hilang.
                $attachment = array_intersect_key($item, ['attachment_status' => 1, 'attachment_url' => 1]);

                HcmAttendance::updateOrCreate(
                    [
                        'attendance_date' => $date,
                        'employee_id' => $item['employee_id'],
                    ],
                    [
                        ...$attachment,
                        'position' => $item['position'] ?? null,
                        'shift_id' => $item['shift_id'] ?? null,
                        'attendance_category' => $item['attendance_category'],
                        'clock_in' => $clockIn,
                        'clock_out' => $clockOut,
                        'notes' => $item['notes'] ?? null,
                        'created_by' => $userId,
                    ]
                );
            }
        });

        $totalSaved = count($items);
        return redirect()->back()->with('success', "Presensi massal ({$totalSaved} karyawan) untuk tanggal {$date} berhasil disimpan.");
    }

    /**
     * Set Presensi Massal Fleksibel berdasarkan Departemen, Divisi, dan Jam Shift Kerja Resmi.
     */
    public function setBulkAttendance(Request $request): RedirectResponse
    {
        Gate::authorize('hcm.manage-attendance');

        $validated = $request->validate([
            'date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:date'],
            'department' => ['nullable', 'string'],
            'division' => ['nullable', 'string'],
            'position' => ['nullable', 'string'],
            'employee_ids' => ['nullable', 'array'],
            'employee_ids.*' => ['integer', 'exists:hcm_employees,id'],
            'shift_id' => ['nullable', 'exists:hcm_work_shifts,id'],
            'attendance_category' => ['required', 'string', HcmAttendance::categoryRule((string) $request->input('date'))],
            'clock_in' => ['nullable', 'string'],
            'clock_out' => ['nullable', 'string'],
            'notes' => ['nullable', 'string', 'max:255'],
            'override_existing' => ['nullable', 'boolean'],
        ]);

        $start = Carbon::parse($validated['date'])->startOfDay();
        $end = Carbon::parse($validated['end_date'] ?? $validated['date'])->startOfDay();
        if ($start->diffInDays($end) > 61) {
            return redirect()->back()->withErrors(['end_date' => 'Rentang tanggal paling lama 62 hari.']);
        }

        $department = $validated['department'] ?? 'all';
        $division = $validated['division'] ?? ($validated['position'] ?? 'all');
        $employeeIds = $validated['employee_ids'] ?? [];
        $selectedShift = ! empty($validated['shift_id']) ? HcmWorkShift::find($validated['shift_id']) : null;
        $category = $validated['attendance_category'];
        $notes = $validated['notes'] ?? null;
        $override = (bool) ($validated['override_existing'] ?? true);

        // Kategori absensi tidak membutuhkan jam masuk/keluar
        $isAbsence = ! HcmAttendance::isPresent($category) && ! str_contains(mb_strtolower($category), 'dinas');

        // Karyawan yang dipilih untuk satu tanggal selalu dicatat, walau tanggal itu hari liburnya.
        $isExplicitDay = $employeeIds && $start->equalTo($end);

        $employees = HcmEmployee::with('defaultShift')
            ->where('is_active', true)
            ->when($employeeIds, fn ($q) => $q->whereIn('id', $employeeIds), fn ($q) => $q
                ->when($department !== 'all', fn ($q) => $q->where('department', $department))
                ->when($division !== 'all', fn ($q) => $q->where(fn ($sub) => $sub->where('division', $division)->orWhere('position', $division))))
            ->get();
        $ids = $employees->pluck('id');
        $range = [$start->toDateString(), $end->toDateString()];
        $dayKey = fn ($employeeId, $date) => $employeeId . '_' . Carbon::parse($date)->toDateString();

        $leaves = HcmLeaveRequest::approved()
            ->whereIn('employee_id', $ids)
            ->whereDate('start_date', '<=', $range[1])
            ->whereDate('end_date', '>=', $range[0])
            ->get()
            ->groupBy('employee_id');
        $existing = HcmAttendance::whereIn('employee_id', $ids)
            ->whereBetween('attendance_date', $range)
            ->get(['employee_id', 'attendance_date'])
            ->keyBy(fn ($a) => $dayKey($a->employee_id, $a->attendance_date));
        $rosters = HcmShiftRoster::with('shift')
            ->whereIn('employee_id', $ids)
            ->whereDate('roster_date', '>=', $range[0])
            ->whereDate('roster_date', '<=', $range[1])
            ->get()
            ->keyBy(fn ($r) => $dayKey($r->employee_id, $r->roster_date));

        $savedDays = 0;
        $savedEmployees = [];

        DB::transaction(function () use (
            $start, $end, $validated, $employees, $employeeIds, $selectedShift, $category, $isAbsence, $isExplicitDay,
            $notes, $override, $leaves, $existing, $rosters, $dayKey, &$savedDays, &$savedEmployees
        ) {
            foreach ($employees as $emp) {
                $joined = $emp->join_date ?: $emp->original_join_date;

                for ($day = $start->copy(); $day <= $end; $day->addDay()) {
                    $date = $day->toDateString();
                    $key = $dayKey($emp->id, $date);
                    $rosterShift = $rosters->get($key)?->shift;

                    if (! $isExplicitDay) {
                        $isOffDay = $rosterShift ? (bool) $rosterShift->is_off_day : $emp->isWeeklyOffDay($day);
                        if ($isOffDay || ($joined && Carbon::parse($joined)->toDateString() > $date)) {
                            continue;
                        }
                    }

                    // Cuti/izin resmi yang sudah disetujui tidak ditimpa, kecuali karyawannya memang dipilih.
                    if (! $employeeIds && $leaves->get($emp->id)?->contains(
                        fn ($l) => Carbon::parse($l->start_date)->toDateString() <= $date && Carbon::parse($l->end_date)->toDateString() >= $date
                    )) {
                        continue;
                    }

                    if (! $override && $existing->has($key)) {
                        continue;
                    }

                    if (HcmAttendance::isAlreadyDefault($date, $category, $existing->has($key))) {
                        continue;
                    }

                    $shift = $selectedShift ?: ($rosterShift ?: $emp->defaultShift);
                    $clockIn = $clockOut = null;
                    if (! $isAbsence) {
                        $clockIn = Carbon::parse(($validated['clock_in'] ?? null) ?: ($shift?->start_time ?: '08:00'))->format('H:i:s');
                        $clockOut = Carbon::parse(($validated['clock_out'] ?? null) ?: ($shift?->end_time ?: '17:00'))->format('H:i:s');
                    }

                    HcmAttendance::updateOrCreate(
                        ['attendance_date' => $date, 'employee_id' => $emp->id],
                        [
                            'position' => $emp->division ?: $emp->position,
                            'shift_id' => $shift?->id,
                            'attendance_category' => $category,
                            'clock_in' => $clockIn,
                            'clock_out' => $clockOut,
                            'notes' => $notes ?: ($shift && ! $isAbsence ? "Shift: {$shift->name}" : null),
                            'attachment_status' => 'Tidak Terlampir',
                            'created_by' => Auth::id(),
                        ]
                    );
                    $savedDays++;
                    $savedEmployees[$emp->id] = true;
                }
            }
        });

        if ($savedDays === 0) {
            return redirect()->back()->with('error', 'Tidak ada yang diubah: tanggalnya hari libur, sudah tercatat, atau memang sudah Hadir otomatis.');
        }

        $period = $start->equalTo($end)
            ? HcmDateHelper::formatDateShort($start)
            : HcmDateHelper::formatDateShort($start) . ' s.d. ' . HcmDateHelper::formatDateShort($end);

        return redirect()->back()->with('success', "{$category} dicatat untuk " . count($savedEmployees) . " karyawan, {$period} ({$savedDays} hari kerja).");
    }

    /**
     * Tampilan Kalender / Matriks Bulanan Presensi Seluruh Karyawan (1 - 31 Hari).
     */
    public function monthlyCalendar(Request $request): Response
    {
        HcmAccess::authorizeView('attendance');

        $selectedMonth = HcmDateHelper::monthInput($request->query('month'));
        $categoryFilter = (string) $request->query('category', 'all');
        $departmentFilter = (string) $request->query('department', 'all');
        $search = (string) $request->query('search', '');
        $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $search);

        [$daysList, $defaultWorkDays, $startOfMonth, $endOfMonth] = $this->generateDaysList($selectedMonth);
        $employees = $this->getActiveEmployees($escapedSearch, $categoryFilter, $departmentFilter);
        $effectiveWorkDays = $this->calculateAverageWorkDays($employees, $startOfMonth, $defaultWorkDays);
        $matrixEmployees = $this->getMonthlyMatrixEmployees($employees, $daysList, $startOfMonth, $endOfMonth);

        $departments = HcmMasterOption::getOptions('departemen') ?: HcmMasterOption::getOptions('departments');
        $divisions = HcmMasterOption::getOptions('divisi');

        $totalHadir = (int) $matrixEmployees->sum(fn ($e) => $e['summary']['hadir'] + $e['summary']['pulang_cepat']);
        $totalTerlambat = (int) $matrixEmployees->sum(fn ($e) => $e['summary']['terlambat']);
        $totalIzinSakitCuti = (int) $matrixEmployees->sum(fn ($e) => $e['summary']['izin'] + $e['summary']['sakit'] + $e['summary']['cuti']);
        $totalAlpha = (int) $matrixEmployees->sum(fn ($e) => $e['summary']['alpha']);

        $metrics = [
            'total_karyawan' => $employees->count(),
            'total_hadir' => $totalHadir,
            'total_terlambat' => $totalTerlambat,
            'total_izin_sakit_cuti' => $totalIzinSakitCuti,
            'total_alpha' => $totalAlpha,
            'effective_work_days' => $effectiveWorkDays,
        ];

        return Inertia::render('Hcm/Attendance/MonthlyCalendar', [
            'month' => $selectedMonth,
            'daysList' => $daysList,
            'employees' => $matrixEmployees,
            'departments' => $departments,
            'divisions' => $divisions,
            'positions' => $divisions, // Backward compatibility
            'filters' => [
                'month' => $selectedMonth,
                'category' => $categoryFilter,
                'department' => $departmentFilter,
                'search' => $search,
            ],
            'metrics' => $metrics,
        ]);
    }

    /**
     * Update cepat 1 record presensi per karyawan per tanggal (Quick Edit dari Sel Kalender).
     */
    public function singleUpdate(Request $request): RedirectResponse
    {
        Gate::authorize('hcm.manage-attendance');

        $validated = $request->validate([
            'employee_id' => ['required', 'exists:hcm_employees,id'],
            'date' => ['required', 'date'],
            'shift_id' => ['nullable', 'exists:hcm_work_shifts,id'],
            'attendance_category' => [
                'required',
                'string',
                HcmAttendance::categoryRule((string) $request->input('date')),
            ],
            'clock_in' => ['nullable', 'string'],
            'clock_out' => ['nullable', 'string'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $emp = HcmEmployee::with('defaultShift')->findOrFail($validated['employee_id']);
        $shiftId = $validated['shift_id'] ?? null;
        if (!$shiftId) {
            $roster = HcmShiftRoster::where('employee_id', $emp->id)->whereDate('roster_date', $validated['date'])->first();
            $shiftId = $roster?->shift_id ?? ($emp->default_shift_id ?? HcmWorkShift::where('shift_code', 'REG')->value('id'));
        }
        $shift = $shiftId ? HcmWorkShift::find($shiftId) : null;
        $defaultIn = $shift && $shift->start_time ? $shift->start_time : '08:00:00';
        $defaultOut = $shift && $shift->end_time ? $shift->end_time : '17:00:00';

        $clockIn = !empty($validated['clock_in']) ? Carbon::parse($validated['clock_in'])->format('H:i:s') : null;
        $clockOut = !empty($validated['clock_out']) ? Carbon::parse($validated['clock_out'])->format('H:i:s') : null;

        HcmAttendance::updateOrCreate(
            [
                'attendance_date' => $validated['date'],
                'employee_id' => $emp->id,
            ],
            [
                'position' => $emp->division ?: $emp->position,
                'shift_id' => $shiftId,
                'attendance_category' => $validated['attendance_category'],
                'clock_in' => HcmAttendance::isPresent($validated['attendance_category']) ? ($clockIn ?: $defaultIn) : null,
                'clock_out' => match (HcmAttendanceYearService::label($validated['attendance_category'])) {
                    'Hadir', 'Telat' => $clockOut ?: $defaultOut,
                    'P. Cepat' => $clockOut,
                    default => null,
                },
                'notes' => $validated['notes'] ?? null,
                'created_by' => Auth::id(),
            ]
        );

        return redirect()->back()->with('success', "Presensi {$emp->name} tanggal {$validated['date']} berhasil diperbarui ({$validated['attendance_category']}).");
    }

    /**
     * Unduh Rekap Matriks Presensi Bulanan dalam format Excel (.xlsx).
     */
    public function exportMonthly(Request $request): BinaryFileResponse
    {
        HcmAccess::authorizeExport('attendance');

        $month = HcmDateHelper::monthInput($request->query('month'));
        $category = $request->query('category', 'all');
        $department = $request->query('department', 'all');
        $userName = Auth::user()?->name;

        $catSlug = match ($category) {
            'REGULAR' => 'Reguler',
            'INTERN' => 'Magang',
            default => 'Semua',
        };

        $filename = 'Rekap_Matriks_Presensi_' . Carbon::parse($month . '-01')->format('Y_m') . "_{$catSlug}.xlsx";

        return Excel::download(
            new HcmAttendanceMonthlyMatrixExport($month, $category, $department, $userName),
            $filename
        );
    }

    /**
     * Unduh Daftar Presensi Harian dalam format Excel (.xlsx).
     */
    public function exportDaily(Request $request): BinaryFileResponse
    {
        HcmAccess::authorizeExport('attendance');

        $date = HcmDateHelper::dateInput($request->query('date'));
        $category = $request->query('category', 'all');
        $department = $request->query('department', 'all');
        $userName = Auth::user()?->name;

        $catSlug = match ($category) {
            'REGULAR' => 'Reguler',
            'INTERN' => 'Magang',
            default => 'Semua',
        };

        $filename = 'Presensi_Harian_' . Carbon::parse($date)->format('Y_m_d') . "_{$catSlug}.xlsx";

        return Excel::download(
            new HcmAttendanceDailyExport($date, $category, $department, $userName),
            $filename
        );
    }

    /**
     * Dapatkan teks ringkasan presensi siap kirim ke WhatsApp.
     */
    public function waSummary(Request $request, HcmAttendanceWaSummaryService $waService): JsonResponse
    {
        HcmAccess::authorizeView('attendance');

        $type = $request->query('type', 'daily');
        $category = $request->query('category', 'all');
        $department = $request->query('department', 'all');

        if ($type === 'monthly') {
            $month = HcmDateHelper::monthInput($request->query('month'));
            $data = $waService->generateMonthlySummary($month, $category, $department);
        } else {
            $date = HcmDateHelper::dateInput($request->query('date'));
            $data = $waService->generateDailySummary($date, $category, $department);
        }

        return response()->json([
            'success' => true,
            'text' => $data['text'],
            'stats' => $data['stats'],
        ]);
    }
}

