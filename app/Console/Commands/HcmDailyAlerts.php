<?php

namespace App\Console\Commands;

use App\Services\HcmAttendanceYearService;
use App\Models\Hcm\HcmAttendance;
use App\Models\Hcm\HcmContract;
use App\Models\Hcm\HcmEmployee;
use App\Models\Hcm\HcmIntern;
use App\Models\Hcm\HcmLeaveRequest;
use App\Models\Hcm\HcmMealAllowanceBatch;
use App\Services\ActivityLogger;
use App\Services\Notifications\IdealNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class HcmDailyAlerts extends Command
{
    protected $signature = 'hcm:daily-alerts';

    protected $description = 'Tugas harian HCM: izin tanpa bukti menjadi Alpha, pengingat bukti izin, probation H-7..H-3, kontrak PKWT H-60/H-30, dan mangkir';

    public function handle(): int
    {
        $this->expireLeavesWithoutProof();
        $this->leaveProofReminder();
        $this->probationWarnings();
        $this->contractWarnings();
        $this->unexcusedAbsence();

        return self::SUCCESS;
    }

    /**
     * Izin yang disetujui tetapi tanpa bukti sampai lewat batas waktunya menjadi Alpha, juga di presensi.
     */
    private function expireLeavesWithoutProof(): void
    {
        $expired = HcmLeaveRequest::with('employee')->where('status', 'APPROVED')
            ->whereDate('proof_due_date', '<', today())->get();

        foreach ($expired as $leave) {
            DB::transaction(function () use ($leave) {
                $leave->moveTo('EXPIRED', note: 'Tidak ada bukti foto sampai ' . $leave->proof_due_date->format('d/m/Y'));
                $leave->syncAttendance(HcmAttendance::alphaCategory(), "Izin tanpa bukti: {$leave->reason}", $leave->attendanceCategory());
            });
            ActivityLogger::log('expire', 'hcm', $leave, "{$leave->leave_type} {$leave->employee?->name} menjadi Alpha karena tidak ada bukti");
        }

        $this->info("Izin menjadi Alpha: {$expired->count()}");
        if ($expired->isEmpty()) {
            return;
        }

        // Rekap uang makan disimpan saat digenerate, jadi draf yang sudah ada tidak ikut berubah.
        $staleMeal = HcmMealAllowanceBatch::where('status', 'DRAFT')->where('period_start', '<=', $expired->max('end_date')->toDateString())->where('period_end', '>=', $expired->min('start_date')->toDateString())->exists();

        IdealNotificationService::dispatch('hcm_leave_proof', [
            'title' => 'Izin Tanpa Bukti Menjadi Alpha',
            'body' => $this->leaveList($expired) . '. Presensinya sudah diubah menjadi Alpha.' . ($staleMeal ? ' Hapus dan generate ulang draf uang makan periode itu.' : ''),
            'action_url' => route('hcm.leaves.index', ['status' => 'EXPIRED']),
            'action_label' => 'Buka Izin',
            'emoji' => '🚨',
        ]);
    }

    /**
     * Izin yang sudah selesai tetapi buktinya belum dikonfirmasi.
     */
    private function leaveProofReminder(): void
    {
        $waiting = HcmLeaveRequest::with('employee:id,name')->where('status', 'APPROVED')->where('end_date', '<=', today())->orderBy('proof_due_date')->get();
        $this->info("Menunggu bukti izin: {$waiting->count()}");
        if ($waiting->isEmpty()) {
            return;
        }

        IdealNotificationService::dispatch('hcm_leave_proof', [
            'title' => 'Bukti Izin Belum Dilengkapi',
            'body' => $waiting->count() . ' izin menunggu bukti: ' . $this->leaveList($waiting, true) . '. Tanpa bukti sampai batasnya, statusnya menjadi Alpha.',
            'action_url' => route('hcm.leaves.index', ['status' => 'APPROVED']),
            'action_label' => 'Unggah Bukti',
            'emoji' => '📷',
        ]);
    }

    private function leaveList(Collection $leaves, bool $withDueDate = false): string
    {
        return $leaves->map(fn ($l) => ($l->employee?->name ?? '-') . " ({$l->leave_type} {$l->start_date->format('d/m')}" . ($withDueDate && $l->proof_due_date ? ", batas {$l->proof_due_date->format('d/m')}" : '') . ')')->implode('; ');
    }

    /**
     * Masa training/probation berakhir H-7 s.d. H-3.
     */
    private function probationWarnings(): void
    {
        $from = today()->addDays(3)->toDateString();
        $to = today()->addDays(7)->toDateString();

        $names = collect();

        // Peserta magang PKL yang periode berakhir sebentar lagi.
        HcmIntern::with('employee:id,name,employee_code,is_active')
            ->whereNotNull('end_date')
            ->whereBetween('end_date', [$from, $to])
            ->get()
            ->each(function ($intern) use ($names) {
                if ($intern->employee && $intern->employee->is_active) {
                    $names->push($intern->employee->name);
                }
            });

        // Karyawan probation/trainee dengan kontrak berakhir sebentar lagi.
        HcmContract::with('employee:id,name,employee_code,is_active,employment_status')
            ->whereNotNull('end_date')
            ->whereBetween('end_date', [$from, $to])
            ->get()
            ->each(function ($contract) use ($names) {
                $emp = $contract->employee;
                if (!$emp || !$emp->is_active) {
                    return;
                }
                $status = strtolower((string) $emp->employment_status);
                if (str_contains($status, 'trainee') || str_contains($status, 'probation') || str_contains($status, 'magang')) {
                    $names->push($emp->name . ' — masa training usai dalam ' . now()->startOfDay()->diffInDays($contract->end_date->startOfDay()) . ' hari');
                }
            });

        if ($names->isEmpty()) {
            $this->info('Probation: tidak ada.');
            return;
        }

        IdealNotificationService::dispatch('hcm_probation_warning', [
            'title' => 'Evaluasi Probation Karyawan',
            'body' => $names->count() . ' karyawan memasuki akhir masa training: ' . $names->implode('; ') . '.',
            'action_url' => route('hcm.contracts.index'),
            'action_label' => 'Buka Kontrak',
            'emoji' => '⏳',
        ]);

        $this->info('Probation terkirim: ' . $names->count());
    }

    /**
     * Kontrak PKWT berakhir H-60 dan H-30.
     */
    private function contractWarnings(): void
    {
        foreach ([60, 30] as $threshold) {
            $contracts = HcmContract::with('employee:id,name,employee_code,is_active')
                ->expiringWithin($threshold)
                ->where('end_date', now()->addDays($threshold)->toDateString())
                ->get();

            if ($contracts->isEmpty()) {
                continue;
            }

            $lines = $contracts->map(fn ($c) => ($c->employee->name ?? '-') . " ({$c->contract_number})")->implode('; ');

            IdealNotificationService::dispatch('hcm_contract_expired_warning', [
                'title' => 'Peringatan Berakhirnya Kontrak PKWT',
                'body' => "Kontrak habis dalam {$threshold} hari: {$lines}. Perlu keputusan perpanjang/putus.",
                'action_url' => route('hcm.contracts.index'),
                'action_label' => 'Buka Kontrak',
                'emoji' => '📄',
            ]);

            $this->info("Kontrak H-{$threshold} terkirim: {$contracts->count()}");
        }
    }

    /**
     * Ketidakhadiran yang perlu ditindaklanjuti hari ini.
     *
     * Kebijakan presensi: hari kerja tanpa catatan berarti hadir. Karena itu yang diingatkan hanya yang
     * tercatat Alpha dan yang izinnya ditolak; Alpha tidak dicatat otomatis karena sistem tidak bisa tahu
     * apakah karyawan itu tetap masuk, sedangkan Alpha memotong uang makan.
     */
    private function unexcusedAbsence(): void
    {
        $today = now()->toDateString();

        $recorded = HcmAttendance::where('attendance_date', $today)->pluck('attendance_category', 'employee_id');
        $alphaIds = $recorded->filter(fn ($category) => HcmAttendanceYearService::label($category) === 'Alpha')->keys();
        $recordedIds = $recorded->keys();
        $rejectedIds = HcmLeaveRequest::where('status', 'REJECTED')
            ->where('start_date', '<=', $today)
            ->where('end_date', '>=', $today)
            ->whereNotIn('employee_id', $recordedIds)
            ->pluck('employee_id');

        $employees = HcmEmployee::where('is_active', true)
            ->whereIn('id', $alphaIds->merge($rejectedIds)->unique())
            ->orderBy('name')
            ->get()
            ->reject(fn ($e) => ! $alphaIds->contains($e->id) && $e->isWeeklyOffDay($today));
        $count = $employees->count();

        if ($count <= 0) {
            $this->info('Mangkir: tidak ada.');
            return;
        }

        $names = $employees->map(fn ($e) => $e->name . ($rejectedIds->contains($e->id) ? ' (izin ditolak, pastikan hadir)' : ' (Alpha)'))->implode('; ');

        IdealNotificationService::dispatch('hcm_unexcused_absence', [
            'title' => 'Peringatan Mangkir (Unexcused Absence)',
            'body' => "Perlu ditindaklanjuti: {$names}. Catat Alpha di Presensi bila memang tidak masuk.",
            'action_url' => route('hcm.attendance.index'),
            'action_label' => 'Buka Presensi',
            'emoji' => '🚨',
        ]);

        $this->info("Mangkir terkirim: {$count}");
    }
}
