<?php

namespace App\Console\Commands;

use App\Models\Hcm\HcmAttendance;
use App\Models\Hcm\HcmContract;
use App\Models\Hcm\HcmEmployee;
use App\Models\Hcm\HcmIntern;
use App\Models\Hcm\HcmLeaveRequest;
use App\Services\Notifications\IdealNotificationService;
use Illuminate\Console\Command;

class HcmDailyAlerts extends Command
{
    protected $signature = 'hcm:daily-alerts';

    protected $description = 'Kirim alert HCM harian: probation H-7..H-3, kontrak PKWT H-60/H-30, dan mangkir (unexcused absence)';

    public function handle(): int
    {
        $this->probationWarnings();
        $this->contractWarnings();
        $this->unexcusedAbsence();

        return self::SUCCESS;
    }

    /**
     * Masa training/probation berakhir H-7 s.d. H-3.
     */
    private function probationWarnings(): void
    {
        $from = now()->addDays(3)->startOfDay();
        $to = now()->addDays(7)->endOfDay();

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

        $alphaIds = HcmAttendance::where('attendance_date', $today)->where('attendance_category', 'Alpha/Mangkir')->pluck('employee_id');
        $recordedIds = HcmAttendance::where('attendance_date', $today)->pluck('employee_id');
        $rejectedIds = HcmLeaveRequest::where('status', 'REJECTED')
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->whereNotIn('employee_id', $recordedIds)
            ->pluck('employee_id');

        $employees = HcmEmployee::where('is_active', true)
            ->whereIn('id', $alphaIds->merge($rejectedIds)->unique())
            ->orderBy('name')
            ->get()
            ->reject(fn ($e) => $e->isWeeklyOffDay($today));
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
