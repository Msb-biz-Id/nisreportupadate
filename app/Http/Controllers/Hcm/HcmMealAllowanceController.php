<?php

namespace App\Http\Controllers\Hcm;

use App\Support\HcmAccess;
use App\Http\Controllers\Controller;
use App\Exports\HcmMealAllowanceBatchExport;
use App\Models\Hcm\HcmEmployee;
use App\Models\Hcm\HcmMealAllowanceBatch;
use App\Models\Hcm\HcmMealAllowanceItem;
use App\Jobs\Hcm\SendHcmSlipEmailJob;
use App\Models\Settings\SystemSetting;
use App\Services\ActivityLogger;
use App\Services\HcmAttendanceYearService;
use App\Services\HcmPayoutService;
use App\Services\Notifications\IdealNotificationService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class HcmMealAllowanceController extends Controller
{
    /**
     * Dapatkan pengaturan dinamis uang makan.
     */
    public static function getDynamicSettings(): array
    {
        return [
            'monthly_rate' => (float) SystemSetting::get('hcm_meal_allowance', 'monthly_rate', 280000),
            'alpha_deduction_rate' => (float) SystemSetting::get('hcm_meal_allowance', 'alpha_deduction_rate', 14000),
            'half_day_deduction_rate' => (float) SystemSetting::get('hcm_meal_allowance', 'half_day_deduction_rate', 7000),
            'max_late_tolerance' => (int) SystemSetting::get('hcm_meal_allowance', 'max_late_tolerance', 3),
            'max_permit_bonus_limit' => (int) SystemSetting::get('hcm_meal_allowance', 'max_permit_bonus_limit', 2),
            'coa_code' => (string) SystemSetting::get('hcm_meal_allowance', 'coa_code', '5-50110'),
            'coa_name' => (string) SystemSetting::get('hcm_meal_allowance', 'coa_name', 'Beban Uang Makan Karyawan Pabrik'),
        ];
    }

    /**
     * Tampilkan daftar batch uang makan bulanan.
     */
    public function index(Request $request): Response
    {
        HcmAccess::authorizeView('meal-allowance');

        $statusFilter = $request->query('status', 'all');
        $search = $request->query('search', '');

        $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $search);

            $perPage = (int) $request->query('per_page', 12);
            $perPage = in_array($perPage, [10, 12, 20, 25, 50, 100]) ? $perPage : 12;

            $batches = HcmMealAllowanceBatch::with([
                'hcmSigner:id,name',
                'financeSigner:id,name',
                'creator:id,name',
            ])
                ->when($escapedSearch, function ($q, $term) {
                    $q->where('batch_code', 'like', "%{$term}%");
                })
                ->when($statusFilter !== 'all', fn ($q) => $q->where('status', $statusFilter))
                ->orderBy('period_year', 'desc')
                ->orderBy('period_month', 'desc')
                ->paginate($perPage)
                ->withQueryString();

        $settings = self::getDynamicSettings();

        $metrics = [
            'total_batches' => HcmMealAllowanceBatch::count(),
            'draft_batches' => HcmMealAllowanceBatch::where('status', 'DRAFT')->count(),
            'pending_payment' => HcmMealAllowanceBatch::whereIn('status', ['APPROVED_BY_HCM', 'PENDING_FINANCE_SIGN'])->count(),
            'paid_completed' => HcmMealAllowanceBatch::where('status', 'PAID_COMPLETED')->count(),
            'total_paid_amount' => HcmMealAllowanceBatch::where('status', 'PAID_COMPLETED')->sum('total_amount'),
        ];

        return Inertia::render('Hcm/MealAllowance/Index', [
            'batches' => $batches,
            'filters' => [
                'status' => $statusFilter,
                'search' => $search,
            ],
            'settings' => $settings,
            'metrics' => $metrics,
        ]);
    }

    /**
     * Tampilkan lembar rekapitulasi batch uang makan.
     */
    public function show(HcmMealAllowanceBatch $batch): Response
    {
        HcmAccess::authorizeView('meal-allowance');

        $batch->load([
            'items.employee:id,employee_code,name,nickname,department,division',
            'hcmSigner:id,name',
            'financeSigner:id,name',
            'creator:id,name',
        ]);

        $settings = self::getDynamicSettings();

        return Inertia::render('Hcm/MealAllowance/Show', [
            'batch' => $batch,
            'settings' => $settings,
        ]);
    }

    /**
     * Generate rekapitulasi uang makan bulanan otomatis berdasarkan absensi riil.
     */
    public function generateBatch(Request $request, HcmAttendanceYearService $attendance): RedirectResponse
    {
        Gate::authorize('hcm.manage-meal-allowance');

        $validated = $request->validate([
            'period_month' => ['required', 'integer', 'between:1,12'],
            'period_year' => ['required', 'integer', 'between:2020,2035'],
            'payout_date' => ['required', 'date'],
        ]);

        $month = (int) $validated['period_month'];
        $year = (int) $validated['period_year'];
        $monthPadded = str_pad($month, 2, '0', STR_PAD_LEFT);
        $batchCode = "MA-{$year}-{$monthPadded}";

        // Cek apakah batch bulan ini sudah ada
        if (HcmMealAllowanceBatch::where('batch_code', $batchCode)->exists()) {
            return redirect()->back()->with('error', "Batch uang makan {$batchCode} sudah pernah dibuat sebelumnya.");
        }

        $startDate = Carbon::createFromDate($year, $month, 1)->startOfMonth()->format('Y-m-d');
        $endDate = Carbon::createFromDate($year, $month, 1)->endOfMonth()->format('Y-m-d');

        $settings = self::getDynamicSettings();
        $baseAllowance = $settings['monthly_rate'];
        $alphaDeductionRate = $settings['alpha_deduction_rate'];
        $halfDayDeductionRate = $settings['half_day_deduction_rate'];
        $maxLateTolerance = $settings['max_late_tolerance'];
        $maxPermitBonusLimit = $settings['max_permit_bonus_limit'];

        $batch = null;
        DB::transaction(function () use (
            $batchCode, $month, $year, $startDate, $endDate, $validated,
            $baseAllowance, $alphaDeductionRate, $halfDayDeductionRate,
            $maxLateTolerance, $maxPermitBonusLimit, $settings, $attendance, &$batch
        ) {
            $batch = HcmMealAllowanceBatch::create([
                'batch_code' => $batchCode,
                'period_month' => $month,
                'period_year' => $year,
                'period_start' => $startDate,
                'period_end' => $endDate,
                'payout_date' => $validated['payout_date'],
                'status' => 'DRAFT',
                'coa_code' => $settings['coa_code'],
                'created_by' => Auth::id(),
            ]);

            // Dana yang ditahan pada batch terakhir tiap karyawan, dibawa ke batch ini
            $prevHeldItems = HcmMealAllowanceItem::with('batch:id,period_start')
                ->whereHas('batch', fn ($q) => $q->where('period_start', '<', $startDate))
                ->get(['id', 'batch_id', 'employee_id', 'is_hold', 'payable_amount'])
                ->groupBy('employee_id')
                ->map(fn ($items) => $items->sortByDesc(fn ($i) => $i->batch->period_start->toDateString())->first())
                ->filter(fn ($item) => $item->is_hold)
                ->map(fn ($item) => (float) $item->payable_amount);

            // Karyawan aktif, yang keluar di bulan ini, dan yang masih punya dana ditahan
            $employees = HcmEmployee::with('offboarding')
                ->where(fn ($q) => $q->where('is_active', true)
                    ->orWhereHas('offboarding', fn ($o) => $o->where('exit_date', '>=', $startDate))
                    ->orWhereIn('id', $prevHeldItems->keys()))
                ->get()
                ->reject(fn ($e) => ($joined = $e->join_date ?: $e->original_join_date) && Carbon::parse($joined)->toDateString() > $endDate)
                ->values();

            $monthStart = Carbon::parse($startDate);
            $monthEnd = Carbon::parse($endDate);
            $labels = $attendance->dayLabels($employees, $monthStart, $monthEnd);

            $totalBatchPayable = 0;
            $totalBatchHeld = 0;

            foreach ($employees as $emp) {
                // Hari kerja tanpa catatan dihitung Hadir, sama seperti di halaman Presensi.
                $days = HcmAttendanceYearService::tally($labels[$emp->id] ?? [], true);
                $presentCount = $days['Hadir'];
                $lateCount = $days['Telat'];
                $halfDayCount = $days['P. Cepat'];
                $alphaCount = $days['Alpha'];
                $leaveCount = $days['Cuti'] + $days['Sakit'];
                $permitCount = $days['Izin'];

                // Keluar sebelum akhir bulan: jatah prorata hari kerja (0 bila keluar sebelum bulan ini).
                $exitDate = $emp->is_active ? null : $emp->offboarding?->exit_date?->toDateString();
                $leaving = ! $emp->is_active;
                $empAllowance = $baseAllowance;
                if ($leaving) {
                    $allDays = $workedDays = 0;
                    for ($day = $monthStart->copy(); $day <= $monthEnd; $day->addDay()) {
                        if (! $emp->isWeeklyOffDay($day)) {
                            $allDays++;
                            $workedDays += $exitDate && $day->toDateString() <= $exitDate ? 1 : 0;
                        }
                    }
                    $empAllowance = round($baseAllowance * $workedDays / max(1, $allDays));
                }

                // Hitung potongan (Hanya Alpha & Setengah Hari yang memotong uang makan)
                $deduction = ($alphaCount * $alphaDeductionRate) + ($halfDayCount * $halfDayDeductionRate);

                // Cek sanksi izin: Izin > 2x dalam sebulan membatalkan hak bonus bulanan
                $bonusEligible = ($permitCount <= $maxPermitBonusLimit);

                // Cek apakah ada dana hold dari bulan lalu
                $prevHold = (float) $prevHeldItems->get($emp->id, 0);

                // Cek Aturan Sanksi Keterlambatan: Telat >= 4x = HOLD
                // Karyawan yang keluar tidak ditahan karena tidak ada bulan berikutnya.
                $isHold = ! $leaving && ($lateCount > $maxLateTolerance);

                $calculatedCurrentMonth = max(0, $empAllowance - $deduction);

                if ($isHold) {
                    // Ditahan bulan ini
                    $payable = 0;
                    $totalBatchHeld += ($calculatedCurrentMonth + $prevHold);
                    $notes = "DITANGGUHKAN (HOLD): Terlambat {$lateCount}x (Toleransi maks {$maxLateTolerance}x). Dicairkan bulan berikutnya jika disiplin.";
                } else {
                    // Dibayarkan (termasuk hold bulan lalu jika ada)
                    $payable = $calculatedCurrentMonth + $prevHold;
                    $totalBatchPayable += $payable;
                    $notes = $prevHold > 0
                        ? "Pencairan dobel (termasuk dana hold bulan lalu Rp " . number_format($prevHold, 0, ',', '.') . ")."
                        : "Normal.";
                }

                if ($leaving) {
                    $notes .= $exitDate ? ' Keluar ' . Carbon::parse($exitDate)->isoFormat('D MMM Y') . ', jatah prorata.' : ' Sudah nonaktif.';
                }

                if (!$bonusEligible) {
                    $notes .= " [Sanksi Izin > {$maxPermitBonusLimit}x: Tidak berhak bonus bulanan]";
                }

                HcmMealAllowanceItem::create([
                    'batch_id' => $batch->id,
                    'employee_id' => $emp->id,
                    'position' => $emp->division ?: $emp->position,
                    'department' => $emp->department,
                    'base_allowance' => $empAllowance,
                    'present_days' => $presentCount,
                    'late_days' => $lateCount,
                    'half_days' => $halfDayCount,
                    'alpha_days' => $alphaCount,
                    'leave_days' => $leaveCount,
                    'permit_days' => $permitCount,
                    'deduction_amount' => $deduction,
                    'previous_hold_amount' => $prevHold,
                    'payable_amount' => $isHold ? ($calculatedCurrentMonth + $prevHold) : $payable,
                    'is_hold' => $isHold,
                    'bonus_eligible' => $bonusEligible,
                    'notes' => $notes,
                ]);
            }

            $batch->update([
                'total_employees' => $employees->count(),
                'total_amount' => $totalBatchPayable,
                'total_held_amount' => $totalBatchHeld,
            ]);
        });

        if ($batch) {
            ActivityLogger::log('generate', 'hcm', $batch, "Generate batch uang makan {$batchCode} untuk {$batch->total_employees} karyawan (Total: Rp " . number_format((float) ($batch->total_amount ?? 0), 0, ',', '.') . ")");
        }

        return redirect()->route('hcm.meal-allowance.index')->with('success', "Batch rekapitulasi uang makan {$batchCode} berhasil digenerate.");
    }

    /**
     * Hapus batch draf, misalnya karena presensinya baru dikoreksi, agar bisa digenerate ulang.
     */
    public function destroyBatch(HcmMealAllowanceBatch $batch): RedirectResponse
    {
        Gate::authorize('hcm.manage-meal-allowance');

        if ($batch->status !== 'DRAFT') {
            return redirect()->back()->with('error', 'Hanya batch berstatus DRAF yang dapat dihapus.');
        }
        // Batch sesudahnya sudah membawa dana ditahan dari batch ini.
        $next = HcmMealAllowanceBatch::where('period_start', '>', $batch->period_start->toDateString())->orderBy('period_start')->first();
        if ($next && $batch->items()->where('is_hold', true)->exists()) {
            return redirect()->back()->with('error', "Hapus dulu batch {$next->batch_code}, karena dana yang ditahan di batch ini sudah dibawa ke sana.");
        }

        $code = $batch->batch_code;
        $batch->delete();
        ActivityLogger::log('delete', 'hcm', null, "Menghapus draf batch uang makan {$code}");

        return redirect()->route('hcm.meal-allowance.index')->with('success', "Draf batch uang makan {$code} dihapus. Batch bisa digenerate ulang.");
    }

    /**
     * Tahap 1: Otorisasi HCM (Audit Hari Kehadiran).
     */
    public function signHcm(HcmMealAllowanceBatch $batch): RedirectResponse
    {
        Gate::authorize('hcm.sign-meal-allowance');

        if ($batch->status !== 'DRAFT') {
            return redirect()->back()->with('error', 'Batch ini sudah disetujui sebelumnya.');
        }

        $batch->update([
            'status' => 'APPROVED_BY_HCM',
            'hcm_signed_by' => Auth::id(),
            'hcm_signed_at' => now(),
        ]);

        ActivityLogger::log('sign-off', 'hcm', $batch, "Verifikasi sign-off HCM batch uang makan {$batch->batch_code}");

        IdealNotificationService::dispatch('hcm_meal_allowance_ready_to_pay', [
            'title' => 'Rekap Uang Makan Siap Dibayarkan',
            'body' => "Rekap Uang Makan periode " . Carbon::create()->month((int) $batch->period_month)->isoFormat('MMMM') . " {$batch->period_year} telah disahkan HCM & siap diproses.",
            'action_url' => route('hcm.meal-allowance.index'),
            'batch_code' => $batch->batch_code,
            'emoji' => '🍽️',
            'sound' => 'cash-register',
        ]);

        return redirect()->back()->with('success', 'Batch uang makan berhasil diverifikasi oleh HCM dan siap dibayarkan.');
    }

    /**
     * Catat pembayaran batch oleh HCM. Tanpa validasi Keuangan (lihat Note.md).
     * Kolom finance_signed_* dipakai sebagai pencatat pembayaran agar riwayat lama tetap terbaca.
     */
    public function markPaid(Request $request, HcmMealAllowanceBatch $batch, HcmPayoutService $payouts): RedirectResponse
    {
        Gate::authorize('hcm.sign-meal-allowance');

        if (!in_array($batch->status, ['APPROVED_BY_HCM', 'PENDING_FINANCE_SIGN'], true)) {
            return redirect()->back()->with('error', 'Batch harus disetujui oleh HCM terlebih dahulu sebelum dicairkan.');
        }

        $validated = $request->validate([
            'payment_method' => ['required', 'string', 'in:Kas Tunai,Transfer Bank'],
            'coa_code' => ['nullable', 'string', 'max:50'],
            'finance_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $payout = $payouts->settleBatch($batch);
        if ($payout['error']) {
            return redirect()->back()->with('error', $payout['error']);
        }

        $batch->update([
            'status' => 'PAID_COMPLETED',
            'finance_signed_by' => Auth::id(),
            'finance_signed_at' => now(),
            'payment_method' => $validated['payment_method'],
            'coa_code' => $validated['coa_code'] ?? $batch->coa_code,
            'finance_notes' => $validated['finance_notes'] ?? null,
        ]);

        ActivityLogger::log('sign-off', 'hcm', $batch, "Pencairan lunas batch uang makan {$batch->batch_code} oleh HCM ({$validated['payment_method']})");

        IdealNotificationService::dispatch('hcm_payout_completed', [
            'title' => 'Pencairan Kas Selesai',
            'body' => "Pencairan Uang Makan {$batch->batch_code} sebesar Rp " . number_format($payout['total'], 0, ',', '.') . " telah berstatus Lunas (PAID_COMPLETED).",
            'action_url' => route('hcm.meal-allowance.index'),
            'batch_code' => $batch->batch_code,
            'emoji' => '✅',
            'sound' => 'success-tada',
        ]);

        // Distribusi Slip Uang Makan Otomatis ke Email Karyawan (dengan Jeda Waktu Setor BRI)
        $autoSend = in_array(SystemSetting::get('hcm_payroll', 'auto_send_slip_email', '0'), ['1', 1, true, 'true'], true);
        $sendMeal = in_array(SystemSetting::get('hcm_payroll', 'send_meal_slip_email', '1'), ['1', 1, true, 'true'], true);
        $delayMinutes = (int) SystemSetting::get('hcm_payroll', 'slip_email_delay_minutes', 60);

        if (config('hcm.auto_slip_email_enabled') && $autoSend && $sendMeal) {
            $batch->load(['items.employee']);
            $dispatchedCount = 0;
            foreach ($batch->items as $item) {
                if (!empty($item->employee?->email)) {
                    SendHcmSlipEmailJob::dispatch('meal_allowance', $item->id)->delay(now()->addMinutes($delayMinutes));
                    $dispatchedCount++;
                }
            }
            if ($dispatchedCount > 0) {
                ActivityLogger::log('email', 'hcm', $batch, "Menjadwalkan pengiriman {$dispatchedCount} slip uang makan ke email karyawan dengan jeda {$delayMinutes} menit.");
            }
        }

        return redirect()->back()->with('success', "Pencairan uang makan {$batch->batch_code} sebesar Rp " . number_format($payout['total'], 0, ',', '.') . ' berhasil dicatat lunas.');
    }

    /**
     * Export Excel rekap batch uang makan bulanan.
     */
    public function exportBatchExcel(HcmMealAllowanceBatch $batch): BinaryFileResponse
    {
        HcmAccess::authorizeExport('meal-allowance');

        $batch->load(['items.employee:id,employee_code,name,department']);

        $filename = 'Rekap_Uang_Makan_' . $batch->batch_code . '_' . now()->format('Ymd') . '.xlsx';

        ActivityLogger::log('export', 'hcm', $batch, "Export Excel rekap uang makan {$batch->batch_code}");

        return Excel::download(new HcmMealAllowanceBatchExport($batch, Auth::user()?->name), $filename);
    }
}
